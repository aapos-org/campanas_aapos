<?php

namespace App\Services\Campaigns;

use App\Enums\CampaignStatus;
use App\Enums\Permission;
use App\Models\Campaign;
use App\Models\CampaignComment;
use App\Models\CampaignVariant;
use App\Models\Organization;
use App\Models\User;
use App\Notifications\CampaignApprovalDecided;
use App\Notifications\CampaignApprovalRequested;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * Approval of campaigns before sending (Organization → «Exigir aprobación antes de enviar»).
 *
 * An approval is tied to a fingerprint of what was approved (subject, preheader, sender,
 * content and A/B variants): any later change voids it, and the pre-send checklist only
 * passes with an approval that still matches. Nobody approves a campaign they created or
 * sent for approval.
 */
class CampaignApproval
{
    public const string PENDING = 'pending';

    public const string APPROVED = 'approved';

    public const string CHANGES = 'changes_requested';

    public static function required(Organization $organization): bool
    {
        return (bool) ($organization->settings['require_approval'] ?? false);
    }

    /** The approval exists and still matches the campaign as it is now. */
    public function isApproved(Campaign $campaign): bool
    {
        return $campaign->approval_status === self::APPROVED
            && $campaign->approval_fingerprint !== null
            && hash_equals($campaign->approval_fingerprint, $this->fingerprint($campaign));
    }

    public function fingerprint(Campaign $campaign): string
    {
        $variants = CampaignVariant::query()->where('campaign_id', $campaign->id)->orderBy('label')
            ->get(['label', 'subject', 'preheader', 'from_name', 'html'])
            ->map(fn (CampaignVariant $v) => [$v->label, $v->subject, $v->preheader, $v->from_name, $v->html])
            ->all();

        return hash('sha256', (string) json_encode([
            $campaign->subject, $campaign->preheader, $campaign->from_name, $campaign->from_email, $campaign->reply_to,
            $campaign->html, $campaign->ab_type, $variants,
        ]));
    }

    public function canApprove(Campaign $campaign, User $user): bool
    {
        return $user->can(Permission::CampaignsApprove->value) && ! $this->isOwn($campaign, $user);
    }

    public function isOwn(Campaign $campaign, User $user): bool
    {
        return in_array($user->id, array_filter([$campaign->created_by, $campaign->approval_requested_by]), true);
    }

    public function request(Campaign $campaign, User $user, ?string $note): void
    {
        $this->ensureOpen($campaign);

        if ($this->isApproved($campaign)) {
            throw ValidationException::withMessages(['approval' => 'La campaña ya está aprobada.']);
        }

        DB::transaction(function () use ($campaign, $user, $note) {
            $campaign->forceFill([
                'approval_status' => self::PENDING,
                'approval_requested_by' => $user->id,
                'approval_requested_at' => now(),
                'approved_by' => null,
                'approved_at' => null,
                'approval_fingerprint' => null,
            ])->saveQuietly();
            $this->event($campaign, $user, 'requested', $note);
        });

        Audit::record('campaigns.approval_requested', 'Aprobación de la campaña solicitada', $campaign, [], $user);

        $approvers = User::query()->permission(Permission::CampaignsApprove->value)
            ->where('is_active', true)
            ->get()
            ->reject(fn (User $u) => $this->isOwn($campaign, $u));
        Notification::send($approvers, new CampaignApprovalRequested($campaign, $user->name, $note));
    }

    public function approve(Campaign $campaign, User $user, ?string $note): void
    {
        $this->ensureOpen($campaign);
        $this->ensureApprover($campaign, $user);

        DB::transaction(function () use ($campaign, $user, $note) {
            $campaign->forceFill([
                'approval_status' => self::APPROVED,
                'approved_by' => $user->id,
                'approved_at' => now(),
                'approval_fingerprint' => $this->fingerprint($campaign),
            ])->saveQuietly();
            $this->event($campaign, $user, 'approved', $note);
        });

        Audit::record('campaigns.approved', 'Campaña aprobada', $campaign, ['brevity_score' => $campaign->brevity_score], $user);
        $this->notifyRequester($campaign, $user, true, $note);
    }

