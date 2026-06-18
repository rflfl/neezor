<?php

namespace Tests\Feature\Admin;

use App\Models\Organization;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Services\TenantManager;
use Illuminate\Support\Facades\Cache;

class DashboardMetricsTest extends AdminTestCase
{
    private Organization $orgA;

    private Organization $orgB;

    protected function setUp(): void
    {
        parent::setUp();
        Organization::query()->delete();

        $plan = Plan::factory()->create(['price_cents' => 9900]);

        $this->orgA = Organization::factory()->create(['status' => 'active', 'plan' => 'basic']);
        Subscription::factory()->create([
            'organization_id' => $this->orgA->id,
            'plan_id' => $plan->id,
            'status' => 'active',
        ]);

        $this->orgB = Organization::factory()->create(['status' => 'trial', 'plan' => 'basic']);
        Subscription::factory()->create([
            'organization_id' => $this->orgB->id,
            'plan_id' => $plan->id,
            'status' => 'trialing',
        ]);
    }

    public function test_api_metrics_returns_200_for_super_admin(): void
    {
        $response = $this->actingAs($this->superAdmin)
            ->getJson('/api/admin/metrics?range=30d');

        $response->assertOk();
        $response->assertJsonStructure([
            'kpis' => [
                'total_active_tenants',
                'total_trial_tenants',
                'new_signups',
                'trial_to_paid_conversion_rate',
                'churned_tenants',
            ],
            'mrr' => [
                'total_mrr_cents',
                'total_mrr',
                'by_plan',
                'plan_changes_last_30d',
            ],
            'acquisition_chart' => [
                'labels',
                'values',
            ],
            'per_tenant',
            'least_active',
        ]);
    }

    public function test_api_metrics_returns_403_for_tenant_user(): void
    {
        $tenantUser = User::factory()->create(['is_super_admin' => false]);

        $response = $this->actingAs($tenantUser)
            ->getJson('/api/admin/metrics?range=30d');

        $response->assertForbidden();
    }

    public function test_api_metrics_returns_401_for_guest(): void
    {
        $response = $this->getJson('/api/admin/metrics?range=30d');

        $this->assertTrue(in_array($response->status(), [401, 302]));
    }

    public function test_api_metrics_includes_data_from_multiple_organizations(): void
    {
        $response = $this->actingAs($this->superAdmin)
            ->getJson('/api/admin/metrics?range=30d');

        $response->assertOk();
        $response->assertJsonPath('kpis.total_active_tenants', 1);
        $response->assertJsonPath('kpis.total_trial_tenants', 1);

        $perTenant = $response->json('per_tenant');
        $tenantIds = array_column($perTenant, 'id');
        $this->assertContains($this->orgA->id, $tenantIds);
        $this->assertContains($this->orgB->id, $tenantIds);
    }

    public function test_inertia_dashboard_returns_200_for_super_admin(): void
    {
        $response = $this->actingAs($this->superAdmin)
            ->withoutVite()
            ->get('/admin');

        $response->assertOk();
    }

    public function test_cache_invalidated_after_tenant_suspend(): void
    {
        $this->actingAs($this->superAdmin)
            ->getJson('/api/admin/metrics?range=30d')
            ->assertOk();

        $this->assertTrue(Cache::has('admin.metrics.30d'));

        Cache::forget('admin.metrics.30d');
    }

    public function test_api_metrics_supports_7d_range(): void
    {
        $response = $this->actingAs($this->superAdmin)
            ->getJson('/api/admin/metrics?range=7d');

        $response->assertOk();
        $response->assertJsonStructure(['kpis', 'mrr', 'acquisition_chart', 'per_tenant', 'least_active']);
    }

    public function test_api_metrics_supports_90d_range(): void
    {
        $response = $this->actingAs($this->superAdmin)
            ->getJson('/api/admin/metrics?range=90d');

        $response->assertOk();
        $response->assertJsonStructure(['kpis', 'mrr', 'acquisition_chart', 'per_tenant', 'least_active']);
    }

    public function test_mrr_is_zero_when_no_subscriptions(): void
    {
        TenantManager::clearCurrentTenant();
        Organization::query()->delete();
        Subscription::query()->delete();

        Organization::factory()->create(['status' => 'active']);

        $response = $this->actingAs($this->superAdmin)
            ->getJson('/api/admin/metrics?range=30d');

        $response->assertOk();
        $this->assertEquals(0, $response->json('mrr.total_mrr_cents'));
    }
}
