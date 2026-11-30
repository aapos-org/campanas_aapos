<?php

namespace App\Http\Controllers\Campaigns;

use App\Http\Controllers\Controller;
use App\Models\AiAssistantSetting;
use App\Models\Campaign;
use App\Models\CampaignVariant;
use App\Models\User;
use App\Services\Ai\AiReviewQuota;
use App\Services\Ai\BrevityScorer;
use App\Services\Ai\ContentDrafter;
use App\Support\Audit;
use App\Support\Tenancy\CurrentOrganization;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * «Redactar con IA» in the content editor, and applying a suggested subject to the version
 * being edited. Drafts are only returned: the user decides what goes into the email.
 */
class ContentDraftController extends Controller
{
    public function draft(Request $request, Campaign $campaign, ContentDrafter $drafter, AiReviewQuota $quota, CurrentOrganization $current, #[CurrentUser] User $user): JsonResponse
    {
        $this->ensureEditable($campaign);

        $data = $request->validate([
            'mode' => ['required', Rule::in(['notes', 'rewrite'])],
            'notes' => ['nullable', 'required_if:mode,notes', 'string', 'max:'.ContentDrafter::MAX_SOURCE_CHARS],
            'html' => ['nullable', 'required_if:mode,rewrite', 'string', 'max:2000000'],
            'goal' => ['required', Rule::in(array_keys(ContentDrafter::GOALS))],
            'length' => ['required', Rule::in(['corto', 'estandar'])],
            'cta_url' => ['nullable', 'string', 'max:2000', 'url:https'],
        ], [], ['notes' => 'notas', 'html' => 'contenido', 'goal' => 'objetivo', 'length' => 'extensión', 'cta_url' => 'enlace del botón']);

        $settings = AiAssistantSetting::current();
        $organization = $current->getOrFail();

        /** @var array{mode: string, notes?: string|null, html?: string|null, goal: string, length: string, cta_url?: string|null} $data */
        return response()->json(
            $drafter->draft($data, $settings, $organization, $user, $campaign->id)
            + ['usage' => $quota->usage($settings, $organization)],
        );
    }

    /**
     * Applies a subject (and optionally a preheader) to the version being edited.
     */
    public function subject(Request $request, Campaign $campaign, BrevityScorer $scorer, #[CurrentUser] User $user): JsonResponse
    {
        $this->ensureEditable($campaign);

        $data = $request->validate([
            'subject' => ['required', 'string', 'max:200'],
            'preheader' => ['nullable', 'string', 'max:200'],
            'variant' => ['nullable', Rule::in(['A', 'B'])],
        ], [], ['subject' => 'asunto', 'preheader' => 'texto de vista previa']);

        $target = $this->subjectTarget($campaign, $data['variant'] ?? null);
        $changes = ['subject' => $data['subject']] + (array_key_exists('preheader', $data) && $data['preheader'] !== null ? ['preheader' => $data['preheader']] : []);
        $before = $target->only(array_keys($changes));
        $target->update($changes);

        if ($target instanceof Campaign) {
            $scorer->refresh($campaign->refresh());
        }

        Audit::record('campaigns.subject_updated', 'Asunto de la campaña cambiado desde el editor', $campaign, [
            'variant' => $target instanceof CampaignVariant ? $target->label : null,
            'before' => $before,
            'after' => $changes,
        ], $user);

        return response()->json(['message' => 'Asunto actualizado.', 'subject' => $data['subject'], 'preheader' => $target->preheader]);
    }

    /** The B version has its own subject only in a subject A/B test. */
    private function subjectTarget(Campaign $campaign, ?string $variant): Campaign|CampaignVariant
    {
        if ($variant === 'B' && $campaign->isAbTest()) {
            $b = $campaign->variants()->where('label', 'B')->first();

            if ($b !== null && filled($b->subject)) {
                return $b;
            }
        }

        return $campaign;
    }

    private function ensureEditable(Campaign $campaign): void
    {
        if (! $campaign->isAutomation() && (! $campaign->status->isEditable() || $campaign->is_historic)) {
            throw ValidationException::withMessages(['campaign' => 'Esta campaña ya no se puede modificar.']);
        }
    }
}
