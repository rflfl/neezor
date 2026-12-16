<?php

namespace Tests\Feature\Api;

use App\Enums\Billing\PaymentMethod;
use App\Exceptions\Billing\AsaasValidationException;
use App\Exceptions\Billing\OrganizationSuspendedException;
use App\Exceptions\Billing\PlanArchivedException;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\Professional;
use App\Models\Service;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Admin\AuditLogger;
use App\Services\Billing\AsaasBillingProvider;
use App\Services\Billing\BillingProvider;
use App\Services\Billing\BillingProviderResolver;
use App\Services\TenantManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Mockery;
use RuntimeException;
use Tests\TestCase;

/**
 * Integration tests for `App\Http\Controllers\Api\BillingController` (4 endpoints).
 *
 * The provider is mocked via `Mockery::mock(BillingProvider::class)` per the
 * TechSpec's "Testing Approach" section. Routes are registered globally in
 * `routes/api.php`.
 */
class BillingControllerTest extends TestCase
{
    use RefreshDatabase;

    private Plan $basicPlan;

    private Plan $proPlan;

    private Plan $enterprisePlan;

    protected function setUp(): void
    {
        parent::setUp();

        $this->basicPlan = Plan::factory()->create([
            'slug' => 'basic',
            'name' => 'Basic',
            'price_cents' => 7900,
            'currency' => 'BRL',
            'features' => [
                'max_customers' => 100,
                'max_professionals' => 5,
                'max_users' => 3,
                'max_services' => 20,
            ],
        ]);

        $this->proPlan = Plan::factory()->create([
            'slug' => 'pro',
            'name' => 'Pro',
            'price_cents' => 19900,
            'currency' => 'BRL',
            'features' => [
                'max_customers' => 1000,
                'max_professionals' => 25,
                'max_users' => 10,
                'max_services' => 100,
            ],
        ]);

        $this->enterprisePlan = Plan::factory()->create([
            'slug' => 'enterprise',
            'name' => 'Enterprise',
            'price_cents' => 49900,
            'currency' => 'BRL',
            'features' => [
                'max_customers' => 50000,
                'max_professionals' => 200,
                'max_users' => 50,
                'max_services' => 5000,
            ],
        ]);
    }

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    /**
     * Bind a `BillingProvider` mock to the container. By default the mock
     * returns `$subscription` for `getCurrentSubscription`; tests that exercise
     * `changePlan` MUST override `changePlan` themselves.
     */
    private function bindBillingProviderMock(Organization $org, ?Subscription $subscription): BillingProvider
    {
        $billing = Mockery::mock(BillingProvider::class);
        $billing->shouldReceive('getCurrentSubscription')
            ->with(Mockery::on(fn ($arg) => $arg instanceof Organization && $arg->id === $org->id))
            ->andReturn($subscription)
            ->byDefault();

        $this->app->instance(BillingProvider::class, $billing);

        return $billing;
    }

    /**
     * Provision an org + a user attached with the given role, set the tenant,
     * create an active Subscription on the `basic` plan, and bind a
     * `BillingProvider` mock that returns that subscription from
     * `getCurrentSubscription`.
     *
     * @return array{0: Organization, 1: User, 2: Subscription}
     */
    private function provisionOrgWithBasicSubscription(string $role = 'admin'): array
    {
        $org = Organization::factory()->create([
            'plan' => 'basic',
            'status' => 'active',
        ]);
        $user = User::factory()->create();
        $user->organizations()->attach($org, ['role' => $role]);
        $user->update(['current_organization_id' => $org->id]);

        $subscription = Subscription::factory()->create([
            'organization_id' => $org->id,
            'plan_id' => $this->basicPlan->id,
            'status' => 'active',
        ]);

        TenantManager::setCurrentTenant($org);

        $this->bindBillingProviderMock($org, $subscription);

        return [$org, $user, $subscription];
    }

    // -- snapshot endpoint -------------------------------------------------

    public function test_snapshot_returns_full_shape_for_admin(): void
    {
        [$org, $admin] = $this->provisionOrgWithBasicSubscription('admin');

        $response = $this->actingAs($admin)->getJson('/api/billing/snapshot');

        $response->assertOk();
        $response->assertJsonStructure([
            'subscription' => [
                'id',
                'status',
                'plan' => ['id', 'slug', 'name', 'price_cents', 'currency'],
                'trial_ends_at',
                'current_period_start',
                'current_period_end',
                'cancel_at_period_end',
                'cancel_scheduled_at',
                'plan_changed_by_user_id',
            ],
            'usage' => ['customers', 'professionals', 'users', 'services'],
            'caps' => ['customers', 'professionals', 'users', 'services'],
            'can_change',
            'payment_method' => ['provider', 'status'],
            'history',
        ]);

        $this->assertTrue($response->json('can_change'));
        $this->assertSame('basic', $response->json('subscription.plan.slug'));
        $this->assertNull($response->json('caps.customers'));
        $this->assertSame(5, $response->json('caps.professionals'));
        $this->assertSame(3, $response->json('caps.users'));
        $this->assertSame(20, $response->json('caps.services'));
        $this->assertIsArray($response->json('history'));
    }

    public function test_snapshot_returns_full_shape_for_attendant(): void
    {
        [$org, $attendant] = $this->provisionOrgWithBasicSubscription('attendant');

        $response = $this->actingAs($attendant)->getJson('/api/billing/snapshot');

        $response->assertOk();
        $this->assertFalse($response->json('can_change'));
        $this->assertSame(['customers', 'professionals', 'users', 'services'], array_keys($response->json('usage')));
        $this->assertSame(['customers', 'professionals', 'users', 'services'], array_keys($response->json('caps')));
    }

    public function test_snapshot_includes_started_row_after_signup(): void
    {
        [$org, $admin] = $this->provisionOrgWithBasicSubscription('admin');

        AuditLog::create([
            'actor_id' => $admin->id,
            'action' => 'subscription.started',
            'target_type' => Organization::class,
            'target_id' => $org->id,
            'metadata' => [
                'plan' => 'basic',
                'trial_days' => 14,
                'trial_ends_at' => now()->addDays(14)->toIso8601String(),
                'source' => 'signup',
            ],
            'created_at' => now()->subMinutes(30),
        ]);

        $response = $this->actingAs($admin)->getJson('/api/billing/snapshot');
        $response->assertOk();

        $history = $response->json('history');
        $this->assertNotEmpty($history);
        $first = $history[0];
        $this->assertSame('subscription.started', $first['action']);
        $this->assertSame($admin->name, $first['by']);
        $this->assertSame('signup', $first['source']);
    }

