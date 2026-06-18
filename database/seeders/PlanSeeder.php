<?php

namespace Database\Seeders;

use App\Models\Plan;
use Illuminate\Database\Seeder;

class PlanSeeder extends Seeder
{
    public function run(): void
    {
        $plans = [
            [
                'slug' => 'basic',
                'name' => 'Basic',
                'price_cents' => 0, // TODO: definir preco via admin UI
                'description' => 'Plano básico para pequenos salões',
            ],
            [
                'slug' => 'pro',
                'name' => 'Pro',
                'price_cents' => 0, // TODO: definir preco via admin UI
                'description' => 'Plano profissional para salões em crescimento',
            ],
            [
                'slug' => 'enterprise',
                'name' => 'Enterprise',
                'price_cents' => 0, // TODO: definir preco via admin UI
                'description' => 'Plano enterprise para grandes redes',
            ],
        ];

        foreach ($plans as $plan) {
            Plan::firstOrCreate(
                ['slug' => $plan['slug']],
                $plan
            );
        }
    }
}
