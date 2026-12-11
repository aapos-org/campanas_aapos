<?php

use App\Enums\CampaignStatus;
use App\Enums\Role;
use App\Enums\SuppressionReason;
use App\Models\CampaignRecipient;
use App\Models\Contact;
use App\Models\Suppression;
use App\Services\Campaigns\CampaignSender;
use App\Services\Campaigns\RecipientFreezer;
use App\Services\Campaigns\TrackingLinks;
use App\Services\Contacts\SuppressionService;
use App\Support\Tenancy\CurrentOrganization;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Campaigns\CampaignTestHelpers;

beforeEach(function () {
    Http::fake(['api.elasticemail.com/*' => Http::response(['MessageID' => 'm', 'TransactionID' => 't'])]);
    $this->editor = userWithRole(Role::Editor);
    $this->org = $this->editor->organization;
    actAsOrganization($this->org);
    ['campaign' => $this->campaign] = CampaignTestHelpers::campaignWithSubscribers($this->org, 2);
    $this->campaign->update(['html' => '<p>Hola {{ nombre | "amigo" }}</p><a href="https://example.org/?e={{ correo }}">Ver</a>']);
});

function pasteRecipients(object $test, string $emails): TestResponse
{
    return $test->actingAs($test->editor)->put(route('campaigns.update', $test->campaign), [
        'name' => $test->campaign->name, 'subject' => $test->campaign->subject, 'from_email' => $test->campaign->from_email,
        'mail_connection_id' => $test->campaign->mail_connection_id, 'audience_id' => $test->campaign->audience_id,
        'recipient_source' => 'pasted', 'pasted_emails' => $emails,
    ]);
}

it('validates and normalizes the pasted addresses', function () {
    pasteRecipients($this, "Ana <ANA@ejemplo.org>, luis@ejemplo.org;\nana@ejemplo.org")->assertSessionHasNoErrors();

    expect($this->campaign->fresh())
        ->recipient_source->toBe('pasted')
        ->pasted_emails->toBe(['ana@ejemplo.org', 'luis@ejemplo.org'])
        ->audienceLabel()->toBe('Destinatarios pegados (2)');

    pasteRecipients($this, 'ana@ejemplo.org, esto@no@vale')->assertSessionHasErrors('pasted_emails');
    pasteRecipients($this, 'sin correos')->assertSessionHasErrors('pasted_emails');
    pasteRecipients($this, implode(',', array_map(fn ($i) => "p{$i}@ejemplo.org", range(1, 1001))))->assertSessionHasErrors('pasted_emails');
});

it('sends only to the pasted addresses, without saving contacts, and skips suppressed ones', function () {
    app(SuppressionService::class)->suppress('rebote@ejemplo.org', SuppressionReason::HardBounce);
    $contacts = Contact::query()->count();
    pasteRecipients($this, 'ana@ejemplo.org, luis@ejemplo.org, rebote@ejemplo.org');

    expect(app(RecipientFreezer::class)->estimate($this->campaign->fresh()))->toBe(2);

    $this->actingAs($this->editor)->post(route('campaigns.send', $this->campaign), ['confirmation' => 'ENVIAR'])->assertSessionHasNoErrors();

    $campaign = $this->campaign->fresh();
    $sent = Http::recorded()->filter(fn ($p) => str_contains($p[0]->url(), 'emails/transactional'))->map(fn ($p) => $p[0])->values();

    expect($sent->map(fn ($r) => $r['Recipients']['To'][0])->all())->toEqualCanonicalizing(['ana@ejemplo.org', 'luis@ejemplo.org'])
        ->and($campaign->status)->toBe(CampaignStatus::Sent)
        ->and($campaign->sent_to['audience'])->toBe('Destinatarios pegados (3)')
        ->and(Contact::query()->count())->toBe($contacts)
        ->and(CampaignRecipient::query()->whereNotNull('contact_id')->count())->toBe(0);

    // No sample data: the fallback is used, and every email has its own unsubscribe link.
    $html = (string) $sent->first()['Content']['Body'][0]['Content'];
    expect($html)->toContain('Hola amigo')->not->toContain('Nombre')
        ->and($sent->first()['Content']['Headers']['List-Unsubscribe'])->toContain('/baja/d/');

    // Re-running the freeze adds nobody twice.
    app(RecipientFreezer::class)->freeze($campaign);
    expect(CampaignRecipient::query()->where('campaign_id', $campaign->id)->count())->toBe(2);
});

it('unsubscribes a pasted address from everything, only on POST', function () {
    pasteRecipients($this, 'ana@ejemplo.org');
    app(CampaignSender::class)->start($this->campaign->fresh());
    $recipient = CampaignRecipient::query()->sole();
    $url = app(TrackingLinks::class)->unsubscribeUrl($recipient);
    app(CurrentOrganization::class)->set(null);

    $this->get($url)->assertOk()->assertSee('¿Darte de baja?');
    expect(Suppression::query()->withoutGlobalScopes()->count())->toBe(0);

    $this->post($url, ['List-Unsubscribe' => 'One-Click'])->assertOk();
    $this->get($url)->assertSee('Te diste de baja');
    $this->get(substr($url, 0, -1).(str_ends_with($url, 'a') ? 'b' : 'a'))->assertNotFound();

    $suppression = Suppression::query()->withoutGlobalScopes()->sole();
    expect($suppression->email)->toBe('ana@ejemplo.org')->and($suppression->audience_id)->toBeNull()
        ->and(DB::table('email_events')->where('type', 'unsubscribe')->count())->toBe(1);
});

it('keeps sending to the audience when the pasted list is only stored', function () {
    pasteRecipients($this, 'ana@ejemplo.org');
    $this->actingAs($this->editor)->put(route('campaigns.update', $this->campaign), [
        'name' => $this->campaign->name, 'audience_id' => $this->campaign->audience_id, 'recipient_source' => 'audience', 'pasted_emails' => 'ana@ejemplo.org',
    ])->assertSessionHasNoErrors();

    expect(app(RecipientFreezer::class)->estimate($this->campaign->fresh()))->toBe(2);
});
