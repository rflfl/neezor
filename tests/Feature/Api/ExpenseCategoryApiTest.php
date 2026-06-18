<?php

namespace Tests\Feature\Api;

use App\Http\Requests\StoreExpenseCategoryRequest;
use App\Http\Requests\UpdateExpenseCategoryRequest;
use App\Models\ExpenseCategory;
use App\Models\MonthlyExpense;
use App\Models\Organization;
use App\Models\User;
use App\Policies\ExpenseCategoryPolicy;
use App\Services\TenantManager;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExpenseCategoryApiTest extends TestCase
{
    use RefreshDatabase;

    protected User $adminUser;

    protected User $attendantUser;

    protected function setUp(): void
    {
        parent::setUp();

        $otherOrgForAdmin = Organization::factory()->create();
        $this->adminUser = User::factory()->for($otherOrgForAdmin, 'currentOrganization')->create();
        $this->adminUser->organizations()->attach($this->organization->id, ['role' => 'admin']);
        $this->adminUser->update(['current_organization_id' => $this->organization->id]);

        $otherOrgForAttendant = Organization::factory()->create();
        $this->attendantUser = User::factory()->for($otherOrgForAttendant, 'currentOrganization')->create();
        $this->attendantUser->organizations()->attach($this->organization->id, ['role' => 'attendant']);
        $this->attendantUser->update(['current_organization_id' => $this->organization->id]);
    }

    // test
    public function test_has_fillable_attribute(): void
    {
        $category = new ExpenseCategory;
        $this->assertEquals(['name'], $category->getFillable());
    }

    // test
    public function test_has_expected_casts(): void
    {
        $category = new ExpenseCategory;
        $casts = $category->getCasts();
        $this->assertArrayHasKey('id', $casts);
        $this->assertArrayHasKey('deleted_at', $casts);
        $this->assertCount(2, $casts);
    }

    // test
    public function test_monthly_expenses_relation_is_belongs_to_many(): void
    {
        $category = new ExpenseCategory;
        $this->assertInstanceOf(BelongsToMany::class, $category->monthlyExpenses());
    }

    // test
    public function test_create_scopes_to_current_tenant(): void
    {
        $category = ExpenseCategory::create(['name' => 'Aluguel']);

        $this->assertDatabaseHas('expense_categories', [
            'id' => $category->id,
            'name' => 'Aluguel',
            'organization_id' => $this->organization->id,
        ]);
    }

    // test
    public function test_global_scope_filters_cross_tenant_records(): void
    {
        ExpenseCategory::create(['name' => 'Our Expense']);

        $otherOrg = Organization::factory()->create();
        $otherCategory = new ExpenseCategory;
        $otherCategory->organization_id = $otherOrg->id;
        $otherCategory->name = 'Other Expense';
        $otherCategory->save();

        $categories = ExpenseCategory::all();

        $this->assertCount(1, $categories);
        $this->assertEquals('Our Expense', $categories->first()->name);
    }

    // test
    public function test_policy_admin_can_create(): void
    {
        $policy = new ExpenseCategoryPolicy;
        $this->assertTrue($policy->create($this->adminUser));
    }

    // test
    public function test_policy_attendant_cannot_create(): void
    {
        $policy = new ExpenseCategoryPolicy;
        $this->assertFalse($policy->create($this->attendantUser));
    }

    // test
    public function test_factory_creates_expense_category_without_manual_organization_id(): void
    {
        $category = ExpenseCategory::factory()->create();

        $this->assertNotNull($category->name);
        $this->assertDatabaseHas('expense_categories', [
            'id' => $category->id,
            'name' => $category->name,
            'organization_id' => $this->organization->id,
        ]);
    }

    // test
    public function test_factory_global_scope_isolates_tenant(): void
    {
        ExpenseCategory::factory()->create(['name' => 'Tenant A Expense']);

        $otherOrg = Organization::factory()->create();
        TenantManager::setCurrentTenant($otherOrg);
        ExpenseCategory::factory()->create(['name' => 'Tenant B Expense']);

        TenantManager::setCurrentTenant($this->organization);
        $categories = ExpenseCategory::all();

        $this->assertCount(1, $categories);
        $this->assertEquals('Tenant A Expense', $categories->first()->name);
    }

    // test
    public function test_policy_admin_can_update(): void
    {
        $policy = new ExpenseCategoryPolicy;
        $category = ExpenseCategory::factory()->create();
        $this->assertTrue($policy->update($this->adminUser, $category));
    }

    // test
    public function test_policy_attendant_cannot_update(): void
    {
        $policy = new ExpenseCategoryPolicy;
        $category = ExpenseCategory::factory()->create();
        $this->assertFalse($policy->update($this->attendantUser, $category));
    }

    // test
    public function test_policy_admin_can_delete(): void
    {
        $policy = new ExpenseCategoryPolicy;
        $category = ExpenseCategory::factory()->create();
        $this->assertTrue($policy->delete($this->adminUser, $category));
    }

    // test
    public function test_policy_attendant_cannot_delete(): void
    {
        $policy = new ExpenseCategoryPolicy;
        $category = ExpenseCategory::factory()->create();
        $this->assertFalse($policy->delete($this->attendantUser, $category));
    }

    // test
    public function test_policy_admin_can_view_own_tenant_category(): void
    {
        $policy = new ExpenseCategoryPolicy;
        $category = ExpenseCategory::factory()->create();
        $this->assertTrue($policy->view($this->adminUser, $category));
    }

    // test
    public function test_policy_cross_tenant_user_cannot_view(): void
    {
        $policy = new ExpenseCategoryPolicy;

        $otherOrg = Organization::factory()->create();
        $otherUser = User::factory()->for($otherOrg, 'currentOrganization')->create();
        $otherUser->organizations()->attach($otherOrg->id, ['role' => 'admin']);
        $otherUser->update(['current_organization_id' => $otherOrg->id]);

        $category = ExpenseCategory::factory()->create();

        $this->assertFalse($policy->view($otherUser, $category));
    }

    // test
    public function test_store_form_request_authorize_returns_true_when_authenticated(): void
    {
        $this->actingAs($this->adminUser);
        $request = new StoreExpenseCategoryRequest;
        $this->assertTrue($request->authorize());
    }

    // test
    public function test_store_form_request_rules_has_name_required(): void
    {
        $request = new StoreExpenseCategoryRequest;
        $rules = $request->rules();

        $this->assertArrayHasKey('name', $rules);
        $this->assertContains('required', $rules['name']);
        $this->assertContains('string', $rules['name']);
        $this->assertContains('max:255', $rules['name']);
    }

    // test
    public function test_store_form_request_messages_has_name_required(): void
    {
        $request = new StoreExpenseCategoryRequest;
        $messages = $request->messages();

        $this->assertArrayHasKey('name.required', $messages);
        $this->assertStringContainsString('obrigatório', $messages['name.required']);
    }

    // test
    public function test_update_form_request_authorize_returns_true_when_authenticated(): void
    {
        $this->actingAs($this->adminUser);
        $request = new UpdateExpenseCategoryRequest;
        $this->assertTrue($request->authorize());
    }

    // test
    public function test_update_form_request_rules_has_name_sometimes(): void
    {
        $request = new UpdateExpenseCategoryRequest;
        $rules = $request->rules();

        $this->assertArrayHasKey('name', $rules);
        $this->assertContains('sometimes', $rules['name']);
        $this->assertContains('required', $rules['name']);
        $this->assertContains('string', $rules['name']);
        $this->assertContains('max:255', $rules['name']);
    }

    // test
    public function test_update_form_request_messages_has_name_required(): void
    {
        $request = new UpdateExpenseCategoryRequest;
        $messages = $request->messages();

        $this->assertArrayHasKey('name.required', $messages);
        $this->assertStringContainsString('obrigatório', $messages['name.required']);
    }

    // test
    public function test_policy_view_any_returns_true_for_tenant_member(): void
    {
        $policy = new ExpenseCategoryPolicy;
        $this->assertTrue($policy->viewAny($this->adminUser));
    }

    // test
    public function test_policy_view_any_returns_false_without_tenant(): void
    {
        TenantManager::clearCurrentTenant();
        $policy = new ExpenseCategoryPolicy;
        $this->assertFalse($policy->viewAny($this->adminUser));
        TenantManager::setCurrentTenant($this->organization);
    }

    public function test_index_returns_paginated_list_ordered_by_name(): void
    {
        ExpenseCategory::factory()->create(['name' => 'Zzz']);
        ExpenseCategory::factory()->create(['name' => 'Aaa']);
        ExpenseCategory::factory()->create(['name' => 'Mmm']);

        $response = $this->actingAs($this->adminUser)
            ->getJson('/api/expense-categories');

        $response->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('data.0.name', 'Aaa')
            ->assertJsonPath('data.1.name', 'Mmm')
            ->assertJsonPath('data.2.name', 'Zzz');
    }

    public function test_index_includes_monthly_expenses_count(): void
    {
        $category = ExpenseCategory::factory()->create(['name' => 'Aluguel']);
        $expense1 = MonthlyExpense::factory()->withoutCategory()->create();
        $expense2 = MonthlyExpense::factory()->withoutCategory()->create();
        $category->monthlyExpenses()->attach([$expense1->id, $expense2->id]);

        $empty = ExpenseCategory::factory()->create(['name' => 'Internet']);

        $response = $this->actingAs($this->adminUser)
            ->getJson('/api/expense-categories');

        $response->assertOk();
        $data = collect($response->json('data'));

        $aluguel = $data->firstWhere('name', 'Aluguel');
        $internet = $data->firstWhere('name', 'Internet');

        $this->assertNotNull($aluguel);
        $this->assertNotNull($internet);
        $this->assertEquals(2, $aluguel['monthly_expenses_count']);
        $this->assertEquals(0, $internet['monthly_expenses_count']);
    }

    public function test_index_filters_by_search(): void
    {
        ExpenseCategory::factory()->create(['name' => 'Aluguel']);
        ExpenseCategory::factory()->create(['name' => 'Água']);
        ExpenseCategory::factory()->create(['name' => 'Internet']);

        $response = $this->actingAs($this->adminUser)
            ->getJson('/api/expense-categories?search=Alu');

        $response->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Aluguel');
    }

    public function test_index_authorization_denies_without_tenant(): void
    {
        TenantManager::clearCurrentTenant();

        $this->assertFalse($this->adminUser->can('viewAny', ExpenseCategory::class));

        TenantManager::setCurrentTenant($this->organization);
    }

    public function test_store_requires_name_returns_422(): void
    {
        $response = $this->actingAs($this->adminUser)
            ->postJson('/api/expense-categories', []);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['name']);
    }

    public function test_store_rejects_duplicate_name_returns_422(): void
    {
        ExpenseCategory::factory()->create(['name' => 'Aluguel']);

        $response = $this->actingAs($this->adminUser)
            ->postJson('/api/expense-categories', [
                'name' => 'Aluguel',
            ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['name']);
    }

    public function test_store_creates_category_returns_201(): void
    {
        $response = $this->actingAs($this->adminUser)
            ->postJson('/api/expense-categories', [
                'name' => 'Aluguel',
            ]);

        $response->assertCreated()
            ->assertJsonFragment(['name' => 'Aluguel']);

        $this->assertDatabaseHas('expense_categories', [
            'name' => 'Aluguel',
            'organization_id' => $this->organization->id,
        ]);
    }

    public function test_store_rejects_non_admin_returns_403(): void
    {
        $response = $this->actingAs($this->attendantUser)
            ->postJson('/api/expense-categories', [
                'name' => 'Aluguel',
            ]);

        $response->assertForbidden();
    }

    public function test_show_returns_category(): void
    {
        $category = ExpenseCategory::factory()->create(['name' => 'Aluguel']);

        $response = $this->actingAs($this->adminUser)
            ->getJson("/api/expense-categories/{$category->id}");

        $response->assertOk()
            ->assertJsonFragment(['name' => 'Aluguel'])
            ->assertJsonStructure(['id', 'name', 'monthly_expenses_count']);
    }

    public function test_show_loads_monthly_expenses_count(): void
    {
        $category = ExpenseCategory::factory()->create(['name' => 'Aluguel']);
        $e1 = MonthlyExpense::factory()->withoutCategory()->create();
        $e2 = MonthlyExpense::factory()->withoutCategory()->create();
        $e3 = MonthlyExpense::factory()->withoutCategory()->create();
        $category->monthlyExpenses()->attach([$e1->id, $e2->id, $e3->id]);

        $response = $this->actingAs($this->adminUser)
            ->getJson("/api/expense-categories/{$category->id}");

        $response->assertOk()
            ->assertJsonPath('monthly_expenses_count', 3);
    }

    public function test_show_authorized_for_attendant(): void
    {
        $category = ExpenseCategory::factory()->create(['name' => 'Aluguel']);

        $response = $this->actingAs($this->attendantUser)
            ->getJson("/api/expense-categories/{$category->id}");

        $response->assertOk();
    }

    public function test_show_returns_404_for_other_org(): void
    {
        $otherOrg = Organization::factory()->create();
        $otherCategory = ExpenseCategory::factory()->create([
            'organization_id' => $otherOrg->id,
        ]);

        $response = $this->actingAs($this->adminUser)
            ->getJson("/api/expense-categories/{$otherCategory->id}");

        $response->assertNotFound();
    }

    public function test_update_modifies_category(): void
    {
        $category = ExpenseCategory::factory()->create(['name' => 'Original']);

        $response = $this->actingAs($this->adminUser)
            ->putJson("/api/expense-categories/{$category->id}", [
                'name' => 'Updated',
            ]);

        $response->assertOk()
            ->assertJsonFragment(['name' => 'Updated']);

        $this->assertDatabaseHas('expense_categories', [
            'id' => $category->id,
            'name' => 'Updated',
        ]);
    }

    public function test_update_rejects_non_admin_returns_403(): void
    {
        $category = ExpenseCategory::factory()->create(['name' => 'Original']);

        $response = $this->actingAs($this->attendantUser)
            ->putJson("/api/expense-categories/{$category->id}", [
                'name' => 'Hacked',
            ]);

        $response->assertForbidden();
    }

    public function test_destroy_soft_deletes_unused_category_returns_204(): void
    {
        $category = ExpenseCategory::factory()->create(['name' => 'ToDelete']);

        $this->actingAs($this->adminUser)
            ->deleteJson("/api/expense-categories/{$category->id}")
            ->assertNoContent();

        $this->assertSoftDeleted('expense_categories', ['id' => $category->id]);
    }

    public function test_destroy_returns_422_when_linked_to_monthly_expenses(): void
    {
        $category = ExpenseCategory::factory()->create(['name' => 'InUse']);
        $expense = MonthlyExpense::factory()->withoutCategory()->create([
            'organization_id' => $this->organization->id,
        ]);
        $category->monthlyExpenses()->attach($expense->id);

        $response = $this->actingAs($this->adminUser)
            ->deleteJson("/api/expense-categories/{$category->id}");

        $response->assertUnprocessable()
            ->assertJson([
                'message' => 'Categoria possui 1 despesa vinculada. Reatribua antes de excluir.',
                'errors' => [
                    'linked_items_count' => [1],
                ],
            ])
            ->assertJsonMissingPath('errors.name');
    }

    public function test_destroy_returns_422_with_plural_message_when_multiple_expenses_linked(): void
    {
        $category = ExpenseCategory::factory()->create(['name' => 'InUse']);
        $expense1 = MonthlyExpense::factory()->withoutCategory()->create([
            'organization_id' => $this->organization->id,
        ]);
        $expense2 = MonthlyExpense::factory()->withoutCategory()->create([
            'organization_id' => $this->organization->id,
        ]);
        $category->monthlyExpenses()->attach([$expense1->id, $expense2->id]);

        $response = $this->actingAs($this->adminUser)
            ->deleteJson("/api/expense-categories/{$category->id}");

        $response->assertUnprocessable()
            ->assertJson([
                'message' => 'Categoria possui 2 despesas vinculadas. Reatribua antes de excluir.',
                'errors' => [
                    'linked_items_count' => [2],
                ],
            ]);
    }

    public function test_destroy_returns_403_for_attendant(): void
    {
        $category = ExpenseCategory::factory()->create(['name' => 'NoPerm']);

        $response = $this->actingAs($this->attendantUser)
            ->deleteJson("/api/expense-categories/{$category->id}");

        $response->assertForbidden();
    }

    public function test_list_all_returns_unpaginated_list(): void
    {
        ExpenseCategory::factory()->create(['name' => 'Zzz']);
        ExpenseCategory::factory()->create(['name' => 'Aaa']);

        $response = $this->actingAs($this->adminUser)
            ->getJson('/api/expense-categories/list/all');

        $response->assertOk()
            ->assertJsonCount(2)
            ->assertJsonStructure([['id', 'name']])
            ->assertJsonPath('0.name', 'Aaa')
            ->assertJsonPath('1.name', 'Zzz');
    }

    public function test_store_allows_recreating_soft_deleted_name(): void
    {
        $original = ExpenseCategory::factory()->create(['name' => 'Aluguel']);
        $original->delete();

        $this->assertSoftDeleted('expense_categories', ['id' => $original->id]);

        $response = $this->actingAs($this->adminUser)
            ->postJson('/api/expense-categories', [
                'name' => 'Aluguel',
            ]);

        $response->assertCreated()
            ->assertJsonFragment(['name' => 'Aluguel']);

        $this->assertEquals(2, ExpenseCategory::withTrashed()->where('name', 'Aluguel')->count());
    }

    public function test_update_allows_renaming_to_soft_deleted_name(): void
    {
        $original = ExpenseCategory::factory()->create(['name' => 'Aluguel']);
        $original->delete();

        $other = ExpenseCategory::factory()->create(['name' => 'Internet']);

        $response = $this->actingAs($this->adminUser)
            ->putJson("/api/expense-categories/{$other->id}", [
                'name' => 'Aluguel',
            ]);

        $response->assertOk()
            ->assertJsonFragment(['name' => 'Aluguel']);
    }
}
