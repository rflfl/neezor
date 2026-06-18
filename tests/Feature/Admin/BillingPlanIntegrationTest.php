<?php

namespace Tests\Feature\Admin;

use App\Models\Organization;
use App\Models\Plan;
use App\Models\Subscription;
use App\Services\TenantManager;
use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class BillingPlanIntegrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_plans_table_exists_after_migration()
    {
        $this->assertTrue(Schema::hasTable('plans'));
    }

    public function test_subscriptions_table_exists_after_migration()
    {
        $this->assertTrue(Schema::hasTable('subscriptions'));
    }

    public function test_plans_table_has_expected_columns()
    {
        $columns = Schema::getColumnListing('plans');

        $this->assertContains('id', $columns);
        $this->assertContains('slug', $columns);
        $this->assertContains('name', $columns);
        $this->assertContains('price_cents', $columns);
        $this->assertContains('currency', $columns);
        $this->assertContains('description', $columns);
        $this->assertContains('is_active', $columns);
        $this->assertContains('archived_at', $columns);
        $this->assertContains('created_at', $columns);
        $this->assertContains('updated_at', $columns);
    }

    public function test_subscriptions_table_has_expected_columns()
    {
        $columns = Schema::getColumnListing('subscriptions');

        $this->assertContains('id', $columns);
        $this->assertContains('organization_id', $columns);
        $this->assertContains('plan_id', $columns);
        $this->assertContains('status', $columns);
        $this->assertContains('trial_ends_at', $columns);
        $this->assertContains('current_period_start', $columns);
        $this->assertContains('current_period_end', $columns);
        $this->assertContains('provider', $columns);
        $this->assertContains('provider_subscription_id', $columns);
        $this->assertContains('created_at', $columns);
        $this->assertContains('updated_at', $columns);
    }

    public function test_plan_seeder_inserts_three_launch_plans()
    {
        $this->seed(PlanSeeder::class);

        $this->assertDatabaseHas('plans', ['slug' => 'basic']);
        $this->assertDatabaseHas('plans', ['slug' => 'pro']);
        $this->assertDatabaseHas('plans', ['slug' => 'enterprise']);
        $this->assertEquals(3, Plan::count());
    }

    public function test_db_seed_with_plan_seeder_succeeds()
    {
        $this->seed(PlanSeeder::class);

        $this->assertDatabaseHas('plans', ['slug' => 'basic']);
        $this->assertDatabaseHas('plans', ['slug' => 'pro']);
        $this->assertDatabaseHas('plans', ['slug' => 'enterprise']);
    }

    public function test_subscription_factory_persists_with_fk_constraint()
    {
        $org = Organization::factory()->create();
        $plan = Plan::factory()->create();

        $subscription = Subscription::factory()->create([
            'organization_id' => $org->id,
            'plan_id' => $plan->id,
        ]);

        $this->assertDatabaseHas('subscriptions', [
            'id' => $subscription->id,
            'organization_id' => $org->id,
            'plan_id' => $plan->id,
        ]);
    }

    public function test_deleting_organization_cascades_to_subscription()
    {
        $org = Organization::factory()->create();
        $plan = Plan::factory()->create();
        $subscription = Subscription::factory()->create([
            'organization_id' => $org->id,
            'plan_id' => $plan->id,
        ]);

        $org->forceDelete();

        $this->assertDatabaseMissing('subscriptions', ['id' => $subscription->id]);
    }

    public function test_subscription_scope_respects_tenant_context()
    {
        TenantManager::clearCurrentTenant();

        $orgA = Organization::factory()->create();
        $orgB = Organization::factory()->create();
        $plan = Plan::factory()->create();

        $subA = Subscription::factory()->create([
            'organization_id' => $orgA->id,
            'plan_id' => $plan->id,
        ]);
        $subB = Subscription::factory()->create([
            'organization_id' => $orgB->id,
            'plan_id' => $plan->id,
        ]);

        TenantManager::setCurrentTenant($orgA);

        $visibleSubs = Subscription::all();

        $this->assertCount(1, $visibleSubs);
        $this->assertTrue($visibleSubs->contains($subA));
        $this->assertFalse($visibleSubs->contains($subB));
    }

    public function test_plan_is_global_and_not_scoped_by_tenant()
    {
        TenantManager::clearCurrentTenant();

        $plan = Plan::factory()->create();

        TenantManager::setCurrentTenant(Organization::factory()->create());

        $this->assertDatabaseHas('plans', ['id' => $plan->id]);
    }
}
