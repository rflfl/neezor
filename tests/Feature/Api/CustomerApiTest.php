<?php

namespace Tests\Feature\Api;

use App\Models\Customer;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Services\TenantManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CustomerApiTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
    }

    // test
    public function test_lists_customers_for_authenticated_user()
    {
        Customer::factory()->count(3)->create();
        $otherOrg = Organization::factory()->create();
        Customer::factory()->create(['organization_id' => $otherOrg->id]);

        $response = $this->actingAs($this->user)
            ->getJson('/api/customers');

        $response->assertOk()
            ->assertJsonCount(3, 'data');
    }

    // test
    public function test_requires_authentication()
    {
        $this->getJson('/api/customers')->assertUnauthorized();
    }

    // test
    public function test_creates_a_customer()
    {
        $data = [
            'name' => 'Maria Silva',
            'phone' => '11999998888',
            'email' => 'maria@example.com',
            'birth_date' => '1990-05-15',
            'notes' => 'Cliente VIP',
        ];

        $response = $this->actingAs($this->user)
            ->postJson('/api/customers', $data);

        $response->assertCreated()
            ->assertJsonFragment(['name' => 'Maria Silva']);

        $this->assertDatabaseHas('customers', [
            'name' => 'Maria Silva',
            'phone' => '11999998888',
        ]);
    }

    // test
    public function test_requires_name_and_phone_to_create()
    {
        $response = $this->actingAs($this->user)
            ->postJson('/api/customers', []);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'phone']);
    }

    // test
    public function test_shows_a_customer()
    {
        $customer = Customer::factory()->create();

        $response = $this->actingAs($this->user)
            ->getJson("/api/customers/{$customer->id}");

        $response->assertOk()
            ->assertJsonFragment(['name' => $customer->name]);
    }

    // test
    public function test_prevents_showing_other_users_customers()
    {
        $otherOrg = Organization::factory()->create();
        $otherCustomer = Customer::factory()->create(['organization_id' => $otherOrg->id]);

        $this->actingAs($this->user)
            ->getJson("/api/customers/{$otherCustomer->id}")
            ->assertNotFound();
    }

    // test
    public function test_updates_a_customer()
    {
        $customer = Customer::factory()->create();

        $response = $this->actingAs($this->user)
            ->putJson("/api/customers/{$customer->id}", [
                'name' => 'Maria Souza',
                'phone' => '11888887777',
            ]);

        $response->assertOk()
            ->assertJsonFragment(['name' => 'Maria Souza']);

        $this->assertDatabaseHas('customers', [
            'id' => $customer->id,
            'name' => 'Maria Souza',
        ]);
    }

    // test
    public function test_deletes_a_customer()
    {
        $customer = Customer::factory()->create();

        $this->actingAs($this->user)
            ->deleteJson("/api/customers/{$customer->id}")
            ->assertNoContent();

        $this->assertSoftDeleted('customers', ['id' => $customer->id]);
    }

    // test
    public function test_searches_customers_by_name()
    {
        Customer::factory()->create(['name' => 'Ana Paula']);
        Customer::factory()->create(['name' => 'Carlos']);

        $response = $this->actingAs($this->user)
            ->getJson('/api/customers?search=Ana');

        $response->assertOk();
        $names = collect($response->json('data'))->pluck('name');
        $this->assertContains('Ana Paula', $names->toArray());
        $this->assertNotContains('Carlos', $names->toArray());
    }

    // test
    public function test_filters_customers_by_active_status()
    {
        Customer::factory()->create(['active' => true]);
        Customer::factory()->create(['active' => false]);

        $response = $this->actingAs($this->user)
            ->getJson('/api/customers?active=1');

        $response->assertOk();
        $this->assertCount(1, $response->json('data'));
    }

    // --- Cap enforcement (task_07) ---

    private function seedBasicPlanWithCap(int $maxCustomers): Plan
    {
        $plan = Plan::firstOrCreate(
            ['slug' => 'basic'],
            [
                'name' => 'Basic',
                'price_cents' => 7900,
                'currency' => 'BRL',
                'description' => 'Plano básico',
                'is_active' => true,
                'archived_at' => null,
                'features' => [
                    'max_customers' => $maxCustomers,
                    'max_professionals' => 5,
                    'max_users' => 3,
                    'max_services' => 20,
                ],
                'trial_days' => 14,
            ],
        );

        $plan->update(['features' => [
            'max_customers' => $maxCustomers,
            'max_professionals' => 5,
            'max_users' => 3,
            'max_services' => 20,
        ]]);

        Subscription::factory()->create([
            'organization_id' => $this->organization->id,
            'plan_id' => $plan->id,
            'status' => 'active',
        ]);

        return $plan;
    }

    // test
    public function test_create_returns_cap_exceeded_422_when_at_max_customers()
    {
        $this->seedBasicPlanWithCap(2);
        Customer::factory()->count(2)->create(['organization_id' => $this->organization->id]);

        $response = $this->actingAs($this->user)
            ->postJson('/api/customers', [
                'name' => 'Third Customer',
                'phone' => '11999998889',
            ]);

        $response->assertStatus(422)
            ->assertJsonFragment([
                'error' => 'plan_limit_exceeded',
                'resource' => 'customers',
                'limit' => 2,
                'used' => 2,
            ]);

        $this->assertDatabaseCount('customers', 2);
    }

    // test
    public function test_super_admin_bypasses_customer_cap()
    {
        $this->seedBasicPlanWithCap(0);

        $superAdmin = User::factory()->superAdmin()->create();
        TenantManager::clearCurrentTenant();

        $response = $this->actingAs($superAdmin)
            ->postJson('/api/customers', [
                'name' => 'Super Admin Customer',
                'phone' => '11999997777',
            ]);

        $response->assertCreated()
            ->assertJsonFragment(['name' => 'Super Admin Customer']);
    }

    // test
    public function test_soft_deleted_customers_do_not_count_toward_cap()
    {
        $this->seedBasicPlanWithCap(2);
        $softDeleted = Customer::factory()->count(2)->create(['organization_id' => $this->organization->id]);
        $softDeleted->each->delete();

        $response = $this->actingAs($this->user)
            ->postJson('/api/customers', [
                'name' => 'Third Customer',
                'phone' => '11999996666',
            ]);

        $response->assertCreated()
            ->assertJsonFragment(['name' => 'Third Customer']);
    }

    // test
    public function test_create_response_shape_is_unchanged_below_cap()
    {
        $this->seedBasicPlanWithCap(10);

        $data = [
            'name' => 'Maria Silva',
            'phone' => '11999998888',
            'email' => 'maria@example.com',
            'birth_date' => '1990-05-15',
            'notes' => 'Cliente VIP',
        ];

        $response = $this->actingAs($this->user)
            ->postJson('/api/customers', $data);

        $response->assertCreated()
            ->assertJsonStructure([
                'id',
                'name',
                'phone',
                'email',
                'birth_date',
                'notes',
                'organization_id',
                'created_at',
                'updated_at',
            ])
            ->assertJsonFragment(['name' => 'Maria Silva'])
            ->assertJsonFragment(['organization_id' => $this->organization->id]);
    }

    // --- Cap-exceeded: single count query + same-snapshot response (issue_002) ---

    // test
    public function test_cap_exceeded_post_issues_single_count_query_on_customers_table()
    {
        $this->seedBasicPlanWithCap(1);
        Customer::factory()->create(['organization_id' => $this->organization->id]);

        $this->actingAs($this->user);

        DB::enableQueryLog();
        DB::flushQueryLog();

        $response = $this->postJson('/api/customers', [
            'name' => 'Overflow Customer',
            'phone' => '11999995555',
        ]);

        $countQueries = collect(DB::getQueryLog())
            ->filter(fn ($q) => preg_match('/count\(\*\)\s+(as\s+"aggregate"\s+)?from\s+"?customers"?/i', $q['query']) === 1)
            ->count();

        $response->assertStatus(422)
            ->assertJsonFragment([
                'error' => 'plan_limit_exceeded',
                'resource' => 'customers',
                'limit' => 1,
                'used' => 1,
            ]);

        $this->assertSame(
            1,
            $countQueries,
            'Cap-exceeded POST must issue exactly one SELECT count(*) on customers (was: 2 from canAdd + re-read).',
        );
    }

    // test
    public function test_cap_exceeded_post_used_field_matches_decision_snapshot_not_a_reread()
    {
        $this->seedBasicPlanWithCap(3);
        Customer::factory()->count(3)->create(['organization_id' => $this->organization->id]);

        $response = $this->actingAs($this->user)
            ->postJson('/api/customers', [
                'name' => 'Overflow Customer',
                'phone' => '11999995555',
            ]);

        $response->assertStatus(422)
            ->assertJsonFragment([
                'error' => 'plan_limit_exceeded',
                'resource' => 'customers',
                'limit' => 3,
                'used' => 3,
            ]);
    }
}
