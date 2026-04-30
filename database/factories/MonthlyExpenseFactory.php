<?php

namespace Database\Factories;

use App\Models\MonthlyExpense;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class MonthlyExpenseFactory extends Factory
{
    protected $model = MonthlyExpense::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'expense_date' => fake()->dateTimeBetween('-30 days', 'now')->format('Y-m-d'),
            'category' => fake()->randomElement([
                'Água', 'Luz', 'Aluguel', 'Internet', 'Produtos', 'Materiais',
                'Salário', 'Pró-labore', 'Marketing', 'Manutenção', 'Impostos', 'Outros',
            ]),
            'description' => fake()->sentence(),
            'amount' => fake()->randomFloat(2, 50, 3000),
        ];
    }
}
