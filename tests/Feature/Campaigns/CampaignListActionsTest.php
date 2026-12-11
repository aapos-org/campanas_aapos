<?php

use App\Enums\CampaignStatus;
use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\Campaign;
use App\Models\Segment;
use App\Models\Tag;
use App\Services\Mailchimp\MailchimpBackup;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Campaigns\CampaignTestHelpers;

beforeEach(function () {
    Http::fake(['api.elasticemail.com/*' => Http::response(['MessageID' => 'm'])]);
    $this->editor = userWithRole(Role::Editor);
    $this->org = $this->editor->organization;
    actAsOrganization($this->org);
    ['campaign' => $this->campaign, 'audience' => $this->audience, 'contacts' => $this->contacts] = CampaignTestHelpers::campaignWithSubscribers($this->org, 2);
});

it('renames a campaign in any state, also after sending', function () {
    $this->campaign->forceFill(['status' => CampaignStatus::Sent])->saveQuietly();

    $this->actingAs($this->editor)->put(route('campaigns.rename', $this->campaign), ['name' => '  Boletín 214  '])
        ->assertSessionHasNoErrors()->assertRedirect();

    expect($this->campaign->fresh()->name)->toBe('Boletín 214')
        ->and(AuditLog::query()->where('event', 'campaigns.renamed')->exists())->toBeTrue();

    $this->actingAs(userWithRole(Role::Viewer, $this->org))->put(route('campaigns.rename', $this->campaign), ['name' => 'x'])->assertForbidden();
});

it('deletes drafts and cancelled campaigns, never sent or historic ones', function () {
    $cancelled = Campaign::factory()->create(['status' => CampaignStatus::Cancelled]);
    $sent = Campaign::factory()->create(['status' => CampaignStatus::Sent]);
    $historic = Campaign::factory()->create(['status' => CampaignStatus::Sent, 'is_historic' => true]);

    $this->actingAs($this->editor)->delete(route('campaigns.destroy', $this->campaign))->assertRedirect(route('campaigns.index'));
    $this->actingAs($this->editor)->delete(route('campaigns.destroy', $cancelled))->assertRedirect(route('campaigns.index'));
    $this->actingAs($this->editor)->delete(route('campaigns.destroy', $sent))->assertStatus(422);
    $this->actingAs($this->editor)->delete(route('campaigns.destroy', $historic))->assertStatus(422);

    expect(Campaign::query()->pluck('id')->sort()->values()->all())->toBe(collect([$sent->id, $historic->id])->sort()->values()->all());
});

it('keeps the audience, segment and tags a campaign was sent to', function () {
    $segment = Segment::query()->create(['audience_id' => $this->audience->id, 'name' => 'Donantes', 'match' => 'all', 'conditions' => [['field' => 'email', 'op' => 'contains', 'value' => '@']]]);
    $tag = Tag::factory()->create(['name' => 'VIP']);
    collect($this->contacts)->each(fn ($contact) => $contact->tags()->attach($tag));
    $this->campaign->update(['segment_id' => $segment->id, 'tag_ids' => [$tag->id]]);

    $this->actingAs($this->editor)->post(route('campaigns.send', $this->campaign), ['confirmation' => 'ENVIAR'])->assertSessionHasNoErrors();

    $label = $this->audience->name.' · Segmento: Donantes · Etiquetas: VIP';
    expect($this->campaign->fresh()->sent_to)->toEqual(['audience' => $this->audience->name, 'segment' => 'Donantes', 'tags' => ['VIP']]);

    // Renaming the audience later does not change what the sent campaign shows.
    $this->audience->update(['name' => 'Otro nombre']);
    $this->actingAs($this->editor)->get(route('campaigns.index'))
        ->assertInertia(fn ($page) => $page->where('campaigns.data.0.audience', $label));

    // A replica is a new draft: it goes to the current audience.
    $this->actingAs($this->editor)->post(route('campaigns.duplicate', $this->campaign));
    expect(Campaign::query()->latest('id')->first()->sent_to)->toBeNull();
});

