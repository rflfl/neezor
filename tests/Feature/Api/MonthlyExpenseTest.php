<?php

namespace Tests\Feature\Api;

use App\Models\MonthlyExpense;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MonthlyExpenseTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
    }

    public function test_lists_expenses_for_authenticated_user()
    {
        MonthlyExpense::factory()->count(3)->create(['user_id' => $this->user->id]);
        MonthlyExpense::factory()->create(); // different user

        $response = $this->actingAs($this->user)
            ->getJson('/api/monthly-expenses');

        $response->assertOk()
            ->assertJsonCount(3, 'data');
    }

    public function test_requires_authentication()
    {
        $this->getJson('/api/monthly-expenses')->assertUnauthorized();
    }

    public function test_creates_an_expense()
    {
        $data = [
            'expense_date' => '2026-04-15',
            'category' => 'Aluguel',
            'description' => 'Aluguel do salão',
            'amount' => 2500.00,
        ];

        $response = $this->actingAs($this->user)
            ->postJson('/api/monthly-expenses', $data);

        $response->assertCreated()
            ->assertJsonFragment(['description' => 'Aluguel do salão']);

        $this->assertDatabaseHas('monthly_expenses', [
            'description' => 'Aluguel do salão',
            'amount' => 2500.00,
            'user_id' => $this->user->id,
        ]);
    }

    public function test_requires_valid_category()
    {
        $data = [
            'expense_date' => '2026-04-15',
            'category' => 'Categoria Inválida',
            'description' => 'Teste',
            'amount' => 100.00,
        ];

        $response = $this->actingAs($this->user)
            ->postJson('/api/monthly-expenses', $data);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['category']);
    }

    public function test_requires_positive_amount()
    {
        $data = [
            'expense_date' => '2026-04-15',
            'category' => 'Aluguel',
            'description' => 'Teste',
            'amount' => 0,
        ];

        $response = $this->actingAs($this->user)
            ->postJson('/api/monthly-expenses', $data);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['amount']);
    }

    public function test_shows_an_expense()
    {
        $expense = MonthlyExpense::factory()->create(['user_id' => $this->user->id]);

        $response = $this->actingAs($this->user)
            ->getJson("/api/monthly-expenses/{$expense->id}");

        $response->assertOk()
            ->assertJsonFragment(['description' => $expense->description]);
    }

    public function test_prevents_showing_other_users_expenses()
    {
        $otherExpense = MonthlyExpense::factory()->create();

        $this->actingAs($this->user)
            ->getJson("/api/monthly-expenses/{$otherExpense->id}")
            ->assertForbidden();
    }

    public function test_updates_an_expense()
    {
        $expense = MonthlyExpense::factory()->create(['user_id' => $this->user->id]);

        $response = $this->actingAs($this->user)
            ->putJson("/api/monthly-expenses/{$expense->id}", [
                'amount' => 3000.00,
                'description' => 'Updated',
            ]);

        $response->assertOk()
            ->assertJsonFragment(['amount' => '3000.00']);

        $this->assertDatabaseHas('monthly_expenses', [
            'id' => $expense->id,
            'amount' => 3000.00,
        ]);
    }

    public function test_deletes_an_expense()
    {
        $expense = MonthlyExpense::factory()->create(['user_id' => $this->user->id]);

        $this->actingAs($this->user)
            ->deleteJson("/api/monthly-expenses/{$expense->id}")
            ->assertNoContent();

        $this->assertSoftDeleted('monthly_expenses', ['id' => $expense->id]);
    }

    public function test_filters_by_date_range()
    {
        MonthlyExpense::factory()->create([
            'user_id' => $this->user->id,
            'expense_date' => '2026-04-01',
        ]);
        MonthlyExpense::factory()->create([
            'user_id' => $this->user->id,
            'expense_date' => '2026-05-01',
        ]);

        $response = $this->actingAs($this->user)
            ->getJson('/api/monthly-expenses?start_date=2026-04-01&end_date=2026-04-30');

        $response->assertOk();
        $this->assertCount(1, $response->json('data'));
    }

    public function test_filters_by_category()
    {
        MonthlyExpense::factory()->create([
            'user_id' => $this->user->id,
            'category' => 'Aluguel',
        ]);
        MonthlyExpense::factory()->create([
            'user_id' => $this->user->id,
            'category' => 'Luz',
        ]);

        $response = $this->actingAs($this->user)
            ->getJson('/api/monthly-expenses?category=Aluguel');

        $response->assertOk();
        $this->assertCount(1, $response->json('data'));
    }

    public function test_returns_summary()
    {
        MonthlyExpense::factory()->create([
            'user_id' => $this->user->id,
            'category' => 'Aluguel',
            'amount' => 1000,
            'expense_date' => '2026-04-01',
        ]);
        MonthlyExpense::factory()->create([
            'user_id' => $this->user->id,
            'category' => 'Luz',
            'amount' => 200,
            'expense_date' => '2026-04-05',
        ]);
        MonthlyExpense::factory()->create([
            'user_id' => $this->user->id,
            'category' => 'Aluguel',
            'amount' => 1000,
            'expense_date' => '2026-04-10',
        ]);

        $response = $this->actingAs($this->user)
            ->getJson('/api/monthly-expenses/summary/totals?start_date=2026-04-01&end_date=2026-04-30');

        $response->assertOk()
            ->assertJsonFragment(['total' => 2200]);

        $byCategory = $response->json('by_category');
        $this->assertCount(2, $byCategory);
    }
}
