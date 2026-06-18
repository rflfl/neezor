<?php

namespace Tests\Feature\Api;

use App\Http\Requests\StoreServiceCategoryRequest;
use App\Http\Requests\UpdateServiceCategoryRequest;
use App\Models\Organization;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\User;
use App\Policies\ServiceCategoryPolicy;
use App\Services\TenantManager;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ServiceCategoryApiTest extends TestCase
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
        $category = new ServiceCategory;
        $this->assertEquals(['name'], $category->getFillable());
    }

    // test
    public function test_has_expected_casts(): void
    {
        $category = new ServiceCategory;
        $casts = $category->getCasts();
        $this->assertArrayHasKey('id', $casts);
        $this->assertArrayHasKey('deleted_at', $casts);
        $this->assertCount(2, $casts);
    }

    // test
    public function test_services_relation_is_belongs_to_many(): void
    {
        $category = new ServiceCategory;
        $this->assertInstanceOf(BelongsToMany::class, $category->services());
    }

    // test
    public function test_create_scopes_to_current_tenant(): void
    {
        $category = ServiceCategory::create(['name' => 'Cabelo']);

        $this->assertDatabaseHas('service_categories', [
            'id' => $category->id,
            'name' => 'Cabelo',
            'organization_id' => $this->organization->id,
        ]);
    }

    // test
    public function test_global_scope_filters_cross_tenant_records(): void
    {
        ServiceCategory::create(['name' => 'Our Category']);

        $otherOrg = Organization::factory()->create();
        $otherCategory = new ServiceCategory;
        $otherCategory->organization_id = $otherOrg->id;
        $otherCategory->name = 'Other Category';
        $otherCategory->save();

        $categories = ServiceCategory::all();

        $this->assertCount(1, $categories);
        $this->assertEquals('Our Category', $categories->first()->name);
    }

    // test
    public function test_policy_admin_can_create(): void
    {
        $policy = new ServiceCategoryPolicy;
        $this->assertTrue($policy->create($this->adminUser));
    }

    // test
    public function test_policy_attendant_cannot_create(): void
    {
        $policy = new ServiceCategoryPolicy;
        $this->assertFalse($policy->create($this->attendantUser));
    }

    // test
    public function test_factory_creates_service_category_without_manual_organization_id(): void
    {
        $category = ServiceCategory::factory()->create();

        $this->assertNotNull($category->name);
        $this->assertDatabaseHas('service_categories', [
            'id' => $category->id,
            'name' => $category->name,
            'organization_id' => $this->organization->id,
        ]);
    }

    // test
    public function test_factory_global_scope_isolates_tenant(): void
    {
        ServiceCategory::factory()->create(['name' => 'Tenant A Category']);

        $otherOrg = Organization::factory()->create();
        TenantManager::setCurrentTenant($otherOrg);
        ServiceCategory::factory()->create(['name' => 'Tenant B Category']);

        TenantManager::setCurrentTenant($this->organization);
        $categories = ServiceCategory::all();

        $this->assertCount(1, $categories);
        $this->assertEquals('Tenant A Category', $categories->first()->name);
    }

    // test
    public function test_policy_admin_can_update(): void
    {
        $policy = new ServiceCategoryPolicy;
        $category = ServiceCategory::factory()->create();
        $this->assertTrue($policy->update($this->adminUser, $category));
    }

    // test
    public function test_policy_attendant_cannot_update(): void
    {
        $policy = new ServiceCategoryPolicy;
        $category = ServiceCategory::factory()->create();
        $this->assertFalse($policy->update($this->attendantUser, $category));
    }

    // test
    public function test_policy_admin_can_delete(): void
    {
        $policy = new ServiceCategoryPolicy;
        $category = ServiceCategory::factory()->create();
        $this->assertTrue($policy->delete($this->adminUser, $category));
    }

    // test
    public function test_policy_attendant_cannot_delete(): void
    {
        $policy = new ServiceCategoryPolicy;
        $category = ServiceCategory::factory()->create();
        $this->assertFalse($policy->delete($this->attendantUser, $category));
    }

    // test
    public function test_policy_admin_can_view_own_tenant_category(): void
    {
        $policy = new ServiceCategoryPolicy;
        $category = ServiceCategory::factory()->create();
        $this->assertTrue($policy->view($this->adminUser, $category));
    }

    // test
    public function test_policy_cross_tenant_user_cannot_view(): void
    {
        $policy = new ServiceCategoryPolicy;

        $otherOrg = Organization::factory()->create();
        $otherUser = User::factory()->for($otherOrg, 'currentOrganization')->create();
        $otherUser->organizations()->attach($otherOrg->id, ['role' => 'admin']);
        $otherUser->update(['current_organization_id' => $otherOrg->id]);

        $category = ServiceCategory::factory()->create();

        $this->assertFalse($policy->view($otherUser, $category));
    }

    // test
    public function test_store_form_request_authorize_returns_true_when_authenticated(): void
    {
        $this->actingAs($this->adminUser);
        $request = new StoreServiceCategoryRequest;
        $this->assertTrue($request->authorize());
    }

    // test
    public function test_store_form_request_rules_has_name_required(): void
    {
        $request = new StoreServiceCategoryRequest;
        $rules = $request->rules();

        $this->assertArrayHasKey('name', $rules);
        $this->assertContains('required', $rules['name']);
        $this->assertContains('string', $rules['name']);
        $this->assertContains('max:255', $rules['name']);
    }

    // test
    public function test_store_form_request_messages_has_name_required(): void
    {
        $request = new StoreServiceCategoryRequest;
        $messages = $request->messages();

        $this->assertArrayHasKey('name.required', $messages);
        $this->assertStringContainsString('obrigatório', $messages['name.required']);
    }

    // test
    public function test_update_form_request_authorize_returns_true_when_authenticated(): void
    {
        $this->actingAs($this->adminUser);
        $request = new UpdateServiceCategoryRequest;
        $this->assertTrue($request->authorize());
    }

    // test
    public function test_update_form_request_rules_has_name_sometimes(): void
    {
        $request = new UpdateServiceCategoryRequest;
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
        $request = new UpdateServiceCategoryRequest;
        $messages = $request->messages();

        $this->assertArrayHasKey('name.required', $messages);
        $this->assertStringContainsString('obrigatório', $messages['name.required']);
    }

    // test
    public function test_policy_view_any_returns_true_for_tenant_member(): void
    {
        $policy = new ServiceCategoryPolicy;
        $this->assertTrue($policy->viewAny($this->adminUser));
    }

    // test
    public function test_policy_view_any_returns_false_without_tenant(): void
    {
        TenantManager::clearCurrentTenant();
        $policy = new ServiceCategoryPolicy;
        $this->assertFalse($policy->viewAny($this->adminUser));
        TenantManager::setCurrentTenant($this->organization);
    }

    public function test_index_returns_paginated_list_ordered_by_name(): void
    {
        ServiceCategory::factory()->create(['name' => 'Zzz']);
        ServiceCategory::factory()->create(['name' => 'Aaa']);
        ServiceCategory::factory()->create(['name' => 'Mmm']);

        $response = $this->actingAs($this->adminUser)
            ->getJson('/api/service-categories');

        $response->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('data.0.name', 'Aaa')
            ->assertJsonPath('data.1.name', 'Mmm')
            ->assertJsonPath('data.2.name', 'Zzz');
    }

    public function test_index_includes_services_count(): void
    {
        $category = ServiceCategory::factory()->create(['name' => 'Cabelo']);
        $service1 = Service::factory()->withoutCategory()->create();
        $service2 = Service::factory()->withoutCategory()->create();
        $category->services()->attach([$service1->id, $service2->id]);

        $empty = ServiceCategory::factory()->create(['name' => 'Unhas']);

        $response = $this->actingAs($this->adminUser)
            ->getJson('/api/service-categories');

        $response->assertOk();
        $data = collect($response->json('data'));

        $cabelo = $data->firstWhere('name', 'Cabelo');
        $unhas = $data->firstWhere('name', 'Unhas');

        $this->assertNotNull($cabelo);
        $this->assertNotNull($unhas);
        $this->assertEquals(2, $cabelo['services_count']);
        $this->assertEquals(0, $unhas['services_count']);
    }

    public function test_index_filters_by_search(): void
    {
        ServiceCategory::factory()->create(['name' => 'Cabelo']);
        ServiceCategory::factory()->create(['name' => 'Corte']);
        ServiceCategory::factory()->create(['name' => 'Unhas']);

        $response = $this->actingAs($this->adminUser)
            ->getJson('/api/service-categories?search=Ca');

        $response->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Cabelo');
    }

    public function test_index_authorization_denies_without_tenant(): void
    {
        TenantManager::clearCurrentTenant();

        $this->assertFalse($this->adminUser->can('viewAny', ServiceCategory::class));

        TenantManager::setCurrentTenant($this->organization);
    }

    public function test_store_requires_name_returns_422(): void
    {
        $response = $this->actingAs($this->adminUser)
            ->postJson('/api/service-categories', []);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['name']);
    }

    public function test_store_rejects_duplicate_name_returns_422(): void
    {
        ServiceCategory::factory()->create(['name' => 'Cabelo']);

        $response = $this->actingAs($this->adminUser)
            ->postJson('/api/service-categories', [
                'name' => 'Cabelo',
            ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['name']);
    }

    public function test_store_creates_category_returns_201(): void
    {
        $response = $this->actingAs($this->adminUser)
            ->postJson('/api/service-categories', [
                'name' => 'Cabelo',
            ]);

        $response->assertCreated()
            ->assertJsonFragment(['name' => 'Cabelo']);

        $this->assertDatabaseHas('service_categories', [
            'name' => 'Cabelo',
            'organization_id' => $this->organization->id,
        ]);
    }

    public function test_store_rejects_non_admin_returns_403(): void
    {
        $response = $this->actingAs($this->attendantUser)
            ->postJson('/api/service-categories', [
                'name' => 'Cabelo',
            ]);

        $response->assertForbidden();
    }

    public function test_show_returns_category(): void
    {
        $category = ServiceCategory::factory()->create(['name' => 'Cabelo']);

        $response = $this->actingAs($this->adminUser)
            ->getJson("/api/service-categories/{$category->id}");

        $response->assertOk()
            ->assertJsonFragment(['name' => 'Cabelo'])
            ->assertJsonStructure(['id', 'name', 'services_count']);
    }

    public function test_show_loads_services_count(): void
    {
        $category = ServiceCategory::factory()->create(['name' => 'Cabelo']);
        $s1 = Service::factory()->withoutCategory()->create();
        $s2 = Service::factory()->withoutCategory()->create();
        $category->services()->attach([$s1->id, $s2->id]);

        $response = $this->actingAs($this->adminUser)
            ->getJson("/api/service-categories/{$category->id}");

        $response->assertOk()
            ->assertJsonPath('services_count', 2);
    }

    public function test_show_authorized_for_attendant(): void
    {
        $category = ServiceCategory::factory()->create(['name' => 'Cabelo']);

        $response = $this->actingAs($this->attendantUser)
            ->getJson("/api/service-categories/{$category->id}");

        $response->assertOk();
    }

    public function test_show_returns_404_for_other_org(): void
    {
        $otherOrg = Organization::factory()->create();
        $otherCategory = ServiceCategory::factory()->create([
            'organization_id' => $otherOrg->id,
        ]);

        $response = $this->actingAs($this->adminUser)
            ->getJson("/api/service-categories/{$otherCategory->id}");

        $response->assertNotFound();
    }

    public function test_update_modifies_category(): void
    {
        $category = ServiceCategory::factory()->create(['name' => 'Original']);

        $response = $this->actingAs($this->adminUser)
            ->putJson("/api/service-categories/{$category->id}", [
                'name' => 'Updated',
            ]);

        $response->assertOk()
            ->assertJsonFragment(['name' => 'Updated']);

        $this->assertDatabaseHas('service_categories', [
            'id' => $category->id,
            'name' => 'Updated',
        ]);
    }

    public function test_update_rejects_non_admin_returns_403(): void
    {
        $category = ServiceCategory::factory()->create(['name' => 'Original']);

        $response = $this->actingAs($this->attendantUser)
            ->putJson("/api/service-categories/{$category->id}", [
                'name' => 'Hacked',
            ]);

        $response->assertForbidden();
    }

    public function test_destroy_soft_deletes_unused_category_returns_204(): void
    {
        $category = ServiceCategory::factory()->create(['name' => 'ToDelete']);

        $this->actingAs($this->adminUser)
            ->deleteJson("/api/service-categories/{$category->id}")
            ->assertNoContent();

        $this->assertSoftDeleted('service_categories', ['id' => $category->id]);
    }

    public function test_destroy_returns_422_when_linked_to_services(): void
    {
        $category = ServiceCategory::factory()->create(['name' => 'InUse']);
        $service = Service::factory()->withoutCategory()->create([
            'organization_id' => $this->organization->id,
        ]);
        $category->services()->attach($service->id);

        $response = $this->actingAs($this->adminUser)
            ->deleteJson("/api/service-categories/{$category->id}");

        $response->assertUnprocessable()
            ->assertJson([
                'message' => 'Categoria possui 1 serviço vinculado. Reatribua antes de excluir.',
                'errors' => [
                    'linked_items_count' => [1],
                ],
            ])
            ->assertJsonMissingPath('errors.name');
    }

    public function test_destroy_returns_422_with_plural_message_when_multiple_services_linked(): void
    {
        $category = ServiceCategory::factory()->create(['name' => 'InUse']);
        $service1 = Service::factory()->withoutCategory()->create([
            'organization_id' => $this->organization->id,
        ]);
        $service2 = Service::factory()->withoutCategory()->create([
            'organization_id' => $this->organization->id,
        ]);
        $category->services()->attach([$service1->id, $service2->id]);

        $response = $this->actingAs($this->adminUser)
            ->deleteJson("/api/service-categories/{$category->id}");

        $response->assertUnprocessable()
            ->assertJson([
                'message' => 'Categoria possui 2 serviços vinculados. Reatribua antes de excluir.',
                'errors' => [
                    'linked_items_count' => [2],
                ],
            ]);
    }

    public function test_destroy_returns_403_for_attendant(): void
    {
        $category = ServiceCategory::factory()->create(['name' => 'NoPerm']);

        $response = $this->actingAs($this->attendantUser)
            ->deleteJson("/api/service-categories/{$category->id}");

        $response->assertForbidden();
    }

    public function test_list_all_returns_unpaginated_list(): void
    {
        ServiceCategory::factory()->create(['name' => 'Zzz']);
        ServiceCategory::factory()->create(['name' => 'Aaa']);

        $response = $this->actingAs($this->adminUser)
            ->getJson('/api/service-categories/list/all');

        $response->assertOk()
            ->assertJsonCount(2)
            ->assertJsonStructure([['id', 'name']])
            ->assertJsonPath('0.name', 'Aaa')
            ->assertJsonPath('1.name', 'Zzz');
    }

    public function test_store_allows_recreating_soft_deleted_name(): void
    {
        $original = ServiceCategory::factory()->create(['name' => 'Cabelo']);
        $original->delete();

        $this->assertSoftDeleted('service_categories', ['id' => $original->id]);

        $response = $this->actingAs($this->adminUser)
            ->postJson('/api/service-categories', [
                'name' => 'Cabelo',
            ]);

        $response->assertCreated()
            ->assertJsonFragment(['name' => 'Cabelo']);

        $this->assertEquals(2, ServiceCategory::withTrashed()->where('name', 'Cabelo')->count());
    }

    public function test_update_allows_renaming_to_soft_deleted_name(): void
    {
        $original = ServiceCategory::factory()->create(['name' => 'Cabelo']);
        $original->delete();

        $other = ServiceCategory::factory()->create(['name' => 'Corte']);

        $response = $this->actingAs($this->adminUser)
            ->putJson("/api/service-categories/{$other->id}", [
                'name' => 'Cabelo',
            ]);

        $response->assertOk()
            ->assertJsonFragment(['name' => 'Cabelo']);
    }
}
