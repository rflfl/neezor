<?php

namespace Tests\Unit\Models;

use App\Models\MonthlyExpense;
use App\Models\Service;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DeprecatedCategoryFillableTest extends TestCase
{
    use RefreshDatabase;

    public function test_service_does_not_have_category_in_fillable(): void
    {
        $fillable = (new Service)->getFillable();
        $this->assertNotContains('category', $fillable, 'Deprecated services.category must not be mass-assignable');
    }

    public function test_monthly_expense_does_not_have_category_in_fillable(): void
    {
        $fillable = (new MonthlyExpense)->getFillable();
        $this->assertNotContains('category', $fillable, 'Deprecated monthly_expenses.category must not be mass-assignable');
    }

    public function test_service_create_ignores_legacy_category_field(): void
    {
        $service = Service::create([
            'name' => 'Corte',
            'duration_minutes' => 30,
            'price' => 50,
            'professional_percentage' => 40,
            'salon_percentage' => 60,
            'category' => 'Should be ignored',
        ]);

        $this->assertNull($service->fresh()->category);
    }

    public function test_monthly_expense_create_ignores_legacy_category_field(): void
    {
        $expense = MonthlyExpense::create([
            'expense_date' => '2026-04-15',
            'description' => 'Teste',
            'amount' => 100,
            'category' => 'Should be ignored',
        ]);

        $this->assertNull($expense->fresh()->category);
    }
}
