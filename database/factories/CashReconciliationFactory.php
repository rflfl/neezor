<?php

namespace Database\Factories;

use App\Models\CashReconciliation;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class CashReconciliationFactory extends Factory
{
    protected $model = CashReconciliation::class;

    public function definition(): array
    {
        $expected = fake()->randomFloat(2, 100, 1000);
        $counted = fake()->randomFloat(2, 100, 1000);

        return [
            'created_by' => User::factory(),
            'start_date' => fake()->dateTimeBetween('-1 month', 'now')->format('Y-m-d'),
            'end_date' => fake()->dateTimeBetween('now', '+1 month')->format('Y-m-d'),
            'expected_amount' => $expected,
            'counted_amount' => $counted,
            'difference_amount' => round($counted - $expected, 2),
            'note' => fake()->optional()->sentence(),
        ];
    }
}
