<?php

namespace Tests\Unit\Services\Billing;

use App\Exceptions\Billing\CardResumeNotSupportedException;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\Subscription;
use App\Services\Admin\AuditLogger;
use App\Services\Asaas\AsaasClient;
use App\Services\Asaas\Dto\AsaasPixAuthorization;
use App\Services\Asaas\Dto\AsaasSubscription;
use App\Services\Billing\AsaasBillingProvider;
use App\Services\Billing\ManualBillingProvider;
use App\Services\TenantManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Mockery;
use Tests\TestCase;

class AsaasBillingProviderResumeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Config::set('billing.drivers', [
            'manual' => ManualBillingProvider::class,
            'asaas' => AsaasBillingProvider::class,
        ]);

        TenantManager::clearCurrentTenant();
    }

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    public function test_resume_throws_card_resume_not_supported_for_cartao_subscription(): void
    {
        $org = Organization::factory()->create(['status' => 'suspended', 'provider_customer_id' => 'cus_1']);
        $plan = Plan::factory()->create(['slug' => 'basic', 'price_cents' => 7900, 'is_active' => true]);
        Subscription::factory()->create([
            'organization_id' => $org->id,
            'plan_id' => $plan->id,
            'status' => 'suspended',
            'provider' => 'asaas',
            'provider_subscription_id' => 'sub_old_123',
            'payment_method' => 'cartao',
        ]);

        $asaasClient = Mockery::mock(AsaasClient::class);
        $asaasClient->shouldNotReceive('createSubscription');
        $asaasClient->shouldNotReceive('createPixAutomaticAuthorization');

        $provider = new AsaasBillingProvider(new AuditLogger, $asaasClient);

        $this->expectException(CardResumeNotSupportedException::class);

        $provider->resume($org);
    }

    public function test_resume_recreates_pix_authorization_for_pix_automatico(): void
    {
        $org = Organization::factory()->create(['status' => 'suspended', 'provider_customer_id' => 'cus_1']);
        $plan = Plan::factory()->create(['slug' => 'basic', 'price_cents' => 7900, 'is_active' => true]);
        $subscription = Subscription::factory()->create([
            'organization_id' => $org->id,
            'plan_id' => $plan->id,
            'status' => 'suspended',
            'provider' => 'asaas',
            'asaas_pix_authorization_id' => 'pix_old_123',
            'payment_method' => 'pix_automatico',
        ]);

        $asaasClient = Mockery::mock(AsaasClient::class);
        $asaasClient->shouldReceive('createPixAutomaticAuthorization')
            ->once()
            ->with('cus_1', 'basic', 7900)
            ->andReturn(new AsaasPixAuthorization(
                id: 'pix_new_456',
                customer: 'cus_1',
                status: 'PENDING',
                qrCodePayload: '00020126...',
                qrCodeImage: 'data:image/png;base64,...',
                expiresAt: now()->addMinutes(5)->toIso8601String(),
            ));

        $provider = new AsaasBillingProvider(new AuditLogger, $asaasClient);

        $result = $provider->resume($org);

        $this->assertSame('active', $result->status);
        $this->assertSame('pix_new_456', $subscription->fresh()->asaas_pix_authorization_id);
    }

    public function test_resume_recreates_subscription_for_boleto(): void
    {
        $org = Organization::factory()->create(['status' => 'suspended', 'provider_customer_id' => 'cus_1']);
        $plan = Plan::factory()->create(['slug' => 'basic', 'price_cents' => 7900, 'is_active' => true]);
        $subscription = Subscription::factory()->create([
            'organization_id' => $org->id,
            'plan_id' => $plan->id,
            'status' => 'suspended',
            'provider' => 'asaas',
            'provider_subscription_id' => 'sub_old_123',
            'payment_method' => 'boleto',
        ]);

        $asaasClient = Mockery::mock(AsaasClient::class);
        $asaasClient->shouldReceive('createSubscription')
            ->once()
            ->with('cus_1', 'basic', 7900, \App\Enums\Billing\PaymentMethod::Boleto)
            ->andReturn(new AsaasSubscription(
                id: 'sub_new_456',
                customer: 'cus_1',
                status: 'ACTIVE',
                value: 79,
                cycle: 'MONTHLY',
                nextDueDate: null,
                externalReference: null,
            ));

        $provider = new AsaasBillingProvider(new AuditLogger, $asaasClient);

        $result = $provider->resume($org);

        $this->assertSame('active', $result->status);
        $this->assertSame('sub_new_456', $subscription->fresh()->provider_subscription_id);
    }
}
