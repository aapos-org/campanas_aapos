<?php

/**
 * Behind a tunnel or proxy that terminates HTTPS (ngrok, a load balancer), the app must build
 * https URLs for its assets, or the browser blocks them as mixed content.
 */
function viaHttpsProxy(object $test)
{
    return $test->withServerVariables(['REMOTE_ADDR' => '172.18.0.1'])->withHeaders([
        'X-Forwarded-Proto' => 'https',
        'X-Forwarded-Host' => 'campanas.example.org',
        'X-Forwarded-Port' => '443',
    ])->get('http://localhost/login'); // Absolute: the tests must not depend on the local APP_URL.
}

it('builds https URLs when the proxy is trusted', function () {
    config(['trustedproxy.proxies' => '*']);

    viaHttpsProxy($this)->assertOk();

    // The same generator builds the Vite asset URLs (the tests run without Vite).
    expect(request()->secure())->toBeTrue()
        ->and(asset('build/app.js'))->toBe('https://campanas.example.org/build/app.js');
});

it('ignores forwarded headers from proxies that are not trusted', function () {
    config(['trustedproxy.proxies' => '10.0.0.1']);

    viaHttpsProxy($this)->assertOk();

    expect(request()->secure())->toBeFalse()
        ->and(asset('build/app.js'))->not->toContain('campanas.example.org');
});
