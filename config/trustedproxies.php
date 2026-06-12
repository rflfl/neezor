<?php

use Illuminate\Http\Request;

return [
    /*
    |--------------------------------------------------------------------------
    | Trusted Proxies
    |--------------------------------------------------------------------------
    |
    | Configure which proxies (load balancers, CDNs, reverse proxies) are
    | trusted to forward client information such as IP, host, port, and
    | scheme. When Laravel trusts a proxy, it will use the X-Forwarded-*
    | headers it provides to populate the request data.
    |
    | Common values:
    |   '*' — trust every proxy (typical when behind Cloudflare without a
    |         fixed IP, since Cloudflare's IP range changes occasionally).
    |   '173.245.48.0/20,103.21.244.0/22,...' — explicit Cloudflare ranges.
    |         See https://www.cloudflare.com/ips/ for the current list.
    |
    */

    'proxies' => env('TRUSTED_PROXIES', '*'),

    /*
    |--------------------------------------------------------------------------
    | Trusted Headers
    |--------------------------------------------------------------------------
    |
    | The headers that should be honored when reading forwarded information
    | from a trusted proxy. The default below matches the classic Symfony
    | TrustProxies configuration and is required for Cloudflare / most
    | reverse proxies:
    |
    |   X-Forwarded-For   — client IP chain
    |   X-Forwarded-Host  — original Host header (preserved by Cloudflare)
    |   X-Forwarded-Port  — original port
    |   X-Forwarded-Proto — original scheme (http/https)
    |   X-Forwarded-Aws-Elastic-Load-Balancer — ELB support
    |
    */

    'headers' => env('TRUSTED_PROXY_HEADERS', (string) (
        Request::HEADER_X_FORWARDED_FOR
        | Request::HEADER_X_FORWARDED_HOST
        | Request::HEADER_X_FORWARDED_PORT
        | Request::HEADER_X_FORWARDED_PROTO
        | Request::HEADER_X_FORWARDED_AWS_ELB
    )),
];
