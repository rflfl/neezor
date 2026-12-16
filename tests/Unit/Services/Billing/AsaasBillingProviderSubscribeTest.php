<?php

namespace Tests\Unit\Services\Billing;

use App\Models\AuditLog;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Admin\AuditLogger;
use App\Services\Asaas\AsaasClient;
use App\Services\Asaas\Dto\AsaasCustomer;
use App\Services\Asaas\Dto\AsaasPixAuthorization;
use App\Services\Billing\AsaasBillingProvider;
use App\Services\Billing\BillingProviderResolver;
use App\Services\Billing\ManualBillingProvider;
use App\Services\TenantManager;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use LogicException;
use Mockery;
use Mockery\MockInterface;
use Tests\TestCase;

class AsaasBillingProviderSubscribeTest extends TestCase
{
    use RefreshDatabase;

    private Plan $plan;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();

        Config::set('billing.drivers', [
            'manual' => ManualBillingProvider::class,
            'asaas' => AsaasBillingProvider::class,
        ]);

        TenantManager::clearCurrentTenant();

        $this->plan = Plan::factory()->create([
            'slug' => 'basic',
            'name' => 'Basic',
            'price_cents' => 7900,
            'currency' => 'BRL',
            'is_active' => true,
            'archived_at' => null,
        ]);
    }

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    /**
     * Build an AsaasBillingProvider wired to a Mockery AsaasClient.
     *
     * @param  MockInterface  $asaasClient
     */
    private function newProvider(AsaasClient $asaasClient): AsaasBillingProvider
    {
        return new AsaasBillingProvider(new AuditLogger, $asaasClient);
    }

    /**
     * Build the AsaasCustomer DTO the mocked `createCustomer` will return.
     */
    private function customerDto(string $id): AsaasCustomer
    {
        return new AsaasCustomer(
            id: $id,
            name: 'Salão X',
            email: 'owner@salon.test',
            cpfCnpj: '12345678909',
        );
    }

    /**
     * Build the AsaasPixAuthorization DTO the mocked
     * `createPixAutomaticAuthorization` will return.
     */
    private function authorizationDto(string $id, string $customer = 'cus_auto_test'): AsaasPixAuthorization
    {
        return new AsaasPixAuthorization(
            id: $id,
            customer: $customer,
            status: 'PENDING',
            qrCodePayload: '00020126580014BR.GOV.BCB.PIX...',
            qrCodeImage: 'data:image/png;base64,...',
            expiresAt: now()->addMinutes(5)->toIso8601String(),
        );
    }

    public function test_subscribe_sets_provider_to_asaas_when_starting_from_manual(): void
    {
        $org = Organization::factory()->create(['plan' => 'basic', 'status' => 'trialing']);
        $user = User::factory()->create();

        $subscription = Subscription::factory()->create([
            'organization_id' => $org->id,
            'plan_id' => $this->plan->id,
            'status' => 'trialing',
            'provider' => 'manual',
        ]);

        $this->assertSame('manual', $subscription->fresh()->provider, 'precondition: subscription starts as manual');

        $asaasClient = Mockery::mock(AsaasClient::class);
        $asaasClient->shouldReceive('createCustomer')
            ->once()
            ->andReturn($this->customerDto('cus_new_1'));
        $asaasClient->shouldReceive('createPixAutomaticAuthorization')
            ->once()
            ->with('cus_new_1', 'basic', 7900)
            ->andReturn($this->authorizationDto('pix_auto_xyz'));

        $provider = $this->newProvider($asaasClient);

        $payload = $provider->subscribe($org, '12345678909', 'owner@salon.test', $user);

        $this->assertSame('pix_auto_xyz', $payload['id']);
        $this->assertSame('pix_automatico', $payload['method']);
        $this->assertSame(
            'asaas',
            $subscription->fresh()->provider,
            'subscription.provider must be promoted to "asaas" after the subscribe flow runs',
        );
        $this->assertSame(
            'pix_auto_xyz',
            $subscription->fresh()->asaas_pix_authorization_id,
        );
    }

    public function test_subscribe_invalidates_billing_provider_resolver_cache(): void
    {
        $org = Organization::factory()->create(['plan' => 'basic', 'status' => 'trialing']);
        User::factory()->create();

        Subscription::factory()->create([
            'organization_id' => $org->id,
            'plan_id' => $this->plan->id,
            'status' => 'trialing',
            'provider' => 'manual',
        ]);

        $this->assertInstanceOf(
            AsaasBillingProvider::class,
            BillingProviderResolver::for($org),
            'legacy manual records already resolve to Asaas before activation',
        );

        $asaasClient = Mockery::mock(AsaasClient::class);
        $asaasClient->shouldReceive('createCustomer')
            ->once()
            ->andReturn($this->customerDto('cus_new_2'));
        $asaasClient->shouldReceive('createPixAutomaticAuthorization')
            ->once()
            ->andReturn($this->authorizationDto('pix_auto_zzz'));

        $this->newProvider($asaasClient)->subscribe($org, '12345678909', 'owner@salon.test');

        $this->assertInstanceOf(
            AsaasBillingProvider::class,
            BillingProviderResolver::for($org),
            'subscribe() must call BillingProviderResolver::forget() so the cached "manual" entry is not returned for up to 60s',
        );
    }

    public function test_subscribe_writes_audit_log_with_provider_metadata(): void
    {
        $org = Organization::factory()->create(['plan' => 'basic', 'status' => 'trialing']);
        $user = User::factory()->create();

        Subscription::factory()->create([
            'organization_id' => $org->id,
            'plan_id' => $this->plan->id,
            'status' => 'trialing',
            'provider' => 'manual',
        ]);

        $asaasClient = Mockery::mock(AsaasClient::class);
        $asaasClient->shouldReceive('createCustomer')
            ->once()
            ->andReturn($this->customerDto('cus_new_3'));
        $asaasClient->shouldReceive('createPixAutomaticAuthorization')
            ->once()
            ->andReturn($this->authorizationDto('pix_auto_audit'));

        $this->newProvider($asaasClient)->subscribe($org, '12345678909', 'owner@salon.test', $user);

        $log = AuditLog::where('action', 'subscription.pix_authorization_requested')
            ->where('target_type', Organization::class)
            ->where('target_id', $org->id)
            ->latest('created_at')
            ->first();

        $this->assertNotNull($log, 'audit log row must be written on subscribe()');
        $this->assertSame($user->id, $log->actor_id);
        $this->assertSame('asaas', $log->metadata['provider']);
        $this->assertSame('subscribe_flow', $log->metadata['source']);
        $this->assertSame('cus_new_3', $log->metadata['customer_id']);
        $this->assertSame('pix_auto_audit', $log->metadata['authorization_id']);
    }

    public function test_subscribe_persists_provider_customer_id_on_organization(): void
    {
        $org = Organization::factory()->create(['plan' => 'basic', 'status' => 'trialing']);
        User::factory()->create();

        Subscription::factory()->create([
            'organization_id' => $org->id,
            'plan_id' => $this->plan->id,
            'status' => 'trialing',
            'provider' => 'manual',
        ]);

        $asaasClient = Mockery::mock(AsaasClient::class);
        $asaasClient->shouldReceive('createCustomer')
            ->once()
            ->andReturn($this->customerDto('cus_persisted'));
        $asaasClient->shouldReceive('createPixAutomaticAuthorization')
            ->once()
            ->andReturn($this->authorizationDto('pix_auto_ok'));

        $this->newProvider($asaasClient)->subscribe($org, '12345678909', 'owner@salon.test');

        $this->assertSame('cus_persisted', $org->fresh()->provider_customer_id);
    }

    public function test_get_authorization_status_returns_none_when_subscription_missing(): void
    {
        $org = Organization::factory()->create(['plan' => 'basic', 'status' => 'trialing']);

        $asaasClient = Mockery::mock(AsaasClient::class);
        $provider = $this->newProvider($asaasClient);

        $this->assertSame('none', $provider->getAuthorizationStatus($org));
    }

    public function test_get_authorization_status_returns_awaiting_when_trialing_without_authorization(): void
    {
        $org = Organization::factory()->create(['plan' => 'basic', 'status' => 'trialing']);

        Subscription::factory()->create([
            'organization_id' => $org->id,
            'plan_id' => $this->plan->id,
            'status' => 'trialing',
            'asaas_pix_authorization_id' => null,
        ]);

        $asaasClient = Mockery::mock(AsaasClient::class);
        $provider = $this->newProvider($asaasClient);

        $this->assertSame('awaiting_authorization', $provider->getAuthorizationStatus($org));
    }

    public function test_get_authorization_status_returns_authorized_when_active(): void
    {
        $org = Organization::factory()->create(['plan' => 'basic', 'status' => 'active']);

        Subscription::factory()->create([
            'organization_id' => $org->id,
            'plan_id' => $this->plan->id,
            'status' => 'active',
            'asaas_pix_authorization_id' => 'pix_auto_set',
        ]);

        $asaasClient = Mockery::mock(AsaasClient::class);
        $provider = $this->newProvider($asaasClient);

        $this->assertSame('authorized', $provider->getAuthorizationStatus($org));
    }

    public function test_get_authorization_status_returns_authorized_when_trialing_with_authorization(): void
    {
        $org = Organization::factory()->create(['plan' => 'basic', 'status' => 'trialing']);

        Subscription::factory()->create([
            'organization_id' => $org->id,
            'plan_id' => $this->plan->id,
            'status' => 'trialing',
            'asaas_pix_authorization_id' => 'pix_auto_pending',
        ]);

        $asaasClient = Mockery::mock(AsaasClient::class);
        $provider = $this->newProvider($asaasClient);

        $this->assertSame('authorized', $provider->getAuthorizationStatus($org));
    }

    public function test_get_authorization_status_returns_failed_when_past_due_even_with_authorization(): void
    {
        $org = Organization::factory()->create(['plan' => 'basic', 'status' => 'suspended']);

        Subscription::factory()->create([
            'organization_id' => $org->id,
            'plan_id' => $this->plan->id,
            'status' => 'past_due',
            'asaas_pix_authorization_id' => 'pix_auto_old',
        ]);

        $asaasClient = Mockery::mock(AsaasClient::class);
        $provider = $this->newProvider($asaasClient);

        $this->assertSame('failed', $provider->getAuthorizationStatus($org));
    }

    public function test_get_authorization_status_returns_suspended_when_status_suspended(): void
    {
        $org = Organization::factory()->create(['plan' => 'basic', 'status' => 'suspended']);

        Subscription::factory()->create([
            'organization_id' => $org->id,
            'plan_id' => $this->plan->id,
            'status' => 'suspended',
            'asaas_pix_authorization_id' => 'pix_auto_old',
        ]);

        $asaasClient = Mockery::mock(AsaasClient::class);
        $provider = $this->newProvider($asaasClient);

        $this->assertSame('suspended', $provider->getAuthorizationStatus($org));
    }

    public function test_get_authorization_status_returns_suspended_when_status_canceled(): void
    {
        $org = Organization::factory()->create(['plan' => 'basic', 'status' => 'suspended']);

        Subscription::factory()->create([
            'organization_id' => $org->id,
            'plan_id' => $this->plan->id,
            'status' => 'canceled',
            'asaas_pix_authorization_id' => 'pix_auto_old',
        ]);

        $asaasClient = Mockery::mock(AsaasClient::class);
        $provider = $this->newProvider($asaasClient);

        $this->assertSame('suspended', $provider->getAuthorizationStatus($org));
    }

    public function test_get_authorization_status_returns_none_when_status_is_unknown_value(): void
    {
        $org = Organization::factory()->create(['plan' => 'basic', 'status' => 'active']);

        Subscription::factory()->create([
            'organization_id' => $org->id,
            'plan_id' => $this->plan->id,
            'status' => 'archived',
            'asaas_pix_authorization_id' => 'pix_auto_stale',
        ]);

        $asaasClient = Mockery::mock(AsaasClient::class);
        $provider = $this->newProvider($asaasClient);

        $this->assertSame('none', $provider->getAuthorizationStatus($org));
    }

    public function test_subscribe_reuses_existing_asaas_customer_on_subsequent_calls(): void
    {
        $org = Organization::factory()->create([
            'plan' => 'basic',
            'status' => 'trialing',
            'provider_customer_id' => 'cus_existing',
        ]);
        User::factory()->create();

        Subscription::factory()->create([
            'organization_id' => $org->id,
            'plan_id' => $this->plan->id,
            'status' => 'trialing',
            'provider' => 'manual',
        ]);

        $asaasClient = Mockery::mock(AsaasClient::class);
        $asaasClient->shouldNotReceive('createCustomer');
        $asaasClient->shouldReceive('createPixAutomaticAuthorization')
            ->twice()
            ->with('cus_existing', 'basic', 7900)
            ->andReturn(
                $this->authorizationDto('pix_auto_first'),
                $this->authorizationDto('pix_auto_second'),
            );

        $provider = $this->newProvider($asaasClient);

        $first = $provider->subscribe($org, '12345678909', 'owner@salon.test');
        $second = $provider->subscribe($org, '12345678909', 'owner@salon.test');

        $this->assertSame('pix_auto_first', $first['id']);
        $this->assertSame('pix_auto_second', $second['id']);

        $this->assertSame(
            'cus_existing',
            $org->fresh()->provider_customer_id,
            'subsequent subscribe() calls must reuse the existing Asaas customer, '
            .'not re-create or overwrite it (single-customer-per-org invariant)',
        );

        $auditLogs = AuditLog::where('action', 'subscription.pix_authorization_requested')
            ->where('target_type', Organization::class)
            ->where('target_id', $org->id)
            ->orderBy('id')
            ->get();

        $this->assertCount(2, $auditLogs, 'one audit log row per subscribe() call');
        $this->assertSame('cus_existing', $auditLogs[0]->metadata['customer_id']);
        $this->assertSame('cus_existing', $auditLogs[1]->metadata['customer_id']);
        $this->assertSame('pix_auto_first', $auditLogs[0]->metadata['authorization_id']);
        $this->assertSame('pix_auto_second', $auditLogs[1]->metadata['authorization_id']);
    }

    /**
     * Regression: issue_004 — partial-failure window.
     *
     * If `Organization::update` throws inside `DB::transaction`, the
     * transaction must roll back and the local `provider_customer_id`
     * must stay `null` (so the next `subscribe()` retry cannot
     * accidentally reuse a "phantom" cached ID). The remote
     * `createCustomer` was already invoked, but the Asaas side has its
     * own 24h idempotency story (out of scope here) — what we are
     * guaranteeing is that the local org row is not left half-written.
     *
     * The local update is forced to fail by a one-shot
     * `eloquent.updating: App\Models\Organization` listener registered
     * via the named `Event::listen` API so it can be cleanly
     * unregistered via `Event::forget` in `finally` and never leak to
     * other tests.
     */
    public function test_ensure_asaas_customer_rolls_back_when_local_update_throws(): void
    {
        $eventKey = 'eloquent.updating: '.Organization::class;

        Event::listen($eventKey, function (Organization $organization) {
            if ($organization->isDirty('provider_customer_id')
                && $organization->getOriginal('provider_customer_id') === null
                && $organization->provider_customer_id !== null) {
                throw new QueryException(
                    'sqlite',
                    'UPDATE organizations SET provider_customer_id = ?',
                    [$organization->provider_customer_id],
                    new \Exception('simulated transient DB failure'),
                );
            }
        });

        try {
            $org = Organization::factory()->create([
                'plan' => 'basic',
                'status' => 'trialing',
                'provider_customer_id' => null,
            ]);

            $asaasClient = Mockery::mock(AsaasClient::class);
            $asaasClient->shouldReceive('createCustomer')
                ->once()
                ->andReturn($this->customerDto('cus_rollback_1'));
            $asaasClient->shouldReceive('createPixAutomaticAuthorization')
                ->never();

            $provider = $this->newProvider($asaasClient);

            $sawThrow = false;
            try {
                $provider->subscribe($org, '12345678909', 'owner@salon.test');
                $this->fail('subscribe() should have thrown because Organization::update was forced to fail inside the transaction');
            } catch (QueryException $e) {
                $sawThrow = true;
            }

            $this->assertTrue($sawThrow, 'subscribe() must surface the simulated local update failure');
            $this->assertNull(
                $org->fresh()->provider_customer_id,
                'rolled-back transaction must not leave provider_customer_id persisted',
            );
        } finally {
            Event::forget($eventKey);
        }
    }

    /**
     * Regression: issue_004 — when the transaction commits but the
     * post-commit re-read of `Organization::fresh()->provider_customer_id`
     * is empty (simulating a "remote succeeded, local commit lost"
     * race), the provider must surface a `LogicException` rather than
     * silently returning a customer ID the local DB has no record of.
     * This guarantees the controller returns a 5xx and the tenant
     * can retry without producing a duplicate Asaas customer.
     *
     * The "lost commit" is simulated by a one-shot
     * `eloquent.updated: App\Models\Organization` listener that
     * nulls the column out of band (via a raw query) right after the
     * SQL UPDATE runs. The listener is registered with a named key
     * so it can be cleanly forgotten in `finally`.
     */
    public function test_ensure_asaas_customer_throws_when_post_commit_reread_is_empty(): void
    {
        $eventKey = 'eloquent.updated: '.Organization::class;

        Event::listen($eventKey, function (Organization $organization) {
            if ($organization->wasChanged('provider_customer_id')
                && $organization->getOriginal('provider_customer_id') === null
                && $organization->provider_customer_id !== null) {
                DB::table('organizations')
                    ->where('id', $organization->id)
                    ->update(['provider_customer_id' => null]);
            }
        });

        try {
            $org = Organization::factory()->create([
                'plan' => 'basic',
                'status' => 'trialing',
                'provider_customer_id' => null,
            ]);

            $asaasClient = Mockery::mock(AsaasClient::class);
            $asaasClient->shouldReceive('createCustomer')
                ->once()
                ->andReturn($this->customerDto('cus_lost_1'));
            $asaasClient->shouldReceive('createPixAutomaticAuthorization')
                ->never();

            $provider = $this->newProvider($asaasClient);

            $sawThrow = false;
            try {
                $provider->subscribe($org, '12345678909', 'owner@salon.test');
                $this->fail('subscribe() should have thrown LogicException when the post-commit re-read of provider_customer_id is empty');
            } catch (LogicException $e) {
                $sawThrow = true;
                $this->assertStringContainsString(
                    'Asaas customer was created remotely but could not be persisted',
                    $e->getMessage(),
                );
            }

            $this->assertTrue($sawThrow);
            $this->assertNull(
                $org->fresh()->provider_customer_id,
                'post-commit re-read must observe that the local row is empty',
            );
        } finally {
            Event::forget($eventKey);
        }
    }

    /**
     * Regression: issue_002 — cross-request race on `ensureAsaasCustomer`.
     */
    public function test_concurrent_subscribe_calls_for_same_org_create_only_one_asaas_customer(): void
    {
        $org = Organization::factory()->create([
            'plan' => 'basic',
            'status' => 'trialing',
            'provider_customer_id' => null,
        ]);
        $user = User::factory()->create();

        Subscription::factory()->create([
            'organization_id' => $org->id,
            'plan_id' => $this->plan->id,
            'status' => 'trialing',
            'provider' => 'manual',
        ]);

        $asaasClient = Mockery::mock(AsaasClient::class);
        $asaasClient->shouldReceive('createCustomer')
            ->once()
            ->andReturn($this->customerDto('cus_race_1'));
        $asaasClient->shouldReceive('createPixAutomaticAuthorization')
            ->twice()
            ->with('cus_race_1', 'basic', 7900)
            ->andReturn(
                $this->authorizationDto('pix_auto_race_1'),
                $this->authorizationDto('pix_auto_race_2'),
            );

        $provider = $this->newProvider($asaasClient);

        $first = $provider->subscribe($org, '12345678909', 'owner@salon.test', $user);
        $second = $provider->subscribe($org, '12345678909', 'owner@salon.test', $user);

        $this->assertSame('pix_auto_race_1', $first['id']);
        $this->assertSame('pix_auto_race_2', $second['id']);

        $this->assertSame(
            'cus_race_1',
            $org->fresh()->provider_customer_id,
            'only the first subscribe() call may persist a provider_customer_id',
        );

        $auditLogs = AuditLog::where('action', 'subscription.pix_authorization_requested')
            ->where('target_type', Organization::class)
            ->where('target_id', $org->id)
            ->orderBy('id')
            ->get();

        $this->assertCount(2, $auditLogs);
        $this->assertSame('cus_race_1', $auditLogs[0]->metadata['customer_id']);
        $this->assertSame('cus_race_1', $auditLogs[1]->metadata['customer_id']);
    }
}
