<?php

namespace Tests\Feature\Jobs;

use App\Exceptions\Asaas\AsaasNotFoundException;
use App\Exceptions\Asaas\AsaasServerException;
use App\Jobs\ReconcileAsaasRowJob;
use App\Models\AuditLog;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\Subscription;
use App\Services\Admin\AuditLogger;
use App\Services\Asaas\AsaasClient;
use App\Services\Asaas\Dto\AsaasSubscription;
use App\Services\TenantManager;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class ReconcileAsaasRowJobTest extends TestCase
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

    /**
     * Default `value: 79` (reais) matches `makePlan()`'s `price_cents: 7900`,
     * so callers that don't care about price drift stay "in sync" by
     * default (see `applyPriceDrift` in the job).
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

    private function makePlan(): Plan
    {
        return Plan::factory()->create([
            'slug' => 'basic',
            'price_cents' => 7900,
            'is_active' => true,
        ]);
    }

    public function test_reconciliation_preserves_fractional_contracted_price_after_catalog_change(): void
    {
        $plan = Plan::factory()->create(['price_cents' => 5990]);
        $org = Organization::factory()->create(['status' => 'active']);
        $subscription = Subscription::factory()->create([
            'organization_id' => $org->id,
            'plan_id' => $plan->id,
            'provider' => 'asaas',
            'provider_subscription_id' => 'sub_contract',
        ]);
        $plan->update(['price_cents' => 9990]);
        $remote = AsaasSubscription::fromArray([
            'id' => 'sub_contract', 'customer' => 'cus_contract', 'status' => 'ACTIVE', 'value' => 59.90,
        ]);
        $this->bindAsaasClient(['sub_contract' => $remote]);

        (new ReconcileAsaasRowJob($subscription->id))->handle($this->app->make(AsaasClient::class), new AuditLogger);

        $this->assertSame(59.90, $remote->value);
        $this->assertSame(5990, $subscription->fresh()->billingPriceCents());
        $this->assertDatabaseMissing('audit_logs', ['action' => 'subscription.asaas_price_drift']);
    }

    public function test_reconciliation_reports_an_actual_one_cent_difference(): void
    {
        $plan = Plan::factory()->create(['price_cents' => 5990]);
        $org = Organization::factory()->create(['status' => 'active']);
        $subscription = Subscription::factory()->create([
            'organization_id' => $org->id, 'plan_id' => $plan->id,
            'provider' => 'asaas', 'provider_subscription_id' => 'sub_contract',
        ]);
        $this->bindAsaasClient(['sub_contract' => AsaasSubscription::fromArray([
            'id' => 'sub_contract', 'status' => 'ACTIVE', 'value' => 59.91,
        ])]);

        (new ReconcileAsaasRowJob($subscription->id))->handle($this->app->make(AsaasClient::class), new AuditLogger);

        $log = AuditLog::where('action', 'subscription.asaas_price_drift')->firstOrFail();
        $this->assertSame(5990, $log->metadata['expected_price_cents']);
        $this->assertSame(5991, $log->metadata['remote_price_cents']);
    }

    public function test_job_class_exposes_tries_and_backoff_configuration(): void
    {
        $job = new ReconcileAsaasRowJob(1);

        $this->assertSame(3, $job->tries);
        $this->assertSame(3, $job->maxExceptions);
        $this->assertSame(30, $job->timeout);
        $this->assertSame([10, 30, 60], $job->backoff());
    }

    public function test_handle_skips_when_subscription_not_found(): void
    {
        Log::spy();

        $client = Mockery::mock(AsaasClient::class);
        $client->shouldNotReceive('getSubscription');
        $this->app->instance(AsaasClient::class, $client);

        (new ReconcileAsaasRowJob(999999))->handle($client, new AuditLogger);

        $this->assertSame(0, AuditLog::count(), 'no audit row may be written for a missing subscription');

        Log::shouldHaveReceived('warning')->once()->withArgs(function (string $message, array $context) {
            return $message === '[subscriptions:reconcile-asaas] Subscription not found'
                && $context['subscription_id'] === 999999;
        });
    }

    public function test_handle_skips_when_provider_changed_since_dispatch(): void
    {
        Log::spy();

        $plan = $this->makePlan();
        $org = Organization::factory()->create();
        $sub = Subscription::factory()->create([
            'organization_id' => $org->id,
            'plan_id' => $plan->id,
            'provider' => 'manual',
            'provider_subscription_id' => 'sub_remote_1',
            'status' => 'active',
        ]);

        $client = Mockery::mock(AsaasClient::class);
        $client->shouldNotReceive('getSubscription');
        $this->app->instance(AsaasClient::class, $client);

        (new ReconcileAsaasRowJob($sub->id))->handle($client, new AuditLogger);

        $this->assertSame('active', $sub->fresh()->status, 'a non-Asaas subscription must NOT be mutated');
        $this->assertSame(0, AuditLog::count());

        Log::shouldHaveReceived('warning')->once()->withArgs(function (string $message, array $context) use ($sub) {
            return $message === '[subscriptions:reconcile-asaas] Skipped (provider changed since dispatch)'
                && $context['subscription_id'] === $sub->id
                && $context['current_provider'] === 'manual';
        });
    }

    public function test_handle_skips_when_provider_subscription_id_is_null(): void
    {
        Log::spy();

        $plan = $this->makePlan();
        $org = Organization::factory()->create();
        Subscription::factory()->create([
            'organization_id' => $org->id,
            'plan_id' => $plan->id,
            'provider' => 'asaas',
            'provider_subscription_id' => null,
            'status' => 'active',
        ]);

        $client = Mockery::mock(AsaasClient::class);
        $client->shouldNotReceive('getSubscription');
        $this->app->instance(AsaasClient::class, $client);

        $sub = Subscription::where('organization_id', $org->id)->first();
        (new ReconcileAsaasRowJob($sub->id))->handle($client, new AuditLogger);

        $this->assertSame(0, AuditLog::count());

        Log::shouldHaveReceived('warning')->once()->withArgs(function (string $message) {
            return $message === '[subscriptions:reconcile-asaas] Skipped (no provider_subscription_id)';
        });
    }

    public function test_handle_logs_asaas_server_error_as_transient(): void
    {
        Log::spy();

        $plan = $this->makePlan();
        $org = Organization::factory()->create();
        $sub = Subscription::factory()->create([
            'organization_id' => $org->id,
            'plan_id' => $plan->id,
            'provider' => 'asaas',
            'provider_subscription_id' => 'sub_remote_1',
            'status' => 'active',
        ]);

        $client = Mockery::mock(AsaasClient::class);
        $client->shouldReceive('getSubscription')
            ->with('sub_remote_1')
            ->andThrow(new AsaasServerException('Asaas 503 Service Unavailable'));
        $this->app->instance(AsaasClient::class, $client);

        (new ReconcileAsaasRowJob($sub->id))->handle($client, new AuditLogger);

        $this->assertSame('active', $sub->fresh()->status, 'AsaasServerException must NOT mutate the local row');
        $this->assertSame(0, AuditLog::count());

        Log::shouldHaveReceived('error')->once()->withArgs(function (string $message, array $context) {
            return $message === '[subscriptions:reconcile-asaas] Failed'
                && $context['transient'] === true;
        });
    }

    public function test_handle_logs_not_found_as_non_transient(): void
    {
        Log::spy();

        $plan = $this->makePlan();
        $org = Organization::factory()->create();
        $sub = Subscription::factory()->create([
            'organization_id' => $org->id,
            'plan_id' => $plan->id,
            'provider' => 'asaas',
            'provider_subscription_id' => 'sub_missing',
            'status' => 'active',
        ]);

        $client = Mockery::mock(AsaasClient::class);
        $client->shouldReceive('getSubscription')
            ->with('sub_missing')
            ->andThrow(new AsaasNotFoundException('Subscription not found'));
        $this->app->instance(AsaasClient::class, $client);

        (new ReconcileAsaasRowJob($sub->id))->handle($client, new AuditLogger);

        $this->assertSame('active', $sub->fresh()->status);
        $this->assertSame(0, AuditLog::count());

        Log::shouldHaveReceived('error')->once()->withArgs(function (string $message, array $context) {
            return $message === '[subscriptions:reconcile-asaas] Failed'
                && $context['transient'] === false;
        });
    }

    public function test_handle_logs_query_exception_as_transient(): void
    {
        Log::spy();

        $plan = $this->makePlan();
        $org = Organization::factory()->create();
        $sub = Subscription::factory()->create([
            'organization_id' => $org->id,
            'plan_id' => $plan->id,
            'provider' => 'asaas',
            'provider_subscription_id' => 'sub_remote_1',
            'status' => 'active',
        ]);

        $client = Mockery::mock(AsaasClient::class);
        $client->shouldReceive('getSubscription')
            ->with('sub_remote_1')
            ->andThrow(new QueryException('sqlite', 'SELECT', [], new RuntimeException('SQLSTATE[HY000] [2002] Connection refused')));
        $this->app->instance(AsaasClient::class, $client);

        (new ReconcileAsaasRowJob($sub->id))->handle($client, new AuditLogger);

        $this->assertSame('active', $sub->fresh()->status, 'QueryException must NOT mutate the local row');
        $this->assertSame(0, AuditLog::count());

        Log::shouldHaveReceived('error')->once()->withArgs(function (string $message, array $context) {
            return $message === '[subscriptions:reconcile-asaas] Failed'
                && $context['transient'] === true;
        });
    }

    public function test_handle_reconciles_in_sync_subscription(): void
    {
        Log::spy();

        $plan = $this->makePlan();
        $org = Organization::factory()->create(['status' => 'active']);
        $sub = Subscription::factory()->create([
            'organization_id' => $org->id,
            'plan_id' => $plan->id,
            'provider' => 'asaas',
            'provider_subscription_id' => 'sub_remote_1',
            'status' => 'active',
        ]);

        $this->bindAsaasClient([
            'sub_remote_1' => $this->asaasSubscription('ACTIVE'),
        ]);

        (new ReconcileAsaasRowJob($sub->id))->handle($this->app->make(AsaasClient::class), new AuditLogger);

        $this->assertSame('active', $sub->fresh()->status);
        $this->assertSame(0, AuditLog::count());

        Log::shouldHaveReceived('info')->once()->withArgs(function (string $message) {
            return $message === '[subscriptions:reconcile-asaas] Reconciled';
        });
    }

    public function test_handle_logs_warning_for_malformed_next_due_date(): void
    {
        Log::spy();

        $plan = $this->makePlan();
        $org = Organization::factory()->create(['status' => 'active']);
        $sub = Subscription::factory()->create([
            'organization_id' => $org->id,
            'plan_id' => $plan->id,
            'provider' => 'asaas',
            'provider_subscription_id' => 'sub_remote_1',
            'status' => 'active',
            'next_charge_at' => now()->addDays(7),
        ]);

        $this->bindAsaasClient([
            'sub_remote_1' => $this->asaasSubscription('ACTIVE', 'not-a-parseable-date'),
        ]);

        (new ReconcileAsaasRowJob($sub->id))->handle($this->app->make(AsaasClient::class), new AuditLogger);

        $this->assertSame(0, AuditLog::count(), 'malformed date must not write audit rows');

        Log::shouldHaveReceived('warning')->once()->withArgs(function (string $message, array $context) use ($sub) {
            return $message === '[subscriptions:reconcile-asaas] Failed to parse remote nextDueDate'
                && $context['subscription_id'] === $sub->id
                && $context['remote_next_due_date'] === 'not-a-parseable-date';
        });
    }

    public function test_handle_detects_overdue_drift_from_active(): void
    {
        Log::spy();

        $plan = $this->makePlan();
        $org = Organization::factory()->create(['status' => 'active']);
        $sub = Subscription::factory()->create([
            'organization_id' => $org->id,
            'plan_id' => $plan->id,
            'provider' => 'asaas',
            'provider_subscription_id' => 'sub_remote_1',
            'status' => 'active',
            'last_payment_status' => null,
            'last_payment_failure_at' => null,
        ]);

        $this->bindAsaasClient([
            'sub_remote_1' => $this->asaasSubscription('OVERDUE'),
        ]);

        (new ReconcileAsaasRowJob($sub->id))->handle($this->app->make(AsaasClient::class), new AuditLogger);

        $fresh = $sub->fresh();
        $this->assertSame('past_due', $fresh->status);
        $this->assertSame('overdue', $fresh->last_payment_status);
        $this->assertNotNull($fresh->last_payment_failure_at);

        $log = AuditLog::where('action', 'subscription.payment_failed')->first();
        $this->assertNotNull($log);
        $this->assertSame('reconcile_asaas', $log->metadata['source']);
        $this->assertSame('active', $log->metadata['previous_status']);
        $this->assertSame('past_due', $log->metadata['new_status']);
    }

    public function test_handle_is_idempotent_on_repeated_dispatch(): void
    {
        Log::spy();

        $plan = $this->makePlan();
        $org = Organization::factory()->create(['status' => 'active']);
        $sub = Subscription::factory()->create([
            'organization_id' => $org->id,
            'plan_id' => $plan->id,
            'provider' => 'asaas',
            'provider_subscription_id' => 'sub_remote_1',
            'status' => 'active',
        ]);

        $this->bindAsaasClient([
            'sub_remote_1' => $this->asaasSubscription('ACTIVE'),
        ]);

        $client = $this->app->make(AsaasClient::class);
        $logger = new AuditLogger;

        (new ReconcileAsaasRowJob($sub->id))->handle($client, $logger);
        (new ReconcileAsaasRowJob($sub->id))->handle($client, $logger);

        $this->assertSame('active', $sub->fresh()->status);
        $this->assertSame(0, AuditLog::count(), 'in-sync reconciliation must not write audit rows');
    }

    public function test_handle_records_price_drift_when_remote_value_does_not_match_plan(): void
    {
        $plan = $this->makePlan();
        $org = Organization::factory()->create(['status' => 'active']);
        $sub = Subscription::factory()->create([
            'organization_id' => $org->id,
            'plan_id' => $plan->id,
            'provider' => 'asaas',
            'provider_subscription_id' => 'sub_remote_1',
            'status' => 'active',
        ]);

        $this->bindAsaasClient([
            'sub_remote_1' => $this->asaasSubscription('ACTIVE', value: 59),
        ]);

        (new ReconcileAsaasRowJob($sub->id))->handle($this->app->make(AsaasClient::class), new AuditLogger);

        $log = AuditLog::where('action', 'subscription.asaas_price_drift')->first();
        $this->assertNotNull($log);
        $this->assertSame('reconcile_asaas', $log->metadata['source']);
        $this->assertSame($sub->id, $log->metadata['subscription_id']);
        $this->assertSame(7900, $log->metadata['expected_price_cents']);
        $this->assertSame(5900, $log->metadata['remote_price_cents']);
        $this->assertSame($plan->id, $log->metadata['target_plan_id']);
    }

    public function test_handle_compares_price_against_scheduled_plan_when_pending(): void
    {
        $plan = $this->makePlan();
        $scheduledPlan = Plan::factory()->create(['slug' => 'pro', 'price_cents' => 14900, 'is_active' => true]);
        $org = Organization::factory()->create(['status' => 'active']);
        $sub = Subscription::factory()->create([
            'organization_id' => $org->id,
            'plan_id' => $plan->id,
            'scheduled_plan_id' => $scheduledPlan->id,
            'scheduled_plan_starts_at' => now()->addDays(10),
            'provider' => 'asaas',
            'provider_subscription_id' => 'sub_remote_1',
            'status' => 'active',
        ]);

        $this->bindAsaasClient([
            'sub_remote_1' => $this->asaasSubscription('ACTIVE', value: 149),
        ]);

        (new ReconcileAsaasRowJob($sub->id))->handle($this->app->make(AsaasClient::class), new AuditLogger);

        $this->assertSame(
            0,
            AuditLog::count(),
            'remote already reflects the scheduled plan price — no drift while the change is pending',
        );
    }
}
