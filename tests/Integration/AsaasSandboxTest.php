<?php

namespace Tests\Integration;

use App\Enums\Billing\PaymentMethod;
use App\Exceptions\Asaas\AsaasAuthException;
use App\Exceptions\Asaas\AsaasNotFoundException;
use App\Services\Asaas\AsaasClient;
use App\Services\Asaas\Dto\AsaasCustomer;
use App\Services\Asaas\Dto\AsaasSubscription;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;
use Throwable;

/**
 * Integration tests against the real Asaas sandbox API.
 *
 * Mostly read-only (GET requests to verify authentication, DTO mapping,
 * and error handling). A few tests below exercise write paths
 * (createCustomer, createSubscription for Pix/Boleto) to catch Asaas API
 * contract drift that mocked unit tests can't — each one cleans up the
 * resource it creates in a `finally` block, even on assertion failure, so
 * repeated runs never accumulate sandbox residue. Credit card
 * (`PaymentMethod::Cartao`) write-path coverage is intentionally NOT
 * included here yet — see ASAAS-HARD-02/03 in
 * `.specs/features/asaas-integration-hardening/spec.md` (the client-side
 * tokenization SDK assumption is under review).
 *
 * The tests are auto-skipped when sandbox credentials are not configured
 * (CI without secrets, fresh checkout without .env). To run locally:
 *
 *   1. Set ASAAS_API_KEY=<sandbox-key> in .env
 *   2. Set ASAAS_SANDBOX=true in .env
 *   3. php artisan test --group=asaas-sandbox
 *
 * Sandbox signup: https://www.asaas.com/ (use the sandbox account).
 */
#[Group('asaas-sandbox')]
class AsaasSandboxTest extends TestCase
{
    private const SANDBOX_BASE = 'https://sandbox.asaas.com/api/v3';

    protected function setUp(): void
    {
        parent::setUp();

        if (! $this->shouldRun()) {
            $this->markTestSkipped(
                'Asaas sandbox integration tests require ASAAS_API_KEY and ASAAS_SANDBOX=true. '
                .'Set both in .env to run. Skipping to keep CI fast and offline-safe.'
            );
        }
    }

    private function shouldRun(): bool
    {
        $apiKey = (string) config('billing.asaas.api_key', '');
        $sandbox = (bool) config('billing.asaas.sandbox', false);

        return $sandbox && $apiKey !== '';
    }

    private function client(): AsaasClient
    {
        // Real client (no Mockery) — uses sandbox URL from config.
        return AsaasClient::fromConfig();
    }

    public function test_sandbox_authentication_succeeds(): void
    {
        // GET /customers?limit=1 — proves the API key is valid.
        // We do NOT assert on the customer list; the request itself is the test.
        $client = $this->client();

        // testConnection() issues GET /customers?limit=1 and accepts 2xx/3xx.
        $client->testConnection();

        $this->assertTrue(true, 'Asaas sandbox authenticated successfully (GET /customers)');
    }

    public function test_sandbox_list_customers_returns_dto_array(): void
    {
        // Direct HTTP call to validate DTO mapping. limit=5 keeps the payload small.
        $response = \Illuminate\Support\Facades\Http::withHeaders([
            'access_token' => (string) config('billing.asaas.api_key'),
            'User-Agent' => 'Neezor/'.config('app.version', '0.1.0'),
        ])->acceptJson()->get(self::SANDBOX_BASE.'/customers', ['limit' => 5]);

        $this->assertTrue($response->successful(), 'GET /customers?limit=5 must return 2xx (got '.$response->status().')');

        $body = $response->json();
        $this->assertIsArray($body);
        $this->assertArrayHasKey('data', $body, 'Asaas wraps lists in { data: [...] }');

        // If there are customers in the sandbox, validate the DTO can map them.
        // Note: AsaasCustomer DTO has only id/name/email/cpfCnpj — we don't assert on
        // externalReference here (DTO doesn't expose it yet).
        if (count($body['data']) > 0) {
            $customer = AsaasCustomer::fromArray($body['data'][0]);
            $this->assertNotEmpty($customer->id);
            $this->assertNotEmpty($customer->name);
            $this->assertNotEmpty($customer->email);
            $this->assertNotEmpty($customer->cpfCnpj);
        }
    }

    public function test_sandbox_get_unknown_subscription_throws_not_found(): void
    {
        // GET /subscriptions/{id} with a fake ID — validates 404 → AsaasNotFoundException.
        $this->expectException(AsaasNotFoundException::class);

        $this->client()->getSubscription('sub_nonexistent_'.uniqid('', true));
    }

