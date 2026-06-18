<?php

namespace Tests\Feature\Admin;

use App\Models\Organization;
use App\Models\Plan;
use App\Models\Subscription;
use Illuminate\Support\Facades\Cache;

class DashboardEmptyStateTest extends AdminTestCase
{
    public function test_empty_state_shown_when_no_tenants(): void
    {
        Organization::query()->delete();
        Cache::forget('admin.metrics.30d');

        $response = $this->actingAs($this->superAdmin)
            ->withoutVite()
            ->get('/admin');

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('Admin/Dashboard')
            ->where('kpis.total_tenants', 0)
        );
    }

    public function test_normal_dashboard_shown_when_tenants_exist(): void
    {
        Organization::query()->delete();
        Cache::forget('admin.metrics.30d');

        $plan = Plan::factory()->create();
        $org = Organization::factory()->create(['status' => 'active', 'plan' => 'basic']);
        Subscription::factory()->create([
            'organization_id' => $org->id,
            'plan_id' => $plan->id,
            'status' => 'active',
        ]);

        Cache::forget('admin.metrics.30d');

        $response = $this->actingAs($this->superAdmin)
            ->withoutVite()
            ->get('/admin');

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('Admin/Dashboard')
            ->where('kpis.total_tenants', fn ($v) => $v > 0)
        );
    }

    public function test_least_active_present_when_tenants_exist(): void
    {
        Organization::query()->delete();
        Cache::forget('admin.metrics.30d');

        $plan = Plan::factory()->create();
        $org = Organization::factory()->create(['status' => 'active', 'plan' => 'basic']);
        Subscription::factory()->create([
            'organization_id' => $org->id,
            'plan_id' => $plan->id,
            'status' => 'active',
        ]);

        Cache::forget('admin.metrics.30d');

        $response = $this->actingAs($this->superAdmin)
            ->withoutVite()
            ->get('/admin');

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('Admin/Dashboard')
            ->has('least_active')
        );
    }

    public function test_api_metrics_returns_zero_total_tenants_when_empty(): void
    {
        Organization::query()->delete();
        Cache::forget('admin.metrics.30d');

        $response = $this->actingAs($this->superAdmin)
            ->getJson('/api/admin/metrics?range=30d');

        $response->assertOk();
        $response->assertJsonPath('kpis.total_tenants', 0);
    }
}
