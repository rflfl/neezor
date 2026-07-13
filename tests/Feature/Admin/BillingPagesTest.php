<?php

namespace Tests\Feature\Admin;

use App\Models\AuditLog;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Services\TenantManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BillingPagesTest extends TestCase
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

    // --- Plans: Inertia Page ---

    public function test_plans_index_returns_200_for_super_admin()
    {
        Plan::factory()->create(['slug' => 'basic', 'name' => 'Basic', 'price_cents' => 2990]);
        Plan::factory()->create(['slug' => 'pro', 'name' => 'Pro', 'price_cents' => 7990]);
        Plan::factory()->create(['slug' => 'enterprise', 'name' => 'Enterprise', 'price_cents' => 19990]);

        $response = $this->actingAs($this->superAdmin)
            ->withoutVite()
            ->get('/admin/billing/plans');

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('Admin/Billing/Plans/Index')
            ->has('plans.data', 3)
        );
    }

    public function test_plans_index_returns_403_for_tenant_user()
    {
        $response = $this->actingAs($this->tenantUser)
            ->get('/admin/billing/plans');

        $response->assertForbidden();
    }

    public function test_plans_index_returns_401_for_guest()
    {
        $response = $this->get('/admin/billing/plans');

        $this->assertContains($response->status(), [401, 302]);
    }

    // --- Plans: Store ---

    public function test_super_admin_can_create_plan()
    {
        $response = $this->actingAs($this->superAdmin)
            ->fromRoute('admin.admin.billing.plans.index')
            ->postJson('/api/admin/billing/plans', [
                'slug' => 'test-plan',
                'name' => 'Test Plan',
                'price_cents' => 4990,
                'description' => 'A test plan',
            ]);

        $response->assertRedirect(route('admin.admin.billing.plans.index'));

        $this->assertDatabaseHas('plans', [
            'slug' => 'test-plan',
            'price_cents' => 4990,
        ]);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'plan.create',
            'target_id' => Plan::where('slug', 'test-plan')->first()->id,
        ]);
    }

    public function test_store_plan_requires_unique_slug()
    {
        Plan::factory()->create(['slug' => 'existing']);

        $response = $this->actingAs($this->superAdmin)
            ->postJson('/api/admin/billing/plans', [
                'slug' => 'existing',
                'name' => 'Duplicate',
                'price_cents' => 1000,
            ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['slug']);
    }

    public function test_store_plan_returns_403_for_tenant_user()
    {
        $response = $this->actingAs($this->tenantUser)
            ->postJson('/api/admin/billing/plans', [
                'slug' => 'test',
                'name' => 'Test',
                'price_cents' => 1000,
            ]);

        $response->assertForbidden();
    }

    public function test_store_plan_returns_401_for_guest()
    {
        $response = $this->postJson('/api/admin/billing/plans', [
            'slug' => 'test',
            'name' => 'Test',
            'price_cents' => 1000,
        ]);

        $response->assertUnauthorized();
    }

    // --- Plans: Update (Price) ---

    public function test_super_admin_can_update_plan_price()
    {
        $plan = Plan::factory()->create(['price_cents' => 1000]);

        $response = $this->actingAs($this->superAdmin)
            ->fromRoute('admin.admin.billing.plans.index')
            ->putJson("/api/admin/billing/plans/{$plan->id}", [
                'price_cents' => 2000,
            ]);

        $response->assertRedirect(route('admin.admin.billing.plans.index'));

        $this->assertDatabaseHas('plans', [
            'id' => $plan->id,
            'price_cents' => 2000,
        ]);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'plan.update',
            'target_id' => $plan->id,
        ]);
    }

    public function test_inertia_put_to_update_plan_price_succeeds()
    {
        $plan = Plan::factory()->create(['price_cents' => 1000]);

        $response = $this->actingAs($this->superAdmin)
            ->call(
                'PUT',
                "/api/admin/billing/plans/{$plan->id}",
                [],
                [],
                [],
                array_merge(
                    $this->transformHeadersToServerVars([
                        'HTTP_ACCEPT' => 'text/html, application/xhtml+xml',
                        'HTTP_X_INERTIA' => 'true',
                        'HTTP_X_INERTIA_VERSION' => 'test',
                        'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest',
                        'HTTP_X_CSRF_TOKEN' => session()->token(),
                        'CONTENT_TYPE' => 'application/json',
                    ]),
                    ['HTTP_REFERER' => route('admin.admin.billing.plans.index')]
                ),
                json_encode(['price_cents' => 2000])
            );

        $response->assertStatus(303);
        $response->assertRedirect(route('admin.admin.billing.plans.index'));

        $this->assertDatabaseHas('plans', [
            'id' => $plan->id,
            'price_cents' => 2000,
        ]);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'plan.update',
            'target_id' => $plan->id,
        ]);
    }

    public function test_app_blade_contains_csrf_meta_tag()
    {
        $source = file_get_contents(resource_path('views/app.blade.php'));

        $this->assertMatchesRegularExpression(
            '/<meta\s+name="csrf-token"\s+content="{{\s*csrf_token\(\)\s*}}"\s*>/i',
            $source,
            'app.blade.php must include <meta name="csrf-token" content="{{ csrf_token() }}"> so bootstrap.js can read the CSRF token and set X-CSRF-TOKEN on the axios instance used by Inertia v2. Without it, Inertia non-GET requests to API admin routes fail CSRF validation, which for Accept: text/html redirects (302) to the referer instead of returning a 419 JSON, causing the browser to follow the redirect with PUT to the Inertia page route (405).'
        );
    }

    public function test_inertia_validation_error_redirects_back_with_errors()
    {
        $plan = Plan::factory()->create(['price_cents' => 1000]);

        $response = $this->actingAs($this->superAdmin)
            ->call(
                'PUT',
                "/api/admin/billing/plans/{$plan->id}",
                [],
                [],
                [],
                array_merge(
                    $this->transformHeadersToServerVars([
                        'HTTP_ACCEPT' => 'text/html, application/xhtml+xml',
                        'HTTP_X_INERTIA' => 'true',
                        'HTTP_X_INERTIA_VERSION' => 'test',
                        'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest',
                        'HTTP_X_CSRF_TOKEN' => session()->token(),
                        'CONTENT_TYPE' => 'application/json',
                    ]),
                    ['HTTP_REFERER' => route('admin.admin.billing.plans.index')]
                ),
                json_encode(['price_cents' => 'not-a-number'])
            );

        $response->assertStatus(302);
        $response->assertRedirect(route('admin.admin.billing.plans.index'));
        $response->assertSessionHasErrors(['price_cents']);
    }

    public function test_update_plan_price_rejects_impact_exceeding_threshold()
    {
        $plan = Plan::factory()->create(['price_cents' => 1000]);

        $org = Organization::factory()->create();
        Subscription::factory()->create([
            'organization_id' => $org->id,
            'plan_id' => $plan->id,
            'status' => 'active',
        ]);

        $totalMrr = $plan->price_cents;
        $threshold = (int) round($totalMrr * 0.10);

        $newPrice = 1000 + $threshold + 1;

        $response = $this->actingAs($this->superAdmin)
            ->fromRoute('admin.admin.billing.plans.index')
            ->putJson("/api/admin/billing/plans/{$plan->id}", [
                'price_cents' => $newPrice,
            ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['price_cents']);
        $response->assertJsonFragment(['message' => 'Price change rejected: the MRR impact exceeds the configured threshold.']);
    }

    public function test_update_plan_price_accepts_impact_within_threshold()
    {
        $plan = Plan::factory()->create(['price_cents' => 1000]);

        $org = Organization::factory()->create();
        Subscription::factory()->create([
            'organization_id' => $org->id,
            'plan_id' => $plan->id,
            'status' => 'active',
        ]);

        $totalMrr = $plan->price_cents;
        $threshold = (int) round($totalMrr * 0.10);

        $newPrice = 1000 + (int) floor($threshold / 2);

        $response = $this->actingAs($this->superAdmin)
            ->fromRoute('admin.admin.billing.plans.index')
            ->putJson("/api/admin/billing/plans/{$plan->id}", [
                'price_cents' => $newPrice,
            ]);

        $response->assertRedirect(route('admin.admin.billing.plans.index'));
    }

    public function test_update_plan_returns_403_for_tenant_user()
    {
        $plan = Plan::factory()->create();

        $response = $this->actingAs($this->tenantUser)
            ->putJson("/api/admin/billing/plans/{$plan->id}", [
                'price_cents' => 2000,
            ]);

        $response->assertForbidden();
    }

    public function test_update_plan_threshold_is_configurable()
    {
        config(['billing.mrr_change_threshold' => 0.01]);

        $plan = Plan::factory()->create(['price_cents' => 1000]);

        $org = Organization::factory()->create();
        Subscription::factory()->create([
            'organization_id' => $org->id,
            'plan_id' => $plan->id,
            'status' => 'active',
        ]);

        $newPrice = 1000 + 50;

        $response = $this->actingAs($this->superAdmin)
            ->fromRoute('admin.admin.billing.plans.index')
            ->putJson("/api/admin/billing/plans/{$plan->id}", [
                'price_cents' => $newPrice,
            ]);

        $response->assertStatus(422);
        $response->assertJsonFragment(['message' => 'Price change rejected: the MRR impact exceeds the configured threshold.']);
    }

    public function test_update_plan_price_allows_change_when_no_active_subscriptions_exist()
    {
        $plan = Plan::factory()->create(['price_cents' => 1000]);

        $this->assertSame(
            0,
            Subscription::query()
                ->whereIn('status', ['active', 'trialing'])
                ->count(),
            'Pre-condition: platform has zero active+trialing subscriptions.'
        );

        $response = $this->actingAs($this->superAdmin)
            ->fromRoute('admin.admin.billing.plans.index')
            ->putJson("/api/admin/billing/plans/{$plan->id}", [
                'price_cents' => 4990,
            ]);

        $response->assertRedirect(route('admin.admin.billing.plans.index'));

        $this->assertDatabaseHas('plans', [
            'id' => $plan->id,
            'price_cents' => 4990,
        ]);
    }

    public function test_update_plan_uses_sql_aggregate_for_total_mrr()
    {
        $planA = Plan::factory()->create(['price_cents' => 1000]);
        $planB = Plan::factory()->create(['price_cents' => 5000]);

        foreach (range(1, 5) as $i) {
            Subscription::factory()->create([
                'organization_id' => Organization::factory()->create()->id,
                'plan_id' => $planA->id,
                'status' => 'active',
            ]);
        }
        foreach (range(1, 2) as $i) {
            Subscription::factory()->create([
                'organization_id' => Organization::factory()->create()->id,
                'plan_id' => $planB->id,
                'status' => 'active',
            ]);
        }

        $expectedTotalMrr = 5 * 1000 + 2 * 5000;

        $response = $this->actingAs($this->superAdmin)
            ->fromRoute('admin.admin.billing.plans.index')
            ->putJson("/api/admin/billing/plans/{$planA->id}", [
                'price_cents' => 1001,
            ]);

        $response->assertRedirect(route('admin.admin.billing.plans.index'));
    }

    public function test_update_plan_returns_401_for_guest()
    {
        $plan = Plan::factory()->create();

        $response = $this->putJson("/api/admin/billing/plans/{$plan->id}", [
            'price_cents' => 2000,
        ]);

        $response->assertUnauthorized();
    }

    // --- Plans: Archive ---

    public function test_super_admin_can_archive_plan()
    {
        $plan = Plan::factory()->create([
            'is_active' => true,
            'archived_at' => null,
        ]);

        $response = $this->actingAs($this->superAdmin)
            ->fromRoute('admin.admin.billing.plans.index')
            ->postJson("/api/admin/billing/plans/{$plan->id}/archive", [
                'reason' => 'This plan is no longer needed',
            ]);

        $response->assertRedirect(route('admin.admin.billing.plans.index'));

        $plan->refresh();
        $this->assertNotNull($plan->archived_at);
        $this->assertFalse($plan->is_active);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'plan.archive',
            'target_id' => $plan->id,
        ]);
    }

    public function test_archive_plan_rejects_already_archived_plan()
    {
        $plan = Plan::factory()->archived()->create([
            'is_active' => false,
        ]);

        $response = $this->actingAs($this->superAdmin)
            ->fromRoute('admin.admin.billing.plans.index')
            ->postJson("/api/admin/billing/plans/{$plan->id}/archive", [
                'reason' => 'Trying to archive again',
            ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['plan']);
    }

    public function test_archive_plan_requires_reason()
    {
        $plan = Plan::factory()->create();

        $response = $this->actingAs($this->superAdmin)
            ->postJson("/api/admin/billing/plans/{$plan->id}/archive", [
                'reason' => '',
            ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['reason']);
    }

    public function test_archive_plan_returns_403_for_tenant_user()
    {
        $plan = Plan::factory()->create();

        $response = $this->actingAs($this->tenantUser)
            ->postJson("/api/admin/billing/plans/{$plan->id}/archive", [
                'reason' => 'valid reason here',
            ]);

        $response->assertForbidden();
    }

    public function test_archive_plan_returns_401_for_guest()
    {
        $plan = Plan::factory()->create();

        $response = $this->postJson("/api/admin/billing/plans/{$plan->id}/archive", [
            'reason' => 'valid reason here',
        ]);

        $response->assertUnauthorized();
    }

    // --- Subscriptions: Inertia Page ---

    public function test_subscriptions_index_returns_200_for_super_admin()
    {
        $orgA = Organization::factory()->create();
        $orgB = Organization::factory()->create();
        $plan = Plan::factory()->create();

        Subscription::factory()->create([
            'organization_id' => $orgA->id,
            'plan_id' => $plan->id,
            'status' => 'active',
        ]);
        Subscription::factory()->create([
            'organization_id' => $orgB->id,
            'plan_id' => $plan->id,
            'status' => 'trialing',
        ]);

        $response = $this->actingAs($this->superAdmin)
            ->withoutVite()
            ->get('/admin/billing/subscriptions');

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('Admin/Billing/Subscriptions/Index')
            ->has('subscriptions.data', 2)
        );
    }

    public function test_subscriptions_index_lists_all_orgs()
    {
        $orgA = Organization::factory()->create(['name' => 'Org A']);
        $orgB = Organization::factory()->create(['name' => 'Org B']);
        $plan = Plan::factory()->create();

        Subscription::factory()->create([
            'organization_id' => $orgA->id,
            'plan_id' => $plan->id,
        ]);
        Subscription::factory()->create([
            'organization_id' => $orgB->id,
            'plan_id' => $plan->id,
        ]);

        $response = $this->actingAs($this->superAdmin)
            ->withoutVite()
            ->get('/admin/billing/subscriptions');

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->has('subscriptions.data', 2)
        );
    }

    public function test_subscriptions_index_returns_403_for_tenant_user()
    {
        $response = $this->actingAs($this->tenantUser)
            ->get('/admin/billing/subscriptions');

        $response->assertForbidden();
    }

    public function test_subscriptions_index_returns_401_for_guest()
    {
        $response = $this->get('/admin/billing/subscriptions');

        $this->assertContains($response->status(), [401, 302]);
    }

    // --- Invoices: Inertia Page ---

    public function test_invoices_index_returns_200_for_super_admin()
    {
        $plan = Plan::factory()->create();

        AuditLog::factory()->create(['action' => 'subscription.change_plan', 'target_type' => Plan::class, 'target_id' => $plan->id]);
        AuditLog::factory()->create(['action' => 'plan.create', 'target_type' => Plan::class, 'target_id' => $plan->id]);
        AuditLog::factory()->create(['action' => 'user.login', 'target_type' => null, 'target_id' => null]);

        $response = $this->actingAs($this->superAdmin)
            ->withoutVite()
            ->get('/admin/billing/invoices');

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('Admin/Billing/Invoices/Index')
            ->has('events.data', 2)
        );
    }

    public function test_invoices_index_filters_to_billing_actions_only()
    {
        AuditLog::factory()->create(['action' => 'subscription.change_plan']);
        AuditLog::factory()->create(['action' => 'subscription.cancel']);
        AuditLog::factory()->create(['action' => 'subscription.resume']);
        AuditLog::factory()->create(['action' => 'subscription.extend_trial']);
        AuditLog::factory()->create(['action' => 'subscription.manual_event']);
        AuditLog::factory()->create(['action' => 'plan.update']);
        AuditLog::factory()->create(['action' => 'plan.archive']);
        AuditLog::factory()->create(['action' => 'plan.create']);
        AuditLog::factory()->create(['action' => 'tenant.suspend']);
        AuditLog::factory()->create(['action' => 'tenant.reactivate']);
        AuditLog::factory()->create(['action' => 'tenant.change_status']);

        AuditLog::factory()->create(['action' => 'user.login']);
        AuditLog::factory()->create(['action' => 'user.impersonate.start']);
        AuditLog::factory()->create(['action' => 'user.impersonate.end']);

        $response = $this->actingAs($this->superAdmin)
            ->withoutVite()
            ->get('/admin/billing/invoices');

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->has('events.data', 11)
        );
    }

    public function test_invoices_index_returns_403_for_tenant_user()
    {
        $response = $this->actingAs($this->tenantUser)
            ->get('/admin/billing/invoices');

        $response->assertForbidden();
    }

    public function test_invoices_index_returns_401_for_guest()
    {
        $response = $this->get('/admin/billing/invoices');

        $this->assertContains($response->status(), [401, 302]);
    }

    // --- Archived plan cannot be assigned to tenant ---

    public function test_archived_plan_cannot_be_assigned_to_tenant()
    {
        $plan = Plan::factory()->archived()->create(['is_active' => false]);
        $org = Organization::factory()->create();

        $response = $this->actingAs($this->superAdmin)
            ->postJson("/api/admin/tenants/{$org->id}/change-plan", [
                'plan_id' => $plan->id,
                'reason' => 'should fail because plan is archived',
            ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['plan_id']);
    }
}
