<?php

namespace Tests\Integration;

use App\Exceptions\Asaas\AsaasAuthException;
use App\Exceptions\Asaas\AsaasNotFoundException;
use App\Services\Asaas\AsaasClient;
use App\Services\Asaas\Dto\AsaasCustomer;
use App\Services\Asaas\Dto\AsaasSubscription;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/**
 * Integration tests against the real Asaas sandbox API.
 *
 * READ-ONLY by design: this test only issues GET requests to verify
 * authentication, DTO mapping, and error handling. It NEVER creates,
 * updates, or deletes customers/subscriptions/payments.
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
}