    public function test_snapshot_caps_history_at_50_rows(): void
    {
        [$org, $admin] = $this->provisionOrgWithBasicSubscription('admin');

        for ($i = 0; $i < 60; $i++) {
            AuditLog::create([
                'actor_id' => $admin->id,
                'action' => 'subscription.test_event',
                'target_type' => Organization::class,
                'target_id' => $org->id,
                'metadata' => ['i' => $i],
                'created_at' => now()->subSeconds(120 - $i),
            ]);
        }

        $response = $this->actingAs($admin)->getJson('/api/billing/snapshot');
        $response->assertOk();

        $this->assertCount(50, $response->json('history'));
    }

    public function test_snapshot_excludes_non_subscription_actions(): void
    {
        [$org, $admin] = $this->provisionOrgWithBasicSubscription('admin');

        AuditLog::create([
            'actor_id' => $admin->id,
            'action' => 'tenant.suspend',
            'target_type' => Organization::class,
            'target_id' => $org->id,
            'metadata' => ['reason' => 'test'],
        ]);
        AuditLog::create([
            'actor_id' => $admin->id,
            'action' => 'subscription.started',
            'target_type' => Organization::class,
            'target_id' => $org->id,
            'metadata' => ['plan' => 'basic', 'source' => 'signup'],
        ]);

        $response = $this->actingAs($admin)->getJson('/api/billing/snapshot');
        $response->assertOk();

        $actions = array_column($response->json('history'), 'action');
        $this->assertContains('subscription.started', $actions);
        $this->assertNotContains('tenant.suspend', $actions);
    }

    public function test_snapshot_includes_admin_plan_change_renamed_to_subscription_namespace(): void
    {
        [$org, $admin] = $this->provisionOrgWithBasicSubscription('admin');

        AuditLog::create([
            'actor_id' => $admin->id,
            'action' => 'tenant.change_plan',
            'target_type' => Organization::class,
            'target_id' => $org->id,
            'metadata' => [
                'previous_plan' => 'basic',
                'new_plan' => 'pro',
                'reason' => 'upgrading to enterprise',
            ],
            'created_at' => now()->subMinutes(10),
        ]);

        $response = $this->actingAs($admin)->getJson('/api/billing/snapshot');
        $response->assertOk();

        $history = $response->json('history');
        $adminRow = collect($history)->firstWhere('action', 'subscription.plan_changed_by_admin');

        $this->assertNotNull(
            $adminRow,
            'admin plan change (tenant.change_plan) must surface in the snapshot history under subscription.plan_changed_by_admin',
        );
        $this->assertSame('basic', $adminRow['from']);
        $this->assertSame('pro', $adminRow['to']);
        $this->assertSame('admin', $adminRow['source']);
        $this->assertSame($admin->name, $adminRow['by']);
        $this->assertNotContains(
            'tenant.change_plan',
            array_column($history, 'action'),
            'raw tenant.change_plan action must be normalized before reaching the client',
        );
    }

    public function test_snapshot_uses_single_consolidated_count_query_for_usage_bars(): void
    {
        [$org, $admin] = $this->provisionOrgWithBasicSubscription('admin');

        Customer::factory()->count(2)->create(['organization_id' => $org->id]);
        Professional::factory()->count(1)->create(['organization_id' => $org->id]);
        Service::factory()->count(3)->create(['organization_id' => $org->id]);

        $this->actingAs($admin);

        DB::enableQueryLog();
        DB::flushQueryLog();

        $response = $this->getJson('/api/billing/snapshot');
        $response->assertOk();

        $queries = DB::getQueryLog();

        $countQueries = collect($queries)->filter(
            fn ($q) => preg_match('/count\(\*\)/i', $q['query']) === 1,
        )->values();

        $this->assertSame(
            1,
            $countQueries->count(),
            'Snapshot must consolidate the four resource COUNT(*) queries into one consolidated count query (saw '.$countQueries->count().').',
        );

        $usage = $response->json('usage');
        $this->assertSame(2, $usage['customers']);
        $this->assertSame(1, $usage['professionals']);
        $this->assertSame(3, $usage['services']);
    }

    public function test_snapshot_renders_null_actor_as_sistema(): void
    {
        [$org, $admin] = $this->provisionOrgWithBasicSubscription('admin');

        AuditLog::create([
            'actor_id' => null,
            'action' => 'subscription.cancellation_finalized',
            'target_type' => Organization::class,
            'target_id' => $org->id,
            'metadata' => [
                'system' => true,
                'source' => 'scheduler',
                'previous_status' => 'active',
                'new_status' => 'suspended',
            ],
        ]);

        $response = $this->actingAs($admin)->getJson('/api/billing/snapshot');
        $response->assertOk();

        $history = $response->json('history');
        $systemRow = collect($history)->firstWhere('action', 'subscription.cancellation_finalized');
        $this->assertNotNull($systemRow, 'system audit log row must appear in history');
        $this->assertSame('Sistema', $systemRow['by']);
    }

    public function test_snapshot_eager_loads_actor_without_n_plus_1(): void
    {
        [$org, $admin] = $this->provisionOrgWithBasicSubscription('admin');

        for ($i = 0; $i < 5; $i++) {
            AuditLog::create([
                'actor_id' => $admin->id,
                'action' => 'subscription.test_event',
                'target_type' => Organization::class,
                'target_id' => $org->id,
                'metadata' => ['i' => $i],
                'created_at' => now()->subSeconds(60 - $i),
            ]);
        }

        $this->actingAs($admin);

        DB::enableQueryLog();
        DB::flushQueryLog();

        $response = $this->getJson('/api/billing/snapshot');
        $response->assertOk();

        $queries = DB::getQueryLog();

        $auditLogQueries = collect($queries)->filter(
            fn ($q) => preg_match('/from\s+"?audit_logs?"?/i', $q['query']) === 1,
        )->values();

        $this->assertSame(
            1,
            $auditLogQueries->count(),
            'Snapshot must issue exactly one audit log query (got '.$auditLogQueries->count().'); the 5 seeded rows must come from a single query.',
        );

        $eagerLoadedActorQueries = collect($queries)->filter(
            fn ($q) => preg_match('/select\s+"?id"?,\s+"?name"?\s+from\s+"?users?"?\s+where\s+"?users?"?\."?id"?\s+in\s*\(/i', $q['query']) === 1,
        )->values();

        $this->assertSame(
            1,
            $eagerLoadedActorQueries->count(),
            'Snapshot must eager-load all actor rows in exactly one users query (got '.$eagerLoadedActorQueries->count().'); an N+1 would issue one actor query per audit log row.',
        );
    }