    public function test_sandbox_get_unknown_subscription_with_invalid_token_throws_auth(): void
    {
        // GET /subscriptions/{id} with INVALID api key — validates 401 → AsaasAuthException.
        // We swap the client singleton to use a bogus token for this test only.
        $bogusClient = new AsaasClient(
            baseUrl: self::SANDBOX_BASE,
            accessToken: 'aact_invalid_'.uniqid('', true),
            timeout: 10,
            maxRetries: 0,
        );

        $this->expectException(AsaasAuthException::class);

        $bogusClient->getSubscription('sub_anything');
    }

    public function test_sandbox_list_payments_for_unknown_subscription_returns_empty(): void
    {
        // GET /payments?subscription={id} with a fake ID — Asaas returns empty data
        // (NOT 404) because payment lookups by subscription are a list query.
        $payments = $this->client()->listPayments('sub_nonexistent_'.uniqid('', true), limit: 5);

        $this->assertIsArray($payments);
        $this->assertEmpty($payments, 'Unknown subscription returns empty payment list (not 404)');
    }

    public function test_sandbox_health_check_does_not_throw(): void
    {
        // Quick "is the sandbox up?" check — useful for CI sanity, no DB calls.
        $client = $this->client();
        $client->testConnection();

        $this->expectNotToPerformAssertions();
    }

    /**
     * Delete a sandbox customer via raw HTTP (AsaasClient has no
     * deleteCustomer — the app never deletes customers in production, so
     * this stays test-only rather than adding an unused method to the
     * client).
     */
    private function deleteCustomer(string $customerId): void
    {
        Http::withHeaders([
            'access_token' => (string) config('billing.asaas.api_key'),
        ])->delete(self::SANDBOX_BASE.'/customers/'.$customerId);
    }

    public function test_sandbox_create_customer_and_clean_up(): void
    {
        $client = $this->client();
        $cpf = preg_replace('/\D/', '', fake('pt_BR')->cpf());

        $customer = $client->createCustomer(
            'Neezor Sandbox Test '.uniqid('', true),
            'sandbox-test+'.uniqid('', true).'@neezor.test',
            $cpf,
        );

        try {
            $this->assertNotEmpty($customer->id);
            $this->assertStringStartsWith('cus_', $customer->id);
        } finally {
            $this->deleteCustomer($customer->id);
        }
    }

    public function test_sandbox_create_and_cancel_pix_authorization(): void
    {
        $client = $this->client();
        $cpf = preg_replace('/\D/', '', fake('pt_BR')->cpf());

        $customer = $client->createCustomer(
            'Neezor Sandbox Pix Test '.uniqid('', true),
            'sandbox-pix+'.uniqid('', true).'@neezor.test',
            $cpf,
        );

        $authorizationId = null;

        try {
            try {
                $authorization = $client->createPixAutomaticAuthorization($customer->id, 'sandbox-plan', 7900);
            } catch (AsaasAuthException $e) {
                // Pix Automático is a feature Asaas enables per-account on request
                // (distinct from the API key auth already proven by the other
                // sandbox tests) — this sandbox account doesn't have it enabled.
                $this->markTestSkipped(
                    'Pix Automático is not enabled for this sandbox account: '.$e->getMessage()
                );
            }

            $authorizationId = $authorization->id;

            $this->assertNotEmpty($authorization->id);
            $this->assertSame($customer->id, $authorization->customer);
        } finally {
            if ($authorizationId !== null) {
                try {
                    $client->cancelPixAutomaticAuthorization($authorizationId);
                } catch (Throwable $e) {
                    fwrite(STDERR, "\n[asaas-sandbox cleanup] failed to cancel orphaned Pix authorization {$authorizationId}: {$e->getMessage()}\n");
                }
            }

            $this->deleteCustomer($customer->id);
        }
    }

    public function test_sandbox_create_and_cancel_boleto_subscription(): void
    {
        $client = $this->client();
        $cpf = preg_replace('/\D/', '', fake('pt_BR')->cpf());

        $customer = $client->createCustomer(
            'Neezor Sandbox Boleto Test '.uniqid('', true),
            'sandbox-boleto+'.uniqid('', true).'@neezor.test',
            $cpf,
        );

        $subscriptionId = null;

        try {
            $subscription = $client->createSubscription($customer->id, 'sandbox-plan', 7900, PaymentMethod::Boleto);
            $subscriptionId = $subscription->id;

            $this->assertNotEmpty($subscription->id);
            $this->assertSame($customer->id, $subscription->customer);
            $this->assertSame('BOLETO', $subscription->billingType);
        } finally {
            if ($subscriptionId !== null) {
                try {
                    $client->cancelSubscription($subscriptionId);
                } catch (Throwable $e) {
                    fwrite(STDERR, "\n[asaas-sandbox cleanup] failed to cancel orphaned subscription {$subscriptionId}: {$e->getMessage()}\n");
                }
            }

            $this->deleteCustomer($customer->id);
        }
    }
}
