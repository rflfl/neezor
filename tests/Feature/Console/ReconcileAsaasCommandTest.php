<?php

namespace Tests\Feature\Console;

use App\Console\Commands\ReconcileAsaasCommand;
use App\Jobs\ReconcileAsaasRowJob;
use App\Models\AuditLog;
use App\Models\Organization;
use App\Models\Subscription;
use App\Services\Admin\AuditLogger;
use App\Services\Asaas\AsaasClient;
use App\Services\Asaas\Dto\AsaasSubscription;
use App\Services\TenantManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class ReconcileAsaasCommandTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        TenantManager::clearCurrentTenant();
    }

    protected function tearDown(): void
    {
        TenantManager::clearCurrentTenant();

        Mockery::close();
        parent::tearDown();
    }

    /**
     * Default `value: 79` (reais) matches the default `Plan::factory()`
     * price used by `Subscription::factory()` (`PlanDefaults::BASIC`,
     * `price_cents: 7900`), so callers that don't care about price drift
     * stay "in sync" by default (see `ReconcileAsaasRowJob::applyPriceDrift`).
     */
    private function asaasSubscription(string $status, ?string $nextDueDate = null, string $id = 'sub_remote_1', int $value = 79): AsaasSubscription
    {
        return new AsaasSubscription(
            id: $id,
            customer: 'cus_remote_1',
            status: $status,
            value: $value,
            cycle: 'MONTHLY',
            nextDueDate: $nextDueDate,
            externalReference: null,
        );
    }

    private function bindAsaasClient(array $expectations): void
    {
        $client = Mockery::mock(AsaasClient::class);

        foreach ($expectations as $subscriptionId => $returnValue) {
            $client->shouldReceive('getSubscription')
                ->with($subscriptionId)
                ->andReturn($returnValue);
        }

        $this->app->instance(AsaasClient::class, $client);
    }

    public function test_command_is_registered_with_expected_signature_and_description(): void
    {
        $command = $this->app->make(ReconcileAsaasCommand::class);

        $this->assertSame('subscriptions:reconcile-asaas', $command->getName());
        $this->assertSame(
            'Reconcile local subscription state against Asaas (status, next charge, last charge).',
            $command->getDescription(),
        );
    }

    public function test_in_sync_state_writes_no_audit_rows_and_returns_success(): void
    {
        Log::spy();

        $org = Organization::factory()->create();
        $subscription = Subscription::factory()->create([
            'organization_id' => $org->id,
            'provider' => 'asaas',
            'provider_subscription_id' => 'sub_remote_1',
            'status' => 'active',
        ]);

        $this->bindAsaasClient([
            'sub_remote_1' => $this->asaasSubscription('ACTIVE'),
        ]);

        $exitCode = $this->artisan('subscriptions:reconcile-asaas')->run();

        $this->assertSame(0, $exitCode);
        $this->assertSame('active', $subscription->fresh()->status);
        $this->assertSame(0, AuditLog::where('action', 'subscription.suspended_for_nonpayment')->count());
        $this->assertSame(0, AuditLog::where('action', 'subscription.payment_recovered')->count());
        $this->assertSame(0, AuditLog::where('action', 'subscription.asaas_state_drift')->count());
    }

    public function test_overdue_after_7_days_transitions_to_suspended(): void
    {
        Log::spy();

        $org = Organization::factory()->create();
        $subscription = Subscription::factory()->create([
            'organization_id' => $org->id,
            'provider' => 'asaas',
            'provider_subscription_id' => 'sub_remote_1',
            'status' => 'past_due',
            'last_payment_failure_at' => now()->subDays(10),
        ]);

        $this->bindAsaasClient([
            'sub_remote_1' => $this->asaasSubscription('OVERDUE'),
        ]);

        $exitCode = $this->artisan('subscriptions:reconcile-asaas')->run();

        $this->assertSame(0, $exitCode);
        $this->assertSame('suspended', $subscription->fresh()->status);
        $this->assertSame('suspended', $org->fresh()->status);

        $log = AuditLog::where('action', 'subscription.suspended_for_nonpayment')
            ->where('target_type', Organization::class)
            ->where('target_id', $org->id)
            ->first();

        $this->assertNotNull($log);
        $this->assertNull($log->actor_id);
        $this->assertTrue($log->metadata['system']);
        $this->assertSame('reconcile_asaas', $log->metadata['source']);
        $this->assertSame('past_due', $log->metadata['previous_status']);
        $this->assertSame('suspended', $log->metadata['new_status']);
        $this->assertSame(7, $log->metadata['grace_days']);
        $this->assertSame('OVERDUE', $log->metadata['asaas_status']);
    }

    public function test_overdue_before_7_days_does_not_transition(): void
    {
        Log::spy();

        $org = Organization::factory()->create();
        $subscription = Subscription::factory()->create([
            'organization_id' => $org->id,
            'provider' => 'asaas',
            'provider_subscription_id' => 'sub_remote_1',
            'status' => 'past_due',
            'last_payment_failure_at' => now()->subDays(3),
        ]);

        $this->bindAsaasClient([
            'sub_remote_1' => $this->asaasSubscription('OVERDUE'),
        ]);

        $this->artisan('subscriptions:reconcile-asaas')->assertSuccessful();

        $this->assertSame('past_due', $subscription->fresh()->status);
        $this->assertSame(0, AuditLog::where('action', 'subscription.suspended_for_nonpayment')->count());
    }

    public function test_overdue_without_failure_timestamp_does_not_transition(): void
    {
        Log::spy();

        $org = Organization::factory()->create();
        $subscription = Subscription::factory()->create([
            'organization_id' => $org->id,
            'provider' => 'asaas',
            'provider_subscription_id' => 'sub_remote_1',
            'status' => 'past_due',
            'last_payment_failure_at' => null,
        ]);

        $this->bindAsaasClient([
            'sub_remote_1' => $this->asaasSubscription('OVERDUE'),
        ]);

        $this->artisan('subscriptions:reconcile-asaas')->assertSuccessful();

        $this->assertSame('past_due', $subscription->fresh()->status);
        $this->assertSame(0, AuditLog::where('action', 'subscription.suspended_for_nonpayment')->count());
    }

    public function test_active_state_recovers_from_past_due(): void
    {
        Log::spy();

        $org = Organization::factory()->create(['status' => 'suspended']);
        $subscription = Subscription::factory()->create([
            'organization_id' => $org->id,
            'provider' => 'asaas',
            'provider_subscription_id' => 'sub_remote_1',
            'status' => 'past_due',
            'last_payment_failure_at' => now()->subDay(),
        ]);

        $this->bindAsaasClient([
            'sub_remote_1' => $this->asaasSubscription('ACTIVE'),
        ]);

        $this->artisan('subscriptions:reconcile-asaas')->assertSuccessful();

        $this->assertSame('active', $subscription->fresh()->status);
        $this->assertSame('active', $org->fresh()->status);

        $log = AuditLog::where('action', 'subscription.payment_recovered')
            ->where('target_type', Organization::class)
            ->where('target_id', $org->id)
            ->first();

        $this->assertNotNull($log);
        $this->assertSame('past_due', $log->metadata['previous_status']);
        $this->assertSame('active', $log->metadata['new_status']);
        $this->assertSame('reconcile_asaas', $log->metadata['source']);
        $this->assertSame('ACTIVE', $log->metadata['asaas_status']);
    }

    public function test_inactive_state_transitions_to_suspended_with_drift_audit(): void
    {
        Log::spy();

        $org = Organization::factory()->create(['status' => 'active']);
        $subscription = Subscription::factory()->create([
            'organization_id' => $org->id,
            'provider' => 'asaas',
            'provider_subscription_id' => 'sub_remote_1',
            'status' => 'active',
        ]);

        $this->bindAsaasClient([
            'sub_remote_1' => $this->asaasSubscription('INACTIVE'),
        ]);

        $this->artisan('subscriptions:reconcile-asaas')->assertSuccessful();

        $this->assertSame('suspended', $subscription->fresh()->status);
        $this->assertSame('suspended', $org->fresh()->status);

        $log = AuditLog::where('action', 'subscription.asaas_state_drift')
            ->where('target_type', Organization::class)
            ->where('target_id', $org->id)
            ->first();

        $this->assertNotNull($log);
        $this->assertSame('active', $log->metadata['previous_status']);
        $this->assertSame('suspended', $log->metadata['new_status']);
        $this->assertSame('INACTIVE', $log->metadata['asaas_status']);
    }

    public function test_reconcile_detects_overdue_drift_from_active_local(): void
    {
        Log::spy();

        $org = Organization::factory()->create(['status' => 'active']);
        $subscription = Subscription::factory()->create([
            'organization_id' => $org->id,
            'provider' => 'asaas',
            'provider_subscription_id' => 'sub_remote_1',
            'status' => 'active',
            'last_payment_status' => null,
            'last_payment_failure_at' => null,
        ]);

        $this->bindAsaasClient([
            'sub_remote_1' => $this->asaasSubscription('OVERDUE'),
        ]);

        $this->artisan('subscriptions:reconcile-asaas')->assertSuccessful();

        $fresh = $subscription->fresh();
        $this->assertSame('past_due', $fresh->status);
        $this->assertSame('overdue', $fresh->last_payment_status);
        $this->assertNotNull($fresh->last_payment_failure_at);

        $log = AuditLog::where('action', 'subscription.payment_failed')
            ->where('target_type', Organization::class)
            ->where('target_id', $org->id)
            ->first();

        $this->assertNotNull($log);
        $this->assertNull($log->actor_id);
        $this->assertTrue($log->metadata['system']);
        $this->assertSame('reconcile_asaas', $log->metadata['source']);
        $this->assertSame('active', $log->metadata['previous_status']);
        $this->assertSame('past_due', $log->metadata['new_status']);
        $this->assertSame('OVERDUE', $log->metadata['asaas_status']);
        $this->assertSame($subscription->id, $log->metadata['subscription_id']);
        $this->assertSame('webhook_lost_detected_by_reconciliation', $log->metadata['note']);
    }

    public function test_reconcile_detects_overdue_drift_from_trialing_local(): void
    {
        Log::spy();

        $org = Organization::factory()->create(['status' => 'trial']);
        $subscription = Subscription::factory()->trialing()->create([
            'organization_id' => $org->id,
            'provider' => 'asaas',
            'provider_subscription_id' => 'sub_remote_1',
            'last_payment_status' => null,
            'last_payment_failure_at' => null,
        ]);

        $this->bindAsaasClient([
            'sub_remote_1' => $this->asaasSubscription('OVERDUE'),
        ]);

        $this->artisan('subscriptions:reconcile-asaas')->assertSuccessful();

        $fresh = $subscription->fresh();
        $this->assertSame('past_due', $fresh->status);
        $this->assertSame('overdue', $fresh->last_payment_status);
        $this->assertNotNull($fresh->last_payment_failure_at);

        $log = AuditLog::where('action', 'subscription.payment_failed')
            ->where('target_type', Organization::class)
            ->where('target_id', $org->id)
            ->first();

        $this->assertNotNull($log);
        $this->assertSame('trialing', $log->metadata['previous_status']);
        $this->assertSame('past_due', $log->metadata['new_status']);
        $this->assertSame('OVERDUE', $log->metadata['asaas_status']);
        $this->assertSame('reconcile_asaas', $log->metadata['source']);
    }

    public function test_reconcile_detects_trial_conversion_drift_to_active(): void
    {
        Log::spy();

        $org = Organization::factory()->create(['status' => 'trial']);
        $subscription = Subscription::factory()->trialing()->create([
            'organization_id' => $org->id,
            'provider' => 'asaas',
            'provider_subscription_id' => 'sub_remote_1',
        ]);

        $this->bindAsaasClient([
            'sub_remote_1' => $this->asaasSubscription('ACTIVE'),
        ]);

        $this->artisan('subscriptions:reconcile-asaas')->assertSuccessful();

        $this->assertSame('active', $subscription->fresh()->status);
        $this->assertSame('active', $org->fresh()->status);

        $log = AuditLog::where('action', 'subscription.payment_recovered')
            ->where('target_type', Organization::class)
            ->where('target_id', $org->id)
            ->first();

        $this->assertNotNull($log);
        $this->assertSame('trialing', $log->metadata['previous_status']);
        $this->assertSame('active', $log->metadata['new_status']);
        $this->assertSame('ACTIVE', $log->metadata['asaas_status']);
        $this->assertSame('reconcile_asaas', $log->metadata['source']);
        $this->assertSame('trial_conversion_detected_by_reconciliation', $log->metadata['note']);
    }

    public function test_overdue_drift_is_idempotent_on_second_run(): void
    {
        Log::spy();

        $org = Organization::factory()->create(['status' => 'active']);
        $subscription = Subscription::factory()->create([
            'organization_id' => $org->id,
            'provider' => 'asaas',
            'provider_subscription_id' => 'sub_remote_1',
            'status' => 'active',
            'last_payment_status' => null,
            'last_payment_failure_at' => null,
        ]);

        $this->bindAsaasClient([
            'sub_remote_1' => $this->asaasSubscription('OVERDUE'),
        ]);

        $this->artisan('subscriptions:reconcile-asaas')->assertSuccessful();
        $firstFailure = $subscription->fresh()->last_payment_failure_at;

        $this->artisan('subscriptions:reconcile-asaas')->assertSuccessful();

        $this->assertSame('past_due', $subscription->fresh()->status);
        $this->assertSame(1, AuditLog::where('action', 'subscription.payment_failed')
            ->where('target_id', $org->id)
            ->count());
        $this->assertSame(
            $firstFailure->toIso8601String(),
            $subscription->fresh()->last_payment_failure_at->toIso8601String(),
        );
    }

    public function test_network_error_on_one_row_others_proceed_dispatches_jobs_for_each(): void
    {
        Log::spy();

        $org1 = Organization::factory()->create();
        $org2 = Organization::factory()->create();
        $org3 = Organization::factory()->create();

        Subscription::factory()->create([
            'organization_id' => $org1->id,
            'provider' => 'asaas',
            'provider_subscription_id' => 'sub_ok_1',
            'status' => 'active',
        ]);
        Subscription::factory()->create([
            'organization_id' => $org2->id,
            'provider' => 'asaas',
            'provider_subscription_id' => 'sub_error',
            'status' => 'active',
        ]);
        Subscription::factory()->create([
            'organization_id' => $org3->id,
            'provider' => 'asaas',
            'provider_subscription_id' => 'sub_ok_2',
            'status' => 'active',
        ]);

        $client = Mockery::mock(AsaasClient::class);
        $client->shouldReceive('getSubscription')
            ->with('sub_ok_1')
            ->andReturn($this->asaasSubscription('ACTIVE', null, 'sub_ok_1'));
        $client->shouldReceive('getSubscription')
            ->with('sub_error')
            ->andThrow(new RuntimeException('Asaas API unreachable'));
        $client->shouldReceive('getSubscription')
            ->with('sub_ok_2')
            ->andReturn($this->asaasSubscription('ACTIVE', null, 'sub_ok_2'));

        $this->app->instance(AsaasClient::class, $client);

        $exitCode = $this->artisan('subscriptions:reconcile-asaas')->run();

        $this->assertSame(0, $exitCode, 'command always returns SUCCESS after dispatching (per-row error handling moved to the job)');
        $this->assertSame('active', Subscription::where('organization_id', $org1->id)->first()->status);
        $this->assertSame('active', Subscription::where('organization_id', $org2->id)->first()->status);
        $this->assertSame('active', Subscription::where('organization_id', $org3->id)->first()->status);

        Log::shouldHaveReceived('error')->once()->withArgs(function (string $message, array $context) {
            return $message === '[subscriptions:reconcile-asaas] Failed'
                && $context['subscription_id'] !== null
                && $context['transient'] === false;
        });
    }

    public function test_empty_selection_no_api_calls_and_returns_success(): void
    {
        Log::spy();

        $client = Mockery::mock(AsaasClient::class);
        $client->shouldNotReceive('getSubscription');

        $this->app->instance(AsaasClient::class, $client);

        $exitCode = $this->artisan('subscriptions:reconcile-asaas')->run();

        $this->assertSame(0, $exitCode);
        $this->assertSame(0, AuditLog::count());
    }

    public function test_manual_tenants_are_not_iterated(): void
    {
        Log::spy();

        $manualOrg = Organization::factory()->create();
        Subscription::factory()->create([
            'organization_id' => $manualOrg->id,
            'provider' => 'manual',
            'provider_subscription_id' => null,
            'status' => 'active',
        ]);

        $client = Mockery::mock(AsaasClient::class);
        $client->shouldNotReceive('getSubscription');

        $this->app->instance(AsaasClient::class, $client);

        $this->artisan('subscriptions:reconcile-asaas')->assertSuccessful();

        $this->assertSame('active', Subscription::where('organization_id', $manualOrg->id)->first()->status);
    }

    public function test_canceled_subscriptions_are_not_reconciled_against_asaas(): void
    {
        Log::spy();

        $org = Organization::factory()->create();
        $subscription = Subscription::factory()->canceled()->create([
            'organization_id' => $org->id,
            'provider' => 'asaas',
            'provider_subscription_id' => 'sub_canceled',
        ]);

        $client = Mockery::mock(AsaasClient::class);
        $client->shouldNotReceive('getSubscription');
        $this->app->instance(AsaasClient::class, $client);

        $this->artisan('subscriptions:reconcile-asaas')->assertSuccessful();

        $this->assertSame('canceled', $subscription->fresh()->status);
    }

    public function test_reconcile_asaas_does_not_iterate_canceled_subscriptions(): void
    {
        Log::spy();

        $org = Organization::factory()->create();
        Subscription::factory()->canceled()->create([
            'organization_id' => $org->id,
            'provider' => 'asaas',
            'provider_subscription_id' => 'sub_canceled_1',
        ]);

        $client = Mockery::mock(AsaasClient::class);
        $client->shouldNotReceive('getSubscription');
        $this->app->instance(AsaasClient::class, $client);

        $this->artisan('subscriptions:reconcile-asaas')->assertSuccessful();

        $this->assertSame('canceled', Subscription::where('organization_id', $org->id)->first()->status);
    }

    public function test_uses_without_global_scope_organization_across_tenants(): void
    {
        Log::spy();

        $org1 = Organization::factory()->create();
        $org2 = Organization::factory()->create();
        Subscription::factory()->create([
            'organization_id' => $org1->id,
            'provider' => 'asaas',
            'provider_subscription_id' => 'sub_t1',
            'status' => 'active',
        ]);
        Subscription::factory()->create([
            'organization_id' => $org2->id,
            'provider' => 'asaas',
            'provider_subscription_id' => 'sub_t2',
            'status' => 'active',
        ]);

        $this->bindAsaasClient([
            'sub_t1' => $this->asaasSubscription('ACTIVE', null, 'sub_t1'),
            'sub_t2' => $this->asaasSubscription('ACTIVE', null, 'sub_t2'),
        ]);

        $this->artisan('subscriptions:reconcile-asaas')->assertSuccessful();

        $this->assertSame('active', Subscription::where('organization_id', $org1->id)->first()->status);
        $this->assertSame('active', Subscription::where('organization_id', $org2->id)->first()->status);
    }

    public function test_is_idempotent_on_second_run(): void
    {
        Log::spy();

        $org = Organization::factory()->create();
        $subscription = Subscription::factory()->create([
            'organization_id' => $org->id,
            'provider' => 'asaas',
            'provider_subscription_id' => 'sub_remote_1',
            'status' => 'past_due',
            'last_payment_failure_at' => now()->subDays(10),
        ]);

        $this->bindAsaasClient([
            'sub_remote_1' => $this->asaasSubscription('OVERDUE'),
        ]);

        $this->artisan('subscriptions:reconcile-asaas')->assertSuccessful();
        $this->artisan('subscriptions:reconcile-asaas')->assertSuccessful();

        $this->assertSame('suspended', $subscription->fresh()->status);
        $this->assertSame(1, AuditLog::where('action', 'subscription.suspended_for_nonpayment')
            ->where('target_id', $org->id)
            ->count());
    }

    public function test_skips_subscriptions_without_provider_subscription_id(): void
    {
        Log::spy();

        $org = Organization::factory()->create();
        Subscription::factory()->create([
            'organization_id' => $org->id,
            'provider' => 'asaas',
            'provider_subscription_id' => null,
            'status' => 'active',
        ]);

        $client = Mockery::mock(AsaasClient::class);
        $client->shouldNotReceive('getSubscription');

        $this->app->instance(AsaasClient::class, $client);

        $this->artisan('subscriptions:reconcile-asaas')->assertSuccessful();

        Log::shouldHaveReceived('warning')->once()->withArgs(function (string $message) {
            return $message === '[subscriptions:reconcile-asaas] Skipped (no provider_subscription_id)';
        });
    }

    public function test_dispatches_one_reconcile_job_per_reconcilable_subscription(): void
    {
        Log::spy();

        $org1 = Organization::factory()->create();
        $org2 = Organization::factory()->create();
        $manualOrg = Organization::factory()->create();

        Subscription::factory()->create([
            'organization_id' => $org1->id,
            'provider' => 'asaas',
            'provider_subscription_id' => 'sub_1',
            'status' => 'active',
        ]);
        Subscription::factory()->create([
            'organization_id' => $org2->id,
            'provider' => 'asaas',
            'provider_subscription_id' => 'sub_2',
            'status' => 'past_due',
        ]);
        Subscription::factory()->create([
            'organization_id' => $manualOrg->id,
            'provider' => 'manual',
            'provider_subscription_id' => null,
            'status' => 'active',
        ]);

        $client = Mockery::mock(AsaasClient::class);
        $client->shouldNotReceive('getSubscription');
        $this->app->instance(AsaasClient::class, $client);

        Queue::fake();

        $exitCode = $this->artisan('subscriptions:reconcile-asaas')->run();

        $this->assertSame(0, $exitCode);
        Queue::assertPushed(ReconcileAsaasRowJob::class, 2);
        Queue::assertPushed(ReconcileAsaasRowJob::class, fn ($job) => $job->subscriptionId === Subscription::where('organization_id', $org1->id)->first()->id);
        Queue::assertPushed(ReconcileAsaasRowJob::class, fn ($job) => $job->subscriptionId === Subscription::where('organization_id', $org2->id)->first()->id);
    }

    public function test_overdue_beyond_grace_rolls_back_when_audit_log_throws(): void
    {
        Log::spy();

        $org = Organization::factory()->create();
        $subscription = Subscription::factory()->create([
            'organization_id' => $org->id,
            'provider' => 'asaas',
            'provider_subscription_id' => 'sub_remote_1',
            'status' => 'past_due',
            'last_payment_failure_at' => now()->subDays(10),
        ]);

        $this->bindAsaasClient([
            'sub_remote_1' => $this->asaasSubscription('OVERDUE'),
        ]);

        $auditLogger = Mockery::mock(AuditLogger::class);
        $auditLogger->shouldReceive('log')
            ->once()
            ->andThrow(new RuntimeException('simulated audit_logs write failure'));
        $this->app->instance(AuditLogger::class, $auditLogger);

        $this->artisan('subscriptions:reconcile-asaas')->run();

        $this->assertSame(
            'past_due',
            $subscription->fresh()->status,
            'subscription status must not be mutated when the audit log write fails (transaction must roll back).',
        );
        $this->assertSame(
            $org->status,
            $org->fresh()->status,
            'organization status must not be mutated when the audit log write fails (transaction must roll back).',
        );
        $this->assertSame(
            0,
            AuditLog::where('target_id', $org->id)->count(),
            'no audit log row may be persisted when the audit log write fails.',
        );
    }

    public function test_overdue_drift_from_active_rolls_back_when_audit_log_throws(): void
    {
        Log::spy();

        $org = Organization::factory()->create();
        $subscription = Subscription::factory()->create([
            'organization_id' => $org->id,
            'provider' => 'asaas',
            'provider_subscription_id' => 'sub_remote_1',
            'status' => 'active',
            'last_payment_status' => null,
            'last_payment_failure_at' => null,
        ]);

        $this->bindAsaasClient([
            'sub_remote_1' => $this->asaasSubscription('OVERDUE'),
        ]);

        $auditLogger = Mockery::mock(AuditLogger::class);
        $auditLogger->shouldReceive('log')
            ->once()
            ->andThrow(new RuntimeException('simulated audit_logs write failure'));
        $this->app->instance(AuditLogger::class, $auditLogger);

        $this->artisan('subscriptions:reconcile-asaas')->run();

        $fresh = $subscription->fresh();
        $this->assertSame('active', $fresh->status);
        $this->assertNull($fresh->last_payment_failure_at);
        $this->assertSame(
            0,
            AuditLog::where('target_id', $org->id)->count(),
        );
    }

    public function test_recovery_from_past_due_rolls_back_when_audit_log_throws(): void
    {
        Log::spy();

        $org = Organization::factory()->create(['status' => 'suspended']);
        $subscription = Subscription::factory()->create([
            'organization_id' => $org->id,
            'provider' => 'asaas',
            'provider_subscription_id' => 'sub_remote_1',
            'status' => 'past_due',
        ]);

        $this->bindAsaasClient([
            'sub_remote_1' => $this->asaasSubscription('ACTIVE'),
        ]);

        $auditLogger = Mockery::mock(AuditLogger::class);
        $auditLogger->shouldReceive('log')
            ->once()
            ->andThrow(new RuntimeException('simulated audit_logs write failure'));
        $this->app->instance(AuditLogger::class, $auditLogger);

        $this->artisan('subscriptions:reconcile-asaas')->run();

        $this->assertSame('past_due', $subscription->fresh()->status);
        $this->assertSame('suspended', $org->fresh()->status);
        $this->assertSame(
            0,
            AuditLog::where('target_id', $org->id)->count(),
        );
    }

    public function test_inactive_asaas_state_drift_rolls_back_when_audit_log_throws(): void
    {
        Log::spy();

        $org = Organization::factory()->create(['status' => 'active']);
        $subscription = Subscription::factory()->create([
            'organization_id' => $org->id,
            'provider' => 'asaas',
            'provider_subscription_id' => 'sub_remote_1',
            'status' => 'active',
        ]);

        $this->bindAsaasClient([
            'sub_remote_1' => $this->asaasSubscription('INACTIVE'),
        ]);

        $auditLogger = Mockery::mock(AuditLogger::class);
        $auditLogger->shouldReceive('log')
            ->once()
            ->andThrow(new RuntimeException('simulated audit_logs write failure'));
        $this->app->instance(AuditLogger::class, $auditLogger);

        $this->artisan('subscriptions:reconcile-asaas')->run();

        $this->assertSame('active', $subscription->fresh()->status);
        $this->assertSame('active', $org->fresh()->status);
        $this->assertSame(
            0,
            AuditLog::where('target_id', $org->id)->count(),
        );
    }

    public function test_recover_from_suspended_when_remote_is_active(): void
    {
        Log::spy();

        $org = Organization::factory()->create(['status' => 'suspended']);
        $subscription = Subscription::factory()->create([
            'organization_id' => $org->id,
            'provider' => 'asaas',
            'provider_subscription_id' => 'sub_remote_1',
            'status' => 'suspended',
        ]);

        $this->bindAsaasClient([
            'sub_remote_1' => $this->asaasSubscription('ACTIVE'),
        ]);

        $this->artisan('subscriptions:reconcile-asaas')->assertSuccessful();

        $this->assertSame('active', $subscription->fresh()->status);
        $this->assertSame('active', $org->fresh()->status);

        $log = AuditLog::where('action', 'subscription.payment_recovered')
            ->where('target_type', Organization::class)
            ->where('target_id', $org->id)
            ->first();

        $this->assertNotNull($log);
        $this->assertTrue($log->metadata['system']);
        $this->assertSame('reconcile_asaas', $log->metadata['source']);
        $this->assertSame('suspended', $log->metadata['previous_status']);
        $this->assertSame('active', $log->metadata['new_status']);
        $this->assertSame('post_grace', $log->metadata['recovery_window']);
        $this->assertSame('ACTIVE', $log->metadata['asaas_status']);
        $this->assertSame($subscription->id, $log->metadata['subscription_id']);
    }

    public function test_does_not_recover_canceled_when_remote_is_active(): void
    {
        Log::spy();

        $org = Organization::factory()->create(['status' => 'suspended']);
        $subscription = Subscription::factory()->canceled()->create([
            'organization_id' => $org->id,
            'provider' => 'asaas',
            'provider_subscription_id' => 'sub_remote_1',
        ]);

        $this->bindAsaasClient([
            'sub_remote_1' => $this->asaasSubscription('ACTIVE'),
        ]);

        $this->artisan('subscriptions:reconcile-asaas')->assertSuccessful();

        $this->assertSame('canceled', $subscription->fresh()->status);
        $this->assertSame('suspended', $org->fresh()->status);

        $log = AuditLog::where('action', 'subscription.payment_recovered')
            ->where('target_type', Organization::class)
            ->where('target_id', $org->id)
            ->first();

        $this->assertNull(
            $log,
            'A user-canceled local subscription must not be resurrected by reconcile-asaas.',
        );
    }
}
