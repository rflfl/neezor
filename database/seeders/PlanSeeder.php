<?php

namespace Database\Seeders;

use App\Models\Plan;
use App\Support\Billing\PlanDefaults;
use Illuminate\Database\Seeder;

class PlanSeeder extends Seeder
{
    public function run(): void
    {
        $plans = [
            array_merge(
                ['slug' => 'basic', 'name' => 'Basic', 'description' => 'Plano básico para pequenos salões'],
                PlanDefaults::BASIC,
            ),
            array_merge(
                ['slug' => 'pro', 'name' => 'Pro', 'description' => 'Plano profissional para salões em crescimento'],
                PlanDefaults::PRO,
            ),
            array_merge(
                ['slug' => 'enterprise', 'name' => 'Enterprise', 'description' => 'Plano enterprise para grandes redes'],
                PlanDefaults::ENTERPRISE,
            ),
        ];

        foreach ($plans as $plan) {
            Plan::firstOrCreate(
                ['slug' => $plan['slug']],
                $plan
            );
        }
    }
}
