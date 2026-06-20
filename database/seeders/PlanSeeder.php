<?php

namespace Database\Seeders;

use App\Models\Plan;
use App\Support\Billing\PlanDefaults;
use Illuminate\Database\Seeder;
use InvalidArgumentException;

class PlanSeeder extends Seeder
{
    private const METADATA = [
        'basic' => [
            'name' => 'Basic',
            'description' => 'Plano básico para pequenos salões',
        ],
        'pro' => [
            'name' => 'Pro',
            'description' => 'Plano profissional para salões em crescimento',
        ],
        'enterprise' => [
            'name' => 'Enterprise',
            'description' => 'Plano enterprise para grandes redes',
        ],
    ];

    public function run(): void
    {
        foreach (PlanDefaults::LAUNCH_PLANS as $slug => $defaults) {
            if (! isset(self::METADATA[$slug])) {
                throw new InvalidArgumentException(
                    "PlanSeeder is missing metadata for plan slug [{$slug}]"
                );
            }

            $payload = ['slug' => $slug] + self::METADATA[$slug] + $defaults;

            Plan::firstOrCreate(['slug' => $payload['slug']], $payload);
        }
    }
}
