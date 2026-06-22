<?php

use App\Services\Billing\AsaasBillingProvider;
use App\Services\Billing\ManualBillingProvider;
use App\Services\Billing\StripeBillingProvider;

return [
    'default' => env('BILLING_DRIVER', 'manual'),

    'default_signup_provider' => env('BILLING_DEFAULT_SIGNUP_PROVIDER', 'asaas'),

    'drivers' => [
        'manual' => ManualBillingProvider::class,
        'asaas' => AsaasBillingProvider::class,
        'stripe' => StripeBillingProvider::class,
    ],

    'mrr_change_threshold' => (float) env('BILLING_MRR_CHANGE_THRESHOLD', 0.10),

    'asaas' => [
        'api_key' => env('ASAAS_API_KEY'),
        'sandbox' => env('ASAAS_SANDBOX', true),
        'webhook_access_token' => env('ASAAS_WEBHOOK_ACCESS_TOKEN'),
    ],

    'stripe' => [
        'secret' => env('STRIPE_SECRET'),
        'webhook_secret' => env('STRIPE_WEBHOOK_SECRET'),
    ],
];
