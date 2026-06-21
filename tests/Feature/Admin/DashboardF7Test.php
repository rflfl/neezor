<?php

namespace Tests\Feature\Admin;

use App\Models\AuditLog;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\User;
use App\Services\Admin\PlatformMetricsService;
use App\Services\TenantManager;
use Illuminate\Support\Facades\Cache;

class DashboardF7Test extends AdminTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        TenantManager::clearCurrentTenant();
        Cache::forget('admin.metrics.30d');
    }

    public function test_snapshot_includes_recent_plan_changes_field(): void
    {
        $service = app(PlatformMetricsService::class);

        $snapshot = $service->snapshot('30d');

        $this->assertArrayHasKey('recent_plan_changes', $snapshot);
        $this->assertIsArray($snapshot['recent_plan_changes']);
    }

    public function test_snapshot_includes_collections_preview_field(): void
    {
        $service = app(PlatformMetricsService::class);

        $snapshot = $service->snapshot('30d');

        $this->assertArrayHasKey('collections_preview', $snapshot);
        $this->assertIsArray($snapshot['collections_preview']);
    }

    public function test_recent_plan_changes_includes_self_service_rows(): void
    {
        $org = Organization::factory()->create();
        $actor = User::factory()->create();

        AuditLog::factory()->create([
            'actor_id' => $actor->id,
            'action' => 'subscription.plan_changed_by_tenant',
            'target_type' => Organization::class,
            'target_id' => $org->id,
            'metadata' => [
                'from_plan' => 'basic',
                'to_plan' => 'pro',
                'source' => 'self_service',
                'payment_status' => 'pending_manual',
            ],
        ]);

        $service = app(PlatformMetricsService::class);
        $snapshot = $service->snapshot('30d');

        $rows = $snapshot['recent_plan_changes'];
        $this->assertCount(1, $rows);
        $this->assertSame('subscription.plan_changed_by_tenant', $rows[0]['action']);
        $this->assertSame('self_service', $rows[0]['source']);
        $this->assertSame('basic', $rows[0]['from_plan']);
        $this->assertSame('pro', $rows[0]['to_plan']);
        $this->assertSame($org->id, $rows[0]['organization_id']);
        $this->assertSame($org->name, $rows[0]['organization_name']);
        $this->assertSame($actor->name, $rows[0]['actor_name']);
    }

    public function test_recent_plan_changes_includes_founder_initiated_rows(): void
    {
        $org = Organization::factory()->create();
        $actor = $this->superAdmin;

        AuditLog::factory()->create([
            'actor_id' => $actor->id,
            'action' => 'tenant.change_plan',
            'target_type' => Organization::class,
            'target_id' => $org->id,
            'metadata' => [
                'from_plan' => 'pro',
                'to_plan' => 'enterprise',
                'source' => 'admin',
            ],
        ]);

        $service = app(PlatformMetricsService::class);
        $snapshot = $service->snapshot('30d');

        $rows = $snapshot['recent_plan_changes'];
        $this->assertCount(1, $rows);
        $this->assertSame('tenant.change_plan', $rows[0]['action']);
        $this->assertSame('admin', $rows[0]['source']);
    }

    public function test_recent_plan_changes_excludes_unrelated_actions(): void
    {
        $org = Organization::factory()->create();

        AuditLog::factory()->create([
            'action' => 'tenant.suspend',
            'target_type' => Organization::class,
            'target_id' => $org->id,
        ]);
        AuditLog::factory()->create([
            'action' => 'user.login',
        ]);

        $service = app(PlatformMetricsService::class);
        $snapshot = $service->snapshot('30d');

        $this->assertSame([], $snapshot['recent_plan_changes']);
    }

    public function test_recent_plan_changes_caps_at_ten_rows(): void
    {
        for ($i = 0; $i < 15; $i++) {
            AuditLog::factory()->create([
                'action' => 'subscription.plan_changed_by_tenant',
                'metadata' => [
                    'from_plan' => 'basic',
                    'to_plan' => 'pro',
                    'source' => 'self_service',
                ],
            ]);
        }

        $service = app(PlatformMetricsService::class);
        $snapshot = $service->snapshot('30d');

        $this->assertCount(10, $snapshot['recent_plan_changes']);
    }

    public function test_recent_plan_changes_orders_newest_first(): void
    {
        $oldest = AuditLog::factory()->create([
            'action' => 'subscription.plan_changed_by_tenant',
            'created_at' => now()->subDays(5),
            'metadata' => [
                'from_plan' => 'basic',
                'to_plan' => 'pro',
                'source' => 'self_service',
            ],
        ]);
        $newest = AuditLog::factory()->create([
            'action' => 'tenant.change_plan',
            'created_at' => now(),
            'metadata' => [
                'from_plan' => 'pro',
                'to_plan' => 'enterprise',
                'source' => 'admin',
            ],
        ]);

        $service = app(PlatformMetricsService::class);
        $snapshot = $service->snapshot('30d');

        $rows = $snapshot['recent_plan_changes'];
        $this->assertCount(2, $rows);
        $this->assertSame($newest->id, $rows[0]['id']);
        $this->assertSame($oldest->id, $rows[1]['id']);
    }

    public function test_collections_preview_includes_pending_manual_self_service_rows(): void
    {
        $org = Organization::factory()->create(['name' => 'Salão Aurora']);
        $plan = Plan::factory()->create(['slug' => 'pro', 'name' => 'Pro', 'price_cents' => 7990]);
        $actor = User::factory()->create();

        AuditLog::factory()->create([
            'actor_id' => $actor->id,
            'action' => 'subscription.plan_changed_by_tenant',
            'target_type' => Organization::class,
            'target_id' => $org->id,
            'metadata' => [
                'from_plan' => 'basic',
                'to_plan' => 'pro',
                'source' => 'self_service',
                'payment_status' => 'pending_manual',
            ],
        ]);

        $service = app(PlatformMetricsService::class);
        $snapshot = $service->snapshot('30d');

        $rows = $snapshot['collections_preview'];
        $this->assertCount(1, $rows);
        $this->assertSame('Salão Aurora', $rows[0]['organization_name']);
        $this->assertSame('pro', $rows[0]['plan_slug']);
        $this->assertSame(7990, $rows[0]['price_cents']);
        $this->assertSame($actor->name, $rows[0]['actor_name']);
        $this->assertSame($org->id, $rows[0]['organization_id']);
    }

    public function test_collections_preview_excludes_admin_initiated_rows(): void
    {
        $org = Organization::factory()->create();

        AuditLog::factory()->create([
            'action' => 'tenant.change_plan',
            'target_type' => Organization::class,
            'target_id' => $org->id,
            'metadata' => [
                'from_plan' => 'basic',
                'to_plan' => 'pro',
                'source' => 'admin',
            ],
        ]);

        $service = app(PlatformMetricsService::class);
        $snapshot = $service->snapshot('30d');

        $this->assertSame([], $snapshot['collections_preview']);
    }

    public function test_collections_preview_excludes_already_paid_rows(): void
    {
        $org = Organization::factory()->create();

        AuditLog::factory()->create([
            'action' => 'subscription.plan_changed_by_tenant',
            'target_type' => Organization::class,
            'target_id' => $org->id,
            'metadata' => [
                'from_plan' => 'basic',
                'to_plan' => 'pro',
                'source' => 'self_service',
                'payment_status' => 'paid',
            ],
        ]);

        $service = app(PlatformMetricsService::class);
        $snapshot = $service->snapshot('30d');

        $this->assertSame([], $snapshot['collections_preview']);
    }

    public function test_collections_preview_caps_at_five_rows(): void
    {
        for ($i = 0; $i < 8; $i++) {
            AuditLog::factory()->create([
                'action' => 'subscription.plan_changed_by_tenant',
                'metadata' => [
                    'from_plan' => 'basic',
                    'to_plan' => 'pro',
                    'source' => 'self_service',
                    'payment_status' => 'pending_manual',
                ],
            ]);
        }

        $service = app(PlatformMetricsService::class);
        $snapshot = $service->snapshot('30d');

        $this->assertCount(5, $snapshot['collections_preview']);
    }

    public function test_collections_preview_resolves_price_from_plan(): void
    {
        Plan::factory()->create(['slug' => 'pro', 'name' => 'Pro', 'price_cents' => 19900]);
        Plan::factory()->create(['slug' => 'enterprise', 'name' => 'Enterprise', 'price_cents' => 99900]);

        AuditLog::factory()->create([
            'action' => 'subscription.plan_changed_by_tenant',
            'metadata' => [
                'to_plan' => 'enterprise',
                'source' => 'self_service',
                'payment_status' => 'pending_manual',
            ],
        ]);
        AuditLog::factory()->create([
            'action' => 'subscription.plan_changed_by_tenant',
            'metadata' => [
                'to_plan' => 'pro',
                'source' => 'self_service',
                'payment_status' => 'pending_manual',
            ],
        ]);

        $service = app(PlatformMetricsService::class);
        $snapshot = $service->snapshot('30d');

        $byPlan = [];
        foreach ($snapshot['collections_preview'] as $row) {
            $byPlan[$row['plan_slug']] = $row['price_cents'];
        }

        $this->assertSame(99900, $byPlan['enterprise']);
        $this->assertSame(19900, $byPlan['pro']);
    }

    public function test_inertia_dashboard_renders_recent_plan_changes_widget(): void
    {
        $org = Organization::factory()->create();
        AuditLog::factory()->create([
            'action' => 'subscription.plan_changed_by_tenant',
            'target_type' => Organization::class,
            'target_id' => $org->id,
            'metadata' => [
                'from_plan' => 'basic',
                'to_plan' => 'pro',
                'source' => 'self_service',
            ],
        ]);

        $response = $this->actingAs($this->superAdmin)
            ->withoutVite()
            ->get('/admin');

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('Admin/Dashboard')
            ->has('recent_plan_changes', 1)
            ->where('recent_plan_changes.0.source', 'self_service')
            ->where('recent_plan_changes.0.from_plan', 'basic')
            ->where('recent_plan_changes.0.to_plan', 'pro')
        );
    }

    public function test_inertia_dashboard_renders_collections_preview_tile(): void
    {
        $org = Organization::factory()->create(['name' => 'Salão Norte']);
        $plan = Plan::factory()->create(['slug' => 'pro', 'name' => 'Pro', 'price_cents' => 14990]);
        AuditLog::factory()->create([
            'action' => 'subscription.plan_changed_by_tenant',
            'target_type' => Organization::class,
            'target_id' => $org->id,
            'metadata' => [
                'from_plan' => 'basic',
                'to_plan' => 'pro',
                'source' => 'self_service',
                'payment_status' => 'pending_manual',
            ],
        ]);

        $response = $this->actingAs($this->superAdmin)
            ->withoutVite()
            ->get('/admin');

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('Admin/Dashboard')
            ->has('collections_preview', 1)
            ->where('collections_preview.0.organization_name', 'Salão Norte')
            ->where('collections_preview.0.plan_slug', 'pro')
            ->where('collections_preview.0.price_cents', 14990)
        );
    }

    public function test_inertia_dashboard_renders_with_empty_recent_changes(): void
    {
        $response = $this->actingAs($this->superAdmin)
            ->withoutVite()
            ->get('/admin');

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('Admin/Dashboard')
            ->has('recent_plan_changes', 0)
            ->has('collections_preview', 0)
        );
    }
}
