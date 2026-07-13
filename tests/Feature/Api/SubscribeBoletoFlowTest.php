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

class SubscribeBoletoFlowTest extends TestCase
{
    use RefreshDatabase;

    private Plan $plan;

    protected function setUp(): void
    {
        parent::setUp();

        Config::set('billing.default_signup_provider', 'asaas');
        Config::set('billing.drivers.asaas', AsaasBillingProvider::class);

        $this->plan = Plan::factory()->create([
            'slug' => 'basic',
            'name' => 'Basic',
            'price_cents' => 4990,
            'currency' => 'BRL',
            'is_active' => true,
        ]);
    }

    protected function tearDown(): void
    {
        TenantManager::clearCurrentTenant();
        parent::tearDown();
    }

    public function test_post_subscribe_boleto_returns_200_with_method_and_persists(): void
    {
        [$org, $user] = $this->provisionOrg();

        Http::fake([
            'sandbox.asaas.com/api/v3/customers' => Http::response(['id' => 'cus_feat_boleto', 'name' => 'X', 'email' => 'x@x.x', 'cpfCnpj' => '11144477735'], 200),
            'sandbox.asaas.com/api/v3/subscriptions' => Http::response([
                'id' => 'sub_feat_boleto',
                'customer' => 'cus_feat_boleto',
                'billingType' => 'BOLETO',
                'value' => 49.90,
                'cycle' => 'MONTHLY',
                'status' => 'ACTIVE',
                'nextDueDate' => now()->addDays(30)->toDateString(),
            ], 200),
            'sandbox.asaas.com/api/v3/payments*' => Http::response([
                'data' => [[
                    'id' => 'pay_feat_boleto',
                    'customer' => 'cus_feat_boleto',
                    'subscription' => 'sub_feat_boleto',
                    'value' => 49.90,
                    'netValue' => 49.90,
                    'status' => 'PENDING',
                    'billingType' => 'BOLETO',
                    'dueDate' => now()->addDays(3)->toDateString(),
                    'bankSlipUrl' => 'https://sandbox.asaas.com/b/999',
                    'identificationField' => '23793.39128 60082.000023 47000.123405 1 84300000049000',
                ]],
            ], 200),
        ]);

        $response = $this->actingAs($user)->postJson('/api/billing/subscribe', [
            'document' => '11144477735',
            'consent' => true,
            'plan_id' => $this->plan->id,
            'email' => 'boleto@salon.test',
            'payment_method' => 'boleto',
        ]);

        $response->assertOk();
        $response->assertJsonPath('authorization.method', 'boleto');
        $response->assertJsonPath('authorization.subscription_id', 'sub_feat_boleto');
        $response->assertJsonPath('authorization.boleto_url', 'https://sandbox.asaas.com/b/999');
        $response->assertJsonPath('authorization.boleto_barcode', '23793.39128 60082.000023 47000.123405 1 84300000049000');

        $subscription = $org->subscriptions()->latest('id')->first();
        $this->assertSame('boleto', $subscription->payment_method);
        $this->assertSame('sub_feat_boleto', $subscription->provider_subscription_id);
    }

    public function test_post_subscribe_boleto_writes_audit_log(): void
    {
        [$org, $user] = $this->provisionOrg();

        Http::fake([
            'sandbox.asaas.com/api/v3/customers' => Http::response(['id' => 'cus_audit_b', 'name' => 'X', 'email' => 'x@x.x', 'cpfCnpj' => '11144477735'], 200),
            'sandbox.asaas.com/api/v3/subscriptions' => Http::response(['id' => 'sub_audit_b', 'customer' => 'cus_audit_b', 'billingType' => 'BOLETO', 'value' => 49.90, 'cycle' => 'MONTHLY', 'status' => 'ACTIVE', 'nextDueDate' => now()->addDays(30)->toDateString()], 200),
            'sandbox.asaas.com/api/v3/payments*' => Http::response(['data' => [['id' => 'pay_audit_b', 'customer' => 'cus_audit_b', 'subscription' => 'sub_audit_b', 'value' => 49.90, 'netValue' => 49.90, 'status' => 'PENDING', 'billingType' => 'BOLETO', 'dueDate' => now()->addDays(3)->toDateString()]]], 200),
        ]);

        $this->actingAs($user)->postJson('/api/billing/subscribe', [
            'document' => '11144477735',
            'consent' => true,
            'plan_id' => $this->plan->id,
            'email' => 'b@salon.test',
            'payment_method' => 'boleto',
        ])->assertOk();

        $audit = AuditLog::query()
            ->where('action', 'subscription.payment_method_activated')
            ->latest('id')
            ->first();

        $this->assertNotNull($audit);
        $this->assertSame('boleto', $audit->metadata['payment_method']);
    }

    public function test_post_subscribe_boleto_does_not_require_card(): void
    {
        [$org, $user] = $this->provisionOrg();

        Http::fake([
            'sandbox.asaas.com/api/v3/customers' => Http::response(['id' => 'cus_nocard', 'name' => 'X', 'email' => 'x@x.x', 'cpfCnpj' => '11144477735'], 200),
            'sandbox.asaas.com/api/v3/subscriptions' => Http::response(['id' => 'sub_nocard', 'customer' => 'cus_nocard', 'billingType' => 'BOLETO', 'value' => 49.90, 'cycle' => 'MONTHLY', 'status' => 'ACTIVE', 'nextDueDate' => now()->addDays(30)->toDateString()], 200),
            'sandbox.asaas.com/api/v3/payments*' => Http::response(['data' => []], 200),
        ]);

        $response = $this->actingAs($user)->postJson('/api/billing/subscribe', [
            'document' => '11144477735',
            'consent' => true,
            'plan_id' => $this->plan->id,
            'email' => 'b@salon.test',
            'payment_method' => 'boleto',
        ]);

        $response->assertOk();
        // Boleto sem card não deve falhar a validação
        $response->assertJsonMissingValidationErrors(['credit_card']);
    }

    public function test_post_subscribe_boleto_rejects_invalid_payment_method(): void
    {
        [$org, $user] = $this->provisionOrg();

        $response = $this->actingAs($user)->postJson('/api/billing/subscribe', [
            'document' => '11144477735',
            'consent' => true,
            'plan_id' => $this->plan->id,
            'email' => 'x@x.x',
            'payment_method' => 'invalid_method',
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['payment_method']);
    }

    public function test_post_subscribe_manual_tenant_continues_to_422_regression(): void
    {
        // Force a manual tenant: no AsaasBillingProvider available.
        Config::set('billing.drivers.asaas', null);
        Config::set('billing.default', 'manual');

        $org = Organization::factory()->create([
            'plan' => 'basic',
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

        // The subscribe flow in BillingController always calls resolveAsaasProvider()
        // — a manual tenant gets 422 (the manual provider's subscribe throws).
        $response = $this->actingAs($user)->postJson('/api/billing/subscribe', [
            'document' => '11144477735',
            'consent' => true,
            'plan_id' => $this->plan->id,
            'email' => 'm@salon.test',
            'payment_method' => 'cartao',
        ]);

        $response->assertStatus(422);
    }

    private function provisionOrg(): array
    {
        $org = Organization::factory()->create([
            'plan' => 'basic',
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
