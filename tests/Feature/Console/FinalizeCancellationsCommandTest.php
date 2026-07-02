<?php

namespace Tests\Feature\Console;

use App\Models\AuditLog;
use App\Models\Organization;
use App\Models\Subscription;
use App\Services\Admin\AuditLogger;
use App\Services\Asaas\AsaasClient;
use App\Services\Billing\BillingProvider;
use App\Services\Billing\ManualBillingProvider;
use App\Services\TenantManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class FinalizeCancellationsCommandTest extends TestCase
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

    public function test_selects_only_scheduled_cancellations_past_period_end(): void
    {
        $pastOrg = Organization::factory()->create();
        $futureOrg = Organization::factory()->create();
        $notFlaggedOrg = Organization::factory()->create();
        $activeCancellationOrg = Organization::factory()->create();

        $past = Subscription::factory()->withScheduledCancellation()->create([
            'organization_id' => $pastOrg->id,
            'current_period_end' => now()->subDay(),
        ]);
        Subscription::factory()->withScheduledCancellation()->create([
            'organization_id' => $futureOrg->id,
            'current_period_end' => now()->addDay(),
        ]);
        Subscription::factory()->create([
            'organization_id' => $notFlaggedOrg->id,
            'cancel_at_period_end' => false,
            'current_period_end' => now()->subDay(),
        ]);
        Subscription::factory()->withScheduledCancellation()->create([
            'organization_id' => $activeCancellationOrg->id,
            'current_period_end' => now()->subDay(),
            'status' => 'canceled',
        ]);

        $this->artisan('subscriptions:finalize-cancellations')->assertSuccessful();

        $this->assertSame('canceled', $past->fresh()->status);

        $futureSub = Subscription::where('organization_id', $futureOrg->id)->first();
        $this->assertSame('active', $futureSub->status);
        $this->assertTrue($futureSub->cancel_at_period_end);

        $notFlagged = Subscription::where('organization_id', $notFlaggedOrg->id)->first();
        $this->assertSame('active', $notFlagged->status);

        $activeCancellation = Subscription::where('organization_id', $activeCancellationOrg->id)->first();
        $this->assertSame('canceled', $activeCancellation->status);
    }

    public function test_transitions_subscription_to_canceled(): void
    {
        $org = Organization::factory()->create();
        $subscription = Subscription::factory()->withScheduledCancellation()->create([
            'organization_id' => $org->id,
            'current_period_end' => now()->subDay(),
        ]);

        $this->artisan('subscriptions:finalize-cancellations')->assertSuccessful();

        $this->assertSame('canceled', $subscription->fresh()->status);
    }

    public function test_mirrors_organization_to_suspended(): void
    {
        $org = Organization::factory()->create(['status' => 'active']);
        Subscription::factory()->withScheduledCancellation()->create([
            'organization_id' => $org->id,
            'current_period_end' => now()->subDay(),
        ]);

        $this->artisan('subscriptions:finalize-cancellations')->assertSuccessful();

        $this->assertSame('suspended', $org->fresh()->status);
    }

    public function test_clears_cancellation_flags(): void
    {
        $org = Organization::factory()->create();
        $subscription = Subscription::factory()->withScheduledCancellation()->create([
            'organization_id' => $org->id,
            'current_period_end' => now()->subDay(),
            'cancel_scheduled_at' => now()->subDays(2),
        ]);

        $this->artisan('subscriptions:finalize-cancellations')->assertSuccessful();

        $fresh = $subscription->fresh();
        $this->assertFalse($fresh->cancel_at_period_end);
        $this->assertNull($fresh->cancel_scheduled_at);
    }

    public function test_writes_audit_log_with_structured_metadata(): void
    {
        $org = Organization::factory()->create();
        $scheduledAt = now()->subDays(2);
        $deadline = now()->subDay();
        $subscription = Subscription::factory()->withScheduledCancellation()->create([
            'organization_id' => $org->id,
            'current_period_end' => $deadline,
            'cancel_scheduled_at' => $scheduledAt,
        ]);

        $this->artisan('subscriptions:finalize-cancellations')->assertSuccessful();

        $log = AuditLog::where('action', 'subscription.cancellation_finalized')
            ->where('target_type', Organization::class)
            ->where('target_id', $org->id)
            ->first();

        $this->assertNotNull($log);
        $this->assertNull($log->actor_id);
        $this->assertTrue($log->metadata['system']);
        $this->assertSame('scheduler', $log->metadata['source']);
        $this->assertSame('active', $log->metadata['previous_status']);
        $this->assertSame('canceled', $log->metadata['new_status']);
        $this->assertSame('manual', $log->metadata['provider']);
        $this->assertSame(
            $scheduledAt->copy()->toIso8601String(),
            $log->metadata['scheduled_at'],
        );
        $this->assertSame(
            $deadline->copy()->toIso8601String(),
            $log->metadata['deadline'],
        );
    }

    public function test_is_idempotent_on_second_run(): void
    {
        $org = Organization::factory()->create();
        Subscription::factory()->withScheduledCancellation()->create([
            'organization_id' => $org->id,
            'current_period_end' => now()->subDay(),
        ]);

        $this->artisan('subscriptions:finalize-cancellations')->assertSuccessful();
        $this->artisan('subscriptions:finalize-cancellations')->assertSuccessful();

        $this->assertSame(1, AuditLog::where('action', 'subscription.cancellation_finalized')
            ->where('target_id', $org->id)
            ->count());
        $this->assertSame('canceled', Subscription::where('organization_id', $org->id)->first()->status);
        $this->assertSame('suspended', $org->fresh()->status);
    }

    public function test_handles_empty_selection(): void
    {
        $this->artisan('subscriptions:finalize-cancellations')->assertSuccessful();

        $this->assertSame(0, AuditLog::where('action', 'subscription.cancellation_finalized')->count());
    }

    public function test_uses_without_global_scope_organization_across_tenants(): void
    {
        $org1 = Organization::factory()->create();
        $org2 = Organization::factory()->create();
        Subscription::factory()->withScheduledCancellation()->create([
            'organization_id' => $org1->id,
            'current_period_end' => now()->subDay(),
        ]);
        Subscription::factory()->withScheduledCancellation()->create([
            'organization_id' => $org2->id,
            'current_period_end' => now()->subDay(),
        ]);

        $this->artisan('subscriptions:finalize-cancellations')->assertSuccessful();

        $this->assertSame(2, AuditLog::where('action', 'subscription.cancellation_finalized')->count());
        $this->assertSame('canceled', Subscription::where('organization_id', $org1->id)->first()->status);
        $this->assertSame('canceled', Subscription::where('organization_id', $org2->id)->first()->status);
        $this->assertSame('suspended', $org1->fresh()->status);
        $this->assertSame('suspended', $org2->fresh()->status);
    }

    public function test_per_row_failure_isolates_other_rows(): void
    {
        Log::spy();

        $org1 = Organization::factory()->create();
        $org2 = Organization::factory()->create();
        $org3 = Organization::factory()->create();

        Subscription::factory()->withScheduledCancellation()->create([
            'organization_id' => $org1->id,
            'current_period_end' => now()->subDay(),
        ]);
        Subscription::factory()->withScheduledCancellation()->create([
            'organization_id' => $org2->id,
            'current_period_end' => now()->subDay(),
        ]);
        Subscription::factory()->withScheduledCancellation()->create([
            'organization_id' => $org3->id,
            'current_period_end' => now()->subDay(),
        ]);

        $realBilling = new ManualBillingProvider(new AuditLogger);
        $callCount = 0;
        $billing = Mockery::mock(BillingProvider::class);
        $billing->shouldReceive('setStatus')
            ->andReturnUsing(function ($org, $status) use ($realBilling, &$callCount) {
                $callCount++;
                if ($callCount === 2) {
                    throw new RuntimeException('simulated failure on row 2');
                }

                return $realBilling->setStatus($org, $status);
            });

        $this->app->instance(BillingProvider::class, $billing);

        $exitCode = $this->artisan('subscriptions:finalize-cancellations')->run();

        $this->assertSame(1, $exitCode);

        $this->assertSame('canceled', Subscription::where('organization_id', $org1->id)->first()->status);
        $this->assertSame('suspended', $org1->fresh()->status);

        $this->assertSame('active', Subscription::where('organization_id', $org2->id)->first()->status);
        $this->assertSame('active', $org2->fresh()->status);

        $this->assertSame('canceled', Subscription::where('organization_id', $org3->id)->first()->status);
        $this->assertSame('suspended', $org3->fresh()->status);

        $this->assertSame(2, AuditLog::where('action', 'subscription.cancellation_finalized')->count());

        Log::shouldHaveReceived('info')->twice();
        Log::shouldHaveReceived('error')->once()->withArgs(function (string $message, array $context) use ($org2) {
            return $message === '[subscriptions:finalize-cancellations] Failed'
                && $context['organization_id'] === $org2->id;
        });
    }

    public function test_opens_outer_transaction_per_row(): void
    {
        $org = Organization::factory()->create();
        Subscription::factory()->withScheduledCancellation()->create([
            'organization_id' => $org->id,
            'current_period_end' => now()->subDay(),
        ]);

        $observedLevels = [];
        $realBilling = new ManualBillingProvider(new AuditLogger);
        $billing = Mockery::mock(BillingProvider::class);
        $billing->shouldReceive('setStatus')
            ->andReturnUsing(function ($org, $status) use ($realBilling, &$observedLevels) {
                $observedLevels[] = DB::transactionLevel();

                return $realBilling->setStatus($org, $status);
            });

        $this->app->instance(BillingProvider::class, $billing);

        $this->artisan('subscriptions:finalize-cancellations')->assertSuccessful();

        $this->assertNotEmpty($observedLevels);
        foreach ($observedLevels as $level) {
            $this->assertSame(
                2,
                $level,
                'setStatus was called outside the command\'s outer DB::transaction. The command must wrap each row in an outer transaction so the setStatus + subscription->update + auditLogger->log writes commit or roll back atomically.',
            );
        }
    }

    public function test_rolls_back_local_state_when_audit_logger_throws(): void
    {
        $org = Organization::factory()->create(['status' => 'active']);
        $subscription = Subscription::factory()->withScheduledCancellation()->create([
            'organization_id' => $org->id,
            'current_period_end' => now()->subDay(),
            'cancel_scheduled_at' => now()->subDays(2),
        ]);

        $auditLogger = Mockery::mock(AuditLogger::class);
        $auditLogger->shouldReceive('log')
            ->once()
            ->andThrow(new RuntimeException('simulated audit failure'));
        $this->app->instance(AuditLogger::class, $auditLogger);

        $exitCode = $this->artisan('subscriptions:finalize-cancellations')->run();

        $this->assertSame(1, $exitCode);

        $freshSubscription = $subscription->fresh();
        $this->assertSame('active', $freshSubscription->status);
        $this->assertTrue($freshSubscription->cancel_at_period_end);
        $this->assertNotNull($freshSubscription->cancel_scheduled_at);

        $this->assertSame('active', $org->fresh()->status);

        $this->assertSame(0, AuditLog::where('action', 'subscription.cancellation_finalized')
            ->where('target_id', $org->id)
            ->count());
    }

    public function test_asaas_tenant_cancels_asaas_subscription(): void
    {
        Log::spy();

        $org = Organization::factory()->create();
        $subscription = Subscription::factory()->withScheduledCancellation()->create([
            'organization_id' => $org->id,
            'current_period_end' => now()->subDay(),
            'provider' => 'asaas',
            'provider_subscription_id' => 'sub_remote_1',
            'asaas_pix_authorization_id' => 'auth_remote_1',
        ]);

        $asaas = Mockery::mock(AsaasClient::class);
        $asaas->shouldReceive('cancelPixAutomaticAuthorization')
            ->once()
            ->with('auth_remote_1');
        $asaas->shouldReceive('cancelSubscription')
            ->once()
            ->with('sub_remote_1');
        $this->app->instance(AsaasClient::class, $asaas);

        $this->artisan('subscriptions:finalize-cancellations')->assertSuccessful();

        $this->assertSame('canceled', $subscription->fresh()->status);
        $this->assertSame('suspended', $org->fresh()->status);
        $this->assertFalse($subscription->fresh()->cancel_at_period_end);

        Log::shouldHaveReceived('info')
            ->withArgs(function (string $message, array $context) use ($subscription) {
                return $message === '[subscriptions:finalize-cancellations] Asaas cancelled'
                    && $context['subscription_id'] === $subscription->id
                    && $context['asaas_subscription_id'] === 'sub_remote_1';
            })
            ->once();
    }

    public function test_manual_tenant_does_not_call_asaas(): void
    {
        Log::spy();

        $org = Organization::factory()->create();
        $subscription = Subscription::factory()->withScheduledCancellation()->create([
            'organization_id' => $org->id,
            'current_period_end' => now()->subDay(),
            'provider' => 'manual',
        ]);

        $asaas = Mockery::mock(AsaasClient::class);
        $asaas->shouldNotReceive('cancelPixAutomaticAuthorization');
        $asaas->shouldNotReceive('cancelSubscription');
        $this->app->instance(AsaasClient::class, $asaas);

        $this->artisan('subscriptions:finalize-cancellations')->assertSuccessful();

        $this->assertSame('canceled', $subscription->fresh()->status);

        Log::shouldNotHaveReceived('info', [
            '[subscriptions:finalize-cancellations] Asaas cancelled',
        ]);
    }

    public function test_asaas_api_failure_does_not_fail_command(): void
    {
        Log::spy();

        $org = Organization::factory()->create();
        $subscription = Subscription::factory()->withScheduledCancellation()->create([
            'organization_id' => $org->id,
            'current_period_end' => now()->subDay(),
            'provider' => 'asaas',
            'provider_subscription_id' => 'sub_remote_1',
            'asaas_pix_authorization_id' => 'auth_remote_1',
        ]);

        $asaas = Mockery::mock(AsaasClient::class);
        $asaas->shouldReceive('cancelPixAutomaticAuthorization')
            ->once()
            ->with('auth_remote_1');
        $asaas->shouldReceive('cancelSubscription')
            ->once()
            ->with('sub_remote_1')
            ->andThrow(new RuntimeException('Asaas 503 Service Unavailable'));
        $this->app->instance(AsaasClient::class, $asaas);

        $exitCode = $this->artisan('subscriptions:finalize-cancellations')->run();

        $this->assertSame(0, $exitCode);
        $this->assertSame('canceled', $subscription->fresh()->status);
        $this->assertSame('suspended', $org->fresh()->status);

        Log::shouldHaveReceived('error')
            ->withArgs(function (string $message, array $context) use ($subscription, $org) {
                return $message === '[subscriptions:finalize-cancellations] Asaas cancel failed'
                    && $context['subscription_id'] === $subscription->id
                    && $context['organization_id'] === $org->id
                    && str_contains($context['exception'], 'Asaas 503 Service Unavailable');
            })
            ->once();
    }

    public function test_audit_log_includes_provider(): void
    {
        $org = Organization::factory()->create();
        Subscription::factory()->withScheduledCancellation()->create([
            'organization_id' => $org->id,
            'current_period_end' => now()->subDay(),
            'provider' => 'asaas',
            'provider_subscription_id' => 'sub_remote_1',
            'asaas_pix_authorization_id' => 'auth_remote_1',
        ]);

        $asaas = Mockery::mock(AsaasClient::class);
        $asaas->shouldReceive('cancelPixAutomaticAuthorization')->once();
        $asaas->shouldReceive('cancelSubscription')->once();
        $this->app->instance(AsaasClient::class, $asaas);

        $this->artisan('subscriptions:finalize-cancellations')->assertSuccessful();

        $log = AuditLog::where('action', 'subscription.cancellation_finalized')
            ->where('target_id', $org->id)
            ->first();

        $this->assertNotNull($log);
        $this->assertSame('asaas', $log->metadata['provider']);
    }
}
