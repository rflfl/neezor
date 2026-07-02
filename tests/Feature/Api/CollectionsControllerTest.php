<?php

namespace Tests\Feature\Api;

use App\Models\AuditLog;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\User;
use App\Services\TenantManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CollectionsControllerTest extends TestCase
{
    use RefreshDatabase;

    private User $superAdmin;

    private User $tenantUser;

    protected function setUp(): void
    {
        parent::setUp();

        TenantManager::clearCurrentTenant();

        $this->superAdmin = User::factory()->superAdmin()->create();
        $this->tenantUser = User::factory()->create(['is_super_admin' => false]);
    }

    public function test_collections_index_returns_200_for_super_admin(): void
    {
        $org = Organization::factory()->create(['name' => 'Salão Esperança']);
        $plan = Plan::factory()->create(['slug' => 'pro', 'name' => 'Pro', 'price_cents' => 7990]);

        AuditLog::factory()->create([
            'actor_id' => $this->superAdmin->id,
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
            ->get('/admin/billing/collections');

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('Admin/Billing/Collections/Index')
            ->has('collections.data', 1)
            ->where('collections.data.0.organization_name', 'Salão Esperança')
            ->where('collections.data.0.plan_slug', 'pro')
            ->where('collections.data.0.price_cents', 7990)
        );
    }

    public function test_collections_index_renders_title_in_data_page(): void
    {
        $response = $this->actingAs($this->superAdmin)
            ->withoutVite()
            ->get('/admin/billing/collections');

        $response->assertOk();

        $html = $response->getContent();
        $this->assertNotFalse($html, 'Response body must be a string.');

        $decoded = html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        if (preg_match('/data-page="(?P<json>\{.*\})"/s', $decoded, $m) === 1) {
            $decoded = str_replace('\\/', '/', $m['json']);
        }

        $this->assertStringContainsString('"component":"Admin/Billing/Collections/Index"', $decoded);
    }

    public function test_collections_index_returns_403_for_tenant_user(): void
    {
        $response = $this->actingAs($this->tenantUser)
            ->get('/admin/billing/collections');

        $response->assertForbidden();
    }

    public function test_collections_index_returns_401_or_302_for_guest(): void
    {
        $response = $this->get('/admin/billing/collections');

        $this->assertContains($response->status(), [401, 302]);
    }

    public function test_collections_index_lists_pending_manual_subscriptions(): void
    {
        $orgA = Organization::factory()->create(['name' => 'Org A']);
        $orgB = Organization::factory()->create(['name' => 'Org B']);
        $orgC = Organization::factory()->create(['name' => 'Org C']);

        foreach ([$orgA, $orgB, $orgC] as $org) {
            AuditLog::factory()->create([
                'actor_id' => $this->superAdmin->id,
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
        }

        $response = $this->actingAs($this->superAdmin)
            ->withoutVite()
            ->get('/admin/billing/collections');

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->has('collections.data', 3)
        );
    }

    public function test_collections_index_excludes_admin_changes(): void
    {
        $org = Organization::factory()->create();

        AuditLog::factory()->create([
            'actor_id' => $this->superAdmin->id,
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

        AuditLog::factory()->create([
            'actor_id' => $this->superAdmin->id,
            'action' => 'subscription.plan_changed_by_admin',
            'target_type' => Organization::class,
            'target_id' => $org->id,
            'metadata' => [
                'from_plan' => 'pro',
                'to_plan' => 'enterprise',
                'source' => 'admin',
                'payment_status' => 'pending_manual',
            ],
        ]);

        $response = $this->actingAs($this->superAdmin)
            ->withoutVite()
            ->get('/admin/billing/collections');

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->has('collections.data', 1)
        );
    }

    public function test_collections_index_excludes_paid_changes(): void
    {
        $org = Organization::factory()->create();

        AuditLog::factory()->create([
            'actor_id' => $this->superAdmin->id,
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

        AuditLog::factory()->create([
            'actor_id' => $this->superAdmin->id,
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

        $response = $this->actingAs($this->superAdmin)
            ->withoutVite()
            ->get('/admin/billing/collections');

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->has('collections.data', 1)
        );
    }

    public function test_collections_index_is_paginated_to_20_rows(): void
    {
        $org = Organization::factory()->create();

        for ($i = 0; $i < 25; $i++) {
            AuditLog::factory()->create([
                'actor_id' => $this->superAdmin->id,
                'action' => 'subscription.plan_changed_by_tenant',
                'target_type' => Organization::class,
                'target_id' => $org->id,
                'metadata' => [
                    'from_plan' => 'basic',
                    'to_plan' => 'pro',
                    'source' => 'self_service',
                    'payment_status' => 'pending_manual',
                ],
                'created_at' => now()->subSeconds($i),
            ]);
        }

        $response = $this->actingAs($this->superAdmin)
            ->withoutVite()
            ->get('/admin/billing/collections');

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->has('collections.data', 20)
            ->where('collections.per_page', 20)
            ->where('collections.total', 25)
            ->where('collections.last_page', 2)
        );
    }

    public function test_collections_index_renders_actor_name(): void
    {
        $org = Organization::factory()->create();
        $actor = User::factory()->create(['name' => 'Maria do Salão']);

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

        $response = $this->actingAs($this->superAdmin)
            ->withoutVite()
            ->get('/admin/billing/collections');

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->where('collections.data.0.actor_name', 'Maria do Salão')
        );
    }

    public function test_collections_index_payload_carries_iso_at_for_formatting_in_view(): void
    {
        $org = Organization::factory()->create();
        $iso = '2026-06-15T13:45:00+00:00';

        AuditLog::factory()->create([
            'actor_id' => $this->superAdmin->id,
            'action' => 'subscription.plan_changed_by_tenant',
            'target_type' => Organization::class,
            'target_id' => $org->id,
            'metadata' => [
                'from_plan' => 'basic',
                'to_plan' => 'pro',
                'source' => 'self_service',
                'payment_status' => 'pending_manual',
            ],
            'created_at' => $iso,
        ]);

        $response = $this->actingAs($this->superAdmin)
            ->withoutVite()
            ->get('/admin/billing/collections');

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('Admin/Billing/Collections/Index')
            ->where('collections.data.0.at', $iso)
        );

        $source = file_get_contents(
            base_path('resources/js/Pages/Admin/Billing/Collections/Index.vue'),
        );
        $this->assertNotFalse($source, 'Collections/Index.vue must be readable.');

        $this->assertStringContainsString(
            "import { formatBRL, formatDateBR } from '@/lib/format';",
            $source,
            'Collections/Index.vue must use the shared formatDateBR helper from @/lib/format.',
        );
        $this->assertStringNotContainsString(
            "String(d.getDate()).padStart(2, '0');",
            $source,
            'Collections/Index.vue must not redefine a local date formatter (regression for issue 007).',
        );
    }
}
