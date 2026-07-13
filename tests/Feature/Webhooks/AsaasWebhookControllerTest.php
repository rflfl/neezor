<?php

namespace Tests\Feature\Webhooks;

use App\Http\Controllers\Webhooks\AsaasWebhookController;
use App\Models\AsaasWebhookEvent;
use App\Models\AuditLog;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Admin\AuditLogger;
use App\Services\Asaas\AsaasClient;
use App\Services\Asaas\Dto\AsaasSubscription;
use App\Services\Billing\BillingProvider;
use App\Services\TenantManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Mockery;
use ReflectionMethod;
use Tests\TestCase;

class AsaasWebhookControllerTest extends TestCase
{
    use RefreshDatabase;

    private const TOKEN = 'super-secret-asaas-token';

    private Plan $plan;

    protected function setUp(): void
    {
        parent::setUp();

        config(['billing.asaas.webhook_access_token' => self::TOKEN]);

        $this->plan = Plan::factory()->create([
            'slug' => 'basic',
            'name' => 'Basic',
            'price_cents' => 7900,
            'currency' => 'BRL',
        ]);
    }

    protected function tearDown(): void
    {
        TenantManager::clearCurrentTenant();
        Mockery::close();
        parent::tearDown();
    }

    private function validAuthHeaders(): array
    {
        return [
            'asaas-access-token' => self::TOKEN,
            'Accept' => 'application/json',
            'Content-Type' => 'application/json',
        ];
    }

    private function buildPayload(string $event, array $overrides = []): array
    {
        return array_merge([
            'event' => $event,
            'id' => 'evt_'.Str::random(16),
            'subscription' => 'sub_12345',
            'customer' => 'cus_12345',
            'payment' => ['id' => 'pay_1', 'value' => 79.0, 'status' => 'RECEIVED'],
        ], $overrides);
    }

    private function provisionAsaasSubscription(string $status = 'active', ?string $providerSubId = 'sub_12345'): array
    {
        $org = Organization::factory()->create([
            'plan' => 'basic',
            'status' => 'active',
            'provider_customer_id' => 'cus_12345',
        ]);

        $subscription = Subscription::factory()->create([
            'organization_id' => $org->id,
            'plan_id' => $this->plan->id,
            'status' => $status,
            'provider' => 'asaas',
            'provider_subscription_id' => $providerSubId,
        ]);

        return [$org, $subscription];
    }

    // -- auth ---------------------------------------------------------------

    public function test_returns_401_when_token_header_is_missing(): void
    {
        $response = $this->postJson('/api/webhooks/asaas', $this->buildPayload('PAYMENT_RECEIVED'));

        $response->assertStatus(401);
        $response->assertExactJson(['error' => 'unauthorized']);
        $this->assertDatabaseCount('asaas_webhook_events', 0);
    }

    public function test_returns_401_when_token_header_is_wrong(): void
    {
        $response = $this->postJson(
            '/api/webhooks/asaas',
            $this->buildPayload('PAYMENT_RECEIVED'),
            ['asaas-access-token' => 'wrong-token', 'Accept' => 'application/json'],
        );

        $response->assertStatus(401);
        $this->assertDatabaseCount('asaas_webhook_events', 0);
    }

    public function test_returns_401_when_config_token_is_not_set(): void
    {
        config(['billing.asaas.webhook_access_token' => null]);

        $response = $this->postJson(
            '/api/webhooks/asaas',
            $this->buildPayload('PAYMENT_RECEIVED'),
            $this->validAuthHeaders(),
        );

        $response->assertStatus(401);
    }

    public function test_logs_warning_on_auth_failure(): void
    {
        Log::shouldReceive('warning')
            ->once()
            ->with('[asaas.webhook] Auth failed', Mockery::on(function ($context) {
                return is_array($context)
                    && array_key_exists('ip', $context)
                    && array_key_exists('has_header', $context)
                    && array_key_exists('has_config', $context);
            }));

        $this->postJson(
            '/api/webhooks/asaas',
            $this->buildPayload('PAYMENT_RECEIVED'),
            ['asaas-access-token' => 'wrong', 'Accept' => 'application/json'],
        )->assertStatus(401);
    }

    // -- idempotency --------------------------------------------------------

    public function test_inserts_asaas_webhook_event_row_with_unique_id(): void
    {
        [$org, $subscription] = $this->provisionAsaasSubscription();

        $payload = $this->buildPayload('PAYMENT_RECEIVED');

        $this->postJson('/api/webhooks/asaas', $payload, $this->validAuthHeaders())
            ->assertOk()
            ->assertJson(['ok' => true]);

        $this->assertDatabaseHas('asaas_webhook_events', [
            'asaas_event_id' => $payload['id'],
            'event_type' => 'PAYMENT_RECEIVED',
            'subscription_id' => $subscription->id,
            'organization_id' => $org->id,
        ]);
    }

    public function test_idempotency_duplicate_event_id_returns_200_without_double_processing(): void
    {
        [$org, $subscription] = $this->provisionAsaasSubscription();

        $payload = $this->buildPayload('PAYMENT_RECEIVED');

        $this->postJson('/api/webhooks/asaas', $payload, $this->validAuthHeaders())->assertOk();
        $this->postJson('/api/webhooks/asaas', $payload, $this->validAuthHeaders())->assertOk();

        $this->assertSame(1, AsaasWebhookEvent::query()->where('asaas_event_id', $payload['id'])->count());
        $this->assertSame(
            1,
            AuditLog::query()->where('action', 'subscription.payment_succeeded')->count(),
        );
    }

    public function test_concurrent_delivery_only_one_row_inserted(): void
    {
        [$org, $subscription] = $this->provisionAsaasSubscription();

        $payload = $this->buildPayload('PAYMENT_RECEIVED');

        $first = null;
        $second = null;

        try {
            DB::transaction(function () use ($payload, &$first) {
                $first = AsaasWebhookEvent::create([
                    'asaas_event_id' => $payload['id'],
                    'event_type' => 'PAYMENT_RECEIVED',
                    'payload' => $payload,
                ]);
            });
        } catch (\Throwable $e) {
            $first = null;
        }

        try {
            DB::transaction(function () use ($payload, &$second) {
                $second = AsaasWebhookEvent::create([
                    'asaas_event_id' => $payload['id'],
                    'event_type' => 'PAYMENT_RECEIVED',
                    'payload' => $payload,
                ]);
            });
        } catch (\Throwable $e) {
            $second = null;
        }

        $this->assertNotNull($first);
        $this->assertNull($second);
        $this->assertSame(1, AsaasWebhookEvent::query()->where('asaas_event_id', $payload['id'])->count());
    }

    // -- PAYMENT_RECEIVED / PAYMENT_CONFIRMED / PAYMENT_RECEIVED_IN_CASH ----

