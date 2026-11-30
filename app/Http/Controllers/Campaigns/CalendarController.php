<?php

namespace App\Http\Controllers\Campaigns;

use App\Enums\CampaignStatus;
use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Models\Audience;
use App\Models\Campaign;
use App\Models\MailConnection;
use App\Models\User;
use App\Support\Audit;
use App\Support\Tenancy\CurrentOrganization;
use Carbon\CarbonImmutable;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Editorial calendar: sent, in progress, scheduled and planned campaigns by day, in the
 * organization's timezone. Planning a draft only sets its «fecha prevista»: sending is
 * still scheduled from the campaign, so the calendar never changes what goes out.
 */
class CalendarController extends Controller
{
    public function __construct(private readonly CurrentOrganization $current) {}

    public function index(Request $request, #[CurrentUser] User $user): Response
    {
        $tz = $this->timezone();
        $month = $this->month((string) $request->query('month', ''), $tz);
        $showHistoric = $request->boolean('historic', true);

        // The visible grid: whole weeks, Monday first.
        $from = $month->startOfMonth()->startOfWeek(CarbonImmutable::MONDAY);
        $to = $month->endOfMonth()->endOfWeek(CarbonImmutable::SUNDAY);
        [$fromUtc, $toUtc] = [$from->startOfDay()->utc(), $to->endOfDay()->utc()];

        $dated = Campaign::query()
            ->with(['audience:id,name', 'creator:id,name'])
            ->where('kind', '!=', 'automation')
            ->when(! $showHistoric, fn ($q) => $q->where('is_historic', false))
            ->where(function ($q) use ($from, $to, $fromUtc, $toUtc) {
                $q->where(fn ($q) => $q->where('status', CampaignStatus::Draft)->whereBetween('planned_for', [$from->toDateString(), $to->toDateString()]))
                    ->orWhere(fn ($q) => $q->where('status', '!=', CampaignStatus::Draft)
                        ->whereRaw('COALESCE(finished_at, started_at, scheduled_at) BETWEEN ? AND ?', [$fromUtc, $toUtc]));
            })
            ->limit(500)
            ->get();

        $unplanned = Campaign::query()
            ->where('status', CampaignStatus::Draft)->where('is_historic', false)->where('kind', '!=', 'automation')
            ->whereNull('planned_for')->latest('updated_at')->limit(20)
            ->get(['id', 'name', 'subject', 'brevity_score', 'updated_at']);

        return Inertia::render('campaigns/Calendar', [
            'month' => $month->format('Y-m'),
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'today' => CarbonImmutable::now($tz)->toDateString(),
            'timezone' => $tz,
            'showHistoric' => $showHistoric,
            'items' => $this->items($dated, $tz),
            'unplanned' => $unplanned->map(fn (Campaign $c) => [
                'id' => $c->id, 'name' => $c->name, 'subject' => $c->subject, 'brevity_score' => $c->brevity_score,
            ]),
            'canPlan' => $user->can(Permission::CampaignsManage->value),
        ]);
    }

    /**
     * Creates a draft planned for a day (same defaults as «Nueva campaña»).
     */
    public function store(Request $request, #[CurrentUser] User $user): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'planned_for' => ['required', 'date_format:Y-m-d'],
        ], [], ['name' => 'nombre', 'planned_for' => 'fecha prevista']);

        $default = MailConnection::query()->orderByDesc('is_default')->orderBy('id')->first();
        $audience = Audience::query()->orderBy('name')->first();

        $campaign = Campaign::create([
            'name' => $data['name'],
            'planned_for' => $data['planned_for'],
            'audience_id' => $audience?->id,
            'mail_connection_id' => $default?->id,
            'from_name' => $audience->default_from_name ?? $default?->from_name,
            'from_email' => $audience->default_from_email ?? $default?->from_email,
            'reply_to' => $default?->reply_to,
            'timezone' => (string) config('app.display_timezone'),
            'created_by' => $user->id,
        ]);

        Audit::record('campaigns.created', 'Campaña planificada en el calendario', $campaign, ['planned_for' => $data['planned_for']], $user);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Campaña planificada.']);

        return back();
    }

    /**
     * Moves (or clears) the planned day of a draft. Scheduled and sent campaigns keep their dates.
     */
    public function plan(Request $request, Campaign $campaign, #[CurrentUser] User $user): RedirectResponse
    {
        if ($campaign->status !== CampaignStatus::Draft || $campaign->is_historic || $campaign->isAutomation()) {
            throw ValidationException::withMessages(['planned_for' => 'Solo se puede mover la fecha prevista de un borrador. Para cambiar un envío programado, edita la campaña.']);
        }

        $data = $request->validate(['planned_for' => ['nullable', 'date_format:Y-m-d']], [], ['planned_for' => 'fecha prevista']);
        $before = $campaign->planned_for?->toDateString();
        $campaign->update(['planned_for' => $data['planned_for'] ?? null]);

        Audit::record('campaigns.planned', 'Fecha prevista de la campaña cambiada', $campaign, ['before' => $before, 'after' => $data['planned_for'] ?? null], $user);

        return back();
    }

    /**
     * @param  Collection<int, Campaign>  $campaigns
     * @return list<array<string, mixed>>
     */
    private function items(Collection $campaigns, string $tz): array
    {
        return array_values($campaigns->map(function (Campaign $c) use ($tz) {
            $at = $c->status === CampaignStatus::Draft ? null : ($c->finished_at ?? $c->started_at ?? $c->scheduled_at)?->setTimezone($tz);
            $kind = match ($c->status) {
                CampaignStatus::Draft => 'planned',
                CampaignStatus::Scheduled => 'scheduled',
                CampaignStatus::Sending, CampaignStatus::Testing, CampaignStatus::Paused => 'sending',
                CampaignStatus::Cancelled, CampaignStatus::Failed => 'stopped',
                default => 'sent',
            };

            return [
                'id' => $c->id,
                'name' => $c->name,
                'subject' => $c->subject,
                'status' => $c->status->value,
                'status_label' => $c->status->label(),
                'kind' => $kind,
                'date' => $at?->toDateString() ?? $c->planned_for?->toDateString(),
                'time' => $at?->format('H:i'),
                'is_historic' => $c->is_historic,
                'brevity_score' => $c->brevity_score,
                'audience' => $c->audience?->name,
                'author' => $c->creator?->name,
                'recipients_count' => $c->recipients_count,
            ];
        })->sortBy(fn (array $i) => ($i['date'] ?? '').' '.($i['time'] ?? '99:99'))->all());
    }

    private function timezone(): string
    {
        return $this->current->getOrFail()->timezone ?: (string) config('app.display_timezone');
    }

    private function month(string $value, string $tz): CarbonImmutable
    {
        $month = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $value) === 1
            ? CarbonImmutable::createFromFormat('Y-m-d', $value.'-01', $tz)
            : null;

        return ($month ?? CarbonImmutable::now($tz))->startOfMonth();
    }
}
