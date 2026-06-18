<?php

namespace Database\Factories;

use App\Models\ExpenseCategory;
use App\Models\MonthlyExpense;
use Illuminate\Database\Eloquent\Factories\Factory;

class MonthlyExpenseFactory extends Factory
{
    protected $model = MonthlyExpense::class;

    public function definition(): array
    {
        return [
            'expense_date' => fake()->dateTimeBetween('-30 days', 'now')->format('Y-m-d'),
            'description' => fake()->sentence(),
            'amount' => fake()->randomFloat(2, 50, 3000),
        ];
    }

    public function configure(): static
    {
        return $this->afterCreating(function (MonthlyExpense $expense) {
            $category = ExpenseCategory::inRandomOrder()->first()
                ?? ExpenseCategory::factory()->create();
            $expense->categories()->attach($category->id);
        });
    }

    public function withoutCategory(): static
    {
        return $this->afterCreating(function (MonthlyExpense $expense) {
            $expense->categories()->detach();
        });
    }
}
