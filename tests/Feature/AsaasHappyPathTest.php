<?php

namespace Tests\Feature;

use App\Models\AsaasWebhookEvent;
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
use App\Services\TenantManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Str;
use Tests\TestCase;

class AsaasHappyPathTest extends TestCase
{
    use RefreshDatabase;

    private const WEBHOOK_TOKEN = 'wh_test_token_abc123';

    private Plan $plan;

    protected function setUp(): void
    {
        parent::setUp();

        Config::set('billing.default_signup_provider', 'asaas');
        Config::set('billing.drivers.asaas', AsaasBillingProvider::class);
        Config::set('billing.asaas.webhook_access_token', self::WEBHOOK_TOKEN);

        $this->plan = Plan::factory()->create([
            'slug' => 'basic',
            'name' => 'Basic',
            'price_cents' => 7900,
            'currency' => 'BRL',
            'is_active' => true,
        ]);
    }

    protected function tearDown(): void
    {
        TenantManager::clearCurrentTenant();
        \Mockery::close();
        parent::tearDown();
    }

    private function provisionOrgWithTrialSubscription(): array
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

    private function provisionOrgWithAsaasSubscription(string $status = 'active'): array
    {
        $org = Organization::factory()->create([
            'plan' => 'basic',
            'status' => $status === 'trialing' ? 'trialing' : 'active',
            'provider_customer_id' => 'cus_'.Str::random(8),
        ]);

        $user = User::factory()->create();
        $user->organizations()->attach($org, ['role' => 'admin']);
        $user->update(['current_organization_id' => $org->id]);

        Subscription::factory()->create([
            'organization_id' => $org->id,
            'plan_id' => $this->plan->id,
            'status' => $status,
            'provider' => 'asaas',
            'provider_subscription_id' => 'sub_'.Str::random(8),
        ]);

        TenantManager::setCurrentTenant($org);

        return [$org, $user];
    }

    public function test_full_subscribe_happy_path(): void
    {
        [$org, $user] = $this->provisionOrgWithTrialSubscription();

        $asaasClient = \Mockery::mock(AsaasClient::class);

        $asaasClient->shouldReceive('createCustomer')
            ->once()
            ->andReturn(new AsaasCustomer(
                id: 'cus_happy_001',
                name: $org->name,
                email: $user->email,
                cpfCnpj: '12345678909',
            ));

        $asaasClient->shouldReceive('createPixAutomaticAuthorization')
            ->once()
            ->with('cus_happy_001', 'basic', 7900)
            ->andReturn(new AsaasPixAuthorization(
                id: 'pix_happy_001',
                customer: 'cus_happy_001',
                status: 'PENDING',
                qrCodePayload: '00020126580014BR.GOV.BCB.PIX...',
                qrCodeImage: 'data:image/png;base64,abc123==',
                expiresAt: now()->addMinutes(5)->toIso8601String(),
            ));

        $this->app->instance(AsaasClient::class, $asaasClient);

        $provider = new AsaasBillingProvider(
            app(AuditLogger::class),
            $asaasClient,
        );

        $payload = $provider->subscribe($org, '12345678909', $user->email, $user);

        $this->assertSame('pix_happy_001', $payload['id']);
        $this->assertNotEmpty($payload['qr_code_payload']);
        $this->assertNotEmpty($payload['qr_code_image']);

        $org->refresh();
        $this->assertSame('cus_happy_001', $org->provider_customer_id);
        $this->assertSame('12345678909', $org->billing_document);

        $subscription = Subscription::where('organization_id', $org->id)->first();
        $this->assertSame('asaas', $subscription->provider);
        $this->assertSame('pix_happy_001', $subscription->asaas_pix_authorization_id);
    }

    public function test_authorization_status_polling_returns_awaiting_then_authorized(): void
    {
        [$org] = $this->provisionOrgWithTrialSubscription();

        $subscription = Subscription::where('organization_id', $org->id)->first();
        $subscription->update([
            'provider' => 'asaas',
        ]);

        $asaasClient = \Mockery::mock(AsaasClient::class);
        $this->app->instance(AsaasClient::class, $asaasClient);

        $provider = new AsaasBillingProvider(
            app(AuditLogger::class),
            $asaasClient,
        );

        $status = $provider->getAuthorizationStatus($org);
        $this->assertSame('awaiting_authorization', $status);

        $subscription->update([
            'status' => 'active',
            'asaas_pix_authorization_id' => 'pix_authorized_001',
        ]);

        $status = $provider->getAuthorizationStatus($org);
        $this->assertSame('authorized', $status);
    }

