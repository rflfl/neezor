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
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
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
    private function authorizationDto(string $id): AsaasPixAuthorization
    {
        return new AsaasPixAuthorization(
            id: $id,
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
            ManualBillingProvider::class,
            BillingProviderResolver::for($org),
            'precondition: cache resolves to manual before subscribe()',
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
}
