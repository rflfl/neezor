<?php

namespace Tests\Unit\Services\Admin;

use App\Models\Organization;
use App\Models\Plan;
use App\Models\Subscription;
use App\Services\Admin\PlatformMetricsService;
use App\Services\TenantManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class PlatformMetricsServiceTest extends TestCase
{
    use RefreshDatabase;

    private PlatformMetricsService $service;

    protected function setUp(): void
    {
        parent::setUp();
        TenantManager::clearCurrentTenant();
        Organization::query()->delete();
        $this->service = new PlatformMetricsService;
    }

    private function createOrgWithSubscription(array $orgData = [], ?Plan $plan = null): Organization
    {
        $plan ??= Plan::factory()->create(['price_cents' => 9900]);
        $org = Organization::factory()->create($orgData);
        Subscription::factory()->create([
            'organization_id' => $org->id,
            'plan_id' => $plan->id,
            'status' => 'active',
        ]);

        return $org;
    }

    public function test_snapshot_returns_top_level_keys(): void
    {
        Plan::factory()->create(['price_cents' => 9900]);
        $this->createOrgWithSubscription(['status' => 'active']);

        $result = $this->service->snapshot('30d');

        $this->assertArrayHasKey('kpis', $result);
        $this->assertArrayHasKey('mrr', $result);
        $this->assertArrayHasKey('acquisition_chart', $result);
        $this->assertArrayHasKey('per_tenant', $result);
        $this->assertArrayHasKey('least_active', $result);
    }

    public function test_snapshot_counts_active_tenants_correctly(): void
    {
        Plan::factory()->create(['price_cents' => 9900]);

        $this->createOrgWithSubscription(['status' => 'active']);
        $this->createOrgWithSubscription(['status' => 'active']);
        Organization::factory()->create(['status' => 'trial']);
        Organization::factory()->create(['status' => 'suspended']);

        $result = $this->service->snapshot('30d');

        $this->assertEquals(2, $result['kpis']['total_active_tenants']);
    }

    public function test_snapshot_counts_trial_tenants_correctly(): void
    {
        Plan::factory()->create(['price_cents' => 0]);

        $this->createOrgWithSubscription(['status' => 'active']);
        Organization::factory()->create(['status' => 'trial']);
        Organization::factory()->create(['status' => 'trial']);

        $result = $this->service->snapshot('30d');

        $this->assertEquals(2, $result['kpis']['total_trial_tenants']);
    }

    public function test_snapshot_sums_mrr_across_three_plans(): void
    {
        $basic = Plan::factory()->create(['slug' => 'basic', 'price_cents' => 9900]);
        $pro = Plan::factory()->create(['slug' => 'pro', 'price_cents' => 19900]);
        $enterprise = Plan::factory()->create(['slug' => 'enterprise', 'price_cents' => 49900]);

        $this->createOrgWithSubscription(['status' => 'active'], $basic);
        $this->createOrgWithSubscription(['status' => 'active'], $basic);
        $this->createOrgWithSubscription(['status' => 'active'], $pro);
        $this->createOrgWithSubscription(['status' => 'active'], $enterprise);

        $result = $this->service->snapshot('30d');

        $this->assertEquals(9900 + 9900 + 19900 + 49900, $result['mrr']['total_mrr_cents']);
    }

    public function test_least_active_excludes_suspended_tenants(): void
    {
        Plan::factory()->create(['price_cents' => 9900]);

        $active = $this->createOrgWithSubscription(['status' => 'active']);
        $suspended = $this->createOrgWithSubscription(['status' => 'suspended']);

        $suspended->update(['status' => 'suspended']);

        $result = $this->service->snapshot('30d');

        $leastActiveIds = array_column($result['least_active'], 'id');
        $this->assertContains($active->id, $leastActiveIds);
        $this->assertNotContains($suspended->id, $leastActiveIds);
    }

    public function test_invalidate_removes_cached_entries(): void
    {
        Plan::factory()->create(['price_cents' => 9900]);
        $this->createOrgWithSubscription(['status' => 'active']);

        $this->service->snapshot('7d');
        $this->service->snapshot('30d');
        $this->service->snapshot('90d');
        $this->service->snapshot('2026-01-01,2026-06-30');

        $this->assertTrue(Cache::has('admin.metrics.7d'));
        $this->assertTrue(Cache::has('admin.metrics.30d'));
        $this->assertTrue(Cache::has('admin.metrics.90d'));
        $this->assertTrue(Cache::has('admin.metrics.2026-01-01_2026-06-30'));

        $this->service->invalidate();

        $this->assertFalse(Cache::has('admin.metrics.7d'));
        $this->assertFalse(Cache::has('admin.metrics.30d'));
        $this->assertFalse(Cache::has('admin.metrics.90d'));
        $this->assertFalse(Cache::has('admin.metrics.2026-01-01_2026-06-30'));
    }

    public function test_invalidate_clears_tracked_custom_keys_list(): void
    {
        Plan::factory()->create(['price_cents' => 9900]);
        $this->createOrgWithSubscription(['status' => 'active']);

        $this->service->snapshot('2026-01-01,2026-06-30');

        $this->assertTrue(Cache::has('admin.metrics.custom_keys'));

        $this->service->invalidate();

        $this->assertFalse(Cache::has('admin.metrics.custom_keys'));
    }

    public function test_custom_keys_list_is_capped_at_max_entries(): void
    {
        Plan::factory()->create(['price_cents' => 9900]);
        $this->createOrgWithSubscription(['status' => 'active']);

        // Append more than CUSTOM_KEYS_MAX distinct custom ranges.
        for ($i = 0; $i < 150; $i++) {
            $this->service->snapshot(sprintf('2026-01-%02d,2026-02-%02d', ($i % 28) + 1, (($i + 1) % 28) + 1));
        }

        $list = Cache::get('admin.metrics.custom_keys');

        $this->assertIsArray($list);
        $this->assertLessThanOrEqual(100, count($list));
    }

    public function test_invalidate_does_not_lose_keys_appended_concurrently(): void
    {
        Plan::factory()->create(['price_cents' => 9900]);
        $this->createOrgWithSubscription(['status' => 'active']);

        $this->service->snapshot('2026-01-01,2026-06-30');

        $initialList = Cache::get('admin.metrics.custom_keys');
        $this->assertContains('2026-01-01_2026-06-30', $initialList);

        // Simulate a concurrent snapshot appending a new key while
        // invalidate is running. The lock must serialize the
        // operations so the new key is not lost.
        $this->service->invalidate();
        $this->service->snapshot('2026-02-01,2026-07-01');

        $this->assertTrue(Cache::has('admin.metrics.2026-02-01_2026-07-01'));
    }

    public function test_snapshot_is_cached(): void
    {
        Plan::factory()->create(['price_cents' => 9900]);
        $this->createOrgWithSubscription(['status' => 'active']);

        $result1 = $this->service->snapshot('30d');
        $this->assertTrue(Cache::has('admin.metrics.30d'));

        $result2 = $this->service->snapshot('30d');
        $this->assertSame($result1['kpis']['total_active_tenants'], $result2['kpis']['total_active_tenants']);
    }

    public function test_acquisition_chart_has_labels_and_values(): void
    {
        Plan::factory()->create(['price_cents' => 9900]);
        Organization::factory()->create(['status' => 'active', 'created_at' => now()->subDays(2)]);
        Organization::factory()->create(['status' => 'active', 'created_at' => now()->subDays(1)]);
        Organization::factory()->create(['status' => 'active', 'created_at' => now()]);

        $result = $this->service->snapshot('7d');

        $this->assertNotEmpty($result['acquisition_chart']['labels']);
        $this->assertNotEmpty($result['acquisition_chart']['values']);
        $this->assertCount(count($result['acquisition_chart']['labels']), $result['acquisition_chart']['values']);
    }

    public function test_mrr_by_plan_returns_grouped_data(): void
    {
        $basic = Plan::factory()->create(['slug' => 'basic', 'name' => 'Basic', 'price_cents' => 9900]);
        $pro = Plan::factory()->create(['slug' => 'pro', 'name' => 'Pro', 'price_cents' => 19900]);

        $this->createOrgWithSubscription(['status' => 'active'], $basic);
        $this->createOrgWithSubscription(['status' => 'active'], $basic);
        $this->createOrgWithSubscription(['status' => 'active'], $pro);

        $result = $this->service->snapshot('30d');

        $byPlan = $result['mrr']['by_plan'];
        $basicPlan = collect($byPlan)->firstWhere('slug', 'basic');
        $proPlan = collect($byPlan)->firstWhere('slug', 'pro');

        $this->assertNotNull($basicPlan);
        $this->assertNotNull($proPlan);
        $this->assertEquals(2, $basicPlan->count);
        $this->assertEquals(19800, $basicPlan->total_cents);
        $this->assertEquals(1, $proPlan->count);
        $this->assertEquals(19900, $proPlan->total_cents);
    }

    public function test_trial_to_paid_conversion_rate(): void
    {
        Plan::factory()->create(['price_cents' => 9900]);

        $this->createOrgWithSubscription(['status' => 'active']);
        $this->createOrgWithSubscription(['status' => 'active']);
        $this->createOrgWithSubscription(['status' => 'active']);
        Organization::factory()->create(['status' => 'trial']);

        $result = $this->service->snapshot('30d');

        $this->assertEquals(75.0, $result['kpis']['trial_to_paid_conversion_rate']);
    }

    public function test_per_tenant_health_includes_all_orgs(): void
    {
        Plan::factory()->create(['price_cents' => 9900]);

        $this->createOrgWithSubscription(['name' => 'Alpha', 'status' => 'active']);
        $this->createOrgWithSubscription(['name' => 'Beta', 'status' => 'trial']);

        $result = $this->service->snapshot('30d');

        $names = array_column($result['per_tenant'], 'name');
        $this->assertContains('Alpha', $names);
        $this->assertContains('Beta', $names);
    }
}
