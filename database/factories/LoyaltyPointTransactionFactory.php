<?php

namespace Database\Factories;

use App\Models\Customer;
use App\Models\LoyaltyPointTransaction;
use Illuminate\Database\Eloquent\Factories\Factory;

class LoyaltyPointTransactionFactory extends Factory
{
    protected $model = LoyaltyPointTransaction::class;

    public function definition(): array
    {
        return [
            'customer_id' => Customer::factory(),
            'type' => 'earn',
            'points' => fake()->numberBetween(1, 100),
            'reason' => null,
        ];
    }
}
