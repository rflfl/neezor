<?php

namespace Tests\Feature\Activation;

use App\Models\Customer;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PlanSurfacesTest extends TestCase
{
    use RefreshDatabase;

    public function test_portal_snapshot_exposes_unlimited_customers_and_counted_usage(): void
    {
        $plan = Plan::factory()->create(['features' => ['max_professionals' => 5, 'max_services' => 20]]);
        Subscription::factory()->create(['organization_id' => $this->organization->id, 'plan_id' => $plan->id, 'provider' => 'manual']);
        DB::table('plans')->where('id', $plan->id)->update(['features' => json_encode(['max_customers' => 100, 'max_professionals' => 5, 'max_services' => 20])]);
        Customer::factory()->count(3)->create();
        $response = $this->actingAs(User::factory()->create())->getJson('/api/billing/snapshot');
        $response->assertOk()->assertJsonPath('caps.customers', null)->assertJsonPath('usage.customers', 3)
            ->assertJsonPath('caps.users', null)->assertJsonPath('caps.professionals', 5)->assertJsonPath('caps.services', 20)
            ->assertJsonPath('plans.0.features.max_customers', null);
    }

    public function test_admin_catalog_serializes_legacy_plan_as_unlimited(): void
    {
        $plan = Plan::factory()->create();
        DB::table('plans')->where('id', $plan->id)->update(['features' => json_encode(['max_customers' => 100, 'max_professionals' => 5])]);
        $this->actingAs(User::factory()->superAdmin()->create())->get('/admin/billing/plans')
            ->assertOk()->assertInertia(fn (Assert $page) => $page->component('Admin/Billing/Plans/Index')
            ->where('plans.data.0.features.max_customers', null)->where('plans.data.0.features.max_professionals', 5));
    }
}