    public function requestChanges(Campaign $campaign, User $user, string $note): void
    {
        $this->ensureOpen($campaign);
        $this->ensureApprover($campaign, $user);

        DB::transaction(function () use ($campaign, $user, $note) {
            $campaign->forceFill([
                'approval_status' => self::CHANGES,
                'approved_by' => null,
                'approved_at' => null,
                'approval_fingerprint' => null,
            ])->saveQuietly();
            $this->event($campaign, $user, 'changes_requested', $note);
        });

        Audit::record('campaigns.changes_requested', 'Cambios pedidos en la campaña', $campaign, [], $user);
        $this->notifyRequester($campaign, $user, false, $note);
    }

    /**
     * Called after any save of a campaign or its variants: an approval that no longer matches
     * goes back to «pending», and a scheduled campaign that needed it goes back to draft.
     */
    public function contentChanged(Campaign $campaign): void
    {
        if ($campaign->approval_status !== self::APPROVED || ! $campaign->status->isEditable() || $this->isApproved($campaign)) {
            return;
        }

        $unscheduled = false;

        DB::transaction(function () use ($campaign, &$unscheduled) {
            $changes = ['approval_status' => self::PENDING, 'approved_by' => null, 'approved_at' => null, 'approval_fingerprint' => null];
            $organization = Organization::query()->find($campaign->organization_id);

            if ($campaign->status === CampaignStatus::Scheduled && $organization !== null && self::required($organization)) {
                $changes += ['status' => CampaignStatus::Draft, 'scheduled_at' => null];
                $unscheduled = true;
            }

            $campaign->forceFill($changes)->saveQuietly();
            $this->event($campaign, null, 'invalidated', $unscheduled
                ? 'La aprobación se anuló porque cambió el contenido; la programación se canceló hasta que se vuelva a aprobar.'
                : 'La aprobación se anuló porque cambió el contenido. Hace falta aprobarla de nuevo.');
        });

        Audit::record('campaigns.approval_voided', 'Aprobación anulada por cambios en la campaña', $campaign, ['unscheduled' => $unscheduled]);
    }

    /**
     * What the review page shows.
     *
     * @return array<string, mixed>
     */
    public function state(Campaign $campaign, Organization $organization, User $user): array
    {
        $approved = $this->isApproved($campaign);

        return [
            'required' => self::required($organization),
            'status' => $approved ? self::APPROVED : ($campaign->approval_status === self::APPROVED ? self::PENDING : $campaign->approval_status),
            'approved' => $approved,
            'requested_by' => $campaign->approvalRequester?->name,
            'requested_at' => $campaign->approval_requested_at?->toIso8601String(),
            'approved_by' => $approved ? $campaign->approver?->name : null,
            'approved_at' => $approved ? $campaign->approved_at?->toIso8601String() : null,
            'can_request' => $user->can(Permission::CampaignsManage->value) && ! $approved && $campaign->approval_status !== self::PENDING,
            'can_approve' => $this->canApprove($campaign, $user) && ! $approved,
            'is_own' => $this->isOwn($campaign, $user),
            'can_comment' => $user->can(Permission::CampaignsManage->value) || $user->can(Permission::CampaignsApprove->value),
        ];
    }

    public function event(Campaign $campaign, ?User $user, string $kind, ?string $body): CampaignComment
    {
        return CampaignComment::query()->create([
            'organization_id' => $campaign->organization_id,
            'campaign_id' => $campaign->id,
            'user_id' => $user?->id,
            'kind' => $kind,
            'body' => filled($body) ? trim((string) $body) : null,
        ]);
    }

    private function ensureOpen(Campaign $campaign): void
    {
        if ($campaign->isAutomation() || $campaign->is_historic || ! $campaign->status->isEditable()) {
            throw ValidationException::withMessages(['approval' => 'Esta campaña ya no se puede aprobar ni modificar.']);
        }
    }

    private function ensureApprover(Campaign $campaign, User $user): void
    {
        if (! $user->can(Permission::CampaignsApprove->value)) {
            abort(403);
        }

        if ($this->isOwn($campaign, $user)) {
            throw ValidationException::withMessages(['approval' => 'No puedes aprobar una campaña que creaste o enviaste a aprobación.']);
        }
    }

    private function notifyRequester(Campaign $campaign, User $by, bool $approved, ?string $note): void
    {
        $requester = $campaign->approvalRequester;

        if ($requester !== null && $requester->is_active && ! $requester->is($by)) {
            $requester->notify(new CampaignApprovalDecided($campaign, $by->name, $approved, $note));
        }
    }
}
