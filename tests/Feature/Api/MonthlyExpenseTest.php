<?php

namespace Tests\Feature\Api;

use App\Models\ExpenseCategory;
use App\Models\MonthlyExpense;
use App\Models\Organization;
use App\Models\User;
use App\Services\TenantManager;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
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
        MonthlyExpense::factory()->count(3)->create();
        $otherOrg = Organization::factory()->create();
        MonthlyExpense::factory()->create(['organization_id' => $otherOrg->id]);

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
        ]);
    }

    public function test_old_category_field_is_accepted_and_ignored()
    {
        $data = [
            'expense_date' => '2026-04-15',
            'category' => 'Categoria Inválida',
            'description' => 'Teste',
            'amount' => 100.00,
        ];

        $response = $this->actingAs($this->user)
            ->postJson('/api/monthly-expenses', $data);

        $response->assertCreated();
        $expenseId = $response->json('id');
        $this->assertCount(0, MonthlyExpense::find($expenseId)->categories);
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
        $expense = MonthlyExpense::factory()->create();

        $response = $this->actingAs($this->user)
            ->getJson("/api/monthly-expenses/{$expense->id}");

        $response->assertOk()
            ->assertJsonFragment(['description' => $expense->description]);
    }

    public function test_prevents_showing_other_users_expenses()
    {
        $otherOrg = Organization::factory()->create();
        $otherExpense = MonthlyExpense::factory()->create(['organization_id' => $otherOrg->id]);

        $this->actingAs($this->user)
            ->getJson("/api/monthly-expenses/{$otherExpense->id}")
            ->assertNotFound();
    }

    public function test_updates_an_expense()
    {
        $expense = MonthlyExpense::factory()->create();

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
        $expense = MonthlyExpense::factory()->create();

        $this->actingAs($this->user)
            ->deleteJson("/api/monthly-expenses/{$expense->id}")
            ->assertNoContent();

        $this->assertSoftDeleted('monthly_expenses', ['id' => $expense->id]);
    }

    public function test_filters_by_date_range()
    {
        MonthlyExpense::factory()->create([
            'expense_date' => '2026-04-01',
        ]);
        MonthlyExpense::factory()->create([
            'expense_date' => '2026-05-01',
        ]);

        $response = $this->actingAs($this->user)
            ->getJson('/api/monthly-expenses?start_date=2026-04-01&end_date=2026-04-30');

        $response->assertOk();
        $this->assertCount(1, $response->json('data'));
    }

    public function test_filters_by_category()
    {
        $aluguel = ExpenseCategory::factory()->create(['name' => 'Aluguel']);
        $luz = ExpenseCategory::factory()->create(['name' => 'Luz']);

        $aluguelExpense = MonthlyExpense::factory()->withoutCategory()->create();
        $aluguelExpense->categories()->attach($aluguel->id);

        $luzExpense = MonthlyExpense::factory()->withoutCategory()->create();
        $luzExpense->categories()->attach($luz->id);

        $response = $this->actingAs($this->user)
            ->getJson('/api/monthly-expenses?category_ids[]=' . $aluguel->id);

        $response->assertOk();
        $this->assertCount(1, $response->json('data'));
    }

    public function test_returns_summary()
    {
        $aluguel = ExpenseCategory::factory()->create(['name' => 'Aluguel']);
        $luz = ExpenseCategory::factory()->create(['name' => 'Luz']);

        $aluguel1 = MonthlyExpense::factory()->withoutCategory()->create([
            'amount' => 1000,
            'expense_date' => '2026-04-01',
        ]);
        $aluguel1->categories()->attach($aluguel->id);

        $luzExpense = MonthlyExpense::factory()->withoutCategory()->create([
            'amount' => 200,
            'expense_date' => '2026-04-05',
        ]);
        $luzExpense->categories()->attach($luz->id);

        $aluguel2 = MonthlyExpense::factory()->withoutCategory()->create([
            'amount' => 1000,
            'expense_date' => '2026-04-10',
        ]);
        $aluguel2->categories()->attach($aluguel->id);

        $response = $this->actingAs($this->user)
            ->getJson('/api/monthly-expenses/summary/totals?start_date=2026-04-01&end_date=2026-04-30');

        $response->assertOk()
            ->assertJsonFragment(['total' => 2200])
            ->assertJsonFragment(['start_date' => '2026-04-01'])
            ->assertJsonFragment(['end_date' => '2026-04-30']);

        $byCategory = $response->json('by_category');
        $this->assertCount(2, $byCategory);
        $this->assertEquals('Aluguel', $byCategory[0]['category']);
        $this->assertEquals(2000, $byCategory[0]['total']);
        $this->assertEquals('Luz', $byCategory[1]['category']);
        $this->assertEquals(200, $byCategory[1]['total']);
    }

    public function test_summary_defaults_to_current_month_when_no_dates_provided()
    {
        $aluguel = ExpenseCategory::factory()->create(['name' => 'Aluguel']);

        // Current month expense
        $currentExpense = MonthlyExpense::factory()->withoutCategory()->create([
            'amount' => 500,
            'expense_date' => now()->format('Y-m-d'),
        ]);
        $currentExpense->categories()->attach($aluguel->id);

        // Past month expense (should NOT be included)
        $pastExpense = MonthlyExpense::factory()->withoutCategory()->create([
            'amount' => 1000,
            'expense_date' => now()->subMonth()->format('Y-m-d'),
        ]);
        $pastExpense->categories()->attach($aluguel->id);

        $response = $this->actingAs($this->user)
            ->getJson('/api/monthly-expenses/summary/totals');

        $response->assertOk();

        $this->assertEquals(500, $response->json('total'));
        $this->assertCount(1, $response->json('by_category'));

        $period = $response->json('period');
        $this->assertEquals(now()->startOfMonth()->toDateString(), $period['start_date']);
        $this->assertEquals(now()->endOfMonth()->toDateString(), $period['end_date']);
    }

    // test
    public function test_categories_relation_is_belongs_to_many(): void
    {
        $expense = MonthlyExpense::factory()->create();
        $this->assertInstanceOf(BelongsToMany::class, $expense->categories());
    }

    // test
    public function test_categories_relation_starts_empty(): void
    {
        $expense = MonthlyExpense::factory()->withoutCategory()->create();
        $this->assertCount(0, $expense->categories()->get());
    }

    // test
    public function test_categories_attach_works(): void
    {
        $expense = MonthlyExpense::factory()->withoutCategory()->create();
        $category = ExpenseCategory::factory()->create();
        $expense->categories()->attach($category->id);

        $this->assertCount(1, $expense->categories()->get());
        $this->assertEquals($category->id, $expense->categories()->first()->id);
    }

    // test
    public function test_categories_sync_replaces_prior_links(): void
    {
        $expense = MonthlyExpense::factory()->withoutCategory()->create();
        $cat1 = ExpenseCategory::factory()->create();
        $cat2 = ExpenseCategory::factory()->create();
        $cat3 = ExpenseCategory::factory()->create();

        $expense->categories()->attach($cat1->id);
        $expense->categories()->sync([$cat2->id, $cat3->id]);

        $cids = $expense->categories()->pluck('expense_categories.id')->sort()->values()->toArray();
        $this->assertEquals([$cat2->id, $cat3->id], $cids);
    }

    // test
    public function test_categories_load_returns_id_and_name(): void
    {
        $expense = MonthlyExpense::factory()->withoutCategory()->create();
        $category = ExpenseCategory::factory()->create(['name' => 'Aluguel']);
        $expense->categories()->attach($category->id);

        $expense->load('categories');
        $this->assertCount(1, $expense->categories);
        $this->assertArrayHasKey('id', $expense->categories->first()->toArray());
        $this->assertArrayHasKey('name', $expense->categories->first()->toArray());
        $this->assertEquals('Aluguel', $expense->categories->first()->name);
    }

    // test
    public function test_rejects_category_id_from_other_tenant(): void
    {
        $otherOrg = Organization::factory()->create();
        $otherCategory = ExpenseCategory::factory()->create(['organization_id' => $otherOrg->id]);

        $response = $this->actingAs($this->user)
            ->postJson('/api/monthly-expenses', [
                'expense_date' => '2026-04-15',
                'description' => 'Cross-tenant',
                'amount' => 100.00,
                'category_ids' => [$otherCategory->id],
            ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['category_ids.0']);
    }

    // test
    public function test_filter_by_category_ids(): void
    {
        $cat1 = ExpenseCategory::factory()->create(['name' => 'Água']);
        $cat2 = ExpenseCategory::factory()->create(['name' => 'Luz']);

        $expense1 = MonthlyExpense::factory()->withoutCategory()->create([
            'expense_date' => '2026-04-15',
            'description' => 'Conta de água',
            'amount' => 100.00,
        ]);
        $expense1->categories()->attach($cat1->id);

        $expense2 = MonthlyExpense::factory()->withoutCategory()->create([
            'expense_date' => '2026-04-16',
            'description' => 'Conta de luz',
            'amount' => 200.00,
        ]);
        $expense2->categories()->attach($cat2->id);

        $expense3 = MonthlyExpense::factory()->withoutCategory()->create([
            'expense_date' => '2026-04-17',
            'description' => 'Água e luz',
            'amount' => 300.00,
        ]);
        $expense3->categories()->attach([$cat1->id, $cat2->id]);

        $response = $this->actingAs($this->user)
            ->getJson('/api/monthly-expenses?category_ids[]=' . $cat1->id);

        $response->assertOk();
        $data = $response->json('data');
        $this->assertCount(2, $data);
    }

    // test
    public function test_rejects_invalid_category_ids(): void
    {
        $response = $this->actingAs($this->user)
            ->postJson('/api/monthly-expenses', [
                'expense_date' => '2026-04-15',
                'description' => 'Teste',
                'amount' => 100.00,
                'category_ids' => [999],
            ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['category_ids.0']);
    }

    // test
    public function test_creates_expense_without_category_ids(): void
    {
        $response = $this->actingAs($this->user)
            ->postJson('/api/monthly-expenses', [
                'expense_date' => '2026-04-15',
                'description' => 'Teste',
                'amount' => 100.00,
            ]);

        $response->assertCreated();
        $expenseId = $response->json('id');
        $this->assertCount(0, MonthlyExpense::find($expenseId)->categories);
    }

    // test
    public function test_creates_expense_with_category_ids(): void
    {
        $category1 = ExpenseCategory::factory()->create(['name' => 'Água']);
        $category2 = ExpenseCategory::factory()->create(['name' => 'Luz']);

        $response = $this->actingAs($this->user)
            ->postJson('/api/monthly-expenses', [
                'expense_date' => '2026-04-15',
                'category' => 'Outros',
                'description' => 'Conta de água e luz',
                'amount' => 300.00,
                'category_ids' => [$category1->id, $category2->id],
            ]);

        $response->assertCreated()
            ->assertJsonFragment(['description' => 'Conta de água e luz']);

        $expenseId = $response->json('id');
        $this->assertDatabaseHas('expense_category_monthly_expense', [
            'monthly_expense_id' => $expenseId,
            'expense_category_id' => $category1->id,
        ]);
        $this->assertDatabaseHas('expense_category_monthly_expense', [
            'monthly_expense_id' => $expenseId,
            'expense_category_id' => $category2->id,
        ]);

        $response->assertJsonStructure(['categories']);
        $this->assertCount(2, $response->json('categories'));
    }

    // test
    public function test_rejects_invalid_category_ids_on_update(): void
    {
        $expense = MonthlyExpense::factory()->create();

        $response = $this->actingAs($this->user)
            ->putJson("/api/monthly-expenses/{$expense->id}", [
                'description' => 'Updated',
                'category_ids' => [999],
            ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['category_ids.0']);
    }

    // test
    public function test_updates_expense_category_ids(): void
    {
        $expense = MonthlyExpense::factory()->create();
        $cat1 = ExpenseCategory::factory()->create();
        $cat2 = ExpenseCategory::factory()->create();

        $expense->categories()->attach($cat1->id);

        $response = $this->actingAs($this->user)
            ->putJson("/api/monthly-expenses/{$expense->id}", [
                'description' => 'Updated',
                'category_ids' => [$cat2->id],
            ]);

        $response->assertOk();

        $cids = $expense->categories()->pluck('expense_categories.id')->toArray();
        $this->assertEquals([$cat2->id], $cids);

        $this->assertCount(1, $response->json('categories'));
    }

    // test
    public function test_expense_category_ids_defaults_to_empty_on_create(): void
    {
        $response = $this->actingAs($this->user)
            ->postJson('/api/monthly-expenses', [
                'expense_date' => '2026-04-15',
                'category' => 'Outros',
                'description' => 'Teste',
                'amount' => 100.00,
            ]);

        $response->assertCreated();
        $expenseId = $response->json('id');
        $this->assertCount(0, MonthlyExpense::find($expenseId)->categories);
    }

    // test
    public function test_categories_endpoint_sources_from_expense_categories(): void
    {
        ExpenseCategory::factory()->create(['name' => 'Água']);
        ExpenseCategory::factory()->create(['name' => 'Luz']);

        $expense = MonthlyExpense::factory()->create();
        $expense->forceFill(['category' => 'OldCategory'])->save();

        $response = $this->actingAs($this->user)
            ->getJson('/api/monthly-expenses/categories/list');

        $response->assertOk();
        $categories = $response->json();
        $this->assertContains('Água', $categories);
        $this->assertContains('Luz', $categories);
        $this->assertNotContains('OldCategory', $categories);
    }

    // test
    public function test_index_eager_loads_categories_payload(): void
    {
        $agua = ExpenseCategory::factory()->create(['name' => 'Água']);
        $expense = MonthlyExpense::factory()->withoutCategory()->create();
        $expense->categories()->attach($agua->id);

        $response = $this->actingAs($this->user)
            ->getJson('/api/monthly-expenses');

        $response->assertOk();
        $first = collect($response->json('data'))->firstWhere('id', $expense->id);
        $this->assertNotNull($first, 'Expense should be present in index payload');
        $this->assertArrayHasKey('categories', $first);
        $this->assertCount(1, $first['categories']);
        $this->assertEquals('Água', $first['categories'][0]['name']);
    }

    // test
    public function test_rejects_null_category_ids_on_update(): void
    {
        $expense = MonthlyExpense::factory()->create();
        $category = ExpenseCategory::factory()->create();
        $expense->categories()->attach($category->id);

        $response = $this->actingAs($this->user)
            ->putJson("/api/monthly-expenses/{$expense->id}", [
                'description' => 'Updated',
                'category_ids' => null,
            ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['category_ids']);

        $this->assertTrue($expense->categories()->where('expense_categories.id', $category->id)->exists(), 'Existing categories must not be detached by null');
    }

    // test
    public function test_summary_by_category_uses_managed_category_name(): void
    {
        $agua = ExpenseCategory::factory()->create(['name' => 'Água']);

        $expense = MonthlyExpense::factory()->withoutCategory()->create([
            'amount' => 250,
            'expense_date' => '2026-04-15',
        ]);
        $expense->categories()->attach($agua->id);

        $response = $this->actingAs($this->user)
            ->getJson('/api/monthly-expenses/summary/totals?start_date=2026-04-01&end_date=2026-04-30');

        $response->assertOk();
        $byCategory = $response->json('by_category');
        $this->assertCount(1, $byCategory);
        $this->assertEquals('Água', $byCategory[0]['category']);
        $this->assertEquals(250, $byCategory[0]['total']);
    }

    // test
    public function test_summary_excludes_soft_deleted_categories(): void
    {
        $agua = ExpenseCategory::factory()->create(['name' => 'Água']);
        $luz = ExpenseCategory::factory()->create(['name' => 'Luz']);

        $aguaExpense = MonthlyExpense::factory()->withoutCategory()->create([
            'amount' => 100,
            'expense_date' => '2026-04-15',
        ]);
        $aguaExpense->categories()->attach($agua->id);

        $luzExpense = MonthlyExpense::factory()->withoutCategory()->create([
            'amount' => 200,
            'expense_date' => '2026-04-20',
        ]);
        $luzExpense->categories()->attach($luz->id);

        $luz->delete();

        $response = $this->actingAs($this->user)
            ->getJson('/api/monthly-expenses/summary/totals?start_date=2026-04-01&end_date=2026-04-30');

        $response->assertOk();
        $byCategory = $response->json('by_category');
        $this->assertCount(1, $byCategory, 'Soft-deleted Luz must not appear in summary');
        $this->assertEquals('Água', $byCategory[0]['category']);
        $this->assertEquals(100, $byCategory[0]['total']);
    }

    // test
    public function test_summary_rejects_invalid_start_date_format(): void
    {
        $response = $this->actingAs($this->user)
            ->getJson('/api/monthly-expenses/summary/totals?start_date=not-a-date&end_date=2026-01-31');

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['start_date']);
    }

    // test
    public function test_summary_rejects_array_valued_date_params(): void
    {
        $response = $this->actingAs($this->user)
            ->getJson('/api/monthly-expenses/summary/totals?start_date[]=2026-01-01&end_date[]=2026-01-31');

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['start_date']);
    }

    // test
    public function test_index_rejects_invalid_date_format(): void
    {
        $response = $this->actingAs($this->user)
            ->getJson('/api/monthly-expenses?start_date=not-a-date&end_date=2026-01-31');

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['start_date']);
    }

    // test
    public function test_index_rejects_array_valued_date_params(): void
    {
        $response = $this->actingAs($this->user)
            ->getJson('/api/monthly-expenses?start_date[]=2026-01-01&end_date[]=2026-01-31');

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['start_date']);
    }

    // test
    public function test_index_rejects_missing_end_date(): void
    {
        $response = $this->actingAs($this->user)
            ->getJson('/api/monthly-expenses?start_date=2026-01-01');

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['start_date']);
    }

    // test
    public function test_summary_excludes_other_tenant_categories(): void
    {
        $myCategory = ExpenseCategory::factory()->create(['name' => 'Mine']);

        $myExpense = MonthlyExpense::factory()->withoutCategory()->create([
            'amount' => 50,
            'expense_date' => '2026-04-15',
        ]);
        $myExpense->categories()->attach($myCategory->id);

        $otherOrg = Organization::factory()->create();
        $otherCategory = new \App\Models\ExpenseCategory;
        $otherCategory->organization_id = $otherOrg->id;
        $otherCategory->name = 'Theirs';
        $otherCategory->save();

        $otherExpense = new \App\Models\MonthlyExpense;
        $otherExpense->organization_id = $otherOrg->id;
        $otherExpense->expense_date = '2026-04-15';
        $otherExpense->description = 'Other org expense';
        $otherExpense->amount = 999;
        $otherExpense->save();
        $otherExpense->categories()->attach($otherCategory->id);

        $response = $this->actingAs($this->user)
            ->getJson('/api/monthly-expenses/summary/totals?start_date=2026-04-01&end_date=2026-04-30');

        $response->assertOk();
        $byCategory = $response->json('by_category');
        $this->assertCount(1, $byCategory, 'Other tenant category must not appear');
        $this->assertEquals('Mine', $byCategory[0]['category']);
        $this->assertEquals(50, $byCategory[0]['total']);
    }
}
