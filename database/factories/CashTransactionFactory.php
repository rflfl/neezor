<?php

namespace Database\Factories;

use App\Models\CashTransaction;
use App\Models\CashRegister;
use App\Models\Organization;
use App\Models\User;
use App\Support\PaymentMethod;
use Illuminate\Database\Eloquent\Factories\Factory;

class CashTransactionFactory extends Factory
{
    protected $model = CashTransaction::class;

    public function definition(): array
    {
        return [
            'cash_register_id' => CashRegister::factory(),
            'created_by' => User::factory(),
            'type' => fake()->randomElement(['income', 'expense', 'withdrawal', 'supply']),
            'payment_method' => fake()->randomElement(PaymentMethod::ALL),
            'amount' => fake()->randomFloat(2, 10, 500),
            'description' => fake()->sentence(),
        ];
    }
}
