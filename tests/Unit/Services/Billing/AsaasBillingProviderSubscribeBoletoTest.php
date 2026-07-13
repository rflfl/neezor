<?php

namespace Tests\Unit\Services\Billing;

use App\Enums\Billing\PaymentMethod;
use App\Models\AuditLog;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Admin\AuditLogger;
use App\Services\Asaas\AsaasClient;
use App\Services\Asaas\Dto\AsaasCustomer;
use App\Services\Asaas\Dto\AsaasPayment;
use App\Services\Asaas\Dto\AsaasSubscription;
use App\Services\Billing\AsaasBillingProvider;
use App\Services\Billing\ManualBillingProvider;
use App\Services\TenantManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Mockery;
use Tests\TestCase;

class AsaasBillingProviderSubscribeBoletoTest extends TestCase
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
            'price_cents' => 4990,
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
        return new AsaasCustomer(id: $id, name: 'Salão Boleto', email: 'b@salon.test', cpfCnpj: '12345678909');
    }

    private function asaasSubscriptionDto(string $id): AsaasSubscription
    {
        return new AsaasSubscription(
            id: $id,
            customer: 'cus_boleto_test',
            status: 'ACTIVE',
            value: 49,
            cycle: 'MONTHLY',
            nextDueDate: now()->addDays(30)->toDateString(),
            externalReference: 'basic',
            billingType: 'BOLETO',
        );
    }

    private function boletoPaymentDto(string $id): AsaasPayment
    {
        return new AsaasPayment(
            id: $id,
            subscription: 'sub_boleto_001',
            customer: 'cus_boleto_test',
            status: 'PENDING',
            value: 49.90,
            billingType: 'BOLETO',
            dueDate: now()->addDays(3)->toDateString(),
            paymentDate: null,
            refusalReason: null,
            externalReference: 'basic',
            bankSlipUrl: 'https://sandbox.asaas.com/b/123',
            identificationField: '23793.39128 60082.000023 47000.123405 1 84300000049000',
        );
    }

    public function test_subscribe_boleto_calls_create_subscription_and_persists_ids(): void
    {
        [$org, $user] = $this->provisionOrg();
        $asaasClient = Mockery::mock(AsaasClient::class);
        $asaasClient->shouldReceive('createCustomer')->once()->andReturn($this->customerDto('cus_boleto_test'));
        $asaasClient->shouldReceive('createSubscription')
            ->once()
            ->with('cus_boleto_test', 'basic', 4990, PaymentMethod::Boleto)
            ->andReturn($this->asaasSubscriptionDto('sub_boleto_001'));
        $asaasClient->shouldReceive('listPayments')
            ->once()
            ->with('sub_boleto_001', Mockery::any())
            ->andReturn([$this->boletoPaymentDto('pay_boleto_001')]);
        $asaasClient->shouldNotReceive('createPixAutomaticAuthorization');

        $provider = $this->newProvider($asaasClient);
        $payload = $provider->subscribe(
            organization: $org,
            document: '11144477735',
            email: 'b@salon.test',
            actor: $user,
            method: PaymentMethod::Boleto,
        );

        $this->assertSame('boleto', $payload['method']);
        $this->assertSame('sub_boleto_001', $payload['subscription_id']);
        $this->assertSame('https://sandbox.asaas.com/b/123', $payload['boleto_url']);
        $this->assertStringContainsString('23793', $payload['boleto_barcode']);
        $this->assertNotNull($payload['due_date']);
        $this->assertArrayNotHasKey('qr_code_payload', $payload);

        $subscription = $org->subscriptions()->latest('id')->first();
        $this->assertSame('asaas', $subscription->provider);
        $this->assertSame('sub_boleto_001', $subscription->provider_subscription_id);
        $this->assertSame('boleto', $subscription->payment_method);
    }

    public function test_subscribe_boleto_writes_payment_method_activated_audit(): void
    {
        [$org, $user] = $this->provisionOrg();
        $asaasClient = Mockery::mock(AsaasClient::class);
        $asaasClient->shouldReceive('createCustomer')->andReturn($this->customerDto('cus_boleto_audit'));
        $asaasClient->shouldReceive('createSubscription')->andReturn($this->asaasSubscriptionDto('sub_boleto_002'));
        $asaasClient->shouldReceive('listPayments')->andReturn([$this->boletoPaymentDto('pay_boleto_002')]);

        $provider = $this->newProvider($asaasClient);
        $provider->subscribe($org, '11144477735', 'b@salon.test', $user, PaymentMethod::Boleto);

        $audit = AuditLog::query()
            ->where('action', 'subscription.payment_method_activated')
            ->latest('id')
            ->first();

        $this->assertNotNull($audit);
        $this->assertSame('boleto', $audit->metadata['payment_method']);
        $this->assertSame('sub_boleto_002', $audit->metadata['subscription_id']);
        $this->assertSame('pay_boleto_002', $audit->metadata['payment_id']);
    }

    public function test_subscribe_boleto_handles_no_payments_yet(): void
    {
        [$org, $user] = $this->provisionOrg();
        $asaasClient = Mockery::mock(AsaasClient::class);
        $asaasClient->shouldReceive('createCustomer')->andReturn($this->customerDto('cus_boleto_empty'));
        $asaasClient->shouldReceive('createSubscription')->andReturn($this->asaasSubscriptionDto('sub_boleto_003'));
        $asaasClient->shouldReceive('listPayments')->andReturn([]);

        $provider = $this->newProvider($asaasClient);
        $payload = $provider->subscribe($org, '11144477735', 'b@salon.test', $user, PaymentMethod::Boleto);

        $this->assertSame('boleto', $payload['method']);
        $this->assertNull($payload['boleto_url']);
        $this->assertNull($payload['boleto_barcode']);
    }

    private function provisionOrg(): array
    {
        $org = Organization::factory()->create([
            'plan' => 'basic',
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
