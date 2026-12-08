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
    ])->get('/login');
}

it('builds https URLs when the proxy is trusted', function () {
    config(['trustedproxy.proxies' => '*']);

    $html = viaHttpsProxy($this)->assertOk()->getContent();

    expect($html)->toContain('https://campanas.example.org/')->not->toContain('http://campanas.example.org/');
});

it('ignores forwarded headers from proxies that are not trusted', function () {
    config(['trustedproxy.proxies' => '10.0.0.1']);

    expect(viaHttpsProxy($this)->assertOk()->getContent())->not->toContain('campanas.example.org');
});
