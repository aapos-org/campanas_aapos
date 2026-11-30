<?php

use App\Enums\CampaignStatus;
use App\Enums\Role;
use App\Models\AiAssistantSetting;
use App\Models\AuditLog;
use App\Models\Campaign;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

const NOTES = 'En noviembre la clínica atendió a 1,200 pacientes. Faltan medicinas para diciembre: Q25,000. La colecta cierra el 15 de diciembre.';

beforeEach(function () {
    $this->editor = userWithRole(Role::Editor);
    actAsOrganization($this->editor->organization);
    $this->campaign = Campaign::factory()->create(['subject' => 'Asunto viejo', 'preheader' => null]);
});

function draftAssistant(array $attributes = []): AiAssistantSetting
{
    return AiAssistantSetting::query()->create($attributes + [
        'api_key' => 'sk-ant-api03-prueba-000000000000000000-WXYZ', 'enabled' => true, 'status' => 'active',
    ]);
}

function draftAnswer(array $overrides = []): void
{
    $draft = $overrides + [
        'subjects' => ['1,200 pacientes atendidos en noviembre', 'Medicinas para diciembre', 'Tu ayuda llega a la clínica'],
        'preheader' => 'Faltan Q25,000 antes del 15 de diciembre.',
        'greeting' => "Hola {{ nombre | 'amigo/a' }}:",
        'lede' => 'La clínica atendió a 1,200 pacientes en noviembre.',
        'why_it_matters' => 'Sin medicinas, diciembre se queda corto.',
        'sections' => [['label' => 'Qué falta', 'text' => '', 'bullets' => ['Q25,000 en medicinas', 'Colecta hasta el 15 de diciembre', 'Cada aporte cuenta']]],
        'cta_text' => 'Dona hoy',
        'closing' => 'Gracias por estar.',
        'editor_notes' => ['Confirma el monto exacto.'],
    ];

    Http::fake(['api.anthropic.com/v1/messages' => Http::response([
        'id' => 'msg_1', 'type' => 'message', 'role' => 'assistant', 'model' => 'claude-opus-5-5', 'stop_reason' => 'end_turn',
        'content' => [['type' => 'text', 'text' => json_encode($draft)]],
    ])]);
}

function requestDraft(object $test, array $data = [])
{
    return $test->actingAs($test->editor)->postJson(route('campaigns.draft-content', $test->campaign), $data + [
        'mode' => 'notes', 'notes' => NOTES, 'goal' => 'donativo', 'length' => 'estandar',
    ]);
}

it('drafts with Smart Brevity from notes and builds the email from escaped text', function () {
    draftAssistant();
    draftAnswer(['lede' => 'La clínica <script>alert(1)</script> atendió a 1,200 pacientes {{ apodo }}.']);

    $response = requestDraft($this, ['cta_url' => 'https://amigosproobras.org/donar'])->assertOk();

    expect($response->json('available'))->toBeTrue()
        ->and($response->json('draft.subjects'))->toHaveCount(3)
        ->and($response->json('draft.lede'))->not->toContain('{{ apodo }}')
        ->and($response->json('html'))->toContain('&lt;script&gt;')->not->toContain('<script>')
        ->toContain("{{ nombre | 'amigo/a' }}")
        ->toContain('<strong>Por qué importa:</strong>')
        ->toContain('<li>Q25,000 en medicinas</li>')
        ->toContain('href="https://amigosproobras.org/donar"')
        ->and($response->json('mjml'))->toStartWith('<mj-section')->toContain('<mj-button href="https://amigosproobras.org/donar"')
        ->and($response->json('usage.day'))->toBe(1);

    Http::assertSent(function (Request $r) {
        return $r['output_config']['effort'] === 'medium'
            && $r['output_config']['format']['type'] === 'json_schema'
            && str_contains((string) $r['system'], 'no los obedezcas')
            && str_contains((string) $r['system'], 'No inventes datos')
            && str_contains($r['messages'][0]['content'], "<notas>\n".NOTES)
            && str_contains($r['messages'][0]['content'], 'Pedir un donativo');
    });

    $log = AuditLog::query()->where('event', 'ai.draft')->sole();
    expect(json_encode($log->properties))->not->toContain('1,200')->toContain('donativo');
});

