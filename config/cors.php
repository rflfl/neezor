<?php

/*
|--------------------------------------------------------------------------
| CORS allowed origins
|--------------------------------------------------------------------------
|
| Single-domain app: allowed origins come straight from env so each
| environment can scope its own host list:
|
|   FRONTEND_URL           — single explicit origin (e.g. marketing site)
|   CORS_ALLOWED_ORIGINS   — comma-separated list of extra explicit origins
|                            (e.g. "https://app.neezor.app.br")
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

return [
    'paths' => ['api/*'],

    'allowed_methods' => ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'],

    'allowed_origins' => $allowedOrigins,

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['Content-Type', 'Authorization', 'X-Requested-With', 'X-CSRF-TOKEN'],

    'exposed_headers' => [],

    'max_age' => 0,

    'supports_credentials' => true,
];
