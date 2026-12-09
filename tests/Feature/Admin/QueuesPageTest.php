<?php

use App\Enums\Role;

it('shows Horizon inside the app layout for administrators', function () {
    $admin = userWithRole(Role::Admin);

    $this->actingAs($admin)->get(route('admin.queues'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('admin/Queues')->where('horizonUrl', url('horizon/dashboard')));
});

it('lets Horizon be framed by the app itself, and by no one else', function () {
    $admin = userWithRole(Role::Admin);

    $response = $this->actingAs($admin)->get('/horizon/dashboard')->assertOk();

    expect($response->headers->get('X-Frame-Options'))->toBe('SAMEORIGIN')
        ->and($response->headers->get('Content-Security-Policy'))->toContain("frame-ancestors 'self'");

    // The rest of the app still refuses to be framed.
    expect($this->actingAs($admin)->get(route('admin.queues'))->headers->get('X-Frame-Options'))->toBe('DENY');
});

it('is only for people who monitor the system', function () {
    $this->actingAs(userWithRole(Role::Editor))->get(route('admin.queues'))->assertForbidden();
});

it('asks for the permission even in the local environment, so it can be reached through a tunnel', function () {
    $this->app['env'] = 'local';
    // A request that arrives through ngrok: public client IP behind a trusted proxy.
    config(['trustedproxy.proxies' => '*']);
    $tunnel = ['REMOTE_ADDR' => '127.0.0.1', 'HTTP_X_FORWARDED_FOR' => '203.0.113.5', 'HTTP_X_FORWARDED_PROTO' => 'https'];

    $this->withServerVariables($tunnel)->get('/horizon/dashboard')->assertForbidden();
    $this->withServerVariables($tunnel)->actingAs(userWithRole(Role::Editor))->get('/horizon/dashboard')->assertForbidden();
    $this->withServerVariables($tunnel)->actingAs(userWithRole(Role::Admin))->get('/horizon/dashboard')->assertOk();
});