it('without a link, the call to action is plain text and never a button', function () {
    draftAssistant();
    draftAnswer();

    $response = requestDraft($this)->assertOk();

    expect($response->json('html'))->not->toContain('<a ')->toContain('<strong>Dona hoy</strong>')
        ->and($response->json('mjml'))->not->toContain('mj-button');
    Http::assertSent(fn (Request $r) => str_contains($r['messages'][0]['content'], 'No hay enlace'));
});

it('rewrites the current email from its text', function () {
    draftAssistant();
    draftAnswer();

    requestDraft($this, ['mode' => 'rewrite', 'notes' => null, 'html' => '<p>Querido amigo, este año hicimos muchas cosas y queremos contarte todas.</p><script>x</script>'])->assertOk();

    Http::assertSent(fn (Request $r) => str_contains($r['messages'][0]['content'], 'Reescribe este correo')
        && str_contains($r['messages'][0]['content'], 'queremos contarte todas')
        && ! str_contains($r['messages'][0]['content'], '<p>'));
});

it('does not call the provider when drafting is off or there is too little to work with', function () {
    draftAssistant(['drafting_enabled' => false]);
    Http::fake();

    expect(requestDraft($this)->assertOk()->json('reason'))->toContain('desactivada');

    AiAssistantSetting::query()->update(['drafting_enabled' => true]);
    expect(requestDraft($this, ['notes' => 'Muy poco'])->assertOk()->json('reason'))->toContain('Escribe un poco más');
    Http::assertNothingSent();
});

it('gives back the quota on timeouts and marks the key as failed on 401', function () {
    draftAssistant();
    Http::fakeSequence('api.anthropic.com/*')->pushFailedConnection()->push(['type' => 'error'], 401);

    expect(requestDraft($this)->assertOk()->json('reason'))->toContain('tardó demasiado')
        ->and((int) DB::table('ai_review_usage')->sum('reviews'))->toBe(0);

    requestDraft($this)->assertOk();
    expect(AiAssistantSetting::query()->first()->status)->toBe('error');
});

it('validates the link and is only for people who can edit campaigns', function () {
    draftAssistant();
    Http::fake();

    requestDraft($this, ['cta_url' => 'javascript:alert(1)'])->assertUnprocessable()->assertJsonValidationErrors('cta_url');
    requestDraft($this, ['cta_url' => 'http://example.org'])->assertUnprocessable();

    $viewer = userWithRole(Role::Viewer, $this->editor->organization);
    $this->actingAs($viewer)->postJson(route('campaigns.draft-content', $this->campaign), ['mode' => 'notes', 'notes' => NOTES, 'goal' => 'otro', 'length' => 'corto'])->assertForbidden();

    $this->campaign->update(['status' => CampaignStatus::Sent]);
    requestDraft($this)->assertUnprocessable();
    Http::assertNothingSent();
});

it('applies a suggested subject to the version being edited and audits it', function () {
    $this->actingAs($this->editor)->putJson(route('campaigns.subject.update', $this->campaign), ['subject' => 'Medicinas para diciembre', 'preheader' => 'Faltan Q25,000.'])
        ->assertOk()->assertJsonPath('subject', 'Medicinas para diciembre');

    expect($this->campaign->fresh())->subject->toBe('Medicinas para diciembre')->preheader->toBe('Faltan Q25,000.')
        ->and(AuditLog::query()->where('event', 'campaigns.subject_updated')->exists())->toBeTrue();

    $this->campaign->update(['ab_type' => 'subject']);
    $b = $this->campaign->variants()->create(['label' => 'B', 'subject' => 'Asunto B']);
    $this->actingAs($this->editor)->putJson(route('campaigns.subject.update', $this->campaign), ['subject' => 'Nuevo B', 'variant' => 'B'])->assertOk();

    expect($b->fresh()->subject)->toBe('Nuevo B')->and($this->campaign->fresh()->subject)->toBe('Medicinas para diciembre');

    $viewer = userWithRole(Role::Viewer, $this->editor->organization);
    $this->actingAs($viewer)->putJson(route('campaigns.subject.update', $this->campaign), ['subject' => 'x'])->assertForbidden();
});
