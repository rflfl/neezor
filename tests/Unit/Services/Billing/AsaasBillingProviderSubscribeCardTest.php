<?php

namespace Tests\Unit\Services\Billing;

use App\Enums\Billing\PaymentMethod;
use App\Exceptions\Billing\AsaasValidationException;
use App\Models\AuditLog;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Admin\AuditLogger;
use App\Services\Asaas\AsaasClient;
use App\Services\Asaas\Dto\AsaasCustomer;
use App\Services\Asaas\Dto\AsaasSubscription;
use App\Services\Billing\AsaasBillingProvider;
use App\Services\Billing\BillingProviderResolver;
use App\Services\Billing\ManualBillingProvider;
use App\Services\TenantManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Mockery;
use Mockery\MockInterface;
use Tests\TestCase;

class AsaasBillingProviderSubscribeCardTest extends TestCase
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
            'slug' => 'pro',
            'name' => 'Pro',
            'price_cents' => 9990,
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

    private function newProvider(AsaasClient $asaasClient): AsaasBillingProvider
    {
        return new AsaasBillingProvider(new AuditLogger, $asaasClient);
    }

    private function customerDto(string $id): AsaasCustomer
    {
        return new AsaasCustomer(id: $id, name: 'Salão Card', email: 'c@salon.test', cpfCnpj: '12345678909');
    }

    private function asaasSubscriptionDto(string $id): AsaasSubscription
    {
        return new AsaasSubscription(
            id: $id,
            customer: 'cus_card_test',
            status: 'ACTIVE',
            value: 99,
            cycle: 'MONTHLY',
            nextDueDate: now()->addDays(30)->toDateString(),
            externalReference: 'pro',
            billingType: 'CREDIT_CARD',
        );
    }

    public function test_subscribe_cartao_calls_create_subscription_and_persists_ids(): void
    {
        [$org, $user] = $this->provisionOrg();
        $asaasClient = Mockery::mock(AsaasClient::class);
        $asaasClient->shouldReceive('createCustomer')->once()->andReturn($this->customerDto('cus_card_test'));
        $asaasClient->shouldReceive('createSubscription')
            ->once()
            ->with(
                'cus_card_test',
                'pro',
                9990,
                PaymentMethod::Cartao,
                Mockery::type('array'),
                Mockery::type('array'),
            )
            ->andReturn($this->asaasSubscriptionDto('sub_card_001'));
        $asaasClient->shouldNotReceive('createPixAutomaticAuthorization');

        $provider = $this->newProvider($asaasClient);

        $payload = $provider->subscribe(
            organization: $org,
            document: '11144477735',
            email: 'card@salon.test',
            actor: $user,
            method: PaymentMethod::Cartao,
            creditCard: ['holder_name' => 'TEST', 'number' => '**** **** **** 4111', 'expiry_month' => '12', 'expiry_year' => '2030', 'ccv' => '***'],
            creditCardHolderInfo: ['name' => 'TEST', 'cpfCnpj' => '11144477735', 'postalCode' => '01310100', 'addressNumber' => '100', 'phone' => '11999999999', 'email' => 'c@salon.test'],
        );

        $this->assertSame('cartao', $payload['method']);
        $this->assertSame('sub_card_001', $payload['subscription_id']);
        $this->assertSame('ACTIVE', $payload['status']);
        $this->assertNotNull($payload['next_charge_at']);
        $this->assertArrayNotHasKey('qr_code_payload', $payload);
        $this->assertArrayNotHasKey('boleto_url', $payload);

        $subscription = $org->subscriptions()->latest('id')->first();
        $this->assertSame('asaas', $subscription->provider);
        $this->assertSame('sub_card_001', $subscription->provider_subscription_id);
        $this->assertSame('cartao', $subscription->payment_method);
        $this->assertNotNull($subscription->next_charge_at);
    }

    public function test_subscribe_cartao_writes_payment_method_activated_audit(): void
    {
        [$org, $user] = $this->provisionOrg();
        $asaasClient = Mockery::mock(AsaasClient::class);
        $asaasClient->shouldReceive('createCustomer')->andReturn($this->customerDto('cus_card_audit'));
        $asaasClient->shouldReceive('createSubscription')->andReturn($this->asaasSubscriptionDto('sub_card_002'));

        $provider = $this->newProvider($asaasClient);
        $provider->subscribe($org, '11144477735', 'c@salon.test', $user, PaymentMethod::Cartao, ['token' => 'tok_xxx'], ['name' => 'X']);

        $audit = AuditLog::query()
            ->where('action', 'subscription.payment_method_activated')
            ->latest('id')
            ->first();

        $this->assertNotNull($audit);
        $this->assertSame('cartao', $audit->metadata['payment_method']);
        $this->assertSame('sub_card_002', $audit->metadata['subscription_id']);
        $this->assertSame('cus_card_audit', $audit->metadata['customer_id']);
    }

    public function test_subscribe_cartao_asaas_422_rethrows_and_does_not_persist(): void
    {
        [$org, $user] = $this->provisionOrg();
        $asaasClient = Mockery::mock(AsaasClient::class);
        $asaasClient->shouldReceive('createCustomer')->andReturn($this->customerDto('cus_card_fail'));
        $asaasClient->shouldReceive('createSubscription')
            ->once()
            ->andThrow(new AsaasValidationException('Asaas refused the card', ['ccv' => 'invalid']));
        $asaasClient->shouldNotReceive('createPixAutomaticAuthorization');

        $provider = $this->newProvider($asaasClient);

        try {
            $provider->subscribe($org, '11144477735', 'c@salon.test', $user, PaymentMethod::Cartao, ['token' => 'tok_xxx'], ['name' => 'X']);
            $this->fail('Expected AsaasValidationException to be thrown');
        } catch (AsaasValidationException $e) {
            $this->assertSame('Asaas refused the card', $e->getMessage());
        }

        $subscription = $org->subscriptions()->latest('id')->first();
        $this->assertSame('manual', $subscription->provider, 'Provider must not be flipped to asaas on failure');
        $this->assertNull($subscription->provider_subscription_id);
        $this->assertNull($subscription->payment_method);
    }

    public function test_subscribe_cartao_invalidates_resolver_cache(): void
    {
        [$org, $user] = $this->provisionOrg();
        $asaasClient = Mockery::mock(AsaasClient::class);
        $asaasClient->shouldReceive('createCustomer')->andReturn($this->customerDto('cus_card_cache'));
        $asaasClient->shouldReceive('createSubscription')->andReturn($this->asaasSubscriptionDto('sub_card_003'));

        // Prime the cache with the manual provider.
        BillingProviderResolver::for($org);
        $this->assertInstanceOf(ManualBillingProvider::class, BillingProviderResolver::for($org));

        $provider = $this->newProvider($asaasClient);
        $provider->subscribe($org, '11144477735', 'c@salon.test', $user, PaymentMethod::Cartao, ['token' => 'tok_x'], ['name' => 'X']);

        $this->assertInstanceOf(AsaasBillingProvider::class, BillingProviderResolver::for($org), 'Resolver cache must be invalidated so next call returns AsaasBillingProvider');
    }

    private function provisionOrg(): array
    {
        $org = Organization::factory()->create([
            'plan' => 'pro',
            'status' => 'trialing',
        ]);

        $user = User::factory()->create();
        $user->organizations()->attach($org, ['role' => 'admin']);
        $user->update(['current_organization_id' => $org->id]);

        Subscription::factory()->create([
            'organization_id' => $org->id,
            'plan_id' => $this->plan->id,
            'status' => 'trialing',
            'provider' => 'manual',
        ]);

        TenantManager::setCurrentTenant($org);

        return [$org, $user];
    }
}
