<?php

use App\Enums\ContactStatus;
use App\Enums\Role;
use App\Models\Audience;
use App\Models\Contact;
use App\Models\Subscription;

beforeEach(function () {
    $this->editor = userWithRole(Role::Editor);
    actAsOrganization($this->editor->organization);
    $this->audience = Audience::factory()->create();
    $this->contact = Contact::factory()->create();
    $this->subscription = Subscription::create(['audience_id' => $this->audience->id, 'contact_id' => $this->contact->id, 'status' => ContactStatus::Subscribed, 'subscribed_at' => now()]);
});

it('changes the status of a subscription from the contact page', function (string $status) {
    $this->actingAs($this->editor)
        ->from(route('contacts.show', $this->contact))
        ->put(route('subscriptions.status', $this->subscription), ['status' => $status])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('contacts.show', $this->contact));

    expect($this->subscription->fresh()->status->value)->toBe($status);
})->with(['non_subscribed', 'unsubscribed', 'cleaned', 'pending']);

it('hides memberships of deleted audiences and refuses to change them without a 404', function () {
    $gone = Audience::factory()->create(['name' => 'Eliminada']);
    $old = Subscription::create(['audience_id' => $gone->id, 'contact_id' => $this->contact->id, 'status' => ContactStatus::NonSubscribed]);
    $gone->delete();

    $this->actingAs($this->editor)->get(route('contacts.show', $this->contact))
        ->assertInertia(fn ($page) => $page->has('subscriptions', 1)->where('subscriptions.0.id', $this->subscription->id));

    $this->actingAs($this->editor)
        ->from(route('contacts.show', $this->contact))
        ->put(route('subscriptions.status', $old), ['status' => 'unsubscribed'])
        ->assertRedirect(route('contacts.show', $this->contact))
        ->assertSessionHasErrors('status');

    expect($old->fresh()->status)->toBe(ContactStatus::NonSubscribed);
});
