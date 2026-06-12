<?php

/*
|--------------------------------------------------------------------------
| CORS allowed origins
|--------------------------------------------------------------------------
|
| In a multi-tenant subdomain setup (e.g. "salon.neezor.app.br",
| "*.neezor.app.br"), we cannot enumerate every tenant origin statically.
| We resolve a list of allowed origins dynamically from env so each
| environment can scope its own host list:
|
|   FRONTEND_URL           — single explicit origin (e.g. marketing site)
|   CORS_ALLOWED_ORIGINS   — comma-separated list of extra explicit origins
|                            (e.g. "https://app.neezor.app.br,https://neezor.app.br")
|   APP_PARENT_DOMAIN      — parent domain whose subdomains are allowed via
|                            allowed_origins_patterns (e.g. "neezor.app.br")
|
| Subdomains of APP_PARENT_DOMAIN are allowed through the patterns array
| below, which means a wildcard like "https://*.neezor.app.br" matches
| any tenant subdomain.
|
*/

$frontendUrl = env('FRONTEND_URL', 'http://localhost:8000');

$extraOrigins = array_values(array_filter(array_map(
    'trim',
    explode(',', (string) env('CORS_ALLOWED_ORIGINS', ''))
)));

$allowedOrigins = array_values(array_unique(array_filter(array_merge(
    [$frontendUrl],
    $extraOrigins
))));

$parentDomain = env('APP_PARENT_DOMAIN');

$allowedOriginsPatterns = $parentDomain
    ? [sprintf('https://*.%s', $parentDomain)]
    : [];

return [
    'paths' => ['api/*'],

    'allowed_methods' => ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'],

    'allowed_origins' => $allowedOrigins,

    'allowed_origins_patterns' => $allowedOriginsPatterns,

    'allowed_headers' => ['Content-Type', 'Authorization', 'X-Requested-With', 'X-CSRF-TOKEN'],

    'exposed_headers' => [],

    'max_age' => 0,

    'supports_credentials' => true,
];