    // -- change-plan endpoint ----------------------------------------------

    public function test_change_plan_as_admin_returns_200(): void
    {
        [$org, $admin, $subscription] = $this->provisionOrgWithBasicSubscription('admin');

        $billing = Mockery::mock(BillingProvider::class);
        $billing->shouldReceive('getCurrentSubscription')->andReturn($subscription);
        $billing->shouldReceive('changePlan')
            ->once()
            ->with(
                Mockery::on(fn ($arg) => $arg instanceof Organization && $arg->id === $org->id),
                Mockery::on(fn ($arg) => $arg instanceof Plan && $arg->id === $this->proPlan->id),
                Mockery::on(fn ($arg) => $arg instanceof User && $arg->id === $admin->id),
            )
            ->andReturnUsing(function () use ($org, $subscription) {
                $subscription->update(['plan_id' => $this->proPlan->id, 'plan_changed_by_user_id' => $org->users()->first()?->id]);

                return $subscription->fresh();
            });

        $this->app->instance(BillingProvider::class, $billing);

        $response = $this->actingAs($admin)->postJson('/api/billing/change-plan', [
            'plan_id' => $this->proPlan->id,
            'confirm' => true,
        ]);

        $response->assertOk();
        $response->assertJsonStructure([
            'subscription' => [
                'id',
                'status',
                'plan' => ['id', 'slug', 'name', 'price_cents', 'currency'],
                'cancel_at_period_end',
                'cancel_scheduled_at',
                'plan_changed_by_user_id',
            ],
        ]);
        $this->assertSame('pro', $response->json('subscription.plan.slug'));
    }

    public function test_change_plan_as_attendant_returns_403(): void
    {
        [$org, $attendant] = $this->provisionOrgWithBasicSubscription('attendant');

        $response = $this->actingAs($attendant)->postJson('/api/billing/change-plan', [
            'plan_id' => $this->proPlan->id,
            'confirm' => true,
        ]);

        $response->assertForbidden();
    }

