<?php

namespace Database\Factories;

use App\Models\Plan;
use App\Support\Billing\PlanDefaults;
use Illuminate\Database\Eloquent\Factories\Factory;

class PlanFactory extends Factory
{
    protected $model = Plan::class;

    public function definition(): array
    {
        return [
            'slug' => fake()->unique()->slug(1),
            'name' => fake()->word(),
            'price_cents' => PlanDefaults::BASIC['price_cents'],
            'currency' => 'BRL',
            'description' => fake()->sentence(),
            'is_active' => true,
            'archived_at' => null,
            'features' => PlanDefaults::BASIC['features'],
            'trial_days' => PlanDefaults::BASIC['trial_days'],
        ];
    }

    public function archived(): static
    {
        return $this->state(fn (array $attributes) => [
            'archived_at' => now(),
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_active' => false,
        ]);
    }
}
