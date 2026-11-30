<?php

use App\Enums\CampaignStatus;
use App\Enums\Permission;
use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\CampaignComment;
use App\Notifications\CampaignApprovalDecided;
use App\Notifications\CampaignApprovalRequested;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\Feature\Campaigns\CampaignTestHelpers;

beforeEach(function () {
    Notification::fake();
    Http::fake(['api.elasticemail.com/*' => Http::response(['MessageID' => 'm'])]);

    $this->editor = userWithRole(Role::Editor);
    $this->org = $this->editor->organization;
    actAsOrganization($this->org);
    $this->admin = userWithRole(Role::Admin, $this->org);
    // A director with read-only access who can approve.
    $this->director = userWithRole(Role::Viewer, $this->org);
    $this->director->givePermissionTo(Permission::CampaignsApprove->value);

    ['campaign' => $this->campaign] = CampaignTestHelpers::campaignWithSubscribers($this->org, 2);
    $this->campaign->update(['created_by' => $this->editor->id]);
    $this->org->update(['settings' => ['require_approval' => true]]);
});

function sendNow(object $test)
{
    return $test->actingAs($test->editor)->post(route('campaigns.send', $test->campaign), ['confirmation' => 'ENVIAR']);
}

it('sends without approval when the organization does not require it', function () {
    $this->org->update(['settings' => []]);

    sendNow($this)->assertRedirect(route('campaigns.show', $this->campaign));
    expect($this->campaign->fresh()->status)->toBe(CampaignStatus::Sent);
});

it('blocks sending until someone else approves, and notifies the approvers', function () {
    sendNow($this)->assertSessionHasErrors('confirmation');

    $this->actingAs($this->editor)->get(route('campaigns.review', $this->campaign))
        ->assertInertia(fn ($page) => $page->where('blocked', true)
            ->where('approval.required', true)->where('approval.can_request', true)->where('approval.can_approve', false));

    $this->actingAs($this->editor)->post(route('campaigns.approval.request', $this->campaign), ['note' => 'Revisen la cifra, por favor'])->assertRedirect();
    expect($this->campaign->fresh()->approval_status)->toBe('pending');
    Notification::assertSentTo([$this->admin, $this->director], CampaignApprovalRequested::class);
    Notification::assertNotSentTo($this->editor, CampaignApprovalRequested::class);

    // Nobody approves their own campaign, even with the permission.
    $this->editor->givePermissionTo(Permission::CampaignsApprove->value);
    $this->actingAs($this->editor)->post(route('campaigns.approval.approve', $this->campaign))->assertSessionHasErrors('approval');

    // The director cannot edit, but can open the review step and approve.
    $this->actingAs($this->director)->get(route('campaigns.review', $this->campaign))->assertOk()
        ->assertInertia(fn ($page) => $page->where('approval.can_approve', true)->where('canManage', false));
    $this->actingAs($this->director)->post(route('campaigns.approval.approve', $this->campaign), ['note' => 'Lista'])->assertRedirect();

    $campaign = $this->campaign->fresh();
    expect($campaign->approval_status)->toBe('approved')->and($campaign->approved_by)->toBe($this->director->id);
    Notification::assertSentTo($this->editor, CampaignApprovalDecided::class, fn ($n) => $n->approved);
    expect(AuditLog::query()->where('event', 'campaigns.approved')->exists())->toBeTrue();

    sendNow($this)->assertRedirect(route('campaigns.show', $this->campaign));
    expect($this->campaign->fresh()->status)->toBe(CampaignStatus::Sent);
});

it('voids the approval when the subject or content changes, and unschedules', function () {
    $this->actingAs($this->editor)->post(route('campaigns.approval.request', $this->campaign));
    $this->actingAs($this->admin)->post(route('campaigns.approval.approve', $this->campaign));
    $this->travelTo(now('America/Guatemala')->setTime(9, 0));
    $this->actingAs($this->editor)->post(route('campaigns.send', $this->campaign), [
        'confirmation' => 'ENVIAR', 'scheduled_at' => now('America/Guatemala')->setTime(11, 0)->format('Y-m-d\TH:i'),
    ])->assertRedirect();
    expect($this->campaign->fresh()->status)->toBe(CampaignStatus::Scheduled);

    // Scheduling itself does not void it; editing the content does.
    $this->actingAs($this->editor)->putJson(route('campaigns.content.update', $this->campaign), ['html' => '<p>Otro texto</p>'])->assertOk();

    $campaign = $this->campaign->fresh();
    expect($campaign->approval_status)->toBe('pending')
        ->and($campaign->status)->toBe(CampaignStatus::Draft)
        ->and($campaign->scheduled_at)->toBeNull()
        ->and(CampaignComment::query()->where('kind', 'invalidated')->value('body'))->toContain('programación se canceló');

    $this->actingAs($this->admin)->post(route('campaigns.approval.approve', $this->campaign));
    $this->actingAs($this->editor)->putJson(route('campaigns.subject.update', $this->campaign), ['subject' => 'Asunto nuevo'])->assertOk();
    expect($this->campaign->fresh()->approval_status)->toBe('pending');
});

