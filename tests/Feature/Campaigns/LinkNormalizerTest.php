<?php

use App\Enums\Role;
use App\Models\CampaignLink;
use App\Models\CampaignRecipient;
use App\Services\Campaigns\CampaignRenderer;
use App\Services\Campaigns\LinkNormalizer;
use App\Services\Campaigns\LinkRegistry;
use App\Services\Campaigns\TrackingLinks;
use Tests\Feature\Campaigns\CampaignTestHelpers;

it('completes links typed without a scheme and leaves the rest alone', function (string $href, string $expected) {
    expect(LinkNormalizer::normalize('<a href="'.$href.'" style="x">Botón</a>'))
        ->toBe('<a href="'.$expected.'" style="x">Botón</a>');
})->with([
    'www' => ['www.facebook.com', 'https://www.facebook.com'],
    'dominio con ruta' => ['amigosproobras.org/donar?x=1', 'https://amigosproobras.org/donar?x=1'],
    'subdominio' => ['tienda.amigosproobras.org', 'https://tienda.amigosproobras.org'],
    'correo' => ['info@amigosproobras.org', 'mailto:info@amigosproobras.org'],
    'sin protocolo' => ['//wa.me/50212345678', 'https://wa.me/50212345678'],
    'https' => ['https://x.com/aapos', 'https://x.com/aapos'],
    'http' => ['http://viejo.org', 'http://viejo.org'],
    'mailto' => ['mailto:a@b.org', 'mailto:a@b.org'],
    'tel' => ['tel:+50222223333', 'tel:+50222223333'],
    'etiqueta' => ['{{ enlace_baja }}', '{{ enlace_baja }}'],
    'ancla' => ['#arriba', '#arriba'],
    'ruta' => ['/formularios/x', '/formularios/x'],
    'texto' => ['Quiero participar', 'Quiero participar'],
    'vacío' => ['', ''],
]);

it('tracks and sends a button saved with «www.» as a real https link', function () {
    $admin = userWithRole(Role::Admin);
    $org = $admin->organization;
    actAsOrganization($org);
    ['campaign' => $campaign, 'audience' => $audience, 'contacts' => [$contact]] = CampaignTestHelpers::campaignWithSubscribers($org, 1);
    $campaign->forceFill(['ga_tracking' => false, 'html' => '<html><body><a href="www.facebook.com/amigosproobras" target="_blank">Quiero participar</a></body></html>'])->saveQuietly();

    app(LinkRegistry::class)->register($campaign->fresh());
    $link = CampaignLink::query()->where('campaign_id', $campaign->id)->sole();
    $recipient = CampaignRecipient::create(['campaign_id' => $campaign->id, 'contact_id' => $contact->id, 'email' => $contact->email, 'token' => str_repeat('d', 32), 'status' => 'sent']);
    $html = app(CampaignRenderer::class)->render($campaign->fresh(), $org->fresh(), $audience, $recipient, $contact)->html;

    expect($link->url)->toBe('https://www.facebook.com/amigosproobras')
        ->and($html)->toContain('href="'.e(app(TrackingLinks::class)->clickUrl($recipient, $link->hash)).'"')
        ->and($html)->not->toContain('href="www.');
});