    public function test_change_plan_with_invalid_confirm_returns_422(): void
    {
        [$org, $admin] = $this->provisionOrgWithBasicSubscription('admin');

        $response = $this->actingAs($admin)->postJson('/api/billing/change-plan', [
            'plan_id' => $this->proPlan->id,
            'confirm' => false,
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['confirm']);
    }

    public function test_change_plan_with_archived_plan_returns_422(): void
    {
        [$org, $admin, $subscription] = $this->provisionOrgWithBasicSubscription('admin');

        $billing = Mockery::mock(BillingProvider::class);
        $billing->shouldReceive('getCurrentSubscription')->andReturn($subscription);
        $billing->shouldReceive('changePlan')
            ->once()
            ->with(
                Mockery::on(fn ($arg) => $arg instanceof Organization && $arg->id === $org->id),
                Mockery::on(fn ($arg) => $arg instanceof Plan && $arg->id === $this->proPlan->id),
                Mockery::on(fn ($arg) => $arg instanceof User && $arg->id === $admin->id),
            )
            ->andThrow(new PlanArchivedException);

        $this->app->instance(BillingProvider::class, $billing);

        $response = $this->actingAs($admin)->postJson('/api/billing/change-plan', [
            'plan_id' => $this->proPlan->id,
            'confirm' => true,
        ]);

        $response->assertStatus(422);
        $response->assertJsonFragment(['message' => 'Cannot assign an archived plan.']);
    }

    public function test_change_plan_to_same_plan_is_allowed(): void
    {
        [$org, $admin, $subscription] = $this->provisionOrgWithBasicSubscription('admin');

        $billing = Mockery::mock(BillingProvider::class);
        $billing->shouldReceive('getCurrentSubscription')->andReturn($subscription);
        $billing->shouldReceive('changePlan')
            ->once()
            ->andReturnUsing(function () use ($subscription) {
                return $subscription->fresh();
            });

        $this->app->instance(BillingProvider::class, $billing);

        $response = $this->actingAs($admin)->postJson('/api/billing/change-plan', [
            'plan_id' => $this->basicPlan->id,
            'confirm' => true,
        ]);

        $response->assertOk();
        $this->assertSame('basic', $response->json('subscription.plan.slug'));
    }

    public function test_change_plan_records_plan_changed_by_user_id(): void
    {
        [$org, $admin, $subscription] = $this->provisionOrgWithBasicSubscription('admin');

        $billing = Mockery::mock(BillingProvider::class);
        $billing->shouldReceive('getCurrentSubscription')->andReturn($subscription);
        $billing->shouldReceive('changePlan')
            ->once()
            ->andReturnUsing(function () use ($admin, $subscription) {
                $subscription->update([
                    'plan_id' => $this->proPlan->id,
                    'plan_changed_by_user_id' => $admin->id,
                ]);

                return $subscription->fresh();
            });

        $this->app->instance(BillingProvider::class, $billing);

        $response = $this->actingAs($admin)->postJson('/api/billing/change-plan', [
            'plan_id' => $this->proPlan->id,
            'confirm' => true,
        ]);

        $response->assertOk();
        $this->assertSame($admin->id, $response->json('subscription.plan_changed_by_user_id'));
        $this->assertSame(
            $admin->id,
            $subscription->fresh()->plan_changed_by_user_id,
        );
    }

    public function test_change_plan_writes_audit_log_with_self_service_source(): void
    {
        [$org, $admin, $subscription] = $this->provisionOrgWithBasicSubscription('admin');

        $billing = Mockery::mock(BillingProvider::class);
        $billing->shouldReceive('getCurrentSubscription')->andReturn($subscription);
        $billing->shouldReceive('changePlan')
            ->once()
            ->andReturnUsing(function () use ($admin, $subscription) {
                $subscription->update(['plan_id' => $this->proPlan->id, 'plan_changed_by_user_id' => $admin->id]);

                return $subscription->fresh();
            });

        $this->app->instance(BillingProvider::class, $billing);

        $this->actingAs($admin)->postJson('/api/billing/change-plan', [
            'plan_id' => $this->proPlan->id,
            'confirm' => true,
        ])->assertOk();

        $log = AuditLog::where('action', 'subscription.plan_changed_by_tenant')
            ->where('target_type', Organization::class)
            ->where('target_id', $org->id)
            ->latest('created_at')
            ->first();

        $this->assertNotNull($log, 'audit log row must exist for plan change');
        $this->assertSame($admin->id, $log->actor_id);
        $this->assertSame('self_service', $log->metadata['source']);
        $this->assertSame('basic', $log->metadata['from_plan']);
        $this->assertSame('pro', $log->metadata['to_plan']);
    }

    public function test_change_plan_writes_pending_setup_without_remote_payment(): void
    {
        [$org, $admin, $subscription] = $this->provisionOrgWithBasicSubscription('admin');

        $billing = Mockery::mock(BillingProvider::class);
        $billing->shouldReceive('getCurrentSubscription')->andReturn($subscription);
        $billing->shouldReceive('changePlan')->once()->andReturn($subscription->fresh());

        $this->app->instance(BillingProvider::class, $billing);

        $this->actingAs($admin)->postJson('/api/billing/change-plan', [
            'plan_id' => $this->proPlan->id,
            'confirm' => true,
        ])->assertOk();

        $log = AuditLog::where('action', 'subscription.plan_changed_by_tenant')
            ->where('target_id', $org->id)
            ->latest('created_at')
            ->first();

        $this->assertNotNull($log);
        $this->assertSame('pending_setup', $log->metadata['payment_status']);
        $this->assertSame($admin->id, $log->metadata['actor_user_id']);
    }

    // -- schedule-cancel endpoint ------------------------------------------

    public function test_schedule_cancel_as_admin_sets_flag(): void
    {
        [$org, $admin, $subscription] = $this->provisionOrgWithBasicSubscription('admin');

        $response = $this->actingAs($admin)->postJson('/api/billing/schedule-cancel', []);

        $response->assertOk();
        $this->assertTrue($response->json('subscription.cancel_at_period_end'));
        $this->assertNotNull($response->json('subscription.cancel_scheduled_at'));

        $fresh = $subscription->fresh();
        $this->assertTrue((bool) $fresh->cancel_at_period_end);
        $this->assertNotNull($fresh->cancel_scheduled_at);

        $log = AuditLog::where('action', 'subscription.cancellation_scheduled')
            ->where('target_id', $org->id)
            ->first();
        $this->assertNotNull($log, 'audit log row must be written on schedule-cancel');
        $this->assertSame('basic', $log->metadata['from_plan']);
        $this->assertArrayHasKey('deadline', $log->metadata);
        $this->assertArrayHasKey('scheduled_at', $log->metadata);
    }

    public function test_schedule_cancel_as_attendant_returns_403(): void
    {
        [$org, $attendant] = $this->provisionOrgWithBasicSubscription('attendant');

        $response = $this->actingAs($attendant)->postJson('/api/billing/schedule-cancel', []);

        $response->assertForbidden();
    }

    public function test_schedule_cancel_is_idempotent(): void
    {
        [$org, $admin, $subscription] = $this->provisionOrgWithBasicSubscription('admin');

        $first = $this->actingAs($admin)->postJson('/api/billing/schedule-cancel', []);
        $first->assertOk();
        $firstScheduledAt = $first->json('subscription.cancel_scheduled_at');
        $this->assertNotNull($firstScheduledAt);

        $second = $this->actingAs($admin)->postJson('/api/billing/schedule-cancel', []);
        $second->assertOk();
        $second->assertJsonStructure([
            'subscription' => [
                'id',
                'status',
                'plan' => ['id', 'slug', 'name', 'price_cents', 'currency'],
                'trial_ends_at',
                'current_period_start',
                'current_period_end',
                'cancel_at_period_end',
                'cancel_scheduled_at',
                'plan_changed_by_user_id',
            ],
        ]);
        $this->assertTrue($second->json('subscription.cancel_at_period_end'));
        $this->assertSame(
            $firstScheduledAt,
            $second->json('subscription.cancel_scheduled_at'),
            'idempotent re-call must return the original scheduled_at (no DB write)',
        );

        $count = AuditLog::where('action', 'subscription.cancellation_scheduled')
            ->where('target_id', $org->id)
            ->count();
        $this->assertSame(1, $count, 'idempotent schedule-cancel must not write a 2nd audit log row');
    }

    // -- cancel-scheduled-cancel endpoint ----------------------------------

    public function test_cancel_scheduled_cancel_clears_flag(): void
    {
        [$org, $admin, $subscription] = $this->provisionOrgWithBasicSubscription('admin');

        $this->actingAs($admin)->postJson('/api/billing/schedule-cancel', [])->assertOk();

        $response = $this->actingAs($admin)->postJson('/api/billing/cancel-scheduled-cancel', []);

        $response->assertOk();
        $this->assertFalse($response->json('subscription.cancel_at_period_end'));
        $this->assertNull($response->json('subscription.cancel_scheduled_at'));

        $fresh = $subscription->fresh();
        $this->assertFalse((bool) $fresh->cancel_at_period_end);
        $this->assertNull($fresh->cancel_scheduled_at);

        $log = AuditLog::where('action', 'subscription.cancellation_reversed')
            ->where('target_id', $org->id)
            ->first();
        $this->assertNotNull($log, 'audit log row must be written on cancel-scheduled-cancel');
        $this->assertSame('basic', $log->metadata['from_plan']);
        $this->assertArrayHasKey('reversed_at', $log->metadata);
    }

    public function test_cancel_scheduled_cancel_is_idempotent(): void
    {
        [$org, $admin, $subscription] = $this->provisionOrgWithBasicSubscription('admin');

        $this->assertFalse(
            (bool) $subscription->cancel_at_period_end,
            'precondition: subscription must NOT be scheduled for cancellation',
        );

        $response = $this->actingAs($admin)->postJson('/api/billing/cancel-scheduled-cancel', []);

        $response->assertOk();
        $this->assertFalse($response->json('subscription.cancel_at_period_end'));

        $count = AuditLog::where('action', 'subscription.cancellation_reversed')
            ->where('target_id', $org->id)
            ->count();
        $this->assertSame(0, $count, 'idempotent cancel-scheduled-cancel must not write a row when not scheduled');
    }

    // -- suspended-tenant cross-cutting test -------------------------------

    public function test_suspended_tenant_cannot_change_plan(): void
    {
        [$org, $admin, $subscription] = $this->provisionOrgWithBasicSubscription('admin');

        $org->update(['status' => 'suspended']);

        $billing = Mockery::mock(BillingProvider::class);
        $billing->shouldReceive('getCurrentSubscription')->andReturn($subscription);
        $billing->shouldReceive('changePlan')
            ->once()
            ->andThrow(new OrganizationSuspendedException);

        $this->app->instance(BillingProvider::class, $billing);

        $response = $this->actingAs($admin)->postJson('/api/billing/change-plan', [
            'plan_id' => $this->proPlan->id,
            'confirm' => true,
        ]);

        $response->assertStatus(422);
        $response->assertJsonFragment(['message' => 'Organization is suspended.']);
    }

    // -- atomicity: state change + audit log share a transaction -----------

    public function test_change_plan_returns_500_when_audit_log_fails(): void
    {
        [$org, $admin, $subscription] = $this->provisionOrgWithBasicSubscription('admin');

        $billing = Mockery::mock(BillingProvider::class);
        $billing->shouldReceive('getCurrentSubscription')->andReturn($subscription);
        $billing->shouldReceive('changePlan')
            ->once()
            ->andReturnUsing(function () use ($admin, $subscription) {
                $subscription->update([
                    'plan_id' => $this->proPlan->id,
                    'plan_changed_by_user_id' => $admin->id,
                ]);

                return $subscription->fresh();
            });

        $this->app->instance(BillingProvider::class, $billing);

        $auditLogger = Mockery::mock(AuditLogger::class);
        $auditLogger->shouldReceive('log')
            ->once()
            ->andThrow(new RuntimeException('simulated audit_logs write failure'));
        $this->app->instance(AuditLogger::class, $auditLogger);

        $response = $this->actingAs($admin)->postJson('/api/billing/change-plan', [
            'plan_id' => $this->proPlan->id,
            'confirm' => true,
        ]);

        $response->assertStatus(500);

        $fresh = $subscription->fresh();
        $this->assertSame(
            $this->proPlan->id,
            $fresh->plan_id,
            'subscription.plan_id must persist even when audit log write fails (state change + audit log are not in a shared transaction)',
        );
        $this->assertSame(
            $admin->id,
            $fresh->plan_changed_by_user_id,
            'subscription.plan_changed_by_user_id must persist even when audit log write fails',
        );

        $this->assertSame(
            'basic',
            $org->fresh()->plan,
            'organization.plan is not updated by the mock (BillingProvider mock does not touch org.plan)',
        );

        $logCount = AuditLog::where('action', 'subscription.plan_changed_by_tenant')
            ->where('target_id', $org->id)
            ->count();
        $this->assertSame(0, $logCount, 'no audit log row should be persisted when the audit log write fails');
    }

    public function test_schedule_cancel_returns_500_when_audit_log_fails(): void
    {
        [$org, $admin, $subscription] = $this->provisionOrgWithBasicSubscription('admin');

        $auditLogger = Mockery::mock(AuditLogger::class);
        $auditLogger->shouldReceive('log')
            ->once()
            ->andThrow(new RuntimeException('simulated audit_logs write failure'));
        $this->app->instance(AuditLogger::class, $auditLogger);

        $response = $this->actingAs($admin)->postJson('/api/billing/schedule-cancel', []);

        $response->assertStatus(500);

        $fresh = $subscription->fresh();
        $this->assertTrue(
            (bool) $fresh->cancel_at_period_end,
            'subscription.cancel_at_period_end must persist even when audit log write fails (state change + audit log are not in a shared transaction)',
        );
        $this->assertNotNull(
            $fresh->cancel_scheduled_at,
            'subscription.cancel_scheduled_at must persist even when audit log write fails',
        );

        $logCount = AuditLog::where('action', 'subscription.cancellation_scheduled')
            ->where('target_id', $org->id)
            ->count();
        $this->assertSame(0, $logCount, 'no audit log row should be persisted when the audit log write fails');
    }

    public function test_cancel_scheduled_cancel_audit_log_failure_returns_500(): void
    {
        [$org, $admin, $subscription] = $this->provisionOrgWithBasicSubscription('admin');

        $subscription->update([
            'cancel_at_period_end' => true,
            'cancel_scheduled_at' => now(),
        ]);

        $preScheduledAt = $subscription->fresh()->cancel_scheduled_at;

        $auditLogger = Mockery::mock(AuditLogger::class);
        $auditLogger->shouldReceive('log')
            ->once()
            ->andThrow(new RuntimeException('simulated audit_logs write failure'));
        $this->app->instance(AuditLogger::class, $auditLogger);

        $response = $this->actingAs($admin)->postJson('/api/billing/cancel-scheduled-cancel', []);

        $response->assertStatus(500);

        $fresh = $subscription->fresh();
        $this->assertFalse(
            (bool) $fresh->cancel_at_period_end,
            'subscription.cancel_at_period_end must persist (cleared) even when audit log write fails',
        );
        $this->assertNull(
            $fresh->cancel_scheduled_at,
            'subscription.cancel_scheduled_at must persist (cleared) even when audit log write fails',
        );

        $logCount = AuditLog::where('action', 'subscription.cancellation_reversed')
            ->where('target_id', $org->id)
            ->count();
        $this->assertSame(0, $logCount, 'no audit log row should be persisted when the audit log write fails');
    }

    // -- payment_method section in snapshot --------------------------------

    public function test_snapshot_requires_payment_setup_for_legacy_manual_tenant(): void
    {
        [$org, $admin, $subscription] = $this->provisionOrgWithBasicSubscription('admin');

        $subscription->update(['provider' => 'manual']);

        $response = $this->actingAs($admin)->getJson('/api/billing/snapshot');

        $response->assertOk();
        $response->assertJsonPath('payment_method.provider', 'asaas');
        $response->assertJsonPath('payment_method.status', 'none');
    }

    public function test_snapshot_includes_payment_method_asaas_full_shape_for_asaas_tenant(): void
    {
        [$org, $admin, $subscription] = $this->provisionOrgWithBasicSubscription('admin');

        $subscription->update([
            'provider' => 'asaas',
            'provider_subscription_id' => 'sub_existing_payment',
            'status' => 'active',
            'current_period_end' => now()->addDays(15),
        ]);

        $response = $this->actingAs($admin)->getJson('/api/billing/snapshot');

        $response->assertOk();
        $response->assertJsonPath('payment_method.provider', 'asaas');
        $response->assertJsonPath('payment_method.status', 'active');
        $response->assertJsonPath('payment_method.show_banner', false);
        $this->assertNotNull($response->json('payment_method.next_charge_at'));
        $this->assertSame($this->basicPlan->price_cents, $response->json('payment_method.next_charge_cents'));
    }

    public function test_snapshot_payment_method_show_banner_true_for_past_due_within_window(): void
    {
        [$org, $admin, $subscription] = $this->provisionOrgWithBasicSubscription('admin');

        $subscription->update([
            'provider' => 'asaas',
            'provider_subscription_id' => 'sub_existing_payment',
            'status' => 'past_due',
            'last_payment_failure_at' => now()->subDays(2),
        ]);

        $response = $this->actingAs($admin)->getJson('/api/billing/snapshot');

        $response->assertOk();
        $response->assertJsonPath('payment_method.provider', 'asaas');
        $response->assertJsonPath('payment_method.status', 'failed');
        $response->assertJsonPath('payment_method.show_banner', true);
    }

    public function test_snapshot_payment_method_show_banner_false_for_past_due_past_window(): void
    {
        [$org, $admin, $subscription] = $this->provisionOrgWithBasicSubscription('admin');

        $subscription->update([
            'provider' => 'asaas',
            'provider_subscription_id' => 'sub_existing_payment',
            'status' => 'past_due',
            'last_payment_failure_at' => now()->subDays(8),
        ]);

        $response = $this->actingAs($admin)->getJson('/api/billing/snapshot');

        $response->assertOk();
        $response->assertJsonPath('payment_method.show_banner', false);
    }

    public function test_snapshot_payment_method_status_awaiting_authorization_for_trialing(): void
    {
        [$org, $admin, $subscription] = $this->provisionOrgWithBasicSubscription('admin');

        $subscription->update([
            'provider' => 'asaas',
            'provider_subscription_id' => 'sub_existing_payment',
            'status' => 'trialing',
        ]);

        $response = $this->actingAs($admin)->getJson('/api/billing/snapshot');

        $response->assertOk();
        $response->assertJsonPath('payment_method.status', 'awaiting_authorization');
    }

    public function test_snapshot_payment_method_collapsed_for_org_without_subscription(): void
    {
        [$org, $admin] = $this->provisionOrgWithBasicSubscription('admin');
        Subscription::where('organization_id', $org->id)->delete();

        Config::set('billing.default_signup_provider', 'manual');

        $billing = Mockery::mock(BillingProvider::class);
        $billing->shouldReceive('getCurrentSubscription')->andReturn(null);
        $this->app->instance(BillingProvider::class, $billing);

        $response = $this->actingAs($admin)->getJson('/api/billing/snapshot');

        $response->assertOk();
        $response->assertJsonPath('payment_method.provider', 'asaas');
        $response->assertJsonPath('payment_method.status', 'none');
    }

    public function test_snapshot_payment_method_status_none_for_asaas_tenant_without_subscription(): void
    {
        [$org, $admin] = $this->provisionOrgWithBasicSubscription('admin');
        Subscription::where('organization_id', $org->id)->delete();

        Config::set('billing.default_signup_provider', 'asaas');

        $billing = Mockery::mock(BillingProvider::class);
        $billing->shouldReceive('getCurrentSubscription')->andReturn(null);
        $this->app->instance(BillingProvider::class, $billing);

        $response = $this->actingAs($admin)->getJson('/api/billing/snapshot');

        $response->assertOk();
        $response->assertJsonPath('payment_method.provider', 'asaas');
        $response->assertJsonPath('payment_method.status', 'none');
    }

    // -- changePlan payment_status ----------------------------------------

    public function test_change_plan_audit_uses_asaas_active_for_asaas_tenant(): void
    {
        [$org, $admin, $subscription] = $this->provisionOrgWithBasicSubscription('admin');

        $subscription->update(['provider' => 'asaas', 'provider_subscription_id' => 'sub_active_test']);
        BillingProviderResolver::forget($org);

        $billing = Mockery::mock(BillingProvider::class);
        $billing->shouldReceive('getCurrentSubscription')->andReturn($subscription);
        $billing->shouldReceive('changePlan')
            ->once()
            ->andReturnUsing(function () use ($admin, $subscription) {
                $subscription->update([
                    'plan_id' => $this->proPlan->id,
                    'plan_changed_by_user_id' => $admin->id,
                ]);

                return $subscription->fresh();
            });

        $this->app->instance(BillingProvider::class, $billing);

        $this->actingAs($admin)->postJson('/api/billing/change-plan', [
            'plan_id' => $this->proPlan->id,
            'confirm' => true,
        ])->assertOk();

        $log = AuditLog::where('action', 'subscription.plan_changed_by_tenant')
            ->where('target_id', $org->id)
            ->latest('created_at')
            ->first();

        $this->assertNotNull($log);
        $this->assertSame('asaas_active', $log->metadata['payment_status']);
    }

    public function test_change_plan_audit_uses_pending_setup_for_legacy_manual_tenant(): void
    {
        [$org, $admin, $subscription] = $this->provisionOrgWithBasicSubscription('admin');

        $billing = Mockery::mock(BillingProvider::class);
        $billing->shouldReceive('getCurrentSubscription')->andReturn($subscription);
        $billing->shouldReceive('changePlan')->once()->andReturn($subscription->fresh());

        $this->app->instance(BillingProvider::class, $billing);

        $this->actingAs($admin)->postJson('/api/billing/change-plan', [
            'plan_id' => $this->proPlan->id,
            'confirm' => true,
        ])->assertOk();

        $log = AuditLog::where('action', 'subscription.plan_changed_by_tenant')
            ->where('target_id', $org->id)
            ->latest('created_at')
            ->first();

        $this->assertNotNull($log);
        $this->assertSame('pending_setup', $log->metadata['payment_status']);
    }

    public function test_change_plan_audit_uses_asaas_past_due_for_asaas_tenant_in_retry(): void
    {
        [$org, $admin, $subscription] = $this->provisionOrgWithBasicSubscription('admin');

        $subscription->update(['provider' => 'asaas',
            'provider_subscription_id' => 'sub_existing_payment', 'status' => 'past_due']);
        BillingProviderResolver::forget($org);

        $billing = Mockery::mock(BillingProvider::class);
        $billing->shouldReceive('getCurrentSubscription')->andReturn($subscription);
        $billing->shouldReceive('changePlan')
            ->once()
            ->andReturnUsing(function () use ($admin, $subscription) {
                $subscription->update([
                    'plan_id' => $this->proPlan->id,
                    'plan_changed_by_user_id' => $admin->id,
                ]);

                return $subscription->fresh();
            });

        $this->app->instance(BillingProvider::class, $billing);

        $this->actingAs($admin)->postJson('/api/billing/change-plan', [
            'plan_id' => $this->proPlan->id,
            'confirm' => true,
        ])->assertOk();

        $log = AuditLog::where('action', 'subscription.plan_changed_by_tenant')
            ->where('target_id', $org->id)
            ->latest('created_at')
            ->first();

        $this->assertNotNull($log);
        $this->assertSame('asaas_past_due', $log->metadata['payment_status']);
    }

    public function test_change_plan_audit_uses_asaas_suspended_for_suspended_asaas_tenant(): void
    {
        [$org, $admin, $subscription] = $this->provisionOrgWithBasicSubscription('admin');

        $subscription->update(['provider' => 'asaas',
            'provider_subscription_id' => 'sub_existing_payment', 'status' => 'suspended']);
        BillingProviderResolver::forget($org);

        $billing = Mockery::mock(BillingProvider::class);
        $billing->shouldReceive('getCurrentSubscription')->andReturn($subscription);
        $billing->shouldReceive('changePlan')
            ->once()
            ->andReturnUsing(function () use ($admin, $subscription) {
                $subscription->update([
                    'plan_id' => $this->proPlan->id,
                    'plan_changed_by_user_id' => $admin->id,
                ]);

                return $subscription->fresh();
            });

        $this->app->instance(BillingProvider::class, $billing);

        $this->actingAs($admin)->postJson('/api/billing/change-plan', [
            'plan_id' => $this->proPlan->id,
            'confirm' => true,
        ])->assertOk();

        $log = AuditLog::where('action', 'subscription.plan_changed_by_tenant')
            ->where('target_id', $org->id)
            ->latest('created_at')
            ->first();

        $this->assertNotNull($log);
        $this->assertSame('asaas_suspended', $log->metadata['payment_status']);
    }

    public function test_change_plan_audit_uses_asaas_suspended_for_canceled_asaas_tenant(): void
    {
        [$org, $admin, $subscription] = $this->provisionOrgWithBasicSubscription('admin');

        $subscription->update(['provider' => 'asaas',
            'provider_subscription_id' => 'sub_existing_payment', 'status' => 'canceled']);
        BillingProviderResolver::forget($org);

        $billing = Mockery::mock(BillingProvider::class);
        $billing->shouldReceive('getCurrentSubscription')->andReturn($subscription);
        $billing->shouldReceive('changePlan')
            ->once()
            ->andReturnUsing(function () use ($admin, $subscription) {
                $subscription->update([
                    'plan_id' => $this->proPlan->id,
                    'plan_changed_by_user_id' => $admin->id,
                ]);

                return $subscription->fresh();
            });

        $this->app->instance(BillingProvider::class, $billing);

        $this->actingAs($admin)->postJson('/api/billing/change-plan', [
            'plan_id' => $this->proPlan->id,
            'confirm' => true,
        ])->assertOk();

        $log = AuditLog::where('action', 'subscription.plan_changed_by_tenant')
            ->where('target_id', $org->id)
            ->latest('created_at')
            ->first();

        $this->assertNotNull($log);
        $this->assertSame('asaas_suspended', $log->metadata['payment_status']);
    }

    public function test_change_plan_audit_uses_pending_setup_for_trialing_asaas_tenant(): void
    {
        [$org, $admin, $subscription] = $this->provisionOrgWithBasicSubscription('admin');

        $subscription->update(['provider' => 'asaas',
            'provider_subscription_id' => 'sub_existing_payment', 'status' => 'trialing']);
        BillingProviderResolver::forget($org);

        $billing = Mockery::mock(BillingProvider::class);
        $billing->shouldReceive('getCurrentSubscription')->andReturn($subscription);
        $billing->shouldReceive('changePlan')
            ->once()
            ->andReturnUsing(function () use ($admin, $subscription) {
                $subscription->update([
                    'plan_id' => $this->proPlan->id,
                    'plan_changed_by_user_id' => $admin->id,
                ]);

                return $subscription->fresh();
            });

        $this->app->instance(BillingProvider::class, $billing);

        $this->actingAs($admin)->postJson('/api/billing/change-plan', [
            'plan_id' => $this->proPlan->id,
            'confirm' => true,
        ])->assertOk();

        $log = AuditLog::where('action', 'subscription.plan_changed_by_tenant')
            ->where('target_id', $org->id)
            ->latest('created_at')
            ->first();

        $this->assertNotNull($log);
        $this->assertSame('pending_setup', $log->metadata['payment_status']);
    }

    // -- subscribe endpoint ------------------------------------------------

    public function test_subscribe_as_admin_returns_200_with_qr_payload(): void
    {
        [$org, $admin, $subscription] = $this->provisionOrgWithBasicSubscription('admin');
        $subscription->update(['provider' => 'asaas']);
        BillingProviderResolver::forget($org);

        $asaas = Mockery::mock(AsaasBillingProvider::class);
        $asaas->shouldReceive('subscribe')
            ->once()
            ->with(
                Mockery::on(fn ($arg) => $arg instanceof Organization && $arg->id === $org->id),
                '123.456.789-09',
                Mockery::type('string'),
                Mockery::on(fn ($arg) => $arg instanceof User && $arg->id === $admin->id),
                Mockery::on(fn ($arg) => $arg instanceof PaymentMethod),
                Mockery::any(),
                Mockery::any(),
                $this->basicPlan->id,
            )
            ->andReturn([
                'id' => 'pix_auto_abc123',
                'method' => 'pix_automatico',
                'qr_code_payload' => '00020126580014BR.GOV.BCB.PIX...',
                'qr_code_image' => 'data:image/png;base64,...',
                'expires_at' => now()->addMinutes(5)->toIso8601String(),
            ]);

        $this->app->instance(AsaasBillingProvider::class, $asaas);

        $response = $this->actingAs($admin)->postJson('/api/billing/subscribe', [
            'document' => '123.456.789-09',
            'consent' => true,
            'plan_id' => $this->basicPlan->id,
        ]);

        $response->assertOk();
        $response->assertJsonStructure([
            'authorization' => [
                'id',
                'qr_code_payload',
                'qr_code_image',
                'expires_at',
            ],
        ]);
        $this->assertSame('pix_auto_abc123', $response->json('authorization.id'));
    }

    public function test_subscribe_with_invalid_document_returns_422(): void
    {
        [$org, $admin, $subscription] = $this->provisionOrgWithBasicSubscription('admin');
        $subscription->update(['provider' => 'asaas']);
        BillingProviderResolver::forget($org);

        $asaas = Mockery::mock(AsaasBillingProvider::class);
        $asaas->shouldReceive('subscribe')->never();
        $this->app->instance(AsaasBillingProvider::class, $asaas);

        $response = $this->actingAs($admin)->postJson('/api/billing/subscribe', [
            'document' => '111111',
            'consent' => true,
            'plan_id' => $this->basicPlan->id,
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['document']);
    }

    public function test_subscribe_with_missing_consent_returns_422(): void
    {
        [$org, $admin, $subscription] = $this->provisionOrgWithBasicSubscription('admin');
        $subscription->update(['provider' => 'asaas']);
        BillingProviderResolver::forget($org);

        $asaas = Mockery::mock(AsaasBillingProvider::class);
        $asaas->shouldReceive('subscribe')->never();
        $this->app->instance(AsaasBillingProvider::class, $asaas);

        $response = $this->actingAs($admin)->postJson('/api/billing/subscribe', [
            'document' => '123.456.789-09',
            'consent' => false,
            'plan_id' => $this->basicPlan->id,
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['consent']);
    }

    public function test_subscribe_as_attendant_returns_403(): void
    {
        [$org, $attendant, $subscription] = $this->provisionOrgWithBasicSubscription('attendant');
        $subscription->update(['provider' => 'asaas']);
        BillingProviderResolver::forget($org);

        $asaas = Mockery::mock(AsaasBillingProvider::class);
        $asaas->shouldReceive('subscribe')->never();
        $this->app->instance(AsaasBillingProvider::class, $asaas);

        $response = $this->actingAs($attendant)->postJson('/api/billing/subscribe', [
            'document' => '123.456.789-09',
            'consent' => true,
            'plan_id' => $this->basicPlan->id,
        ]);

        $response->assertForbidden();
    }

    public function test_subscribe_as_guest_returns_401(): void
    {
        $response = $this->postJson('/api/billing/subscribe', [
            'document' => '123.456.789-09',
            'consent' => true,
            'plan_id' => 1,
        ]);

        $response->assertStatus(401);
    }

    public function test_subscribe_handles_asaas_validation_exception_as_422(): void
    {
        [$org, $admin, $subscription] = $this->provisionOrgWithBasicSubscription('admin');
        $subscription->update(['provider' => 'asaas']);
        BillingProviderResolver::forget($org);

        $asaas = Mockery::mock(AsaasBillingProvider::class);
        $asaas->shouldReceive('subscribe')
            ->once()
            ->andThrow(new AsaasValidationException(
                'CPF inválido',
                [['code' => 'invalid_cpf', 'description' => 'The provided CPF is invalid.']],
            ));
        $this->app->instance(AsaasBillingProvider::class, $asaas);

        $response = $this->actingAs($admin)->postJson('/api/billing/subscribe', [
            'document' => '123.456.789-09',
            'consent' => true,
            'plan_id' => $this->basicPlan->id,
        ]);

        $response->assertStatus(422);
        $response->assertJsonPath('message', 'CPF inválido');
        $response->assertJsonPath('errors.0.code', 'invalid_cpf');
    }

    // -- subscribe/status endpoint ----------------------------------------

    public function test_subscribe_status_returns_awaiting_authorization(): void
    {
        [$org, $admin, $subscription] = $this->provisionOrgWithBasicSubscription('admin');
        $subscription->update(['provider' => 'asaas']);
        BillingProviderResolver::forget($org);

        $asaas = Mockery::mock(AsaasBillingProvider::class);
        $asaas->shouldReceive('getAuthorizationStatus')
            ->once()
            ->andReturn('awaiting_authorization');
        $this->app->instance(AsaasBillingProvider::class, $asaas);

        $response = $this->actingAs($admin)->getJson('/api/billing/subscribe/status');

        $response->assertOk();
        $response->assertJsonPath('status', 'awaiting_authorization');
        $response->assertJsonPath('next_poll_in_ms', 3000);
    }

    public function test_subscribe_status_returns_authorized_after_pix_authorization_persisted(): void
    {
        [$org, $admin, $subscription] = $this->provisionOrgWithBasicSubscription('admin');
        $subscription->update([
            'provider' => 'asaas',
            'asaas_pix_authorization_id' => 'pix_auto_xyz',
        ]);
        BillingProviderResolver::forget($org);

        $asaas = Mockery::mock(AsaasBillingProvider::class);
        $asaas->shouldReceive('getAuthorizationStatus')
            ->once()
            ->andReturn('authorized');
        $this->app->instance(AsaasBillingProvider::class, $asaas);

        $response = $this->actingAs($admin)->getJson('/api/billing/subscribe/status');

        $response->assertOk();
        $response->assertJsonPath('status', 'authorized');
    }

    public function test_subscribe_status_as_guest_returns_401(): void
    {
        $response = $this->getJson('/api/billing/subscribe/status');

        $response->assertStatus(401);
    }
}
