<?php

namespace Tests\Feature\Api;

use App\Models\ExpenseCategory;
use App\Models\MonthlyExpense;
use App\Models\ServiceCategory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LegacyCategoriesBackwardCompatTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
    }

    public function test_legacy_services_categories_endpoint_returns_managed_categories(): void
    {
        ServiceCategory::factory()->create(['name' => 'Cabelo']);
        ServiceCategory::factory()->create(['name' => 'Barba']);

        $response = $this->actingAs($this->user)
            ->getJson('/api/services/categories');

        $response->assertOk();
        $categories = $response->json();
        $this->assertIsArray($categories);
        $this->assertContains('Cabelo', $categories);
        $this->assertContains('Barba', $categories);
        $this->assertCount(2, $categories);
    }

    public function test_legacy_monthly_expenses_categories_endpoint_returns_managed_categories(): void
    {
        ExpenseCategory::factory()->create(['name' => 'Água']);
        ExpenseCategory::factory()->create(['name' => 'Luz']);

        $response = $this->actingAs($this->user)
            ->getJson('/api/monthly-expenses/categories/list');

        $response->assertOk();
        $categories = $response->json();
        $this->assertIsArray($categories);
        $this->assertContains('Água', $categories);
        $this->assertContains('Luz', $categories);
        $this->assertCount(2, $categories);
    }
}