    public function test_webhook_activation_transitions_trialing_to_active(): void
    {
        [$org] = $this->provisionOrgWithTrialSubscription();

        $subscription = Subscription::where('organization_id', $org->id)->first();
        $subscription->update([
            'provider' => 'asaas',
            'provider_subscription_id' => 'sub_activating_001',
            'asaas_pix_authorization_id' => 'pix_activating_001',
        ]);

        $payload = [
            'event' => 'PIX_AUTOMATIC_RECURRING_AUTHORIZATION_ACTIVATED',
            'id' => 'evt_'.Str::random(16),
            'customer' => $org->provider_customer_id,
            'subscription' => 'sub_activating_001',
            'authorization' => [
                'id' => 'pix_new_001',
                'activatedDate' => now()->toDateString(),
            ],
        ];

        $response = $this->postJson('/api/webhooks/asaas', $payload, [
            'asaas-access-token' => self::WEBHOOK_TOKEN,
        ]);

        $response->assertOk();

        $subscription->refresh();
        $this->assertSame('active', $subscription->status);
        $this->assertSame('pix_new_001', $subscription->asaas_pix_authorization_id);
    }

    public function test_webhook_payment_received_updates_last_charge_at(): void
    {
        [$org] = $this->provisionOrgWithAsaasSubscription('active');

        $subscription = Subscription::where('organization_id', $org->id)->first();
        $this->assertNull($subscription->fresh()->last_charge_at);

        $payload = [
            'event' => 'PAYMENT_RECEIVED',
            'id' => 'evt_'.Str::random(16),
            'customer' => $org->provider_customer_id,
            'subscription' => $subscription->provider_subscription_id,
            'payment' => [
                'id' => 'pay_001',
                'value' => 79.00,
                'status' => 'RECEIVED',
            ],
        ];

        $response = $this->postJson('/api/webhooks/asaas', $payload, [
            'asaas-access-token' => self::WEBHOOK_TOKEN,
        ]);

        $response->assertOk();

        $subscription->refresh();
        $this->assertNotNull($subscription->last_charge_at);
    }

    public function test_snapshot_returns_masked_document_for_asaas_org(): void
    {
        [$org, $user] = $this->provisionOrgWithAsaasSubscription('active');

        $org->update([
            'billing_document' => '12345678909',
        ]);

        $subscription = Subscription::where('organization_id', $org->id)->first();
        $subscription->update([
            'current_period_end' => now()->addMonth(),
        ]);

        $response = $this->actingAs($user)->getJson('/api/billing/snapshot');

        $response->assertOk();

        $paymentMethod = $response->json('payment_method');
        $this->assertSame('asaas', $paymentMethod['provider']);
        $this->assertSame('active', $paymentMethod['status']);
        $this->assertSame('***.456.789-09', $paymentMethod['document_masked']);
        $this->assertNotNull($paymentMethod['next_charge_at']);
        $this->assertSame(7900, $paymentMethod['next_charge_cents']);
    }

    public function test_snapshot_returns_null_masked_document_when_not_set(): void
    {
        [$org, $user] = $this->provisionOrgWithAsaasSubscription('active');

        $subscription = Subscription::where('organization_id', $org->id)->first();
        $subscription->update([
            'current_period_end' => now()->addMonth(),
        ]);

        $response = $this->actingAs($user)->getJson('/api/billing/snapshot');

        $response->assertOk();

        $paymentMethod = $response->json('payment_method');
        $this->assertNull($paymentMethod['document_masked']);
    }

    public function test_cnpj_masked_correctly(): void
    {
        [$org, $user] = $this->provisionOrgWithAsaasSubscription('active');

        $org->update([
            'billing_document' => '12345678000195',
        ]);

        $subscription = Subscription::where('organization_id', $org->id)->first();
        $subscription->update([
            'current_period_end' => now()->addMonth(),
        ]);

        $response = $this->actingAs($user)->getJson('/api/billing/snapshot');

        $response->assertOk();

        $paymentMethod = $response->json('payment_method');
        $this->assertSame('**.345.678/0001-95', $paymentMethod['document_masked']);
    }

