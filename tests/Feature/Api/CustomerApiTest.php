<?php

namespace Tests\Feature\Api;

use App\Models\Customer;
use App\Models\DailyServiceEntry;
use App\Models\LoyaltyPointTransaction;
use App\Models\Organization;
use App\Models\Professional;
use App\Models\Service;
use App\Models\User;
use App\Services\TenantManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SeedsBasicPlan;
use Tests\TestCase;

class CustomerApiTest extends TestCase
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

    // --- consolidated history stats (customer-consolidated-history) ---

    // test
    public function test_shows_stats_with_zero_state_when_no_entries()
    {
        $customer = Customer::factory()->create();

        $response = $this->actingAs($this->user)
            ->getJson("/api/customers/{$customer->id}");

        $response->assertOk();
        $response->assertJsonStructure([
            'stats' => ['total_spent', 'avg_ticket', 'total_visits', 'favorite_service', 'favorite_professional', 'loyalty_balance'],
        ]);

        $stats = $response->json('stats');
        $this->assertEquals(0.0, $stats['total_spent']);
        $this->assertEquals(0.0, $stats['avg_ticket']);
        $this->assertEquals(0, $stats['total_visits']);
        $this->assertNull($stats['favorite_service']);
        $this->assertNull($stats['favorite_professional']);
        $this->assertEquals(0, $stats['loyalty_balance']);
    }

    // test
    public function test_stats_reports_loyalty_balance_from_ledger()
    {
        $customer = Customer::factory()->create();

        LoyaltyPointTransaction::factory()->create([
            'customer_id' => $customer->id,
            'type' => 'earn',
            'points' => 50,
        ]);
        LoyaltyPointTransaction::factory()->create([
            'customer_id' => $customer->id,
            'type' => 'redeem',
            'points' => -20,
        ]);

        $response = $this->actingAs($this->user)
            ->getJson("/api/customers/{$customer->id}");

        $response->assertOk();
        $this->assertEquals(30, $response->json('stats.loyalty_balance'));
    }

    // --- loyalty history endpoint ---

    // test
    public function test_loyalty_history_returns_paginated_ledger_rows_newest_first()
    {
        $customer = Customer::factory()->create();

        $older = LoyaltyPointTransaction::factory()->create([
            'customer_id' => $customer->id,
            'type' => 'earn',
            'points' => 10,
            'created_at' => now()->subDay(),
        ]);
        $newer = LoyaltyPointTransaction::factory()->create([
            'customer_id' => $customer->id,
            'type' => 'earn',
            'points' => 20,
            'created_at' => now(),
        ]);

        $response = $this->actingAs($this->user)
            ->getJson("/api/customers/{$customer->id}/loyalty-history");

        $response->assertOk();
        $ids = collect($response->json('data'))->pluck('id');
        $this->assertEquals([$newer->id, $older->id], $ids->toArray());
    }

    // test
    public function test_loyalty_history_returns_empty_paginated_response_when_no_ledger_rows()
    {
        $customer = Customer::factory()->create();

        $response = $this->actingAs($this->user)
            ->getJson("/api/customers/{$customer->id}/loyalty-history");

        $response->assertOk();
        $this->assertCount(0, $response->json('data'));
    }

    // test
    public function test_stats_computes_total_spent_and_avg_ticket_from_paid_entries_only()
    {
        $customer = Customer::factory()->create();

        DailyServiceEntry::factory()->paid()->count(2)->create([
            'customer_id' => $customer->id,
            'gross_amount' => 100.00,
        ]);
        DailyServiceEntry::factory()->pending()->create([
            'customer_id' => $customer->id,
            'gross_amount' => 500.00,
        ]);

        $response = $this->actingAs($this->user)
            ->getJson("/api/customers/{$customer->id}");

        $response->assertOk();
        $stats = $response->json('stats');
        $this->assertEquals(200.0, $stats['total_spent']);
        $this->assertEquals(100.0, $stats['avg_ticket']);
        $this->assertEquals(2, $stats['total_visits']);
    }

    // test
    public function test_stats_favorite_service_and_professional_by_count(): void
    {
        $customer = Customer::factory()->create();
        $popularService = Service::factory()->create(['name' => 'Corte']);
        $rareService = Service::factory()->create(['name' => 'Escova']);
        $mainProfessional = Professional::factory()->create(['name' => 'Ana']);
        $otherProfessional = Professional::factory()->create(['name' => 'Bia']);

        DailyServiceEntry::factory()->paid()->count(3)->create([
            'customer_id' => $customer->id,
            'service_id' => $popularService->id,
            'professional_id' => $mainProfessional->id,
        ]);
        DailyServiceEntry::factory()->paid()->count(1)->create([
            'customer_id' => $customer->id,
            'service_id' => $rareService->id,
            'professional_id' => $otherProfessional->id,
        ]);

        $response = $this->actingAs($this->user)
            ->getJson("/api/customers/{$customer->id}");

        $response->assertOk();
        $stats = $response->json('stats');
        $this->assertEquals('Corte', $stats['favorite_service']['name']);
        $this->assertEquals(3, $stats['favorite_service']['count']);
        $this->assertEquals('Ana', $stats['favorite_professional']['name']);
        $this->assertEquals(3, $stats['favorite_professional']['count']);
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

    // test
    public function test_create_accepts_customer_above_legacy_cap()
    {
        $this->seedBasicPlanWithCap(2, 'customers');
        Customer::factory()->count(2)->create(['organization_id' => $this->organization->id]);

        $response = $this->actingAs($this->user)
            ->postJson('/api/customers', [
                'name' => 'Third Customer',
                'phone' => '11999998889',
            ]);

        $response->assertCreated()->assertJsonFragment(['name' => 'Third Customer']);
        $this->assertDatabaseCount('customers', 3);
    }

    // test
    public function test_super_admin_bypasses_customer_cap()
    {
        $this->seedBasicPlanWithCap(0, 'customers');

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
        $this->seedBasicPlanWithCap(2, 'customers');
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
        $this->seedBasicPlanWithCap(10, 'customers');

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
    public function test_unlimited_customer_post_keeps_portfolio_usage()
    {
        $this->seedBasicPlanWithCap(1, 'customers');
        Customer::factory()->create(['organization_id' => $this->organization->id]);
        $response = $this->actingAs($this->user)->postJson('/api/customers', [
            'name' => 'Overflow Customer',
            'phone' => '11999995555',
        ]);
        $response->assertCreated()->assertJsonFragment(['name' => 'Overflow Customer']);
        $this->assertSame(2, Customer::where('organization_id', $this->organization->id)->count());
    }

    // test
    public function test_legacy_cap_does_not_block_customer_creation()
    {
        $this->seedBasicPlanWithCap(3, 'customers');
        Customer::factory()->count(3)->create(['organization_id' => $this->organization->id]);

        $response = $this->actingAs($this->user)
            ->postJson('/api/customers', [
                'name' => 'Overflow Customer',
                'phone' => '11999995555',
            ]);

        $response->assertCreated()->assertJsonFragment(['name' => 'Overflow Customer']);
    }
}