it('needs a note to request changes and tells the requester', function () {
    $this->actingAs($this->editor)->post(route('campaigns.approval.request', $this->campaign));

    $this->actingAs($this->director)->post(route('campaigns.approval.changes', $this->campaign))->assertSessionHasErrors('note');
    $this->actingAs($this->director)->post(route('campaigns.approval.changes', $this->campaign), ['note' => 'Acorta el asunto'])->assertRedirect();

    expect($this->campaign->fresh()->approval_status)->toBe('changes_requested');
    Notification::assertSentTo($this->editor, CampaignApprovalDecided::class, fn ($n) => ! $n->approved && $n->note === 'Acorta el asunto');
    sendNow($this)->assertSessionHasErrors('confirmation');
});

it('keeps a conversation that editors and approvers can join', function () {
    $this->actingAs($this->editor)->post(route('campaigns.comments.store', $this->campaign), ['body' => '¿Les parece bien la imagen?'])->assertRedirect();
    $this->actingAs($this->director)->post(route('campaigns.comments.store', $this->campaign), ['body' => 'Sí, adelante'])->assertRedirect();

    $viewer = userWithRole(Role::Viewer, $this->org);
    $this->actingAs($viewer)->post(route('campaigns.comments.store', $this->campaign), ['body' => 'x'])->assertForbidden();
    $this->actingAs($viewer)->get(route('campaigns.review', $this->campaign))->assertForbidden();
    $this->actingAs($viewer)->post(route('campaigns.approval.approve', $this->campaign))->assertForbidden();

    $this->actingAs($this->editor)->get(route('campaigns.review', $this->campaign))
        ->assertInertia(fn ($page) => $page->has('comments', 2)->where('comments.1.author', $this->director->name)->where('comments.1.body', 'Sí, adelante'));
});

it('lists campaigns waiting for approval', function () {
    $this->actingAs($this->editor)->post(route('campaigns.approval.request', $this->campaign));

    $this->actingAs($this->director)->get(route('campaigns.index', ['aprobacion' => 1]))
        ->assertInertia(fn ($page) => $page->where('pendingApprovalCount', 1)->where('toApprove', true)
            ->has('campaigns.data', 1)->where('campaigns.data.0.approval_status', 'pending'));
});

it('lets administrators require approval and grant the permission to users', function () {
    $this->actingAs($this->admin)->get(route('admin.organization.edit'))
        ->assertInertia(fn ($page) => $page->where('organization.require_approval', true)->has('approvers', 2));

    $this->actingAs($this->admin)->put(route('admin.organization.update'), [
        'name' => $this->org->name, 'timezone' => 'America/Guatemala', 'require_approval' => false,
    ])->assertSessionHasNoErrors();
    expect($this->org->fresh()->settings['require_approval'])->toBeFalse();

    $this->actingAs($this->admin)->put(route('admin.users.update', $this->editor), [
        'name' => $this->editor->name, 'email' => $this->editor->email, 'role' => 'editor', 'is_active' => true, 'can_approve' => true,
    ])->assertSessionHasNoErrors();
    expect($this->editor->fresh()->can(Permission::CampaignsApprove->value))->toBeTrue()
        ->and(AuditLog::query()->where('event', 'users.approval_changed')->exists())->toBeTrue();

    $this->actingAs($this->admin)->put(route('admin.users.update', $this->editor), [
        'name' => $this->editor->name, 'email' => $this->editor->email, 'role' => 'editor', 'is_active' => true, 'can_approve' => false,
    ]);
    expect($this->editor->fresh()->hasDirectPermission(Permission::CampaignsApprove->value))->toBeFalse();
});
