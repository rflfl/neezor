<?php

namespace Tests\Feature\Api;

use App\Models\Organization;
use App\Models\Plan;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\User;
use App\Services\TenantManager;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SeedsBasicPlan;
use Tests\TestCase;

class ServiceApiTest extends TestCase
{
    use RefreshDatabase;
    use SeedsBasicPlan;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
    }

    // test
    public function test_lists_services_for_authenticated_user()
    {
        Service::factory()->count(3)->create();
        $otherOrg = Organization::factory()->create();
        Service::factory()->create(['organization_id' => $otherOrg->id]);

        $response = $this->actingAs($this->user)
            ->getJson('/api/services');

        $response->assertOk()
            ->assertJsonCount(3, 'data');
    }

    // test
    public function test_creates_a_service_with_valid_percentages()
    {
        $data = [
            'name' => 'Corte Feminino',
            'category' => 'Cabelo',
            'duration_minutes' => 60,
            'price' => 80.00,
            'professional_percentage' => 40,
            'salon_percentage' => 60,
        ];

        $response = $this->actingAs($this->user)
            ->postJson('/api/services', $data);

        $response->assertCreated()
            ->assertJsonFragment(['name' => 'Corte Feminino']);

        $this->assertDatabaseHas('services', [
            'name' => 'Corte Feminino',
        ]);
    }

    // test
    public function test_rejects_service_when_percentages_do_not_sum_to_100()
    {
        $data = [
            'name' => 'Corte',
            'duration_minutes' => 30,
            'price' => 50,
            'professional_percentage' => 30,
            'salon_percentage' => 60,
        ];

        $response = $this->actingAs($this->user)
            ->postJson('/api/services', $data);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['salon_percentage']);
    }

    // test
    public function test_rejects_service_with_invalid_duration()
    {
        $response = $this->actingAs($this->user)
            ->postJson('/api/services', [
                'name' => 'Corte',
                'duration_minutes' => 3,
                'price' => 50,
                'professional_percentage' => 50,
                'salon_percentage' => 50,
            ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['duration_minutes']);
    }

    // test
    public function test_updates_a_service()
    {
        $service = Service::factory()->create([
            'professional_percentage' => 40,
            'salon_percentage' => 60,
        ]);

        $response = $this->actingAs($this->user)
            ->putJson("/api/services/{$service->id}", [
                'name' => 'Corte Premium',
                'price' => 100,
            ]);

        $response->assertOk()
            ->assertJsonFragment(['name' => 'Corte Premium', 'price' => '100.00']);
    }

    // test
    public function test_rejects_update_when_new_percentages_do_not_sum_to_100()
    {
        $service = Service::factory()->create([
            'professional_percentage' => 40,
            'salon_percentage' => 60,
        ]);

        $response = $this->actingAs($this->user)
            ->putJson("/api/services/{$service->id}", [
                'professional_percentage' => 30,
                'salon_percentage' => 50,
            ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['salon_percentage']);
    }

    // test
    public function test_deletes_a_service()
    {
        $service = Service::factory()->create();

        $this->actingAs($this->user)
            ->deleteJson("/api/services/{$service->id}")
            ->assertNoContent();

        $this->assertSoftDeleted('services', ['id' => $service->id]);
    }

    // test
    public function test_filters_services_by_category()
    {
        $cabelo = ServiceCategory::factory()->create(['name' => 'Cabelo']);
        $unhas = ServiceCategory::factory()->create(['name' => 'Unhas']);

        $cabeloService = Service::factory()->withoutCategory()->create();
        $cabeloService->categories()->attach($cabelo->id);

        $unhasService = Service::factory()->withoutCategory()->create();
        $unhasService->categories()->attach($unhas->id);

        $response = $this->actingAs($this->user)
            ->getJson('/api/services?category_ids[]='.$cabelo->id);

        $response->assertOk();
        $this->assertCount(1, $response->json('data'));
    }

    // test
    public function test_filter_by_category_ids(): void
    {
        $cat1 = ServiceCategory::factory()->create(['name' => 'Cabelo']);
        $cat2 = ServiceCategory::factory()->create(['name' => 'Barba']);

        $service1 = Service::factory()->withoutCategory()->create();
        $service1->categories()->attach($cat1->id);

        $service2 = Service::factory()->withoutCategory()->create();
        $service2->categories()->attach($cat2->id);

        $service3 = Service::factory()->withoutCategory()->create();
        $service3->categories()->attach([$cat1->id, $cat2->id]);

        $response = $this->actingAs($this->user)
            ->getJson('/api/services?category_ids[]='.$cat1->id);

        $response->assertOk();
        $data = $response->json('data');
        $this->assertCount(2, $data);
    }

    // test
    public function test_lists_categories()
    {
        ServiceCategory::factory()->create(['name' => 'Cabelo']);
        ServiceCategory::factory()->create(['name' => 'Unhas']);

        $response = $this->actingAs($this->user)
            ->getJson('/api/services/categories');

        $response->assertOk();
        $categories = $response->json();
        $this->assertContains('Cabelo', $categories);
        $this->assertContains('Unhas', $categories);
    }

    // test
    public function test_categories_relation_is_belongs_to_many(): void
    {
        $service = Service::factory()->create();
        $this->assertInstanceOf(BelongsToMany::class, $service->categories());
    }

    // test
    public function test_categories_relation_starts_empty(): void
    {
        $service = Service::factory()->withoutCategory()->create();
        $this->assertCount(0, $service->categories()->get());
    }

    // test
    public function test_categories_attach_works(): void
    {
        $service = Service::factory()->withoutCategory()->create();
        $category = ServiceCategory::factory()->create();
        $service->categories()->attach($category->id);

        $this->assertCount(1, $service->categories()->get());
        $this->assertEquals($category->id, $service->categories()->first()->id);
    }

    // test
    public function test_categories_sync_replaces_prior_links(): void
    {
        $service = Service::factory()->withoutCategory()->create();
        $cat1 = ServiceCategory::factory()->create();
        $cat2 = ServiceCategory::factory()->create();
        $cat3 = ServiceCategory::factory()->create();

        $service->categories()->attach($cat1->id);
        $service->categories()->sync([$cat2->id, $cat3->id]);

        $cids = $service->categories()->pluck('service_categories.id')->sort()->values()->toArray();
        $this->assertEquals([$cat2->id, $cat3->id], $cids);
    }

    // test
    public function test_categories_load_returns_id_and_name(): void
    {
        $service = Service::factory()->withoutCategory()->create();
        $category = ServiceCategory::factory()->create(['name' => 'Cabelo']);
        $service->categories()->attach($category->id);

        $service->load('categories');
        $this->assertCount(1, $service->categories);
        $this->assertArrayHasKey('id', $service->categories->first()->toArray());
        $this->assertArrayHasKey('name', $service->categories->first()->toArray());
        $this->assertEquals('Cabelo', $service->categories->first()->name);
    }

    // test
    public function test_creates_service_with_category_ids(): void
    {
        $category1 = ServiceCategory::factory()->create(['name' => 'Cabelo']);
        $category2 = ServiceCategory::factory()->create(['name' => 'Barba']);

        $response = $this->actingAs($this->user)
            ->postJson('/api/services', [
                'name' => 'Corte',
                'duration_minutes' => 30,
                'price' => 50,
                'professional_percentage' => 50,
                'salon_percentage' => 50,
                'category_ids' => [$category1->id, $category2->id],
            ]);

        $response->assertCreated()
            ->assertJsonFragment(['name' => 'Corte']);

        $serviceId = $response->json('id');
        $this->assertDatabaseHas('service_category_service', [
            'service_id' => $serviceId,
            'service_category_id' => $category1->id,
        ]);
        $this->assertDatabaseHas('service_category_service', [
            'service_id' => $serviceId,
            'service_category_id' => $category2->id,
        ]);

        $response->assertJsonStructure(['categories']);
        $this->assertCount(2, $response->json('categories'));
    }

    // test
    public function test_rejects_invalid_category_id_on_service_create(): void
    {
        $response = $this->actingAs($this->user)
            ->postJson('/api/services', [
                'name' => 'Corte',
                'duration_minutes' => 30,
                'price' => 50,
                'professional_percentage' => 50,
                'salon_percentage' => 50,
                'category_ids' => [999],
            ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['category_ids.0']);
    }

    // test
    public function test_rejects_cross_tenant_category_id_on_service_create(): void
    {
        $otherOrg = Organization::factory()->create();
        $otherCategory = ServiceCategory::factory()->create(['organization_id' => $otherOrg->id]);

        $response = $this->actingAs($this->user)
            ->postJson('/api/services', [
                'name' => 'Corte',
                'duration_minutes' => 30,
                'price' => 50,
                'professional_percentage' => 50,
                'salon_percentage' => 50,
                'category_ids' => [$otherCategory->id],
            ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['category_ids.0']);
    }

    // test
    public function test_updates_service_category_ids(): void
    {
        $service = Service::factory()->create([
            'professional_percentage' => 50,
            'salon_percentage' => 50,
        ]);
        $cat1 = ServiceCategory::factory()->create();
        $cat2 = ServiceCategory::factory()->create();
        $cat3 = ServiceCategory::factory()->create();

        $service->categories()->attach($cat1->id);

        $response = $this->actingAs($this->user)
            ->putJson("/api/services/{$service->id}", [
                'category_ids' => [$cat2->id, $cat3->id],
            ]);

        $response->assertOk();

        $cids = $service->categories()->pluck('service_categories.id')->sort()->values()->toArray();
        $this->assertEquals([$cat2->id, $cat3->id], $cids);

        $this->assertCount(2, $response->json('categories'));
    }

    // test
    public function test_service_category_ids_defaults_to_empty_on_create(): void
    {
        $response = $this->actingAs($this->user)
            ->postJson('/api/services', [
                'name' => 'Corte',
                'duration_minutes' => 30,
                'price' => 50,
                'professional_percentage' => 50,
                'salon_percentage' => 50,
            ]);

        $response->assertCreated();
        $serviceId = $response->json('id');
        $this->assertCount(0, Service::find($serviceId)->categories);
    }

    // test
    public function test_categories_endpoint_sources_from_service_categories(): void
    {
        ServiceCategory::factory()->create(['name' => 'Cabelo']);
        ServiceCategory::factory()->create(['name' => 'Estética']);
        ServiceCategory::factory()->create(['name' => 'Barba']);

        Service::factory()->create(['category' => 'OldCategory']);

        $response = $this->actingAs($this->user)
            ->getJson('/api/services/categories');

        $response->assertOk();
        $categories = $response->json();
        $this->assertContains('Cabelo', $categories);
        $this->assertContains('Estética', $categories);
        $this->assertNotContains('OldCategory', $categories);
    }

    // test
    public function test_index_eager_loads_categories_payload(): void
    {
        $cabelo = ServiceCategory::factory()->create(['name' => 'Cabelo']);
        $service = Service::factory()->withoutCategory()->create();
        $service->categories()->attach($cabelo->id);

        $response = $this->actingAs($this->user)
            ->getJson('/api/services');

        $response->assertOk();
        $first = collect($response->json('data'))->firstWhere('id', $service->id);
        $this->assertNotNull($first, 'Service should be present in index payload');
        $this->assertArrayHasKey('categories', $first);
        $this->assertCount(1, $first['categories']);
        $this->assertEquals('Cabelo', $first['categories'][0]['name']);
    }

    // test
    public function test_rejects_null_category_ids_on_update(): void
    {
        $service = Service::factory()->create([
            'professional_percentage' => 50,
            'salon_percentage' => 50,
        ]);
        $category = ServiceCategory::factory()->create();
        $service->categories()->attach($category->id);

        $response = $this->actingAs($this->user)
            ->putJson("/api/services/{$service->id}", [
                'category_ids' => null,
            ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['category_ids']);

        $this->assertTrue($service->categories()->where('service_categories.id', $category->id)->exists(), 'Existing categories must not be detached by null');
    }

    // --- Cap enforcement (task_09) ---

    private function seedBasicPlanWithCap(int $maxServices): Plan
    {
        return $this->seedBasicPlanWithCapForKey($maxServices, 'max_services');
    }

    // test
    public function test_create_returns_cap_exceeded_422_when_at_max_services()
    {
        $this->seedBasicPlanWithCap(1);
        Service::factory()->create(['organization_id' => $this->organization->id]);

        $response = $this->actingAs($this->user)
            ->postJson('/api/services', [
                'name' => 'Second Service',
                'duration_minutes' => 30,
                'price' => 50,
                'professional_percentage' => 50,
                'salon_percentage' => 50,
            ]);

        $response->assertStatus(422)
            ->assertJsonFragment([
                'error' => 'plan_limit_exceeded',
                'resource' => 'services',
                'limit' => 1,
                'used' => 1,
            ]);

        $this->assertDatabaseCount('services', 1);
    }

    // test
    public function test_super_admin_bypasses_service_cap()
    {
        $this->seedBasicPlanWithCap(0);

        $superAdmin = User::factory()->superAdmin()->create();
        TenantManager::clearCurrentTenant();

        $response = $this->actingAs($superAdmin)
            ->postJson('/api/services', [
                'name' => 'Super Admin Service',
                'duration_minutes' => 30,
                'price' => 50,
                'professional_percentage' => 50,
                'salon_percentage' => 50,
            ]);

        $response->assertCreated()
            ->assertJsonFragment(['name' => 'Super Admin Service']);
    }

    // test
    public function test_soft_deleted_services_do_not_count_toward_cap()
    {
        $this->seedBasicPlanWithCap(1);
        $softDeleted = Service::factory()->create(['organization_id' => $this->organization->id]);
        $softDeleted->delete();

        $response = $this->actingAs($this->user)
            ->postJson('/api/services', [
                'name' => 'New Service',
                'duration_minutes' => 30,
                'price' => 50,
                'professional_percentage' => 50,
                'salon_percentage' => 50,
            ]);

        $response->assertCreated()
            ->assertJsonFragment(['name' => 'New Service']);
    }

    // test
    public function test_create_response_shape_is_unchanged_below_cap()
    {
        $this->seedBasicPlanWithCap(10);

        $response = $this->actingAs($this->user)
            ->postJson('/api/services', [
                'name' => 'Corte Feminino',
                'duration_minutes' => 60,
                'price' => 80.00,
                'professional_percentage' => 40,
                'salon_percentage' => 60,
            ]);

        $response->assertCreated()
            ->assertJsonStructure([
                'id',
                'name',
                'duration_minutes',
                'price',
                'professional_percentage',
                'salon_percentage',
                'organization_id',
                'created_at',
                'updated_at',
            ])
            ->assertJsonFragment(['name' => 'Corte Feminino'])
            ->assertJsonFragment(['organization_id' => $this->organization->id]);
    }

    // test
    public function test_cross_field_percentage_check_runs_before_cap_check()
    {
        $this->seedBasicPlanWithCap(1);
        Service::factory()->create(['organization_id' => $this->organization->id]);

        $response = $this->actingAs($this->user)
            ->postJson('/api/services', [
                'name' => 'Bad Percentages',
                'duration_minutes' => 30,
                'price' => 50,
                'professional_percentage' => 30,
                'salon_percentage' => 60,
            ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['salon_percentage']);

        $this->assertDatabaseCount('services', 1);
    }
}
