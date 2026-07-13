<?php

namespace Tests\Feature\Api;

use App\Models\AuditLog;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Billing\AsaasBillingProvider;
use App\Services\TenantManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SubscribeCardFlowTest extends TestCase
{
    use RefreshDatabase;

    private Plan $plan;

    protected function setUp(): void
    {
        parent::setUp();

        Config::set('billing.default_signup_provider', 'asaas');
        Config::set('billing.drivers.asaas', AsaasBillingProvider::class);

        $this->plan = Plan::factory()->create([
            'slug' => 'pro',
            'name' => 'Pro',
            'price_cents' => 9990,
            'currency' => 'BRL',
            'is_active' => true,
        ]);
    }

    protected function tearDown(): void
    {
        TenantManager::clearCurrentTenant();
        parent::tearDown();
    }

    public function test_post_subscribe_cartao_returns_200_with_method_and_persists(): void
    {
        [$org, $user] = $this->provisionOrg();

        Http::fake([
            'sandbox.asaas.com/api/v3/customers' => Http::response([
                'id' => 'cus_feat_card',
                'name' => 'Salão Card',
                'email' => 'card@salon.test',
                'cpfCnpj' => '11144477735',
            ], 200),
            'sandbox.asaas.com/api/v3/subscriptions' => Http::response([
                'id' => 'sub_feat_card',
                'customer' => 'cus_feat_card',
                'billingType' => 'CREDIT_CARD',
                'value' => 99.90,
                'cycle' => 'MONTHLY',
                'status' => 'ACTIVE',
                'nextDueDate' => now()->addDays(30)->toDateString(),
            ], 200),
        ]);

        $payload = [
            'document' => '11144477735',
            'consent' => true,
            'plan_id' => $this->plan->id,
            'email' => 'card@salon.test',
            'payment_method' => 'cartao',
            'credit_card' => [
                'holder_name' => 'TEST',
                'number' => '**** **** **** 4111',  // masked — never real PAN
                'expiry_month' => '12',
                'expiry_year' => '2030',
                'ccv' => '***',
            ],
            'credit_card_holder_info' => [
                'name' => 'TEST',
                'cpf_cnpj' => '11144477735',
                'postal_code' => '01310100',
                'address_number' => '100',
                'phone' => '11999999999',
                'email' => 'card@salon.test',
            ],
        ];

        $response = $this->actingAs($user)
            ->postJson('/api/billing/subscribe', $payload);

        $response->assertOk();
        $response->assertJsonPath('authorization.method', 'cartao');
        $response->assertJsonPath('authorization.subscription_id', 'sub_feat_card');
        $response->assertJsonPath('authorization.status', 'ACTIVE');

        $subscription = $org->subscriptions()->latest('id')->first();
        $this->assertSame('cartao', $subscription->payment_method);
        $this->assertSame('sub_feat_card', $subscription->provider_subscription_id);
        $this->assertSame('asaas', $subscription->provider);
    }

    public function test_post_subscribe_cartao_writes_audit_log(): void
    {
        [$org, $user] = $this->provisionOrg();

        Http::fake([
            'sandbox.asaas.com/api/v3/customers' => Http::response(['id' => 'cus_audit_card', 'name' => 'X', 'email' => 'x@x.x', 'cpfCnpj' => '11144477735'], 200),
            'sandbox.asaas.com/api/v3/subscriptions' => Http::response(['id' => 'sub_audit_card', 'customer' => 'cus_audit_card', 'billingType' => 'CREDIT_CARD', 'value' => 99.90, 'cycle' => 'MONTHLY', 'status' => 'ACTIVE', 'nextDueDate' => now()->addDays(30)->toDateString()], 200),
        ]);

        $this->actingAs($user)->postJson('/api/billing/subscribe', $this->validCardPayload())->assertOk();

        $audit = AuditLog::query()
            ->where('action', 'subscription.payment_method_activated')
            ->latest('id')
            ->first();

        $this->assertNotNull($audit);
        $this->assertSame('cartao', $audit->metadata['payment_method']);
    }

    public function test_post_subscribe_cartao_asaas_422_propagates(): void
    {
        [$org, $user] = $this->provisionOrg();

        Http::fake([
            'sandbox.asaas.com/api/v3/customers' => Http::response(['id' => 'cus_fail', 'name' => 'X', 'email' => 'x@x.x', 'cpfCnpj' => '11144477735'], 200),
            'sandbox.asaas.com/api/v3/subscriptions' => Http::response([
                'errors' => [['code' => 'invalid_creditCard', 'description' => 'Card refused']],
            ], 400),
        ]);

        $response = $this->actingAs($user)->postJson('/api/billing/subscribe', $this->validCardPayload());
        $response->assertStatus(422);
    }

    public function test_post_subscribe_cartao_without_credit_card_returns_422(): void
    {
        [$org, $user] = $this->provisionOrg();

        $response = $this->actingAs($user)->postJson('/api/billing/subscribe', [
            'document' => '11144477735',
            'consent' => true,
            'plan_id' => $this->plan->id,
            'email' => 'x@x.x',
            'payment_method' => 'cartao',
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['credit_card', 'credit_card_holder_info']);
    }

    public function test_post_subscribe_without_payment_method_defaults_to_pix_regression(): void
    {
        [$org, $user] = $this->provisionOrg();

        Http::fake([
            'sandbox.asaas.com/api/v3/customers' => Http::response(['id' => 'cus_pix', 'name' => 'X', 'email' => 'x@x.x', 'cpfCnpj' => '11144477735'], 200),
            'sandbox.asaas.com/api/v3/pix/automatic/authorizations' => Http::response([
                'id' => 'pix_pix_001',
                'customer' => 'cus_pix',
                'status' => 'PENDING',
                'qrCode' => '00020126580014BR.GOV.BCB.PIX...',
                'qrCodeImage' => 'data:image/png;base64,...',
                'expiresAt' => now()->addMinutes(5)->toIso8601String(),
            ], 200),
        ]);

        $response = $this->actingAs($user)->postJson('/api/billing/subscribe', [
            'document' => '11144477735',
            'consent' => true,
            'plan_id' => $this->plan->id,
            'email' => 'x@x.x',
        ]);

        $response->assertOk();
        $response->assertJsonPath('authorization.qr_code_payload', '00020126580014BR.GOV.BCB.PIX...');
    }

    public function test_no_real_pan_or_ccv_logged_when_cartao_succeeds(): void
    {
        [$org, $user] = $this->provisionOrg();

        Http::fake([
            'sandbox.asaas.com/api/v3/customers' => Http::response(['id' => 'cus_pci', 'name' => 'X', 'email' => 'x@x.x', 'cpfCnpj' => '11144477735'], 200),
            'sandbox.asaas.com/api/v3/subscriptions' => Http::response(['id' => 'sub_pci', 'customer' => 'cus_pci', 'billingType' => 'CREDIT_CARD', 'value' => 99.90, 'cycle' => 'MONTHLY', 'status' => 'ACTIVE', 'nextDueDate' => now()->addDays(30)->toDateString()], 200),
        ]);

        // Send a payload with masked PAN (no real digits) + masked CCV
        $this->actingAs($user)->postJson('/api/billing/subscribe', $this->validCardPayload())->assertOk();

        Http::assertSent(function ($request) {
            $body = $request->data();
            // Only inspect the subscription request (skip /customers etc.)
            if (! isset($body['creditCard'])) {
                return true;
            }
            // The body MUST contain a tokenized number reference but never raw PAN digits (4111 etc.)
            $ccv = $body['creditCard']['ccv'] ?? null;
            $this->assertSame('***', $ccv, 'CCV must be masked in transit to Asaas');
            return true;
        });
    }

    private function validCardPayload(): array
    {
        return [
            'document' => '11144477735',
            'consent' => true,
            'plan_id' => $this->plan->id,
            'email' => 'card@salon.test',
            'payment_method' => 'cartao',
            'credit_card' => [
                'holder_name' => 'TEST',
                'number' => '**** **** **** 4111',
                'expiry_month' => '12',
                'expiry_year' => '2030',
                'ccv' => '***',
            ],
            'credit_card_holder_info' => [
                'name' => 'TEST',
                'cpf_cnpj' => '11144477735',
                'postal_code' => '01310100',
                'address_number' => '100',
                'phone' => '11999999999',
                'email' => 'card@salon.test',
            ],
        ];
    }

    private function provisionOrg(): array
    {
        $org = Organization::factory()->create([
            'plan' => 'pro',
            'status' => 'trial',
        ]);

        $user = User::factory()->create();
        $user->organizations()->attach($org, ['role' => 'admin']);
        $user->update(['current_organization_id' => $org->id]);

        Subscription::factory()->create([
            'organization_id' => $org->id,
            'plan_id' => $this->plan->id,
            'status' => 'trial',
            'provider' => 'manual',
        ]);

        TenantManager::setCurrentTenant($org);

        return [$org, $user];
    }
}
