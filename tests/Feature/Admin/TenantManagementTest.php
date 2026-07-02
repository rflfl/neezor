<?php

namespace Tests\Feature\Admin;

use App\Models\AuditLog;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Billing\BillingProvider;
use App\Services\TenantManager;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TenantManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $superAdmin;

    private Organization $org;

    protected function setUp(): void
    {
        parent::setUp();
        TenantManager::clearCurrentTenant();

        $this->superAdmin = User::factory()->superAdmin()->create();

        $this->org = Organization::factory()->create([
            'status' => 'active',
            'plan' => 'basic',
        ]);
    }

    // --- FormRequest Unit-Like Tests ---

    public function test_suspend_request_rejects_reason_shorter_than_5_chars()
    {
        $response = $this->actingAs($this->superAdmin)
            ->postJson("/api/admin/tenants/{$this->org->id}/suspend", ['reason' => 'abc']);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['reason']);
    }

    public function test_suspend_request_rejects_reason_longer_than_250_chars()
    {
        $response = $this->actingAs($this->superAdmin)
            ->postJson("/api/admin/tenants/{$this->org->id}/suspend", ['reason' => str_repeat('a', 251)]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['reason']);
    }

    public function test_reactivate_request_rejects_reason_shorter_than_5_chars()
    {
        Subscription::factory()->canceled()->create([
            'organization_id' => $this->org->id,
            'plan_id' => Plan::factory()->create()->id,
        ]);
        $this->org->update(['status' => 'suspended']);

        $response = $this->actingAs($this->superAdmin)
            ->postJson("/api/admin/tenants/{$this->org->id}/reactivate", ['reason' => 'abc']);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['reason']);
    }

    public function test_reactivate_request_rejects_reason_longer_than_250_chars()
    {
        Subscription::factory()->canceled()->create([
            'organization_id' => $this->org->id,
            'plan_id' => Plan::factory()->create()->id,
        ]);
        $this->org->update(['status' => 'suspended']);

        $response = $this->actingAs($this->superAdmin)
            ->postJson("/api/admin/tenants/{$this->org->id}/reactivate", ['reason' => str_repeat('a', 251)]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['reason']);
    }

    public function test_extend_trial_request_rejects_days_less_than_1()
    {
        $response = $this->actingAs($this->superAdmin)
            ->postJson("/api/admin/tenants/{$this->org->id}/extend-trial", ['days' => 0, 'reason' => 'valid reason here']);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['days']);
    }

    public function test_extend_trial_request_rejects_days_greater_than_365()
    {
        $response = $this->actingAs($this->superAdmin)
            ->postJson("/api/admin/tenants/{$this->org->id}/extend-trial", ['days' => 366, 'reason' => 'valid reason here']);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['days']);
    }

    public function test_change_plan_request_rejects_archived_plan()
    {
        $archivedPlan = Plan::factory()->archived()->create();

        $response = $this->actingAs($this->superAdmin)
            ->postJson("/api/admin/tenants/{$this->org->id}/change-plan", [
                'plan_id' => $archivedPlan->id,
                'reason' => 'valid reason here',
            ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['plan_id']);
    }

    // --- Integration: Inertia pages ---

    public function test_index_returns_200_for_super_admin()
    {
        $response = $this->actingAs($this->superAdmin)
            ->withoutVite()
            ->get('/admin/tenants');

        $response->assertOk();
    }

    public function test_index_lists_all_tenants_across_orgs()
    {
        Organization::factory()->count(3)->create();

        $response = $this->actingAs($this->superAdmin)
            ->withoutVite()
            ->get('/admin/tenants');

        $response->assertOk();
        // parent setUp creates 1 org + our setUp creates 1 + 3 more = 5
        $response->assertInertia(fn ($page) => $page
            ->component('Admin/Tenants/Index')
            ->has('tenants.data', 5)
        );
    }

    public function test_index_supports_status_filter()
    {
        Organization::factory()->create(['status' => 'trial']);
        Organization::factory()->create(['status' => 'suspended']);

        $response = $this->actingAs($this->superAdmin)
            ->withoutVite()
            ->get('/admin/tenants?status=active');

        $response->assertOk();
        // parent setUp creates 1 active org + our setUp creates 1 active org = 2
        $response->assertInertia(fn ($page) => $page
            ->component('Admin/Tenants/Index')
            ->has('tenants.data', 2)
        );
    }

    public function test_index_supports_plan_filter()
    {
        Organization::factory()->create(['plan' => 'pro']);
        Organization::factory()->create(['plan' => 'enterprise']);

        $response = $this->actingAs($this->superAdmin)
            ->withoutVite()
            ->get('/admin/tenants?plan=pro');

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('Admin/Tenants/Index')
            ->has('tenants.data', 1)
        );
    }

    public function test_index_supports_search_by_name()
    {
        Organization::factory()->create(['name' => 'Unique Salon Name']);

        $response = $this->actingAs($this->superAdmin)
            ->withoutVite()
            ->get('/admin/tenants?q=Unique');

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('Admin/Tenants/Index')
            ->has('tenants.data', 1)
        );
    }

    public function test_show_returns_200_for_super_admin()
    {
        $response = $this->actingAs($this->superAdmin)
            ->withoutVite()
            ->get("/admin/tenants/{$this->org->id}");

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('Admin/Tenants/Show')
        );
    }

    public function test_show_displays_plan_status_users_and_totals()
    {
        Subscription::factory()->create([
            'organization_id' => $this->org->id,
            'plan_id' => Plan::factory()->create(['slug' => 'pro'])->id,
        ]);

        $user = User::factory()->create();
        $this->org->users()->attach($user, ['role' => 'admin']);

        $response = $this->actingAs($this->superAdmin)
            ->withoutVite()
            ->get("/admin/tenants/{$this->org->id}");

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('Admin/Tenants/Show')
            ->has('tenant')
            ->has('subscription')
            ->has('totals')
        );
    }

    // --- Integration: State-changing actions ---

    public function test_suspend_sets_organization_status_to_suspended()
    {
        Subscription::factory()->create([
            'organization_id' => $this->org->id,
            'plan_id' => Plan::factory()->create()->id,
        ]);

        $this->actingAs($this->superAdmin)
            ->postJson("/api/admin/tenants/{$this->org->id}/suspend", ['reason' => 'valid reason here'])
            ->assertOk();

        $this->assertDatabaseHas('organizations', [
            'id' => $this->org->id,
            'status' => 'suspended',
        ]);
    }

    public function test_suspend_sets_subscription_status_to_canceled()
    {
        Subscription::factory()->create([
            'organization_id' => $this->org->id,
            'plan_id' => Plan::factory()->create()->id,
        ]);

        $this->actingAs($this->superAdmin)
            ->postJson("/api/admin/tenants/{$this->org->id}/suspend", ['reason' => 'valid reason here'])
            ->assertOk();

        $this->assertDatabaseHas('subscriptions', [
            'organization_id' => $this->org->id,
            'status' => 'canceled',
        ]);
    }

    public function test_suspend_writes_audit_log_entry()
    {
        Subscription::factory()->create([
            'organization_id' => $this->org->id,
            'plan_id' => Plan::factory()->create()->id,
        ]);

        $this->actingAs($this->superAdmin)
            ->postJson("/api/admin/tenants/{$this->org->id}/suspend", ['reason' => 'testing suspension'])
            ->assertOk();

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'tenant.suspend',
            'target_type' => Organization::class,
            'target_id' => $this->org->id,
            'actor_id' => $this->superAdmin->id,
        ]);

        $log = AuditLog::where('action', 'tenant.suspend')
            ->where('target_id', $this->org->id)
            ->first();

        $this->assertEquals('testing suspension', $log->metadata['reason']);
    }

    public function test_reactivate_reverses_suspension()
    {
        Subscription::factory()->canceled()->create([
            'organization_id' => $this->org->id,
            'plan_id' => Plan::factory()->create()->id,
        ]);
        $this->org->update(['status' => 'suspended']);

        $this->actingAs($this->superAdmin)
            ->postJson("/api/admin/tenants/{$this->org->id}/reactivate", ['reason' => 'valid reason here'])
            ->assertOk();

        $this->assertDatabaseHas('organizations', [
            'id' => $this->org->id,
            'status' => 'active',
        ]);

        $this->assertDatabaseHas('subscriptions', [
            'organization_id' => $this->org->id,
            'status' => 'active',
        ]);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'tenant.reactivate',
            'target_id' => $this->org->id,
        ]);
    }

    public function test_change_plan_updates_subscription_and_organization_plan()
    {
        Subscription::factory()->create([
            'organization_id' => $this->org->id,
            'plan_id' => Plan::factory()->create()->id,
        ]);
        $newPlan = Plan::factory()->create(['slug' => 'enterprise', 'price_cents' => 49900]);

        $this->actingAs($this->superAdmin)
            ->postJson("/api/admin/tenants/{$this->org->id}/change-plan", [
                'plan_id' => $newPlan->id,
                'reason' => 'upgrading to enterprise',
            ])
            ->assertOk();

        $this->assertDatabaseHas('subscriptions', [
            'organization_id' => $this->org->id,
            'plan_id' => $newPlan->id,
            'plan_changed_by_user_id' => $this->superAdmin->id,
        ]);

        $this->assertDatabaseHas('organizations', [
            'id' => $this->org->id,
            'plan' => $newPlan->slug,
        ]);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'tenant.change_plan',
            'target_id' => $this->org->id,
        ]);
    }

    public function test_change_plan_rejects_archived_plan_with_422()
    {
        Subscription::factory()->create([
            'organization_id' => $this->org->id,
            'plan_id' => Plan::factory()->create()->id,
        ]);
        $archivedPlan = Plan::factory()->archived()->create();

        $this->actingAs($this->superAdmin)
            ->postJson("/api/admin/tenants/{$this->org->id}/change-plan", [
                'plan_id' => $archivedPlan->id,
                'reason' => 'valid reason here',
            ])
            ->assertStatus(422);
    }

    public function test_change_status_updates_both_rows()
    {
        Subscription::factory()->create([
            'organization_id' => $this->org->id,
            'plan_id' => Plan::factory()->create()->id,
        ]);

        $this->actingAs($this->superAdmin)
            ->postJson("/api/admin/tenants/{$this->org->id}/change-status", [
                'status' => 'suspended',
                'reason' => 'changing status manually',
            ])
            ->assertOk();

        $this->assertDatabaseHas('organizations', [
            'id' => $this->org->id,
            'status' => 'suspended',
        ]);

        $this->assertDatabaseHas('subscriptions', [
            'organization_id' => $this->org->id,
            'status' => 'suspended',
        ]);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'tenant.change_status',
            'target_id' => $this->org->id,
        ]);
    }

    public function test_change_status_rejects_invalid_status_with_422()
    {
        Subscription::factory()->create([
            'organization_id' => $this->org->id,
            'plan_id' => Plan::factory()->create()->id,
        ]);

        $this->actingAs($this->superAdmin)
            ->postJson("/api/admin/tenants/{$this->org->id}/change-status", [
                'status' => 'invalid_status',
                'reason' => 'valid reason here',
            ])
            ->assertStatus(422);
    }

    public function test_extend_trial_updates_trial_ends_at()
    {
        Subscription::factory()->trialing()->create([
            'organization_id' => $this->org->id,
            'plan_id' => Plan::factory()->create()->id,
        ]);

        $this->actingAs($this->superAdmin)
            ->postJson("/api/admin/tenants/{$this->org->id}/extend-trial", [
                'days' => 30,
                'reason' => 'extending trial for testing',
            ])
            ->assertOk();

        $subscription = Subscription::where('organization_id', $this->org->id)->first();
        $this->assertNotNull($subscription->trial_ends_at);

        $expectedEnd = Carbon::now()->addDays(30)->startOfDay();
        $actualEnd = $subscription->trial_ends_at->startOfDay();
        $this->assertEquals($expectedEnd->toDateString(), $actualEnd->toDateString());

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'tenant.extend_trial',
            'target_id' => $this->org->id,
        ]);
    }

    public function test_extend_trial_rejects_non_trialing_subscription_with_422()
    {
        Subscription::factory()->create([
            'organization_id' => $this->org->id,
            'plan_id' => Plan::factory()->create()->id,
            'status' => 'active',
        ]);

        $this->actingAs($this->superAdmin)
            ->postJson("/api/admin/tenants/{$this->org->id}/extend-trial", [
                'days' => 30,
                'reason' => 'valid reason here',
            ])
            ->assertStatus(422);
    }

    // --- Authorization: reason required ---

    public function test_every_action_requires_reason()
    {
        Subscription::factory()->create([
            'organization_id' => $this->org->id,
            'plan_id' => Plan::factory()->create()->id,
        ]);

        $endpoints = [
            'suspend',
            'reactivate',
            'change-plan',
            'change-status',
            'extend-trial',
        ];

        foreach ($endpoints as $endpoint) {
            $data = $endpoint === 'change-plan'
                ? ['plan_id' => Plan::factory()->create()->id]
                : ($endpoint === 'change-status'
                    ? ['status' => 'active']
                    : ($endpoint === 'extend-trial'
                        ? ['days' => 30]
                        : []));

            $response = $this->actingAs($this->superAdmin)
                ->postJson("/api/admin/tenants/{$this->org->id}/{$endpoint}", $data);

            $response->assertStatus(422);
            $response->assertJsonValidationErrors(['reason']);
        }
    }

    // --- Authorization: 403 for tenant user ---

    public function test_every_action_returns_403_for_tenant_user()
    {
        $tenantUser = User::factory()->create(['is_super_admin' => false]);
        $org = Organization::factory()->create();
        Subscription::factory()->create([
            'organization_id' => $org->id,
            'plan_id' => Plan::factory()->create()->id,
        ]);

        $endpoints = [
            'suspend',
            'reactivate',
            'change-plan',
            'change-status',
            'extend-trial',
        ];

        foreach ($endpoints as $endpoint) {
            $data = $endpoint === 'change-plan'
                ? ['plan_id' => 1, 'reason' => 'valid reason here']
                : ($endpoint === 'change-status'
                    ? ['status' => 'active', 'reason' => 'valid reason here']
                    : ($endpoint === 'extend-trial'
                        ? ['days' => 30, 'reason' => 'valid reason here']
                        : ['reason' => 'valid reason here']));

            $response = $this->actingAs($tenantUser)
                ->postJson("/api/admin/tenants/{$org->id}/{$endpoint}", $data);

            $response->assertForbidden();
        }
    }

    // --- Authorization: 401 for guest ---

    public function test_every_action_returns_401_for_guest()
    {
        $endpoints = [
            'suspend',
            'reactivate',
            'change-plan',
            'change-status',
            'extend-trial',
        ];

        foreach ($endpoints as $endpoint) {
            $response = $this->postJson("/api/admin/tenants/1/{$endpoint}", ['reason' => 'test']);

            $response->assertUnauthorized();
        }
    }

    // --- Inertia pages: 403 for tenant user ---

    public function test_inertia_pages_return_403_for_tenant_user()
    {
        $tenantUser = User::factory()->create(['is_super_admin' => false]);

        $this->actingAs($tenantUser)
            ->withoutVite()
            ->get('/admin/tenants')
            ->assertForbidden();

        $this->actingAs($tenantUser)
            ->withoutVite()
            ->get("/admin/tenants/{$this->org->id}")
            ->assertForbidden();
    }

    // --- Transaction atomicity ---

    public function test_action_does_not_write_audit_log_when_billing_fails()
    {
        Subscription::factory()->create([
            'organization_id' => $this->org->id,
            'plan_id' => Plan::factory()->create()->id,
        ]);

        // Mock BillingProvider to throw, simulating a DB failure inside the transaction
        $mock = $this->createMock(BillingProvider::class);
        $mock->method('cancel')
            ->willThrowException(new \RuntimeException('Billing failure'));
        $mock->method('driver')->willReturn('manual');
        $this->app->instance(BillingProvider::class, $mock);

        try {
            $this->actingAs($this->superAdmin)
                ->postJson("/api/admin/tenants/{$this->org->id}/suspend", ['reason' => 'valid reason here']);
        } catch (\RuntimeException) {
            // Expected
        }

        $this->assertDatabaseMissing('audit_logs', [
            'action' => 'tenant.suspend',
        ]);
    }

    // --- Show page data accuracy ---

    public function test_show_page_includes_totals_structure()
    {
        Subscription::factory()->create([
            'organization_id' => $this->org->id,
            'plan_id' => Plan::factory()->create()->id,
        ]);

        $response = $this->actingAs($this->superAdmin)
            ->withoutVite()
            ->get("/admin/tenants/{$this->org->id}");

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('Admin/Tenants/Show')
            ->has('totals')
            ->has('totals.daily_service_entries')
            ->has('totals.cash_transactions')
            ->has('totals.monthly_expenses')
        );
    }

    // --- Inertia pages: super admin access ---

    public function test_index_page_returns_200_for_super_admin()
    {
        $response = $this->actingAs($this->superAdmin)
            ->withoutVite()
            ->get('/admin/tenants');

        $response->assertOk();
    }

    public function test_show_page_returns_200_for_super_admin()
    {
        $response = $this->actingAs($this->superAdmin)
            ->withoutVite()
            ->get("/admin/tenants/{$this->org->id}");

        $response->assertOk();
    }

    // --- Domain exceptions from billing provider return 422 ---

    public function test_suspend_returns_422_when_no_active_subscription()
    {
        $this->actingAs($this->superAdmin)
            ->postJson("/api/admin/tenants/{$this->org->id}/suspend", ['reason' => 'valid reason here'])
            ->assertStatus(422)
            ->assertJson(['message' => 'No active subscription found.']);
    }

    public function test_reactivate_returns_422_when_no_active_subscription()
    {
        $this->actingAs($this->superAdmin)
            ->postJson("/api/admin/tenants/{$this->org->id}/reactivate", ['reason' => 'valid reason here'])
            ->assertStatus(422)
            ->assertJson(['message' => 'No active subscription found.']);
    }

    public function test_change_plan_returns_422_when_no_active_subscription()
    {
        $plan = Plan::factory()->create();

        $this->actingAs($this->superAdmin)
            ->postJson("/api/admin/tenants/{$this->org->id}/change-plan", [
                'plan_id' => $plan->id,
                'reason' => 'valid reason here',
            ])
            ->assertStatus(422)
            ->assertJson(['message' => 'No active subscription found.']);
    }

    public function test_change_status_returns_422_when_no_active_subscription()
    {
        $this->actingAs($this->superAdmin)
            ->postJson("/api/admin/tenants/{$this->org->id}/change-status", [
                'status' => 'active',
                'reason' => 'valid reason here',
            ])
            ->assertStatus(422)
            ->assertJson(['message' => 'No active subscription found.']);
    }

    public function test_extend_trial_returns_422_when_no_active_subscription()
    {
        $this->actingAs($this->superAdmin)
            ->postJson("/api/admin/tenants/{$this->org->id}/extend-trial", [
                'days' => 30,
                'reason' => 'valid reason here',
            ])
            ->assertStatus(422)
            ->assertJson(['message' => 'No active subscription found.']);
    }

    public function test_plan_archived_exception_from_billing_returns_422()
    {
        Subscription::factory()->create([
            'organization_id' => $this->org->id,
            'plan_id' => Plan::factory()->create()->id,
        ]);
        $plan = Plan::factory()->create();

        $mock = $this->createMock(BillingProvider::class);
        $mock->method('changePlan')
            ->willThrowException(new \App\Exceptions\Billing\PlanArchivedException('Custom archived message.'));
        $mock->method('driver')->willReturn('manual');
        $this->app->instance(BillingProvider::class, $mock);

        $this->actingAs($this->superAdmin)
            ->postJson("/api/admin/tenants/{$this->org->id}/change-plan", [
                'plan_id' => $plan->id,
                'reason' => 'valid reason here',
            ])
            ->assertStatus(422)
            ->assertJson(['message' => 'Custom archived message.']);
    }

    public function test_domain_exception_does_not_write_audit_log()
    {
        $this->actingAs($this->superAdmin)
            ->postJson("/api/admin/tenants/{$this->org->id}/suspend", ['reason' => 'valid reason here'])
            ->assertStatus(422);

        $this->assertDatabaseMissing('audit_logs', [
            'action' => 'tenant.suspend',
        ]);
    }

    public function test_suspend_audit_log_records_pre_mutation_status()
    {
        Subscription::factory()->create([
            'organization_id' => $this->org->id,
            'plan_id' => Plan::factory()->create()->id,
        ]);
        $this->assertSame('active', $this->org->status);

        $this->actingAs($this->superAdmin)
            ->postJson("/api/admin/tenants/{$this->org->id}/suspend", ['reason' => 'testing previous_status capture'])
            ->assertOk();

        $log = AuditLog::where('action', 'tenant.suspend')
            ->where('target_id', $this->org->id)
            ->first();

        $this->assertNotNull($log);
        $this->assertSame('active', $log->metadata['previous_status']);
    }

    public function test_reactivate_audit_log_records_pre_mutation_status()
    {
        Subscription::factory()->canceled()->create([
            'organization_id' => $this->org->id,
            'plan_id' => Plan::factory()->create()->id,
        ]);
        $this->org->update(['status' => 'suspended']);
        $this->assertSame('suspended', $this->org->fresh()->status);

        $this->actingAs($this->superAdmin)
            ->postJson("/api/admin/tenants/{$this->org->id}/reactivate", ['reason' => 'testing previous_status capture'])
            ->assertOk();

        $log = AuditLog::where('action', 'tenant.reactivate')
            ->where('target_id', $this->org->id)
            ->first();

        $this->assertNotNull($log);
        $this->assertSame('suspended', $log->metadata['previous_status']);
    }

    public function test_extend_trial_audit_log_records_pre_mutation_trial_ends_at()
    {
        $originalTrialEnd = Carbon::now()->addDays(3);

        Subscription::factory()->trialing()->create([
            'organization_id' => $this->org->id,
            'plan_id' => Plan::factory()->create()->id,
            'trial_ends_at' => $originalTrialEnd,
            'current_period_end' => $originalTrialEnd,
        ]);

        $this->actingAs($this->superAdmin)
            ->postJson("/api/admin/tenants/{$this->org->id}/extend-trial", [
                'days' => 30,
                'reason' => 'testing previous_trial_ends_at capture',
            ])
            ->assertOk();

        $log = AuditLog::where('action', 'tenant.extend_trial')
            ->where('target_id', $this->org->id)
            ->first();

        $this->assertNotNull($log);
        $this->assertNotNull($log->metadata['previous_trial_ends_at']);
        $this->assertNotNull($log->metadata['new_trial_ends_at']);
        $this->assertNotSame(
            $log->metadata['previous_trial_ends_at'],
            $log->metadata['new_trial_ends_at']
        );
    }
}
