<?php

use App\Services\Billing\AsaasBillingProvider;
use App\Services\Billing\StripeBillingProvider;

return [
    'default' => env('BILLING_DRIVER', 'asaas') === 'manual' ? 'asaas' : env('BILLING_DRIVER', 'asaas'),

    'default_signup_provider' => env('BILLING_DEFAULT_SIGNUP_PROVIDER', 'asaas') === 'manual' ? 'asaas' : env('BILLING_DEFAULT_SIGNUP_PROVIDER', 'asaas'),

    'drivers' => [
        'asaas' => AsaasBillingProvider::class,
        'stripe' => StripeBillingProvider::class,
    ],

    'mrr_change_threshold' => (float) env('BILLING_MRR_CHANGE_THRESHOLD', 0.10),

    /*
    |--------------------------------------------------------------------------
    | Asaas integration
    |--------------------------------------------------------------------------
    |
    | Configuration for the Asaas billing provider (ADR-003 / ADR-004 / ADR-001).
    | `api_key` is the outbound API token (header `access_token`); the same
    | value is registered in the Asaas dashboard as the webhook access token.
    | `sandbox` toggles between the sandbox and production base URLs.
    | `webhook_access_token` authenticates inbound webhooks via the
    | `asaas-access-token` header (constant-time comparison).
    |
    | `timeout` / `retry_attempts` / `retry_delay_ms` are consumed by
    | AsaasClient::fromConfig() to control the HTTP client.
    |
    */

    'asaas' => [
        'api_key' => env('ASAAS_API_KEY'),

        'sandbox' => env('ASAAS_SANDBOX', true),

        'base_url_sandbox' => env(
            'ASAAS_BASE_URL_SANDBOX',
            'https://sandbox.asaas.com/api/v3',
        ),

        'base_url_production' => env(
            'ASAAS_BASE_URL_PRODUCTION',
            'https://api.asaas.com/v3',
        ),

        'webhook_access_token' => env('ASAAS_WEBHOOK_ACCESS_TOKEN'),

        'timeout' => (int) env('ASAAS_TIMEOUT', 15),

        'retry_attempts' => (int) env('ASAAS_RETRY_ATTEMPTS', 3),

        'retry_delay_ms' => (int) env('ASAAS_RETRY_DELAY_MS', 1000),
    ],

    'stripe' => [
        'secret' => env('STRIPE_SECRET'),
        'webhook_secret' => env('STRIPE_WEBHOOK_SECRET'),
    ],
];
