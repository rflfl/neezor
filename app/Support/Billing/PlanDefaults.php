<?php

namespace App\Support\Billing;

final class PlanDefaults
{
    public const BASIC = [
        'price_cents' => 7900,
        'trial_days' => 14,
        'features' => [
            'max_customers' => 100,
            'max_professionals' => 5,
            'max_users' => 3,
            'max_services' => 20,
        ],
    ];

    public const PRO = [
        'price_cents' => 19900,
        'trial_days' => 14,
        'features' => [
            'max_customers' => 1000,
            'max_professionals' => 25,
            'max_users' => 10,
            'max_services' => 100,
        ],
    ];

    public const ENTERPRISE = [
        'price_cents' => 49900,
        'trial_days' => 14,
        'features' => [
            'max_customers' => 50000,
            'max_professionals' => 200,
            'max_users' => 50,
            'max_services' => 5000,
        ],
    ];

    public const LAUNCH_PLANS = [
        'basic' => self::BASIC,
        'pro' => self::PRO,
        'enterprise' => self::ENTERPRISE,
    ];

    public static function forSlug(string $slug): array
    {
        if (! isset(self::LAUNCH_PLANS[$slug])) {
            throw new \InvalidArgumentException("Unknown plan slug [{$slug}]");
        }

        return self::LAUNCH_PLANS[$slug];
    }
}
