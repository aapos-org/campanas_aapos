<?php

use App\Enums\Role;
use App\Models\CampaignLink;
use App\Models\CampaignRecipient;
use App\Services\Campaigns\AnalyticsTagger;
use App\Services\Campaigns\CampaignRenderer;
use App\Services\Campaigns\LinkRegistry;
use App\Services\Campaigns\TrackingLinks;
use Tests\Feature\Campaigns\CampaignTestHelpers;

beforeEach(function () {
    $this->admin = userWithRole(Role::Admin);
    $this->org = $this->admin->organization;
    actAsOrganization($this->org);
    ['campaign' => $this->campaign, 'audience' => $this->audience, 'contacts' => [$this->contact]] = CampaignTestHelpers::campaignWithSubscribers($this->org, 1);
    $this->audience->update(['name' => 'Amigos News']);
    $this->org->update(['settings' => ['analytics_domains' => ['amigosproobras.org']] + $this->org->settings]);
    $this->campaign->update([
        'name' => 'Boletín diciembre (copia)',
        'html' => '<a href="https://www.amigosproobras.org/donar#form">Donar</a>'
            .'<a href="https://tienda.amigosproobras.org/?utm_source=propio">Tienda</a>'
            .'<a href="https://facebook.com/aapos">Facebook</a>'
            .'<a href="mailto:info@amigosproobras.org">Correo</a>',
    ]);
});

it('derives the default title from the campaign name, as Mailchimp does', function () {
    expect(AnalyticsTagger::defaultTitle('Boletín diciembre (copia)'))->toBe('BOLETIN_DICIEMBRE_COPIA')
        ->and(AnalyticsTagger::defaultTitle('¡!'))->toBe('CAMPANA');
});

it('tags only the links to the organization sites and keeps UTMs already present', function () {
    $html = app(AnalyticsTagger::class)->tag((string) $this->campaign->html, $this->campaign->fresh(), $this->org->fresh());

    expect($html)
        ->toContain('https://www.amigosproobras.org/donar?utm_source=Amigos%20News&amp;utm_medium=email&amp;utm_campaign=BOLETIN_DICIEMBRE_COPIA#form')
        ->toContain('https://tienda.amigosproobras.org/?utm_source=propio&amp;utm_medium=email&amp;utm_campaign=BOLETIN_DICIEMBRE_COPIA')
        ->toContain('href="https://facebook.com/aapos"')
        ->toContain('href="mailto:info@amigosproobras.org"');

    $this->campaign->update(['ga_title' => 'navidad_2026']);
    expect(app(AnalyticsTagger::class)->tag((string) $this->campaign->html, $this->campaign->fresh(), $this->org->fresh()))->toContain('utm_campaign=navidad_2026');

    $this->campaign->update(['ga_tracking' => false]);
    expect(app(AnalyticsTagger::class)->tag((string) $this->campaign->html, $this->campaign->fresh(), $this->org->fresh()))->toBe($this->campaign->html);
});

it('uses the sender domain when the organization has not configured any', function () {
    $this->org->update(['settings' => []]);
    $this->campaign->update(['from_email' => 'boletin@amigosproobras.org']);

    expect(AnalyticsTagger::domains($this->org->fresh(), $this->campaign->fresh()))->toBe(['amigosproobras.org']);
});

it('registers and redirects clicks to the tagged URL', function () {
    app(LinkRegistry::class)->register($this->campaign->fresh());
    $recipient = CampaignRecipient::create(['campaign_id' => $this->campaign->id, 'contact_id' => $this->contact->id, 'email' => $this->contact->email, 'token' => str_repeat('c', 32), 'status' => 'sent']);

    $rendered = app(CampaignRenderer::class)->render($this->campaign->fresh(), $this->org->fresh(), $this->audience, $recipient, $this->contact);
    $link = CampaignLink::query()->where('url', 'like', 'https://www.amigosproobras.org/donar%')->sole();

    expect($link->url)->toContain('utm_campaign=BOLETIN_DICIEMBRE_COPIA')
        ->and($rendered->html)->toContain(e(app(TrackingLinks::class)->clickUrl($recipient, $link->hash)));

    $this->get(app(TrackingLinks::class)->clickUrl($recipient, $link->hash))->assertRedirect($link->url);
});

it('saves the campaign option and the organization domains', function () {
    $this->actingAs($this->admin)->put(route('campaigns.update', $this->campaign), [
        'name' => $this->campaign->name, 'audience_id' => $this->audience->id, 'ga_tracking' => true, 'ga_title' => 'navidad 2026',
    ])->assertSessionHasNoErrors();
    expect($this->campaign->fresh()->ga_title)->toBe('navidad 2026');

    $this->actingAs($this->admin)->put(route('campaigns.update', $this->campaign), [
        'name' => $this->campaign->name, 'ga_title' => '<script>',
    ])->assertSessionHasErrors('ga_title');

    $organization = ['name' => $this->org->name, 'timezone' => 'America/Guatemala'];
    $this->actingAs($this->admin)->put(route('admin.organization.update'), $organization + ['analytics_domains' => 'https://www.amigosproobras.org/, tienda.org'])
        ->assertSessionHasNoErrors();
    expect($this->org->fresh()->settings['analytics_domains'])->toBe(['amigosproobras.org', 'tienda.org']);

    $this->actingAs($this->admin)->put(route('admin.organization.update'), $organization + ['analytics_domains' => 'no es un dominio'])
        ->assertSessionHasErrors('analytics_domains');
});