    public function test_subscribe_persists_billing_document_on_org(): void
    {
        [$org] = $this->provisionOrgWithTrialSubscription();

        $this->assertNull($org->fresh()->billing_document);

        $asaasClient = \Mockery::mock(AsaasClient::class);
        $asaasClient->shouldReceive('createCustomer')
            ->once()
            ->andReturn(new AsaasCustomer(
                id: 'cus_doc_001',
                name: $org->name,
                email: 'test@test.com',
                cpfCnpj: '98765432100',
            ));
        $asaasClient->shouldReceive('createPixAutomaticAuthorization')
            ->once()
            ->andReturn(new AsaasPixAuthorization(
                id: 'pix_doc_001',
                customer: 'cus_doc_001',
                status: 'PENDING',
                qrCodePayload: '00020126580014...',
                qrCodeImage: 'data:image/png;base64,...',
                expiresAt: now()->addMinutes(5)->toIso8601String(),
            ));

        $this->app->instance(AsaasClient::class, $asaasClient);

        $provider = new AsaasBillingProvider(
            app(AuditLogger::class),
            $asaasClient,
        );

        $provider->subscribe($org, '98765432100', 'test@test.com');

        $this->assertSame('98765432100', $org->fresh()->billing_document);
    }

    public function test_document_already_set_not_overwritten_on_second_subscribe(): void
    {
        [$org] = $this->provisionOrgWithTrialSubscription();

        $org->update([
            'provider_customer_id' => 'cus_existing_001',
            'billing_document' => '11122233344',
        ]);

        $asaasClient = \Mockery::mock(AsaasClient::class);
        $asaasClient->shouldNotReceive('createCustomer');
        $asaasClient->shouldReceive('createPixAutomaticAuthorization')
            ->once()
            ->andReturn(new AsaasPixAuthorization(
                id: 'pix_second_001',
                customer: 'cus_existing_001',
                status: 'PENDING',
                qrCodePayload: '00020126580014...',
                qrCodeImage: 'data:image/png;base64,...',
                expiresAt: now()->addMinutes(5)->toIso8601String(),
            ));

        $this->app->instance(AsaasClient::class, $asaasClient);

        $provider = new AsaasBillingProvider(
            app(AuditLogger::class),
            $asaasClient,
        );

        $provider->subscribe($org, '11122233344', 'test@test.com');

        $this->assertSame('11122233344', $org->fresh()->billing_document);
    }

    public function test_webhook_idempotency_rejects_duplicate_event(): void
    {
        [$org] = $this->provisionOrgWithAsaasSubscription('active');

        $subscription = Subscription::where('organization_id', $org->id)->first();

        $eventId = 'evt_'.Str::random(16);

        $payload = [
            'event' => 'PAYMENT_RECEIVED',
            'id' => $eventId,
            'customer' => $org->provider_customer_id,
            'subscription' => $subscription->provider_subscription_id,
            'payment' => [
                'id' => 'pay_idem_001',
                'value' => 79.00,
                'status' => 'RECEIVED',
            ],
        ];

        $response1 = $this->postJson('/api/webhooks/asaas', $payload, [
            'asaas-access-token' => self::WEBHOOK_TOKEN,
        ]);
        $response1->assertOk();

        $response2 = $this->postJson('/api/webhooks/asaas', $payload, [
            'asaas-access-token' => self::WEBHOOK_TOKEN,
        ]);
        $response2->assertOk();

        $this->assertSame(1, AsaasWebhookEvent::where('asaas_event_id', $eventId)->count());
    }

    public function test_audit_log_recorded_on_subscribe(): void
    {
        [$org, $user] = $this->provisionOrgWithTrialSubscription();

        $asaasClient = \Mockery::mock(AsaasClient::class);
        $asaasClient->shouldReceive('createCustomer')
            ->once()
            ->andReturn(new AsaasCustomer(
                id: 'cus_audit_001',
                name: $org->name,
                email: $user->email,
                cpfCnpj: '12345678909',
            ));
        $asaasClient->shouldReceive('createPixAutomaticAuthorization')
            ->once()
            ->andReturn(new AsaasPixAuthorization(
                id: 'pix_audit_001',
                customer: 'cus_audit_001',
                status: 'PENDING',
                qrCodePayload: '00020126580014...',
                qrCodeImage: 'data:image/png;base64,...',
                expiresAt: now()->addMinutes(5)->toIso8601String(),
            ));

        $this->app->instance(AsaasClient::class, $asaasClient);

        $provider = new AsaasBillingProvider(
            app(AuditLogger::class),
            $asaasClient,
        );

        $provider->subscribe($org, '12345678909', $user->email, $user);

        $log = AuditLog::where('action', 'subscription.pix_authorization_requested')
            ->where('target_type', Organization::class)
            ->where('target_id', $org->id)
            ->first();

        $this->assertNotNull($log);
        $this->assertSame($user->id, $log->actor_id);
        $this->assertSame('asaas', $log->metadata['provider']);
        $this->assertSame('cus_audit_001', $log->metadata['customer_id']);
    }
}
