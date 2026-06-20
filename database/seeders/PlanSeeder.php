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
            $payload = ['slug' => $slug] + self::metadataFor($slug) + $defaults;

            Plan::firstOrCreate(['slug' => $payload['slug']], $payload);
        }
    }

    public function metadataFor(string $slug): array
    {
        if (! isset(self::METADATA[$slug])) {
            throw new InvalidArgumentException(
                "PlanSeeder is missing metadata for plan slug [{$slug}]"
            );
        }

        return self::METADATA[$slug];
    }
}