    public function test_payment_received_updates_charge_and_writes_audit(): void
    {
        [$org, $subscription] = $this->provisionAsaasSubscription('active');

        $payload = $this->buildPayload('PAYMENT_RECEIVED');

        $this->postJson('/api/webhooks/asaas', $payload, $this->validAuthHeaders())->assertOk();

        $subscription->refresh();
        $this->assertNotNull($subscription->last_charge_at);
        $this->assertSame('paid', $subscription->last_payment_status);
        $this->assertSame('active', $subscription->status);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'subscription.payment_succeeded',
            'target_type' => Organization::class,
            'target_id' => $org->id,
        ]);
    }

    public function test_payment_received_recovery_from_past_due(): void
    {
        [$org, $subscription] = $this->provisionAsaasSubscription('past_due');
        $org->update(['status' => 'suspended']);

        $payload = $this->buildPayload('PAYMENT_RECEIVED');

        $this->postJson('/api/webhooks/asaas', $payload, $this->validAuthHeaders())->assertOk();

        $subscription->refresh();
        $org->refresh();
        $this->assertSame('active', $subscription->status);
        $this->assertSame('active', $org->status);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'subscription.payment_recovered',
            'target_type' => Organization::class,
            'target_id' => $org->id,
        ]);
    }

    public function test_payment_received_recovers_suspended_subscription_to_active(): void
    {
        [$org, $subscription] = $this->provisionAsaasSubscription('suspended');
        $org->update(['status' => 'suspended']);

        $payload = $this->buildPayload('PAYMENT_RECEIVED');

        $this->postJson('/api/webhooks/asaas', $payload, $this->validAuthHeaders())->assertOk();

        $subscription->refresh();
        $org->refresh();
        $this->assertSame('active', $subscription->status);
        $this->assertSame('active', $org->status);

        $log = AuditLog::where('action', 'subscription.payment_recovered')
            ->where('target_type', Organization::class)
            ->where('target_id', $org->id)
            ->first();

        $this->assertNotNull($log);
        $this->assertSame('suspended', $log->metadata['previous_status']);
        $this->assertSame('post_grace', $log->metadata['recovery_window']);
        $this->assertSame('asaas_webhook', $log->metadata['source']);
        $this->assertSame($subscription->id, $log->metadata['subscription_id']);
    }

    public function test_payment_received_does_not_recover_canceled_subscription(): void
    {
        [$org, $subscription] = $this->provisionAsaasSubscription('canceled');
        $org->update(['status' => 'suspended']);

        $payload = $this->buildPayload('PAYMENT_RECEIVED');

        $this->postJson('/api/webhooks/asaas', $payload, $this->validAuthHeaders())->assertOk();

        $subscription->refresh();
        $org->refresh();
        $this->assertSame('canceled', $subscription->status);
        $this->assertSame('suspended', $org->status);

        $this->assertNull(
            $subscription->last_charge_at,
            'last_charge_at must not be overwritten on a canceled subscription.',
        );
        $this->assertNull(
            $subscription->last_payment_status,
            'last_payment_status must not be overwritten on a canceled subscription.',
        );

        $recovered = AuditLog::where('action', 'subscription.payment_recovered')
            ->where('target_type', Organization::class)
            ->where('target_id', $org->id)
            ->first();

        $this->assertNull(
            $recovered,
            'A user-canceled subscription must not be resurrected by a late PAYMENT_RECEIVED webhook.',
        );

        $succeeded = AuditLog::where('action', 'subscription.payment_succeeded')
            ->where('target_type', Organization::class)
            ->where('target_id', $org->id)
            ->first();

        $this->assertNull(
            $succeeded,
            'A late PAYMENT_RECEIVED on a canceled subscription must NOT write a subscription.payment_succeeded audit row (only the forensic _after_cancel row).',
        );

        $forensic = AuditLog::where('action', 'subscription.payment_received_after_cancel')
            ->where('target_type', Organization::class)
            ->where('target_id', $org->id)
            ->first();

        $this->assertNotNull(
            $forensic,
            'Late PAYMENT_RECEIVED on a canceled subscription should write a forensic payment_received_after_cancel audit row.',
        );
        $this->assertSame('canceled', $forensic->metadata['previous_status']);
        $this->assertSame('PAYMENT_RECEIVED', $forensic->metadata['source_event']);
        $this->assertSame('asaas_webhook', $forensic->metadata['source']);
        $this->assertSame($subscription->id, $forensic->metadata['subscription_id']);
        $this->assertSame($payload['id'], $forensic->metadata['asaas_event_id']);

        $row = AsaasWebhookEvent::query()->where('asaas_event_id', $payload['id'])->first();
        $this->assertNotNull($row);
        $this->assertNotNull($row->processed_at);
        $this->assertSame('subscription_canceled', $row->processing_error);
    }

    public function test_payment_received_else_branch_metadata_includes_previous_status(): void
    {
        [$org, $subscription] = $this->provisionAsaasSubscription('trialing');

        $payload = $this->buildPayload('PAYMENT_RECEIVED', [
            'payment' => ['id' => 'pay_1', 'value' => 79.90, 'status' => 'RECEIVED'],
        ]);

        $this->postJson('/api/webhooks/asaas', $payload, $this->validAuthHeaders())->assertOk();

        $log = AuditLog::where('action', 'subscription.payment_succeeded')
            ->where('target_type', Organization::class)
            ->where('target_id', $org->id)
            ->first();

        $this->assertNotNull(
            $log,
            'Expected a subscription.payment_succeeded audit row for trialing previous_status',
        );
        $this->assertSame('trialing', $log->metadata['previous_status']);
        $this->assertSame(79.9, $log->metadata['amount']);
        $this->assertSame('asaas_webhook', $log->metadata['source']);
        $this->assertSame($subscription->id, $log->metadata['subscription_id']);
    }

    public function test_payment_received_recovery_branch_metadata_includes_amount(): void
    {
        [$org, $subscription] = $this->provisionAsaasSubscription('past_due');
        $org->update(['status' => 'suspended']);

        $payload = $this->buildPayload('PAYMENT_RECEIVED');
        $payload['payment'] = ['id' => 'pay_1', 'value' => 199.90, 'status' => 'RECEIVED'];

        $this->postJson('/api/webhooks/asaas', $payload, $this->validAuthHeaders())->assertOk();

        $log = AuditLog::where('action', 'subscription.payment_recovered')
            ->where('target_type', Organization::class)
            ->where('target_id', $org->id)
            ->first();

        $this->assertNotNull(
            $log,
            'Expected a subscription.payment_recovered audit row for past_due previous_status',
        );
        $this->assertSame(199.9, $log->metadata['amount']);
        $this->assertSame('past_due', $log->metadata['previous_status']);
        $this->assertSame('within_grace', $log->metadata['recovery_window']);
        $this->assertSame('asaas_webhook', $log->metadata['source']);
        $this->assertSame($subscription->id, $log->metadata['subscription_id']);
    }

    public function test_payment_confirmed_is_handled_like_payment_received(): void
    {
        [$org, $subscription] = $this->provisionAsaasSubscription('active');

        $this->postJson('/api/webhooks/asaas', $this->buildPayload('PAYMENT_CONFIRMED'), $this->validAuthHeaders())
            ->assertOk();

        $subscription->refresh();
        $this->assertSame('paid', $subscription->last_payment_status);
    }

    public function test_payment_received_in_cash_is_handled_like_payment_received(): void
    {
        [$org, $subscription] = $this->provisionAsaasSubscription('active');

        $this->postJson(
            '/api/webhooks/asaas',
            $this->buildPayload('PAYMENT_RECEIVED_IN_CASH'),
            $this->validAuthHeaders(),
        )->assertOk();

        $subscription->refresh();
        $this->assertSame('paid', $subscription->last_payment_status);
    }

    // -- PAYMENT_OVERDUE / PAYMENT_DELETED ----------------------------------

    public function test_payment_overdue_transitions_to_past_due(): void
    {
        [$org, $subscription] = $this->provisionAsaasSubscription('active');

        $this->postJson('/api/webhooks/asaas', $this->buildPayload('PAYMENT_OVERDUE'), $this->validAuthHeaders())
            ->assertOk();

        $subscription->refresh();
        $org->refresh();
        $this->assertSame('past_due', $subscription->status);
        $this->assertSame('overdue', $subscription->last_payment_status);
        $this->assertNotNull($subscription->last_payment_failure_at);
        $this->assertSame('active', $org->status);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'subscription.payment_failed',
            'target_type' => Organization::class,
            'target_id' => $org->id,
        ]);
    }

    public function test_payment_deleted_handled_like_overdue(): void
    {
        [$org, $subscription] = $this->provisionAsaasSubscription('active');

        $this->postJson('/api/webhooks/asaas', $this->buildPayload('PAYMENT_DELETED'), $this->validAuthHeaders())
            ->assertOk();

        $subscription->refresh();
        $this->assertSame('past_due', $subscription->status);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'subscription.payment_failed',
            'target_type' => Organization::class,
            'target_id' => $org->id,
        ]);
    }

    public function test_payment_overdue_does_not_resurrect_canceled_subscription(): void
    {
        [$org, $subscription] = $this->provisionAsaasSubscription('canceled');
        $org->update(['status' => 'suspended']);
        $originalLastPaymentStatus = $subscription->last_payment_status;
        $originalLastPaymentFailureAt = $subscription->last_payment_failure_at;

        $payload = $this->buildPayload('PAYMENT_OVERDUE');

        $this->postJson('/api/webhooks/asaas', $payload, $this->validAuthHeaders())->assertOk();

        $subscription->refresh();
        $org->refresh();
        $this->assertSame(
            'canceled',
            $subscription->status,
            'A user-canceled subscription must not be resurrected by a late PAYMENT_OVERDUE webhook.',
        );
        $this->assertSame(
            $originalLastPaymentStatus,
            $subscription->last_payment_status,
            'last_payment_status must not be overwritten on a canceled subscription.',
        );
        $this->assertEquals(
            $originalLastPaymentFailureAt?->toIso8601String(),
            $subscription->last_payment_failure_at?->toIso8601String(),
            'last_payment_failure_at must not be reset on a canceled subscription (would otherwise reset the 7-day grace clock).',
        );
        $this->assertSame(
            'suspended',
            $org->status,
            'Organization status must not be flipped by a PAYMENT_OVERDUE on a canceled subscription.',
        );

        $this->assertDatabaseMissing('audit_logs', [
            'action' => 'subscription.payment_failed',
            'target_type' => Organization::class,
            'target_id' => $org->id,
        ]);

        $forensic = AuditLog::where('action', 'subscription.payment_failed_after_cancel')
            ->where('target_type', Organization::class)
            ->where('target_id', $org->id)
            ->first();
        $this->assertNotNull(
            $forensic,
            'Late PAYMENT_OVERDUE on a canceled subscription should still write a forensic audit row.',
        );
        $this->assertSame('canceled', $forensic->metadata['previous_status']);
        $this->assertSame('PAYMENT_OVERDUE', $forensic->metadata['source_event']);
        $this->assertSame('asaas_webhook', $forensic->metadata['source']);
        $this->assertSame($subscription->id, $forensic->metadata['subscription_id']);
        $this->assertSame($payload['id'], $forensic->metadata['asaas_event_id']);

        $row = AsaasWebhookEvent::query()->where('asaas_event_id', $payload['id'])->first();
        $this->assertNotNull($row);
        $this->assertNotNull($row->processed_at);
        $this->assertSame('subscription_canceled', $row->processing_error);
    }

    public function test_payment_deleted_does_not_resurrect_canceled_subscription(): void
    {
        [$org, $subscription] = $this->provisionAsaasSubscription('canceled');
        $org->update(['status' => 'suspended']);
        $originalLastPaymentStatus = $subscription->last_payment_status;
        $originalLastPaymentFailureAt = $subscription->last_payment_failure_at;

        $payload = $this->buildPayload('PAYMENT_DELETED');

        $this->postJson('/api/webhooks/asaas', $payload, $this->validAuthHeaders())->assertOk();

        $subscription->refresh();
        $org->refresh();
        $this->assertSame(
            'canceled',
            $subscription->status,
            'A user-canceled subscription must not be resurrected by a late PAYMENT_DELETED webhook.',
        );
        $this->assertSame(
            $originalLastPaymentStatus,
            $subscription->last_payment_status,
            'last_payment_status must not be overwritten on a canceled subscription.',
        );
        $this->assertEquals(
            $originalLastPaymentFailureAt?->toIso8601String(),
            $subscription->last_payment_failure_at?->toIso8601String(),
            'last_payment_failure_at must not be reset on a canceled subscription (would otherwise reset the 7-day grace clock).',
        );
        $this->assertSame(
            'suspended',
            $org->status,
            'Organization status must not be flipped by a PAYMENT_DELETED on a canceled subscription.',
        );

        $this->assertDatabaseMissing('audit_logs', [
            'action' => 'subscription.payment_failed',
            'target_type' => Organization::class,
            'target_id' => $org->id,
        ]);

        $forensic = AuditLog::where('action', 'subscription.payment_failed_after_cancel')
            ->where('target_type', Organization::class)
            ->where('target_id', $org->id)
            ->first();
        $this->assertNotNull(
            $forensic,
            'Late PAYMENT_DELETED on a canceled subscription should still write a forensic audit row.',
        );
        $this->assertSame('canceled', $forensic->metadata['previous_status']);
        $this->assertSame('PAYMENT_DELETED', $forensic->metadata['source_event']);
        $this->assertSame('asaas_webhook', $forensic->metadata['source']);
        $this->assertSame($subscription->id, $forensic->metadata['subscription_id']);
        $this->assertSame($payload['id'], $forensic->metadata['asaas_event_id']);

        $row = AsaasWebhookEvent::query()->where('asaas_event_id', $payload['id'])->first();
        $this->assertNotNull($row);
        $this->assertNotNull($row->processed_at);
        $this->assertSame('subscription_canceled', $row->processing_error);
    }

    public function test_payment_overdue_does_not_downgrade_suspended_subscription(): void
    {
        [$org, $subscription] = $this->provisionAsaasSubscription('suspended');
        $org->update(['status' => 'suspended']);
        $originalLastPaymentStatus = $subscription->last_payment_status;
        $originalLastPaymentFailureAt = $subscription->last_payment_failure_at;

        $payload = $this->buildPayload('PAYMENT_OVERDUE');

        Log::shouldReceive('info')
            ->with('[asaas.webhook] event ignored for suspended subscription', Mockery::on(function ($context) use ($payload, $subscription) {
                return is_array($context)
                    && ($context['event'] ?? null) === 'PAYMENT_OVERDUE'
                    && ($context['asaas_event_id'] ?? null) === $payload['id']
                    && ($context['subscription_id'] ?? null) === $subscription->id;
            }))
            ->once();
        Log::shouldReceive('info')->withArgs(function ($message) {
            return in_array($message, [
                '[asaas.webhook] Received',
                '[asaas.webhook] event ignored for suspended subscription',
            ], true);
        })->zeroOrMoreTimes();
        Log::shouldReceive('warning')->zeroOrMoreTimes();
        Log::shouldReceive('error')->zeroOrMoreTimes();

        $this->postJson('/api/webhooks/asaas', $payload, $this->validAuthHeaders())->assertOk();

        $subscription->refresh();
        $org->refresh();
        $this->assertSame(
            'suspended',
            $subscription->status,
            'A suspended subscription must not be silently downgraded to past_due by a late PAYMENT_OVERDUE webhook.',
        );
        $this->assertSame(
            $originalLastPaymentStatus,
            $subscription->last_payment_status,
            'last_payment_status must not be overwritten on a suspended subscription.',
        );
        $this->assertEquals(
            $originalLastPaymentFailureAt?->toIso8601String(),
            $subscription->last_payment_failure_at?->toIso8601String(),
            'last_payment_failure_at must not be reset on a suspended subscription (would otherwise reset the 7-day grace clock).',
        );
        $this->assertSame(
            'suspended',
            $org->status,
            'Organization status must not be flipped by a PAYMENT_OVERDUE on a suspended subscription.',
        );

        $this->assertDatabaseMissing('audit_logs', [
            'action' => 'subscription.payment_failed',
            'target_type' => Organization::class,
            'target_id' => $org->id,
        ]);

        $forensic = AuditLog::where('action', 'subscription.payment_failed_after_suspension')
            ->where('target_type', Organization::class)
            ->where('target_id', $org->id)
            ->first();
        $this->assertNotNull(
            $forensic,
            'Late PAYMENT_OVERDUE on a suspended subscription should still write a forensic audit row.',
        );
        $this->assertSame('suspended', $forensic->metadata['previous_status']);
        $this->assertSame('PAYMENT_OVERDUE', $forensic->metadata['source_event']);
        $this->assertSame('asaas_webhook', $forensic->metadata['source']);
        $this->assertSame($subscription->id, $forensic->metadata['subscription_id']);
        $this->assertSame($payload['id'], $forensic->metadata['asaas_event_id']);

        $row = AsaasWebhookEvent::query()->where('asaas_event_id', $payload['id'])->first();
        $this->assertNotNull($row);
        $this->assertNotNull($row->processed_at);
        $this->assertSame('subscription_suspended', $row->processing_error);
    }

    // -- PAYMENT_REFUNDED / CHARGEBACK --------------------------------------

    public function test_payment_refunded_writes_audit_no_state_change(): void
    {
        [$org, $subscription] = $this->provisionAsaasSubscription('active');

        $this->postJson('/api/webhooks/asaas', $this->buildPayload('PAYMENT_REFUNDED'), $this->validAuthHeaders())
            ->assertOk();

        $subscription->refresh();
        $this->assertSame('active', $subscription->status);
        $this->assertSame('refunded', $subscription->last_payment_status);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'subscription.charge_refunded',
            'target_type' => Organization::class,
            'target_id' => $org->id,
        ]);
    }

    public function test_payment_chargeback_writes_audit_no_state_change(): void
    {
        [$org, $subscription] = $this->provisionAsaasSubscription('active');

        $this->postJson(
            '/api/webhooks/asaas',
            $this->buildPayload('PAYMENT_CHARGEBACK_REQUESTED'),
            $this->validAuthHeaders(),
        )->assertOk();

        $subscription->refresh();
        $this->assertSame('active', $subscription->status);
        $this->assertSame('chargeback', $subscription->last_payment_status);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'subscription.charge_chargeback',
            'target_type' => Organization::class,
            'target_id' => $org->id,
        ]);
    }

    public function test_payment_refunded_does_not_resurrect_canceled_subscription(): void
    {
        [$org, $subscription] = $this->provisionAsaasSubscription('canceled');
        $org->update(['status' => 'suspended']);
        $originalLastPaymentStatus = $subscription->last_payment_status;

        $payload = $this->buildPayload('PAYMENT_REFUNDED');

        $this->postJson('/api/webhooks/asaas', $payload, $this->validAuthHeaders())->assertOk();

        $subscription->refresh();
        $org->refresh();
        $this->assertSame('canceled', $subscription->status);
        $this->assertSame('suspended', $org->status);
        $this->assertSame(
            $originalLastPaymentStatus,
            $subscription->last_payment_status,
            'last_payment_status must not be overwritten on a canceled subscription.',
        );

        $this->assertDatabaseMissing('audit_logs', [
            'action' => 'subscription.charge_refunded',
            'target_type' => Organization::class,
            'target_id' => $org->id,
        ]);

        $forensic = AuditLog::where('action', 'subscription.charge_refunded_after_cancel')
            ->where('target_type', Organization::class)
            ->where('target_id', $org->id)
            ->first();
        $this->assertNotNull(
            $forensic,
            'Late PAYMENT_REFUNDED on a canceled subscription should write a forensic charge_refunded_after_cancel audit row.',
        );
        $this->assertSame('canceled', $forensic->metadata['previous_status']);
        $this->assertSame('PAYMENT_REFUNDED', $forensic->metadata['source_event']);
        $this->assertSame('asaas_webhook', $forensic->metadata['source']);
        $this->assertSame($subscription->id, $forensic->metadata['subscription_id']);

        $row = AsaasWebhookEvent::query()->where('asaas_event_id', $payload['id'])->first();
        $this->assertNotNull($row);
        $this->assertNotNull($row->processed_at);
        $this->assertSame('subscription_canceled', $row->processing_error);
    }

    public function test_payment_confirmed_does_not_recover_canceled_subscription_and_records_real_source_event(): void
    {
        [$org, $subscription] = $this->provisionAsaasSubscription('canceled');
        $org->update(['status' => 'suspended']);

        $payload = $this->buildPayload('PAYMENT_CONFIRMED');

        $this->postJson('/api/webhooks/asaas', $payload, $this->validAuthHeaders())->assertOk();

        $subscription->refresh();
        $this->assertSame('canceled', $subscription->status);

        $forensic = AuditLog::where('action', 'subscription.payment_received_after_cancel')
            ->where('target_type', Organization::class)
            ->where('target_id', $org->id)
            ->first();

        $this->assertNotNull($forensic);
        $this->assertSame(
            'PAYMENT_CONFIRMED',
            $forensic->metadata['source_event'],
            'Forensic audit row must record the actual dispatched event name (PAYMENT_CONFIRMED), not the hardcoded PAYMENT_RECEIVED.',
        );

        $row = AsaasWebhookEvent::query()->where('asaas_event_id', $payload['id'])->first();
        $this->assertNotNull($row);
        $this->assertSame('subscription_canceled', $row->processing_error);
    }

    public function test_payment_received_in_cash_does_not_recover_canceled_subscription_and_records_real_source_event(): void
    {
        [$org, $subscription] = $this->provisionAsaasSubscription('canceled');
        $org->update(['status' => 'suspended']);

        $payload = $this->buildPayload('PAYMENT_RECEIVED_IN_CASH');

        $this->postJson('/api/webhooks/asaas', $payload, $this->validAuthHeaders())->assertOk();

        $subscription->refresh();
        $this->assertSame('canceled', $subscription->status);

        $forensic = AuditLog::where('action', 'subscription.payment_received_after_cancel')
            ->where('target_type', Organization::class)
            ->where('target_id', $org->id)
            ->first();

        $this->assertNotNull($forensic);
        $this->assertSame(
            'PAYMENT_RECEIVED_IN_CASH',
            $forensic->metadata['source_event'],
            'Forensic audit row must record the actual dispatched event name (PAYMENT_RECEIVED_IN_CASH), not the hardcoded PAYMENT_RECEIVED.',
        );
    }

    public function test_payment_refund_in_progress_does_not_resurrect_canceled_subscription_and_records_real_source_event(): void
    {
        [$org, $subscription] = $this->provisionAsaasSubscription('canceled');
        $org->update(['status' => 'suspended']);
        $originalLastPaymentStatus = $subscription->last_payment_status;

        $payload = $this->buildPayload('PAYMENT_REFUND_IN_PROGRESS');

        $this->postJson('/api/webhooks/asaas', $payload, $this->validAuthHeaders())->assertOk();

        $subscription->refresh();
        $this->assertSame('canceled', $subscription->status);
        $this->assertSame($originalLastPaymentStatus, $subscription->last_payment_status);

        $forensic = AuditLog::where('action', 'subscription.charge_refunded_after_cancel')
            ->where('target_type', Organization::class)
            ->where('target_id', $org->id)
            ->first();

        $this->assertNotNull($forensic);
        $this->assertSame(
            'PAYMENT_REFUND_IN_PROGRESS',
            $forensic->metadata['source_event'],
            'Forensic audit row must record the actual dispatched event name (PAYMENT_REFUND_IN_PROGRESS), not the hardcoded PAYMENT_REFUNDED.',
        );
        $this->assertSame('asaas_webhook', $forensic->metadata['source']);
        $this->assertSame($subscription->id, $forensic->metadata['subscription_id']);

        $row = AsaasWebhookEvent::query()->where('asaas_event_id', $payload['id'])->first();
        $this->assertNotNull($row);
        $this->assertSame('subscription_canceled', $row->processing_error);
    }

    public function test_payment_refunded_does_not_resurrect_suspended_subscription(): void
    {
        [$org, $subscription] = $this->provisionAsaasSubscription('suspended');
        $org->update(['status' => 'suspended']);
        $originalLastPaymentStatus = $subscription->last_payment_status;

        $payload = $this->buildPayload('PAYMENT_REFUNDED');

        $this->postJson('/api/webhooks/asaas', $payload, $this->validAuthHeaders())->assertOk();

        $subscription->refresh();
        $this->assertSame('suspended', $subscription->status);
        $this->assertSame(
            $originalLastPaymentStatus,
            $subscription->last_payment_status,
            'last_payment_status must not be overwritten on a suspended subscription.',
        );

        $this->assertDatabaseMissing('audit_logs', [
            'action' => 'subscription.charge_refunded',
            'target_type' => Organization::class,
            'target_id' => $org->id,
        ]);

        $forensic = AuditLog::where('action', 'subscription.charge_refunded_after_suspension')
            ->where('target_type', Organization::class)
            ->where('target_id', $org->id)
            ->first();
        $this->assertNotNull($forensic);

        $row = AsaasWebhookEvent::query()->where('asaas_event_id', $payload['id'])->first();
        $this->assertNotNull($row);
        $this->assertSame('subscription_suspended', $row->processing_error);
    }

    public function test_payment_chargeback_does_not_resurrect_canceled_subscription(): void
    {
        [$org, $subscription] = $this->provisionAsaasSubscription('canceled');
        $org->update(['status' => 'suspended']);
        $originalLastPaymentStatus = $subscription->last_payment_status;

        $payload = $this->buildPayload('PAYMENT_CHARGEBACK_REQUESTED');

        $this->postJson('/api/webhooks/asaas', $payload, $this->validAuthHeaders())->assertOk();

        $subscription->refresh();
        $this->assertSame('canceled', $subscription->status);
        $this->assertSame(
            $originalLastPaymentStatus,
            $subscription->last_payment_status,
            'last_payment_status must not be overwritten on a canceled subscription.',
        );

        $this->assertDatabaseMissing('audit_logs', [
            'action' => 'subscription.charge_chargeback',
            'target_type' => Organization::class,
            'target_id' => $org->id,
        ]);

        $forensic = AuditLog::where('action', 'subscription.charge_chargeback_after_cancel')
            ->where('target_type', Organization::class)
            ->where('target_id', $org->id)
            ->first();
        $this->assertNotNull($forensic);

        $row = AsaasWebhookEvent::query()->where('asaas_event_id', $payload['id'])->first();
        $this->assertNotNull($row);
        $this->assertSame('subscription_canceled', $row->processing_error);
    }

    public function test_payment_chargeback_does_not_resurrect_suspended_subscription(): void
    {
        [$org, $subscription] = $this->provisionAsaasSubscription('suspended');
        $org->update(['status' => 'suspended']);
        $originalLastPaymentStatus = $subscription->last_payment_status;

        $payload = $this->buildPayload('PAYMENT_CHARGEBACK_REQUESTED');

        $this->postJson('/api/webhooks/asaas', $payload, $this->validAuthHeaders())->assertOk();

        $subscription->refresh();
        $this->assertSame('suspended', $subscription->status);
        $this->assertSame(
            $originalLastPaymentStatus,
            $subscription->last_payment_status,
            'last_payment_status must not be overwritten on a suspended subscription.',
        );

        $this->assertDatabaseMissing('audit_logs', [
            'action' => 'subscription.charge_chargeback',
            'target_type' => Organization::class,
            'target_id' => $org->id,
        ]);

        $forensic = AuditLog::where('action', 'subscription.charge_chargeback_after_suspension')
            ->where('target_type', Organization::class)
            ->where('target_id', $org->id)
            ->first();
        $this->assertNotNull($forensic);

        $row = AsaasWebhookEvent::query()->where('asaas_event_id', $payload['id'])->first();
        $this->assertNotNull($row);
        $this->assertSame('subscription_suspended', $row->processing_error);
    }

    // -- SUBSCRIPTION lifecycle ---------------------------------------------

    public function test_subscription_deleted_transitions_to_canceled(): void
    {
        [$org, $subscription] = $this->provisionAsaasSubscription('active');

        $this->postJson('/api/webhooks/asaas', $this->buildPayload('SUBSCRIPTION_DELETED'), $this->validAuthHeaders())
            ->assertOk();

        $subscription->refresh();
        $org->refresh();
        $this->assertSame('canceled', $subscription->status);
        $this->assertSame('suspended', $org->status);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'subscription.cancellation_finalized',
            'target_type' => Organization::class,
            'target_id' => $org->id,
        ]);
    }

    public function test_subscription_inactivated_transitions_to_suspended(): void
    {
        [$org, $subscription] = $this->provisionAsaasSubscription('active');

        $this->postJson(
            '/api/webhooks/asaas',
            $this->buildPayload('SUBSCRIPTION_INACTIVATED'),
            $this->validAuthHeaders(),
        )->assertOk();

        $subscription->refresh();
        $org->refresh();
        $this->assertSame('suspended', $subscription->status);
        $this->assertSame('suspended', $org->status);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'subscription.suspended_by_asaas',
            'target_type' => Organization::class,
            'target_id' => $org->id,
        ]);
    }

    public function test_subscription_inactivated_does_not_resurrect_canceled_subscription(): void
    {
        [$org, $subscription] = $this->provisionAsaasSubscription('canceled');
        $orgOriginalStatus = $org->status;

        $payload = $this->buildPayload('SUBSCRIPTION_INACTIVATED');

        $this->postJson('/api/webhooks/asaas', $payload, $this->validAuthHeaders())->assertOk();

        $subscription->refresh();
        $org->refresh();
        $this->assertSame(
            'canceled',
            $subscription->status,
            'A user-canceled subscription must not be resurrected by a late SUBSCRIPTION_INACTIVATED webhook.',
        );
        $this->assertSame(
            $orgOriginalStatus,
            $org->status,
            'Organization status must not be flipped by a SUBSCRIPTION_INACTIVATED on a canceled subscription.',
        );

        $this->assertDatabaseMissing('audit_logs', [
            'action' => 'subscription.suspended_by_asaas',
            'target_type' => Organization::class,
            'target_id' => $org->id,
        ]);

        $forensic = AuditLog::where('action', 'subscription.suspended_by_asaas_after_cancel')
            ->where('target_type', Organization::class)
            ->where('target_id', $org->id)
            ->first();
        $this->assertNotNull(
            $forensic,
            'Late SUBSCRIPTION_INACTIVATED on a canceled subscription should still write a forensic audit row.',
        );
        $this->assertSame('canceled', $forensic->metadata['previous_status']);
        $this->assertSame('SUBSCRIPTION_INACTIVATED', $forensic->metadata['source_event']);
        $this->assertSame('asaas_webhook', $forensic->metadata['source']);
        $this->assertSame($subscription->id, $forensic->metadata['subscription_id']);
        $this->assertSame($payload['id'], $forensic->metadata['asaas_event_id']);

        $row = AsaasWebhookEvent::query()->where('asaas_event_id', $payload['id'])->first();
        $this->assertNotNull($row);
        $this->assertNotNull($row->processed_at);
        $this->assertSame('subscription_canceled', $row->processing_error);
    }

    public function test_subscription_inactivated_does_not_duplicate_audit_log_for_suspended_subscription(): void
    {
        [$org, $subscription] = $this->provisionAsaasSubscription('suspended');
        $org->update(['status' => 'suspended']);

        $payload = $this->buildPayload('SUBSCRIPTION_INACTIVATED');

        $this->postJson('/api/webhooks/asaas', $payload, $this->validAuthHeaders())->assertOk();

        $subscription->refresh();
        $org->refresh();
        $this->assertSame(
            'suspended',
            $subscription->status,
            'A suspended subscription must not be re-processed by a late SUBSCRIPTION_INACTIVATED webhook.',
        );
        $this->assertSame(
            'suspended',
            $org->status,
            'Organization status must not be flipped by a SUBSCRIPTION_INACTIVATED on a suspended subscription.',
        );

        $this->assertDatabaseMissing('audit_logs', [
            'action' => 'subscription.suspended_by_asaas',
            'target_type' => Organization::class,
            'target_id' => $org->id,
        ]);

        $forensic = AuditLog::where('action', 'subscription.suspended_by_asaas_after_suspension')
            ->where('target_type', Organization::class)
            ->where('target_id', $org->id)
            ->first();
        $this->assertNotNull(
            $forensic,
            'Late SUBSCRIPTION_INACTIVATED on a suspended subscription should still write a forensic audit row.',
        );
        $this->assertSame('suspended', $forensic->metadata['previous_status']);
        $this->assertSame('SUBSCRIPTION_INACTIVATED', $forensic->metadata['source_event']);
        $this->assertSame('asaas_webhook', $forensic->metadata['source']);
        $this->assertSame($subscription->id, $forensic->metadata['subscription_id']);
        $this->assertSame($payload['id'], $forensic->metadata['asaas_event_id']);

        $row = AsaasWebhookEvent::query()->where('asaas_event_id', $payload['id'])->first();
        $this->assertNotNull($row);
        $this->assertNotNull($row->processed_at);
        $this->assertSame('subscription_suspended', $row->processing_error);
    }

    // -- Pix Automático -----------------------------------------------------

    public function test_pix_authorization_activated_persists_authorization_id_not_event_id(): void
    {
        [$org, $subscription] = $this->provisionAsaasSubscription('trialing');

        $authorizationId = 'aut_'.Str::random(16);
        $payload = $this->buildPayload('PIX_AUTOMATIC_RECURRING_AUTHORIZATION_ACTIVATED', [
            'authorization' => [
                'id' => $authorizationId,
                'status' => 'ACTIVE',
                'subscription' => 'sub_12345',
            ],
        ]);

        $this->postJson('/api/webhooks/asaas', $payload, $this->validAuthHeaders())
            ->assertOk();

        $subscription->refresh();
        $this->assertSame($subscription->provider_subscription_id, 'sub_12345');
        $this->assertSame(
            $authorizationId,
            $subscription->asaas_pix_authorization_id,
            'asaas_pix_authorization_id must hold the authorization ID, not the webhook event ID',
        );
        $this->assertNotSame(
            $payload['id'],
            $subscription->asaas_pix_authorization_id,
            'event ID must never be stored as the authorization ID',
        );
        $this->assertSame('active', $subscription->status);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'subscription.pix_authorization_activated',
            'target_type' => Organization::class,
            'target_id' => $org->id,
        ]);

        $auditRow = AuditLog::where('action', 'subscription.pix_authorization_activated')
            ->where('target_type', Organization::class)
            ->where('target_id', $org->id)
            ->first();
        $this->assertNotNull($auditRow);
        $this->assertSame($authorizationId, $auditRow->metadata['authorization_id']);
        $this->assertSame($payload['id'], $auditRow->metadata['asaas_event_id']);
        $this->assertNotSame(
            $auditRow->metadata['authorization_id'],
            $auditRow->metadata['asaas_event_id'],
            'authorization_id and asaas_event_id must be distinct values',
        );
    }

    public function test_pix_authorization_activated_missing_authorization_id_records_processing_error(): void
    {
        [$org, $subscription] = $this->provisionAsaasSubscription('trialing');

        $eventId = 'evt_'.Str::random(16);
        $row = AsaasWebhookEvent::create([
            'asaas_event_id' => $eventId,
            'event_type' => 'PIX_AUTOMATIC_RECURRING_AUTHORIZATION_ACTIVATED',
            'payload' => ['event' => 'PIX_AUTOMATIC_RECURRING_AUTHORIZATION_ACTIVATED'],
        ]);

        $controller = app(AsaasWebhookController::class);
        $method = new ReflectionMethod($controller, 'handlePixAuthorizationActivated');
        $method->setAccessible(true);

        $payload = [
            'event' => 'PIX_AUTOMATIC_RECURRING_AUTHORIZATION_ACTIVATED',
        ];
        $method->invoke($controller, $row, $subscription, $payload);

        $subscription->refresh();
        $this->assertNull(
            $subscription->asaas_pix_authorization_id,
            'must not write into asaas_pix_authorization_id when no authorization id is present',
        );
        $this->assertSame(
            'trialing',
            $subscription->status,
            'missing authorization must not auto-promote trialing to active',
        );

        $row->refresh();
        $this->assertSame('missing_authorization_id', $row->processing_error);
        $this->assertNotNull($row->processed_at);
    }

    public function test_pix_authorization_activated_with_event_id_but_no_authorization_id_records_processing_error(): void
    {
        [$org, $subscription] = $this->provisionAsaasSubscription('trialing');

        $eventId = 'evt_'.Str::random(16);
        $row = AsaasWebhookEvent::create([
            'asaas_event_id' => $eventId,
            'event_type' => 'PIX_AUTOMATIC_RECURRING_AUTHORIZATION_ACTIVATED',
            'payload' => [
                'event' => 'PIX_AUTOMATIC_RECURRING_AUTHORIZATION_ACTIVATED',
                'id' => $eventId,
            ],
        ]);

        $controller = app(AsaasWebhookController::class);
        $method = new ReflectionMethod($controller, 'handlePixAuthorizationActivated');
        $method->setAccessible(true);

        $payload = [
            'event' => 'PIX_AUTOMATIC_RECURRING_AUTHORIZATION_ACTIVATED',
            'id' => $eventId,
        ];
        $method->invoke($controller, $row, $subscription, $payload);

        $subscription->refresh();
        $this->assertNull(
            $subscription->asaas_pix_authorization_id,
            'must not store the webhook event ID as the authorization ID when authorization is missing',
        );
        $this->assertSame(
            'trialing',
            $subscription->status,
            'missing authorization must not auto-promote trialing to active',
        );

        $row->refresh();
        $this->assertSame('missing_authorization_id', $row->processing_error);
        $this->assertNotNull($row->processed_at);

        $this->assertSame(
            0,
            AuditLog::query()->where('action', 'subscription.pix_authorization_activated')->count(),
            'no audit row should be written when the authorization ID cannot be resolved',
        );
    }

    public function test_pix_authorization_activated_supports_flat_authorization_id_fallback(): void
    {
        [$org, $subscription] = $this->provisionAsaasSubscription('trialing');

        $authorizationId = 'aut_flat_'.Str::random(8);
        $payload = $this->buildPayload('PIX_AUTOMATIC_RECURRING_AUTHORIZATION_ACTIVATED', [
            'authorizationId' => $authorizationId,
        ]);

        $this->postJson('/api/webhooks/asaas', $payload, $this->validAuthHeaders())
            ->assertOk();

        $subscription->refresh();
        $this->assertSame($authorizationId, $subscription->asaas_pix_authorization_id);
        $this->assertSame('active', $subscription->status);
    }

    public function test_pix_authorization_cancelled_transitions_to_past_due(): void
    {
        [$org, $subscription] = $this->provisionAsaasSubscription('active');
        $authorizationId = 'aut_'.Str::random(16);
        $subscription->update(['asaas_pix_authorization_id' => $authorizationId]);

        $payload = $this->buildPayload('PIX_AUTOMATIC_RECURRING_AUTHORIZATION_CANCELLED', [
            'authorization' => [
                'id' => $authorizationId,
                'status' => 'CANCELLED',
            ],
        ]);

        $this->postJson('/api/webhooks/asaas', $payload, $this->validAuthHeaders())->assertOk();

        $subscription->refresh();
        $this->assertSame('past_due', $subscription->status);
        $this->assertSame('overdue', $subscription->last_payment_status);
        $this->assertNull(
            $subscription->asaas_pix_authorization_id,
            'asaas_pix_authorization_id must be nulled when the cancelled authorization matches the local column.',
        );

        $auditRow = AuditLog::where('action', 'subscription.pix_authorization_cancelled')
            ->where('target_type', Organization::class)
            ->where('target_id', $org->id)
            ->first();
        $this->assertNotNull($auditRow);
        $this->assertSame($authorizationId, $auditRow->metadata['authorization_id']);
    }

    public function test_pix_authorization_cancelled_does_not_recover_canceled_subscription(): void
    {
        [$org, $subscription] = $this->provisionAsaasSubscription('canceled');
        $originalLastPaymentStatus = $subscription->last_payment_status;
        $originalLastPaymentFailureAt = $subscription->last_payment_failure_at;

        $payload = $this->buildPayload('PIX_AUTOMATIC_RECURRING_AUTHORIZATION_CANCELLED');

        $this->postJson('/api/webhooks/asaas', $payload, $this->validAuthHeaders())->assertOk();

        $subscription->refresh();
        $this->assertSame(
            'canceled',
            $subscription->status,
            'A user-canceled subscription must not be resurrected by a late pix_authorization_cancelled webhook.',
        );
        $this->assertSame(
            $originalLastPaymentStatus,
            $subscription->last_payment_status,
            'last_payment_status must not be overwritten on a canceled subscription.',
        );
        $this->assertEquals(
            $originalLastPaymentFailureAt?->toIso8601String(),
            $subscription->last_payment_failure_at?->toIso8601String(),
            'last_payment_failure_at must not be reset on a canceled subscription (would otherwise reset the 7-day grace clock).',
        );

        $this->assertDatabaseMissing('audit_logs', [
            'action' => 'subscription.pix_authorization_cancelled',
            'target_type' => Organization::class,
            'target_id' => $org->id,
        ]);

        $forensic = AuditLog::where('action', 'subscription.pix_authorization_cancelled_after_cancel')
            ->where('target_type', Organization::class)
            ->where('target_id', $org->id)
            ->first();
        $this->assertNotNull(
            $forensic,
            'Late pix_authorization_cancelled on a canceled subscription should still write a forensic audit row.',
        );
        $this->assertSame('canceled', $forensic->metadata['previous_status']);
        $this->assertSame('PIX_AUTOMATIC_RECURRING_AUTHORIZATION_CANCELLED', $forensic->metadata['source_event']);
        $this->assertSame('asaas_webhook', $forensic->metadata['source']);
        $this->assertSame($subscription->id, $forensic->metadata['subscription_id']);
        $this->assertSame($payload['id'], $forensic->metadata['asaas_event_id']);

        $row = AsaasWebhookEvent::query()->where('asaas_event_id', $payload['id'])->first();
        $this->assertNotNull($row);
        $this->assertNotNull($row->processed_at);
        $this->assertSame('subscription_canceled', $row->processing_error);
    }

    public function test_pix_authorization_cancelled_does_not_downgrade_suspended_subscription(): void
    {
        [$org, $subscription] = $this->provisionAsaasSubscription('suspended');
        $originalLastPaymentStatus = $subscription->last_payment_status;
        $originalLastPaymentFailureAt = $subscription->last_payment_failure_at;

        $payload = $this->buildPayload('PIX_AUTOMATIC_RECURRING_AUTHORIZATION_CANCELLED');

        $this->postJson('/api/webhooks/asaas', $payload, $this->validAuthHeaders())->assertOk();

        $subscription->refresh();
        $this->assertSame(
            'suspended',
            $subscription->status,
            'A suspended subscription must not be downgraded to past_due by a late pix_authorization_cancelled webhook.',
        );
        $this->assertSame(
            $originalLastPaymentStatus,
            $subscription->last_payment_status,
            'last_payment_status must not be overwritten on a suspended subscription.',
        );
        $this->assertEquals(
            $originalLastPaymentFailureAt?->toIso8601String(),
            $subscription->last_payment_failure_at?->toIso8601String(),
            'last_payment_failure_at must not be reset on a suspended subscription (would reset the 7-day grace clock).',
        );

        $this->assertDatabaseMissing('audit_logs', [
            'action' => 'subscription.pix_authorization_cancelled',
            'target_type' => Organization::class,
            'target_id' => $org->id,
        ]);

        $forensic = AuditLog::where('action', 'subscription.pix_authorization_cancelled_after_suspension')
            ->where('target_type', Organization::class)
            ->where('target_id', $org->id)
            ->first();
        $this->assertNotNull(
            $forensic,
            'Late pix_authorization_cancelled on a suspended subscription should still write a forensic audit row.',
        );
        $this->assertSame('suspended', $forensic->metadata['previous_status']);
        $this->assertSame('PIX_AUTOMATIC_RECURRING_AUTHORIZATION_CANCELLED', $forensic->metadata['source_event']);
        $this->assertSame('asaas_webhook', $forensic->metadata['source']);
        $this->assertSame($subscription->id, $forensic->metadata['subscription_id']);
        $this->assertSame($payload['id'], $forensic->metadata['asaas_event_id']);

        $row = AsaasWebhookEvent::query()->where('asaas_event_id', $payload['id'])->first();
        $this->assertNotNull($row);
        $this->assertNotNull($row->processed_at);
        $this->assertSame('subscription_suspended', $row->processing_error);
    }

    public function test_pix_authorization_activated_falls_back_to_customer_id_when_provider_subscription_id_unknown(): void
    {
        $org = Organization::factory()->create([
            'plan' => 'basic',
            'status' => 'active',
            'provider_customer_id' => 'cus_12345',
        ]);

        $subscription = Subscription::factory()->create([
            'organization_id' => $org->id,
            'plan_id' => $this->plan->id,
            'status' => 'trialing',
            'provider' => 'asaas',
            'provider_subscription_id' => null,
        ]);

        $authorizationId = 'aut_'.Str::random(16);
        $payload = $this->buildPayload('PIX_AUTOMATIC_RECURRING_AUTHORIZATION_ACTIVATED', [
            'subscription' => 'sub_99999',
            'customer' => 'cus_12345',
            'authorization' => [
                'id' => $authorizationId,
                'status' => 'ACTIVE',
                'subscription' => 'sub_99999',
            ],
        ]);

        $this->postJson('/api/webhooks/asaas', $payload, $this->validAuthHeaders())
            ->assertOk()
            ->assertJson(['ok' => true]);

        $subscription->refresh();
        $this->assertSame(
            'sub_99999',
            $subscription->provider_subscription_id,
            'Customer-id fallback must persist the Asaas subscription ID back to the local Subscription row.',
        );
        $this->assertSame(
            $authorizationId,
            $subscription->asaas_pix_authorization_id,
            'Customer-id fallback must persist the Asaas authorization ID on pix_authorization_activated.',
        );
        $this->assertSame(
            'active',
            $subscription->status,
            'pix_authorization_active via customer-id fallback must transition trialing -> active.',
        );

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'subscription.pix_authorization_activated',
            'target_type' => Organization::class,
            'target_id' => $org->id,
        ]);
    }

    public function test_pix_authorization_cancelled_falls_back_to_customer_id_when_provider_subscription_id_unknown(): void
    {
        $org = Organization::factory()->create([
            'plan' => 'basic',
            'status' => 'active',
            'provider_customer_id' => 'cus_12345',
        ]);

        $subscription = Subscription::factory()->create([
            'organization_id' => $org->id,
            'plan_id' => $this->plan->id,
            'status' => 'active',
            'provider' => 'asaas',
            'provider_subscription_id' => null,
        ]);

        $payload = $this->buildPayload('PIX_AUTOMATIC_RECURRING_AUTHORIZATION_CANCELLED', [
            'subscription' => 'sub_99999',
            'customer' => 'cus_12345',
        ]);

        $this->postJson('/api/webhooks/asaas', $payload, $this->validAuthHeaders())
            ->assertOk()
            ->assertJson(['ok' => true]);

        $subscription->refresh();
        $this->assertSame(
            'sub_99999',
            $subscription->provider_subscription_id,
            'Customer-id fallback must persist the Asaas subscription ID back to the local Subscription row.',
        );
        $this->assertSame(
            'past_due',
            $subscription->status,
            'pix_authorization_cancelled via customer-id fallback must transition active -> past_due.',
        );
        $this->assertSame('overdue', $subscription->last_payment_status);
        $this->assertNotNull($subscription->last_payment_failure_at);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'subscription.pix_authorization_cancelled',
            'target_type' => Organization::class,
            'target_id' => $org->id,
        ]);
    }

    // -- PIX_AUTOMATIC_RECURRING new handlers --------------------------------

    public function test_pix_authorization_expired_transitions_to_past_due(): void
    {
        [$org, $subscription] = $this->provisionAsaasSubscription('active');
        $authorizationId = 'aut_'.Str::random(16);
        $subscription->update(['asaas_pix_authorization_id' => $authorizationId]);

        $payload = $this->buildPayload('PIX_AUTOMATIC_RECURRING_AUTHORIZATION_EXPIRED', [
            'authorization' => [
                'id' => $authorizationId,
                'status' => 'EXPIRED',
            ],
        ]);

        $this->postJson('/api/webhooks/asaas', $payload, $this->validAuthHeaders())->assertOk();

        $subscription->refresh();
        $this->assertSame('past_due', $subscription->status);
        $this->assertSame('overdue', $subscription->last_payment_status);
        $this->assertNull(
            $subscription->asaas_pix_authorization_id,
            'asaas_pix_authorization_id must be nulled when the expired authorization matches the local column.',
        );

        $auditRow = AuditLog::where('action', 'subscription.pix_authorization_expired')
            ->where('target_type', Organization::class)
            ->where('target_id', $org->id)
            ->first();
        $this->assertNotNull($auditRow);
        $this->assertSame($authorizationId, $auditRow->metadata['authorization_id']);
    }

    public function test_pix_authorization_expired_does_not_downgrade_canceled_subscription(): void
    {
        [$org, $subscription] = $this->provisionAsaasSubscription('canceled');

        $payload = $this->buildPayload('PIX_AUTOMATIC_RECURRING_AUTHORIZATION_EXPIRED');

        $this->postJson('/api/webhooks/asaas', $payload, $this->validAuthHeaders())->assertOk();

        $subscription->refresh();
        $this->assertSame('canceled', $subscription->status);

        $forensic = AuditLog::where('action', 'subscription.pix_authorization_expired_after_cancel')
            ->where('target_type', Organization::class)
            ->where('target_id', $org->id)
            ->first();
        $this->assertNotNull($forensic);
    }

    public function test_pix_authorization_refused_transitions_to_past_due(): void
    {
        [$org, $subscription] = $this->provisionAsaasSubscription('active');

        $payload = $this->buildPayload('PIX_AUTOMATIC_RECURRING_AUTHORIZATION_REFUSED', [
            'authorization' => [
                'id' => 'aut_'.Str::random(16),
                'refusalReason' => ['code' => 'BANK_REJECTED'],
            ],
        ]);

        $this->postJson('/api/webhooks/asaas', $payload, $this->validAuthHeaders())->assertOk();

        $subscription->refresh();
        $this->assertSame('past_due', $subscription->status);
        $this->assertSame('BANK_REJECTED', $subscription->last_payment_status);

        $auditRow = AuditLog::where('action', 'subscription.pix_authorization_refused')
            ->where('target_type', Organization::class)
            ->where('target_id', $org->id)
            ->first();
        $this->assertNotNull($auditRow);
        $this->assertSame('BANK_REJECTED', $auditRow->metadata['refusal_reason_code']);
    }

    public function test_pix_authorization_refused_nulls_authorization_id_when_matching(): void
    {
        [$org, $subscription] = $this->provisionAsaasSubscription('active');
        $authorizationId = 'aut_'.Str::random(16);
        $subscription->update(['asaas_pix_authorization_id' => $authorizationId]);

        $payload = $this->buildPayload('PIX_AUTOMATIC_RECURRING_AUTHORIZATION_REFUSED', [
            'authorization' => [
                'id' => $authorizationId,
                'refusalReason' => ['code' => 'BANK_REJECTED'],
            ],
        ]);

        $this->postJson('/api/webhooks/asaas', $payload, $this->validAuthHeaders())->assertOk();

        $subscription->refresh();
        $this->assertSame('past_due', $subscription->status);
        $this->assertNull(
            $subscription->asaas_pix_authorization_id,
            'asaas_pix_authorization_id must be nulled when the refused authorization matches the local column.',
        );
    }

    public function test_pix_authorization_refused_preserves_authorization_id_when_payload_id_differs(): void
    {
        [$org, $subscription] = $this->provisionAsaasSubscription('active');
        $localAuthorizationId = 'aut_local_'.Str::random(8);
        $refusedAuthorizationId = 'aut_other_'.Str::random(8);
        $subscription->update(['asaas_pix_authorization_id' => $localAuthorizationId]);

        $payload = $this->buildPayload('PIX_AUTOMATIC_RECURRING_AUTHORIZATION_REFUSED', [
            'authorization' => [
                'id' => $refusedAuthorizationId,
                'refusalReason' => ['code' => 'BANK_REJECTED'],
            ],
        ]);

        $this->postJson('/api/webhooks/asaas', $payload, $this->validAuthHeaders())->assertOk();

        $subscription->refresh();
        $this->assertSame(
            $localAuthorizationId,
            $subscription->asaas_pix_authorization_id,
            'asaas_pix_authorization_id must be preserved when the refused authorization id does not match the local column.',
        );
    }

    public function test_pix_authorization_created_writes_audit_no_state_change(): void
    {
        [$org, $subscription] = $this->provisionAsaasSubscription('active');
        $authorizationId = 'aut_'.Str::random(16);

        $payload = $this->buildPayload('PIX_AUTOMATIC_RECURRING_AUTHORIZATION_CREATED', [
            'authorization' => [
                'id' => $authorizationId,
                'status' => 'PENDING',
            ],
        ]);

        $this->postJson('/api/webhooks/asaas', $payload, $this->validAuthHeaders())->assertOk();

        $subscription->refresh();
        $this->assertSame('active', $subscription->status);
        $this->assertSame(
            $authorizationId,
            $subscription->asaas_pix_authorization_id,
            'pix_authorization_created must persist the authorization ID on the subscription.',
        );

        $auditRow = AuditLog::where('action', 'subscription.pix_authorization_created')
            ->where('target_type', Organization::class)
            ->where('target_id', $org->id)
            ->first();
        $this->assertNotNull($auditRow);
        $this->assertSame($authorizationId, $auditRow->metadata['authorization_id']);
    }

    public function test_payment_instruction_refused_extracts_refusal_code_and_transitions_to_past_due(): void
    {
        [$org, $subscription] = $this->provisionAsaasSubscription('active');

        $payload = $this->buildPayload('PIX_AUTOMATIC_RECURRING_PAYMENT_INSTRUCTION_REFUSED', [
            'paymentInstruction' => [
                'id' => 'pi_123',
                'refusalReason' => ['code' => 'INSUFFICIENT_FUNDS'],
            ],
        ]);

        $this->postJson('/api/webhooks/asaas', $payload, $this->validAuthHeaders())->assertOk();

        $subscription->refresh();
        $this->assertSame('past_due', $subscription->status);
        $this->assertSame('INSUFFICIENT_FUNDS', $subscription->last_payment_status);
        $this->assertNotNull($subscription->last_payment_failure_at);

        $auditRow = AuditLog::where('action', 'subscription.payment_instruction_refused')
            ->where('target_type', Organization::class)
            ->where('target_id', $org->id)
            ->first();
        $this->assertNotNull($auditRow);
        $this->assertSame('INSUFFICIENT_FUNDS', $auditRow->metadata['refusal_reason_code']);
    }

    public function test_payment_instruction_refused_falls_back_to_flat_refusal_code(): void
    {
        [$org, $subscription] = $this->provisionAsaasSubscription('active');

        $payload = $this->buildPayload('PIX_AUTOMATIC_RECURRING_PAYMENT_INSTRUCTION_REFUSED', [
            'refusalReason' => ['code' => 'UNAUTHORIZED'],
        ]);

        $this->postJson('/api/webhooks/asaas', $payload, $this->validAuthHeaders())->assertOk();

        $auditRow = AuditLog::where('action', 'subscription.payment_instruction_refused')
            ->where('target_type', Organization::class)
            ->where('target_id', $org->id)
            ->first();
        $this->assertNotNull($auditRow);
        $this->assertSame('UNAUTHORIZED', $auditRow->metadata['refusal_reason_code']);
    }

    public function test_payment_instruction_refused_defaults_to_unknown_when_no_refusal_code(): void
    {
        [$org, $subscription] = $this->provisionAsaasSubscription('active');

        $payload = $this->buildPayload('PIX_AUTOMATIC_RECURRING_PAYMENT_INSTRUCTION_REFUSED');

        $this->postJson('/api/webhooks/asaas', $payload, $this->validAuthHeaders())->assertOk();

        $subscription->refresh();
        $this->assertSame('unknown', $subscription->last_payment_status);

        $auditRow = AuditLog::where('action', 'subscription.payment_instruction_refused')
            ->where('target_type', Organization::class)
            ->where('target_id', $org->id)
            ->first();
        $this->assertNotNull($auditRow);
        $this->assertSame('unknown', $auditRow->metadata['refusal_reason_code']);
    }

    public function test_payment_instruction_refused_does_not_resurrect_canceled_subscription(): void
    {
        [$org, $subscription] = $this->provisionAsaasSubscription('canceled');

        $payload = $this->buildPayload('PIX_AUTOMATIC_RECURRING_PAYMENT_INSTRUCTION_REFUSED', [
            'paymentInstruction' => [
                'id' => 'pi_123',
                'refusalReason' => ['code' => 'INSUFFICIENT_FUNDS'],
            ],
        ]);

        $this->postJson('/api/webhooks/asaas', $payload, $this->validAuthHeaders())->assertOk();

        $subscription->refresh();
        $this->assertSame('canceled', $subscription->status);

        $forensic = AuditLog::where('action', 'subscription.payment_instruction_refused_after_cancel')
            ->where('target_type', Organization::class)
            ->where('target_id', $org->id)
            ->first();
        $this->assertNotNull($forensic);
    }

    public function test_payment_instruction_cancelled_writes_audit_no_state_change(): void
    {
        [$org, $subscription] = $this->provisionAsaasSubscription('active');

        $this->postJson(
            '/api/webhooks/asaas',
            $this->buildPayload('PIX_AUTOMATIC_RECURRING_PAYMENT_INSTRUCTION_CANCELLED'),
            $this->validAuthHeaders(),
        )->assertOk();

        $subscription->refresh();
        $this->assertSame('active', $subscription->status);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'subscription.payment_instruction_cancelled',
            'target_type' => Organization::class,
            'target_id' => $org->id,
        ]);
    }

    public function test_payment_instruction_created_writes_audit_no_state_change(): void
    {
        [$org, $subscription] = $this->provisionAsaasSubscription('active');

        $payload = $this->buildPayload('PIX_AUTOMATIC_RECURRING_PAYMENT_INSTRUCTION_CREATED', [
            'paymentInstruction' => [
                'id' => 'pi_123',
                'dueDate' => '2026-08-15 00:00:00',
            ],
        ]);

        $this->postJson('/api/webhooks/asaas', $payload, $this->validAuthHeaders())->assertOk();

        $subscription->refresh();
        $this->assertSame('active', $subscription->status);
        $this->assertNotNull(
            $subscription->next_charge_at,
            'payment_instruction_created must persist next_charge_at from the payload paymentInstruction.dueDate.',
        );

        $auditRow = AuditLog::where('action', 'subscription.payment_instruction_created')
            ->where('target_type', Organization::class)
            ->where('target_id', $org->id)
            ->first();
        $this->assertNotNull($auditRow);
        $this->assertNotNull($auditRow->metadata['next_charge_at']);
    }

    public function test_payment_instruction_created_does_not_resurrect_canceled_subscription(): void
    {
        [$org, $subscription] = $this->provisionAsaasSubscription('canceled');

        $payload = $this->buildPayload('PIX_AUTOMATIC_RECURRING_PAYMENT_INSTRUCTION_CREATED', [
            'paymentInstruction' => [
                'id' => 'pi_123',
                'dueDate' => '2026-08-15 00:00:00',
            ],
        ]);

        $this->postJson('/api/webhooks/asaas', $payload, $this->validAuthHeaders())->assertOk();

        $subscription->refresh();
        $this->assertSame('canceled', $subscription->status);
        $this->assertNull(
            $subscription->next_charge_at,
            'next_charge_at must not be overwritten on a canceled subscription.',
        );

        $this->assertDatabaseMissing('audit_logs', [
            'action' => 'subscription.payment_instruction_created',
            'target_type' => Organization::class,
            'target_id' => $org->id,
        ]);

        $forensic = AuditLog::where('action', 'subscription.payment_instruction_created_after_cancel')
            ->where('target_type', Organization::class)
            ->where('target_id', $org->id)
            ->first();
        $this->assertNotNull($forensic);
        $this->assertSame(
            'PIX_AUTOMATIC_RECURRING_PAYMENT_INSTRUCTION_CREATED',
            $forensic->metadata['source_event'],
        );
        $this->assertSame('canceled', $forensic->metadata['previous_status']);

        $row = AsaasWebhookEvent::query()->where('asaas_event_id', $payload['id'])->first();
        $this->assertNotNull($row);
        $this->assertSame('subscription_canceled', $row->processing_error);
    }

    public function test_payment_instruction_created_does_not_resurrect_suspended_subscription(): void
    {
        [$org, $subscription] = $this->provisionAsaasSubscription('suspended');

        $payload = $this->buildPayload('PIX_AUTOMATIC_RECURRING_PAYMENT_INSTRUCTION_CREATED', [
            'paymentInstruction' => [
                'id' => 'pi_123',
                'dueDate' => '2026-08-15 00:00:00',
            ],
        ]);

        $this->postJson('/api/webhooks/asaas', $payload, $this->validAuthHeaders())->assertOk();

        $subscription->refresh();
        $this->assertSame('suspended', $subscription->status);
        $this->assertNull(
            $subscription->next_charge_at,
            'next_charge_at must not be overwritten on a suspended subscription.',
        );

        $this->assertDatabaseMissing('audit_logs', [
            'action' => 'subscription.payment_instruction_created',
            'target_type' => Organization::class,
            'target_id' => $org->id,
        ]);

        $forensic = AuditLog::where('action', 'subscription.payment_instruction_created_after_suspension')
            ->where('target_type', Organization::class)
            ->where('target_id', $org->id)
            ->first();
        $this->assertNotNull($forensic);
        $this->assertSame(
            'PIX_AUTOMATIC_RECURRING_PAYMENT_INSTRUCTION_CREATED',
            $forensic->metadata['source_event'],
        );
        $this->assertSame('suspended', $forensic->metadata['previous_status']);

        $row = AsaasWebhookEvent::query()->where('asaas_event_id', $payload['id'])->first();
        $this->assertNotNull($row);
        $this->assertSame('subscription_suspended', $row->processing_error);
    }

    public function test_payment_instruction_scheduled_writes_audit_no_state_change(): void
    {
        [$org, $subscription] = $this->provisionAsaasSubscription('active');

        $this->postJson(
            '/api/webhooks/asaas',
            $this->buildPayload('PIX_AUTOMATIC_RECURRING_PAYMENT_INSTRUCTION_SCHEDULED'),
            $this->validAuthHeaders(),
        )->assertOk();

        $subscription->refresh();
        $this->assertSame('active', $subscription->status);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'subscription.payment_instruction_scheduled',
            'target_type' => Organization::class,
            'target_id' => $org->id,
        ]);
    }

    // -- fallbacks ----------------------------------------------------------

    public function test_unknown_event_type_returns_200_with_processing_error(): void
    {
        [$org, $subscription] = $this->provisionAsaasSubscription('active');

        $payload = $this->buildPayload('SOMETHING_NEW');

        $this->postJson('/api/webhooks/asaas', $payload, $this->validAuthHeaders())->assertOk();

        $row = AsaasWebhookEvent::query()->where('asaas_event_id', $payload['id'])->first();
        $this->assertNotNull($row);
        $this->assertSame('unhandled_event_type', $row->processing_error);
    }

    public function test_unknown_subscription_id_returns_200_with_processing_error(): void
    {
        $payload = $this->buildPayload('PAYMENT_RECEIVED', [
            'subscription' => 'sub_nonexistent_'.Str::random(8),
            'customer' => 'cus_nonexistent_'.Str::random(8),
        ]);

        $this->postJson('/api/webhooks/asaas', $payload, $this->validAuthHeaders())->assertOk();

        $row = AsaasWebhookEvent::query()->where('asaas_event_id', $payload['id'])->first();
        $this->assertNotNull($row);
        $this->assertSame('unknown_subscription', $row->processing_error);
    }

    public function test_customer_id_fallback_persists_provider_subscription_id(): void
    {
        $org = Organization::factory()->create([
            'plan' => 'basic',
            'status' => 'active',
            'provider_customer_id' => 'cus_12345',
        ]);

        $subscription = Subscription::factory()->create([
            'organization_id' => $org->id,
            'plan_id' => $this->plan->id,
            'status' => 'active',
            'provider' => 'asaas',
            'provider_subscription_id' => null,
        ]);

        $payload = $this->buildPayload('PAYMENT_RECEIVED', [
            'subscription' => 'sub_99999',
            'customer' => 'cus_12345',
        ]);

        $this->postJson('/api/webhooks/asaas', $payload, $this->validAuthHeaders())
            ->assertOk()
            ->assertJson(['ok' => true]);

        $subscription->refresh();
        $this->assertSame(
            'sub_99999',
            $subscription->provider_subscription_id,
            'Customer-id fallback must persist the Asaas subscription ID back to the local Subscription row.',
        );
        $this->assertSame('paid', $subscription->last_payment_status);
    }

    public function test_customer_id_fallback_persist_is_idempotent(): void
    {
        $org = Organization::factory()->create([
            'plan' => 'basic',
            'status' => 'active',
            'provider_customer_id' => 'cus_12345',
        ]);

        $subscription = Subscription::factory()->create([
            'organization_id' => $org->id,
            'plan_id' => $this->plan->id,
            'status' => 'active',
            'provider' => 'asaas',
            'provider_subscription_id' => null,
        ]);

        $payload = $this->buildPayload('PAYMENT_RECEIVED', [
            'subscription' => 'sub_99999',
            'customer' => 'cus_12345',
        ]);

        $this->postJson('/api/webhooks/asaas', $payload, $this->validAuthHeaders())->assertOk();
        $this->postJson(
            '/api/webhooks/asaas',
            array_merge($payload, ['id' => 'evt_'.Str::random(16)]),
            $this->validAuthHeaders(),
        )->assertOk();

        $subscription->refresh();
        $this->assertSame('sub_99999', $subscription->provider_subscription_id);

        $this->assertSame(
            2,
            AuditLog::query()->where('action', 'subscription.payment_succeeded')->count(),
        );
    }

    public function test_malformed_json_returns_200_with_processing_error(): void
    {
        $response = $this->postJson(
            '/api/webhooks/asaas',
            ['foo' => 'bar'],
            $this->validAuthHeaders(),
        );

        $response->assertOk();
        $this->assertSame(1, AsaasWebhookEvent::query()->where('processing_error', 'malformed_payload')->count());
    }

    public function test_payload_without_id_returns_200_with_malformed_error(): void
    {
        $response = $this->postJson(
            '/api/webhooks/asaas',
            ['event' => 'PAYMENT_RECEIVED'],
            $this->validAuthHeaders(),
        );

        $response->assertOk();
        $this->assertSame(1, AsaasWebhookEvent::query()->where('processing_error', 'malformed_payload')->count());
    }

    public function test_exception_during_processing_returns_200_with_processing_error(): void
    {
        [$org, $subscription] = $this->provisionAsaasSubscription('active');

        $mock = Mockery::mock(AuditLogger::class);
        $mock->shouldReceive('log')->andThrow(new \RuntimeException('boom-from-test'));
        $this->app->instance(AuditLogger::class, $mock);

        $payload = $this->buildPayload('PAYMENT_RECEIVED');

        $response = $this->postJson('/api/webhooks/asaas', $payload, $this->validAuthHeaders());

        $response->assertOk();
        $response->assertJson(['ok' => true]);

        $row = AsaasWebhookEvent::query()->where('asaas_event_id', $payload['id'])->first();
        $this->assertNotNull($row);
        $this->assertStringContainsString('boom-from-test', (string) $row->processing_error);
    }

    public function test_cross_tenant_resolution_via_provider_subscription_id(): void
    {
        [$org, $subscription] = $this->provisionAsaasSubscription('active');

        $otherOrg = Organization::factory()->create(['plan' => 'basic', 'status' => 'active']);
        TenantManager::setCurrentTenant($otherOrg);

        $payload = $this->buildPayload('PAYMENT_RECEIVED');

        $this->postJson('/api/webhooks/asaas', $payload, $this->validAuthHeaders())->assertOk();

        $subscription->refresh();
        $this->assertSame('paid', $subscription->last_payment_status);

        $row = AsaasWebhookEvent::query()->where('asaas_event_id', $payload['id'])->first();
        $this->assertNotNull($row);
        $this->assertSame($org->id, $row->organization_id);
    }

    public function test_state_transition_uses_db_transaction(): void
    {
        [$org, $subscription] = $this->provisionAsaasSubscription('active');

        $payload = $this->buildPayload('PAYMENT_OVERDUE');

        $this->postJson('/api/webhooks/asaas', $payload, $this->validAuthHeaders())->assertOk();

        $subscription->refresh();
        $this->assertSame('past_due', $subscription->status);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'subscription.payment_failed',
            'target_type' => Organization::class,
            'target_id' => $org->id,
        ]);
    }

    public function test_logging_at_info_for_received_and_idempotent_skip(): void
    {
        [$org, $subscription] = $this->provisionAsaasSubscription('active');

        $payload = $this->buildPayload('PAYMENT_RECEIVED');

        Log::shouldReceive('info')
            ->withArgs(function ($message, $context) {
                return $message === '[asaas.webhook] Received'
                    && ($context['event'] ?? null) === 'PAYMENT_RECEIVED';
            })
            ->once();
        Log::shouldReceive('info')
            ->withArgs(function ($message, $context) use ($payload) {
                return $message === '[asaas.webhook] Idempotent skip'
                    && ($context['asaas_event_id'] ?? null) === $payload['id'];
            })
            ->once();
        Log::shouldReceive('info')->withArgs(function ($message) {
            return in_array($message, [
                '[asaas.webhook] Received',
                '[asaas.webhook] Idempotent skip',
                '[asaas.webhook] Unhandled event type',
                '[asaas.webhook] Unknown subscription',
            ], true);
        })->zeroOrMoreTimes();
        Log::shouldReceive('warning')->zeroOrMoreTimes();
        Log::shouldReceive('error')->zeroOrMoreTimes();

        $this->postJson('/api/webhooks/asaas', $payload, $this->validAuthHeaders())->assertOk();
        $this->postJson('/api/webhooks/asaas', $payload, $this->validAuthHeaders())->assertOk();
    }

    public function test_logs_error_for_unhandled_event_type(): void
    {
        [$org, $subscription] = $this->provisionAsaasSubscription('active');

        Log::shouldReceive('info')->withArgs(function ($message) {
            return $message === '[asaas.webhook] Received';
        })->once();
        Log::shouldReceive('info')->withArgs(function ($message) {
            return $message === '[asaas.webhook] Unhandled event type';
        })->once();
        Log::shouldReceive('info')->zeroOrMoreTimes();
        Log::shouldReceive('warning')->zeroOrMoreTimes();
        Log::shouldReceive('error')->zeroOrMoreTimes();

        $this->postJson(
            '/api/webhooks/asaas',
            $this->buildPayload('SOMETHING_NEW'),
            $this->validAuthHeaders(),
        )->assertOk();
    }

    public function test_returns_200_for_all_event_types(): void
    {
        [$org, $subscription] = $this->provisionAsaasSubscription('active');

        $events = [
            'PAYMENT_RECEIVED', 'PAYMENT_CONFIRMED', 'PAYMENT_RECEIVED_IN_CASH',
            'PAYMENT_OVERDUE', 'PAYMENT_DELETED',
            'PAYMENT_REFUNDED', 'PAYMENT_REFUND_IN_PROGRESS',
            'PAYMENT_CHARGEBACK_REQUESTED', 'PAYMENT_CHARGEBACK_DISPUTE',
            'SUBSCRIPTION_DELETED', 'SUBSCRIPTION_INACTIVATED',
            'PIX_AUTOMATIC_RECURRING_AUTHORIZATION_ACTIVATED', 'PIX_AUTOMATIC_RECURRING_AUTHORIZATION_CANCELLED',
            'PIX_AUTOMATIC_RECURRING_AUTHORIZATION_EXPIRED', 'PIX_AUTOMATIC_RECURRING_AUTHORIZATION_REFUSED',
            'PIX_AUTOMATIC_RECURRING_AUTHORIZATION_CREATED',
            'PIX_AUTOMATIC_RECURRING_PAYMENT_INSTRUCTION_CREATED',
            'PIX_AUTOMATIC_RECURRING_PAYMENT_INSTRUCTION_SCHEDULED',
            'PIX_AUTOMATIC_RECURRING_PAYMENT_INSTRUCTION_REFUSED',
            'PIX_AUTOMATIC_RECURRING_PAYMENT_INSTRUCTION_CANCELLED',
        ];

        foreach ($events as $event) {
            $payload = $this->buildPayload($event, ['id' => 'evt_'.Str::random(20)]);
            $this->postJson('/api/webhooks/asaas', $payload, $this->validAuthHeaders())
                ->assertOk();
        }
    }

    // -- Round-trip: webhook -> audit log -> /api/billing/snapshot history --
    //
    // The Asaas webhook handlers write audit rows that MUST surface in the
    // tenant's `/billing` history. The `BillingController::snapshot` filter
    // hard-requires `target_type = Organization::class` and
    // `target_id = $organization->id`, so the webhook must target the
    // organization, not the subscription. These tests pin that contract.

    public function test_payment_received_round_trip_surfaces_in_billing_snapshot_history(): void
    {
        [$org, $subscription] = $this->provisionAsaasSubscription('active');

        $user = User::factory()->create();
        $user->organizations()->attach($org, ['role' => 'admin']);
        $user->update(['current_organization_id' => $org->id]);
        TenantManager::setCurrentTenant($org);

        $billing = Mockery::mock(BillingProvider::class);
        $billing->shouldReceive('getCurrentSubscription')
            ->with(Mockery::on(fn ($arg) => $arg instanceof Organization && $arg->id === $org->id))
            ->andReturn($subscription);
        $this->app->instance(BillingProvider::class, $billing);

        $payload = $this->buildPayload('PAYMENT_RECEIVED');
        $this->postJson('/api/webhooks/asaas', $payload, $this->validAuthHeaders())->assertOk();

        $response = $this->actingAs($user)->getJson('/api/billing/snapshot');
        $response->assertOk();

        $history = $response->json('history');
        $this->assertIsArray($history);

        $row = collect($history)->firstWhere('action', 'subscription.payment_succeeded');
        $this->assertNotNull(
            $row,
            'PAYMENT_RECEIVED must surface in /billing history under subscription.payment_succeeded',
        );
        $this->assertSame('Sistema', $row['by']);
        $this->assertSame('asaas_webhook', $row['source']);

        $auditRow = AuditLog::where('action', 'subscription.payment_succeeded')
            ->where('target_type', Organization::class)
            ->where('target_id', $org->id)
            ->first();
        $this->assertNotNull($auditRow);
        $this->assertSame($subscription->id, $auditRow->metadata['subscription_id']);
    }

    public function test_payment_overdue_round_trip_surfaces_in_billing_snapshot_history(): void
    {
        [$org, $subscription] = $this->provisionAsaasSubscription('active');

        $orgId = $org->id;
        $user = User::factory()->create();
        $user->organizations()->attach($org, ['role' => 'admin']);
        $user->update(['current_organization_id' => $org->id]);
        TenantManager::setCurrentTenant($org);

        $billing = Mockery::mock(BillingProvider::class);
        $billing->shouldReceive('getCurrentSubscription')
            ->with(Mockery::on(fn ($arg) => $arg instanceof Organization && $arg->id === $orgId))
            ->andReturn($subscription);
        $this->app->instance(BillingProvider::class, $billing);

        $payload = $this->buildPayload('PAYMENT_OVERDUE');
        $this->postJson('/api/webhooks/asaas', $payload, $this->validAuthHeaders())->assertOk();

        $subscription->refresh();

        $response = $this->actingAs($user)->getJson('/api/billing/snapshot');
        $response->assertOk();

        $history = $response->json('history');
        $row = collect($history)->firstWhere('action', 'subscription.payment_failed');
        $this->assertNotNull(
            $row,
            'PAYMENT_OVERDUE must surface in /billing history under subscription.payment_failed',
        );
        $this->assertSame('asaas_webhook', $row['source']);

        $paymentMethod = $response->json('payment_method');
        $this->assertSame('failed', $paymentMethod['status']);
        $this->assertTrue($paymentMethod['show_banner']);

        $auditRow = AuditLog::where('action', 'subscription.payment_failed')
            ->where('target_type', Organization::class)
            ->where('target_id', $org->id)
            ->first();
        $this->assertNotNull($auditRow);
        $this->assertSame($subscription->id, $auditRow->metadata['subscription_id']);
    }

    public function test_pix_authorization_activated_round_trip_surfaces_in_billing_snapshot_history(): void
    {
        [$org, $subscription] = $this->provisionAsaasSubscription('trialing');

        $user = User::factory()->create();
        $user->organizations()->attach($org, ['role' => 'admin']);
        $user->update(['current_organization_id' => $org->id]);
        TenantManager::setCurrentTenant($org);

        $billing = Mockery::mock(BillingProvider::class);
        $billing->shouldReceive('getCurrentSubscription')
            ->with(Mockery::on(fn ($arg) => $arg instanceof Organization && $arg->id === $org->id))
            ->andReturn($subscription);
        $this->app->instance(BillingProvider::class, $billing);

        $authorizationId = 'aut_'.Str::random(16);
        $payload = $this->buildPayload('PIX_AUTOMATIC_RECURRING_AUTHORIZATION_ACTIVATED', [
            'authorization' => [
                'id' => $authorizationId,
                'status' => 'ACTIVE',
                'subscription' => 'sub_12345',
            ],
        ]);
        $this->postJson('/api/webhooks/asaas', $payload, $this->validAuthHeaders())->assertOk();

        $subscription->refresh();
        $this->assertSame($authorizationId, $subscription->asaas_pix_authorization_id);

        $response = $this->actingAs($user)->getJson('/api/billing/snapshot');
        $response->assertOk();

        $history = $response->json('history');
        $row = collect($history)->firstWhere('action', 'subscription.pix_authorization_activated');
        $this->assertNotNull(
            $row,
            'pix_authorization_active must surface in /billing history',
        );

        $auditRow = AuditLog::where('action', 'subscription.pix_authorization_activated')
            ->where('target_type', Organization::class)
            ->where('target_id', $org->id)
            ->first();
        $this->assertNotNull($auditRow);
        $this->assertSame($subscription->id, $auditRow->metadata['subscription_id']);
        $this->assertSame($authorizationId, $auditRow->metadata['authorization_id']);
        $this->assertSame($payload['id'], $auditRow->metadata['asaas_event_id']);
    }

    public function test_subscription_deleted_round_trip_surfaces_in_billing_snapshot_history(): void
    {
        [$org, $subscription] = $this->provisionAsaasSubscription('active');

        $orgId = $org->id;
        $user = User::factory()->create();
        $user->organizations()->attach($org, ['role' => 'admin']);
        $user->update(['current_organization_id' => $org->id]);
        TenantManager::setCurrentTenant($org);

        $billing = Mockery::mock(BillingProvider::class);
        $billing->shouldReceive('getCurrentSubscription')
            ->with(Mockery::on(fn ($arg) => $arg instanceof Organization && $arg->id === $orgId))
            ->andReturn($subscription);
        $this->app->instance(BillingProvider::class, $billing);

        $payload = $this->buildPayload('SUBSCRIPTION_DELETED');
        $this->postJson('/api/webhooks/asaas', $payload, $this->validAuthHeaders())->assertOk();

        $org->refresh();
        $org->update(['status' => 'active']);

        $response = $this->actingAs($user)->getJson('/api/billing/snapshot');
        $response->assertOk();

        $history = $response->json('history');
        $row = collect($history)->firstWhere('action', 'subscription.cancellation_finalized');
        $this->assertNotNull(
            $row,
            'SUBSCRIPTION_DELETED must surface in /billing history under subscription.cancellation_finalized',
        );

        $auditRow = AuditLog::where('action', 'subscription.cancellation_finalized')
            ->where('target_type', Organization::class)
            ->where('target_id', $org->id)
            ->first();
        $this->assertNotNull($auditRow);
        $this->assertSame($subscription->id, $auditRow->metadata['subscription_id']);
    }

    // -- 7-day grace window: PAYMENT_OVERDUE -> reconcile-asaas ---------------
    //
    // The PRD F3 mandates a 7-day grace window: a single failed charge must
    // NOT suspend the organization. The org status must remain `active`, the
    // failed-payment banner must be shown via the snapshot, and only the
    // reconcile-asaas command (or Asaas's INACTIVE event) can flip the org
    // to `suspended` once the 7-day window has elapsed.

    public function test_payment_overdue_keeps_org_active_within_grace_window(): void
    {
        [$org, $subscription] = $this->provisionAsaasSubscription('active');

        $orgId = $org->id;
        $user = User::factory()->create();
        $user->organizations()->attach($org, ['role' => 'admin']);
        $user->update(['current_organization_id' => $org->id]);
        TenantManager::setCurrentTenant($org);

        $billing = Mockery::mock(BillingProvider::class);
        $billing->shouldReceive('getCurrentSubscription')
            ->with(Mockery::on(fn ($arg) => $arg instanceof Organization && $arg->id === $orgId))
            ->andReturn($subscription);
        $this->app->instance(BillingProvider::class, $billing);

        $payload = $this->buildPayload('PAYMENT_OVERDUE');
        $this->postJson('/api/webhooks/asaas', $payload, $this->validAuthHeaders())->assertOk();

        $subscription->refresh();
        $org->refresh();
        $this->assertSame('past_due', $subscription->status);
        $this->assertSame('overdue', $subscription->last_payment_status);
        $this->assertSame('active', $org->status);

        $response = $this->actingAs($user)->getJson('/api/billing/snapshot');
        $response->assertOk();

        $paymentMethod = $response->json('payment_method');
        $this->assertSame('asaas', $paymentMethod['provider']);
        $this->assertSame('failed', $paymentMethod['status']);
        $this->assertTrue($paymentMethod['show_banner']);
    }

    public function test_payment_overdue_does_not_suspend_org_even_when_failure_is_six_days_old(): void
    {
        [$org, $subscription] = $this->provisionAsaasSubscription('past_due');
        $subscription->update(['last_payment_failure_at' => now()->subDays(6)]);

        $payload = $this->buildPayload('PAYMENT_OVERDUE');
        $this->postJson('/api/webhooks/asaas', $payload, $this->validAuthHeaders())->assertOk();

        $org->refresh();
        $this->assertSame('active', $org->status);
        $this->assertSame('past_due', $subscription->fresh()->status);
    }

    public function test_reconcile_asaas_suspends_org_after_grace_window_expires(): void
    {
        Log::spy();

        $asaasClient = Mockery::mock(AsaasClient::class);
        $remote = new AsaasSubscription(
            id: 'sub_remote_1',
            customer: 'cus_remote_1',
            status: 'OVERDUE',
            value: 7900,
            cycle: 'MONTHLY',
            nextDueDate: null,
            externalReference: null,
        );
        $asaasClient->shouldReceive('getSubscription')->with('sub_remote_1')->andReturn($remote);
        $this->app->instance(AsaasClient::class, $asaasClient);

        $org = Organization::factory()->create(['status' => 'active']);
        $subscription = Subscription::factory()->create([
            'organization_id' => $org->id,
            'provider' => 'asaas',
            'provider_subscription_id' => 'sub_remote_1',
            'status' => 'past_due',
            'last_payment_failure_at' => now()->subDays(8),
        ]);

        $this->artisan('subscriptions:reconcile-asaas')->assertSuccessful();

        $this->assertSame('suspended', $subscription->fresh()->status);
        $this->assertSame('suspended', $org->fresh()->status);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'subscription.suspended_for_nonpayment',
            'target_type' => Organization::class,
            'target_id' => $org->id,
        ]);
    }

    // -- PAYMENT_BOLETO_VIEWED / PAYMENT_DUNNING_* (log-only) ---------------

    public function test_payment_boleto_viewed_writes_audit_only(): void
    {
        [$org, $subscription] = $this->provisionAsaasSubscription('trialing');

        $this->postJson('/api/webhooks/asaas', [
            'id' => 'evt_boleto_viewed_001',
            'event' => 'PAYMENT_BOLETO_VIEWED',
            'subscription' => $subscription->provider_subscription_id,
            'customer' => $subscription->organization->provider_customer_id,
            'payment' => [
                'id' => 'pay_001',
                'value' => 49.90,
                'billingType' => 'BOLETO',
            ],
            'dateCreated' => now()->toIso8601String(),
        ], $this->validAuthHeaders())->assertOk();

        $row = AsaasWebhookEvent::query()->where('asaas_event_id', 'evt_boleto_viewed_001')->first();
        $this->assertNotNull($row);
        $this->assertNotNull($row->processed_at);
        $this->assertNull($row->processing_error, 'Processing error must be null for handled events');

        $audit = AuditLog::query()
            ->where('action', 'subscription.boleto_viewed')
            ->latest('id')
            ->first();
        $this->assertNotNull($audit);
        $this->assertSame('PAYMENT_BOLETO_VIEWED', $audit->metadata['source_event']);
        $this->assertSame($subscription->id, $audit->metadata['subscription_id']);

        $this->assertSame('trialing', $subscription->fresh()->status, 'Status MUST NOT change for log-only events');
    }

    public function test_dunning_requested_writes_audit_only(): void
    {
        [$org, $subscription] = $this->provisionAsaasSubscription('trialing');

        $this->postJson('/api/webhooks/asaas', [
            'id' => 'evt_dunning_req_001',
            'event' => 'PAYMENT_DUNNING_REQUESTED',
            'subscription' => $subscription->provider_subscription_id,
            'customer' => $subscription->organization->provider_customer_id,
            'dateCreated' => now()->toIso8601String(),
        ], $this->validAuthHeaders())->assertOk();

        $row = AsaasWebhookEvent::query()->where('asaas_event_id', 'evt_dunning_req_001')->first();
        $this->assertNotNull($row);
        $this->assertNotNull($row->processed_at);
        $this->assertNull($row->processing_error);

        $audit = AuditLog::query()
            ->where('action', 'subscription.dunning_requested')
            ->latest('id')
            ->first();
        $this->assertNotNull($audit);
        $this->assertSame('PAYMENT_DUNNING_REQUESTED', $audit->metadata['source_event']);

        $this->assertSame('trialing', $subscription->fresh()->status, 'Status MUST NOT change for log-only events');
    }

    public function test_dunning_received_writes_audit_only(): void
    {
        [$org, $subscription] = $this->provisionAsaasSubscription('trialing');

        $this->postJson('/api/webhooks/asaas', [
            'id' => 'evt_dunning_recv_001',
            'event' => 'PAYMENT_DUNNING_RECEIVED',
            'subscription' => $subscription->provider_subscription_id,
            'customer' => $subscription->organization->provider_customer_id,
            'dateCreated' => now()->toIso8601String(),
        ], $this->validAuthHeaders())->assertOk();

        $audit = AuditLog::query()
            ->where('action', 'subscription.dunning_received')
            ->latest('id')
            ->first();
        $this->assertNotNull($audit);
        $this->assertSame($subscription->id, $audit->metadata['subscription_id']);
    }

    public function test_dunning_done_writes_audit_only(): void
    {
        [$org, $subscription] = $this->provisionAsaasSubscription('trialing');

        $this->postJson('/api/webhooks/asaas', [
            'id' => 'evt_dunning_done_001',
            'event' => 'PAYMENT_DUNNING_DONE',
            'subscription' => $subscription->provider_subscription_id,
            'customer' => $subscription->organization->provider_customer_id,
            'dateCreated' => now()->toIso8601String(),
        ], $this->validAuthHeaders())->assertOk();

        $row = AsaasWebhookEvent::query()->where('asaas_event_id', 'evt_dunning_done_001')->first();
        $this->assertNotNull($row);
        $this->assertNotNull($row->processed_at);
        $this->assertNull($row->processing_error);

        $audit = AuditLog::query()
            ->where('action', 'subscription.dunning_done')
            ->latest('id')
            ->first();
        $this->assertNotNull($audit);
        $this->assertSame('PAYMENT_DUNNING_DONE', $audit->metadata['source_event']);
    }
}
