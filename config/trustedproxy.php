<?php

return [
    /*
    | Proxies whose X-Forwarded-* headers (protocol, host, client IP) are honoured, read by
    | Laravel's TrustProxies middleware. Empty: none (direct traffic).
    |
    | - Behind a load balancer or reverse proxy: its IPs or CIDRs, comma-separated.
    | - Local tunnel (ngrok, Cloudflare Tunnel) for development: "*".
    |
    | Never "*" in production unless the app is only reachable through the proxy: anyone
    | could forge their IP, which the rate limits rely on.
    */
    'proxies' => env('TRUSTED_PROXIES'),
];
