<?php

use App\Enums\CampaignStatus;
use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\Campaign;
use Illuminate\Support\Carbon;

beforeEach(function () {
    $this->editor = userWithRole(Role::Editor);
    actAsOrganization($this->editor->organization);
    Carbon::setTestNow('2026-12-10 15:00:00'); // 09:00 in Guatemala
});

afterEach(fn () => Carbon::setTestNow());

it('places sent, scheduled and planned campaigns on their local day', function () {
    // 2026-12-02 03:00 UTC is still December 1st in Guatemala (UTC-6).
    $sent = Campaign::factory()->create(['name' => 'Enviada', 'status' => CampaignStatus::Sent, 'finished_at' => '2026-12-02 03:00:00']);
    $scheduled = Campaign::factory()->create(['name' => 'Programada', 'status' => CampaignStatus::Scheduled, 'scheduled_at' => '2026-12-15 14:30:00', 'brevity_score' => 82]);
    $planned = Campaign::factory()->create(['name' => 'Prevista', 'planned_for' => '2026-12-20']);
    Campaign::factory()->create(['name' => 'Sin fecha']);
    Campaign::factory()->create(['name' => 'Otro mes', 'planned_for' => '2027-02-01']);
    Campaign::factory()->create(['name' => 'Histórica', 'status' => CampaignStatus::Sent, 'is_historic' => true, 'finished_at' => '2026-12-05 16:00:00']);

    $this->actingAs($this->editor)->get(route('calendar.index', ['month' => '2026-12']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('campaigns/Calendar')
            ->where('month', '2026-12')
            ->where('from', '2026-11-30')   // Monday
            ->where('to', '2027-01-03')     // Sunday
            ->where('today', '2026-12-10')
            ->has('items', 4)
            ->where('items.0.id', $sent->id)
            ->where('items.0.date', '2026-12-01')
            ->where('items.0.time', '21:00')
            ->where('items.0.kind', 'sent')
            ->where('items.2.id', $scheduled->id)
            ->where('items.2.time', '08:30')
            ->where('items.2.brevity_score', 82)
            ->where('items.3.id', $planned->id)
            ->where('items.3.kind', 'planned')
            ->has('unplanned', 1)
            ->where('unplanned.0.name', 'Sin fecha')
            ->where('canPlan', true));

    $this->actingAs($this->editor)->get(route('calendar.index', ['month' => '2026-12', 'historic' => 0]))
        ->assertInertia(fn ($page) => $page->has('items', 3));
});

it('falls back to the current month for invalid months', function () {
    $this->actingAs($this->editor)->get(route('calendar.index', ['month' => '2026-13']))
        ->assertInertia(fn ($page) => $page->where('month', '2026-12'));
});

it('plans a new draft and moves only drafts', function () {
    $this->actingAs($this->editor)->post(route('calendar.store'), ['name' => 'Boletín de diciembre', 'planned_for' => '2026-12-18'])->assertRedirect();

    $draft = Campaign::query()->where('name', 'Boletín de diciembre')->sole();
    expect($draft->status)->toBe(CampaignStatus::Draft)->and($draft->planned_for->toDateString())->toBe('2026-12-18');

    $this->actingAs($this->editor)->put(route('campaigns.plan', $draft), ['planned_for' => '2026-12-22'])->assertRedirect();
    expect($draft->fresh()->planned_for->toDateString())->toBe('2026-12-22')
        ->and(AuditLog::query()->where('event', 'campaigns.planned')->exists())->toBeTrue();

    $this->actingAs($this->editor)->put(route('campaigns.plan', $draft), ['planned_for' => null]);
    expect($draft->fresh()->planned_for)->toBeNull();

    $scheduled = Campaign::factory()->create(['status' => CampaignStatus::Scheduled, 'scheduled_at' => '2026-12-15 14:30:00']);
    $this->actingAs($this->editor)->put(route('campaigns.plan', $scheduled), ['planned_for' => '2026-12-22'])->assertSessionHasErrors('planned_for');
    expect($scheduled->fresh()->scheduled_at->toDateTimeString())->toBe('2026-12-15 14:30:00');
});

it('lets viewers look but not plan', function () {
    $viewer = userWithRole(Role::Viewer, $this->editor->organization);
    $draft = Campaign::factory()->create();

    $this->actingAs($viewer)->get(route('calendar.index'))->assertOk()->assertInertia(fn ($page) => $page->where('canPlan', false));
    $this->actingAs($viewer)->post(route('calendar.store'), ['name' => 'x', 'planned_for' => '2026-12-18'])->assertForbidden();
    $this->actingAs($viewer)->put(route('campaigns.plan', $draft), ['planned_for' => '2026-12-18'])->assertForbidden();
});

it('keeps the Smart Brevity score of a campaign up to date when its content is saved', function () {
    $campaign = Campaign::factory()->create(['editor' => 'html', 'subject' => '1,200 pacientes atendidos', 'preheader' => 'Faltan medicinas']);

    $this->actingAs($this->editor)->putJson(route('campaigns.content.update', $campaign), [
        'html' => '<p>La clínica atendió a 1,200 pacientes.</p><p><strong>Por qué importa:</strong> faltan medicinas.</p><ul><li>Uno.</li><li>Dos.</li><li>Tres.</li></ul>',
    ])->assertOk();

    expect($campaign->fresh()->brevity_score)->toBe(100);
});