it('fills the audience of historic Mailchimp campaigns from the backup', function () {
    Storage::fake('local');
    (new MailchimpBackup)->put('campaigns/page-0000000', ['campaigns' => [
        ['id' => 'mc1', 'recipients' => ['list_name' => 'Lista borrada', 'segment_text' => '<p>Contactos que <b>abrieron</b></p>']],
        ['id' => 'mc2', 'recipients' => ['list_name' => '']],
    ]]);
    $historic = Campaign::factory()->create(['status' => CampaignStatus::Sent, 'is_historic' => true, 'mailchimp_id' => 'mc1', 'audience_id' => null]);
    $other = Campaign::factory()->create(['status' => CampaignStatus::Sent, 'is_historic' => true, 'mailchimp_id' => 'mc2', 'audience_id' => null]);

    $this->artisan('mailchimp:history-audiences', ['--dry-run' => true])->expectsOutputToContain('Se actualizarían 1')->assertSuccessful();
    expect($historic->fresh()->sent_to)->toBeNull();

    $this->artisan('mailchimp:history-audiences')->assertSuccessful();

    expect($historic->fresh()->audienceLabel())->toBe('Lista borrada · Segmento: Contactos que abrieron')
        ->and($other->fresh()->sent_to)->toBeNull();
});

it('opens a single summary page with what each section needs to edit in place', function () {
    $this->actingAs($this->editor)->get(route('campaigns.edit', $this->campaign))
        ->assertRedirect(route('campaigns.review', $this->campaign));

    $this->actingAs($this->editor)->get(route('campaigns.review', $this->campaign))->assertOk()
        ->assertInertia(fn ($page) => $page->component('campaigns/Summary')
            ->where('canManage', true)->where('contentEditable', true)
            ->has('options.audiences')->has('options.connections')->where('scheduledAt', null));

    // A section saves only its fields, but the whole form goes along: nothing else is lost.
    $this->campaign->update(['tag_ids' => [Tag::factory()->create()->id], 'reply_to' => 'responde@example.org']);
    $this->actingAs($this->editor)->put(route('campaigns.update', $this->campaign), [
        'name' => $this->campaign->name, 'subject' => 'Nuevo asunto', 'audience_id' => $this->audience->id,
        'tag_ids' => $this->campaign->tag_ids, 'reply_to' => 'responde@example.org', 'from_email' => $this->campaign->from_email,
        'mail_connection_id' => $this->campaign->mail_connection_id, 'track_opens' => true, 'track_clicks' => true, 'ga_tracking' => true,
    ])->assertRedirect(route('campaigns.review', $this->campaign));

    expect($this->campaign->fresh())->subject->toBe('Nuevo asunto')->reply_to->toBe('responde@example.org')->tag_ids->toHaveCount(1);
});

it('schedules from the summary and can remove the schedule', function () {
    $when = now('America/Guatemala')->addDay()->format('Y-m-d\TH:i');
    $this->campaign->update(['timezone' => 'America/Guatemala']);

    $this->actingAs($this->editor)->post(route('campaigns.send', $this->campaign), ['confirmation' => 'enviar', 'scheduled_at' => $when])
        ->assertSessionHasNoErrors();
    expect($this->campaign->fresh()->status)->toBe(CampaignStatus::Scheduled);

    $this->actingAs($this->editor)->get(route('campaigns.review', $this->campaign))
        ->assertInertia(fn ($page) => $page->where('scheduledAt', $when)->where('campaign.status', 'scheduled'));

    $this->actingAs($this->editor)->post(route('campaigns.unschedule', $this->campaign))->assertRedirect(route('campaigns.review', $this->campaign));
    expect($this->campaign->fresh()->status)->toBe(CampaignStatus::Draft);
});
