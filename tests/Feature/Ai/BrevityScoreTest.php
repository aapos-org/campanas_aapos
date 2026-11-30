<?php

use App\Enums\Role;
use App\Http\Controllers\Campaigns\TemplateController;
use App\Models\Campaign;
use App\Services\Ai\ContentLint;

const SCANNABLE = '<p>La clínica atendió a 1,200 pacientes en noviembre.</p><p><strong>Por qué importa:</strong> faltan medicinas para diciembre.</p><ul><li>Q25,000 en medicinas.</li><li>Colecta hasta el 15.</li><li>Cada aporte cuenta.</li></ul>';

function scoreOf(string $subject, ?string $preheader, string $html, int $max = 300): array
{
    return (new ContentLint)->check($subject, $preheader, $html, $max, true)['metrics'];
}

it('gives full marks to a short, scannable email', function () {
    $m = scoreOf('1,200 pacientes atendidos en noviembre', 'Faltan medicinas', SCANNABLE);

    expect($m['score'])->toBe(100)
        ->and(collect($m['score_breakdown'])->sum('max'))->toBe(100)
        ->and(collect($m['score_breakdown'])->pluck('key')->all())
        ->toBe(['extension', 'asunto', 'frases', 'parrafos', 'vinetas', 'negritas', 'vista_previa']);
});

it('takes points away gradually for long emails, subjects and sentences', function () {
    $long = '<p>'.str_repeat('Palabra ', 450).'.</p>';
    $m = scoreOf(str_repeat('a', 70), null, $long);
    $parts = collect($m['score_breakdown'])->keyBy('key');

    expect($parts['extension']['points'])->toBe(13)   // 450 of 300: halfway to 600
        ->and($parts['asunto']['points'])->toBe(8)      // 70 chars: halfway to 90
        ->and($parts['frases']['points'])->toBe(0)
        ->and($parts['parrafos']['points'])->toBe(8)
        ->and($parts['vista_previa']['points'])->toBe(0)
        ->and($m['score'])->toBeLessThan(40);
});

it('scores an empty draft as zero', function () {
    expect(scoreOf('', null, '')['score'])->toBe(0);
});

it('sends the score with every review', function () {
    $editor = userWithRole(Role::Editor);
    actAsOrganization($editor->organization);
    $campaign = Campaign::factory()->create(['subject' => '1,200 pacientes atendidos', 'preheader' => 'Faltan medicinas']);

    $this->actingAs($editor)->postJson(route('campaigns.review-content', $campaign), ['html' => SCANNABLE])
        ->assertOk()->assertJsonPath('metrics.score', 100)->assertJsonCount(7, 'metrics.score_breakdown');
});

it('ships Smart Brevity base designs that only use known variables', function (string $key) {
    $mjml = TemplateController::baseMjml($key);

    expect(TemplateController::LIBRARY[$key]['smart_brevity'] ?? false)->toBeTrue()
        ->and((new ContentLint)->unknownMergeTags($mjml))->toBe([])
        ->and($mjml)->toContain('<strong>Por qué importa:</strong>')->toContain('<ul')->toContain('{{ enlace_baja }}');
})->with(['sb-noticia', 'sb-donativo', 'sb-resultados']);

it('starts a campaign from a Smart Brevity design', function () {
    $editor = userWithRole(Role::Editor);
    actAsOrganization($editor->organization);
    $campaign = Campaign::factory()->create(['mjml' => null, 'html' => null]);

    $this->actingAs($editor)->post(route('campaigns.template', $campaign), ['base' => 'sb-donativo'])->assertRedirect();

    expect($campaign->fresh()->mjml)->toContain('En números')->toContain('Dona hoy');
});
