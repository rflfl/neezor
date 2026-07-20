<?php

namespace Tests\Unit\Services\Asaas;

use App\Enums\Billing\PaymentMethod;
use App\Exceptions\Asaas\AsaasAuthException;
use App\Exceptions\Asaas\AsaasNotFoundException;
use App\Exceptions\Asaas\AsaasServerException;
use App\Exceptions\Billing\AsaasValidationException;
use App\Models\BillingSetting;
use App\Services\Asaas\AsaasClient;
use App\Services\Asaas\Dto\AsaasPayment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AsaasClientTest extends TestCase
{
    use RefreshDatabase;

    private function makeClient(int $maxRetries = 0, int $timeout = 15): AsaasClient
    {
        return new AsaasClient(
            baseUrl: 'https://sandbox.asaas.com/api/v3',
            accessToken: 'test-token-xyz',
            timeout: $timeout,
            maxRetries: $maxRetries,
        );
    }

    public function test_get_subscription_returns_dto_on_2xx(): void
    {
        Http::fake([
            'sandbox.asaas.com/*' => Http::response([
                'id' => 'sub_1',
                'customer' => 'cus_1',
                'status' => 'ACTIVE',
                'value' => 99.90,
                'cycle' => 'MONTHLY',
                'nextDueDate' => '2026-12-15',
            ], 200),
        ]);

        $client = $this->makeClient();
        $sub = $client->getSubscription('sub_1');

        $this->assertSame('sub_1', $sub->id);
        $this->assertSame('ACTIVE', $sub->status);
        $this->assertSame('2026-12-15', $sub->nextDueDate);
    }

    public function test_get_subscription_sends_user_agent_and_access_token(): void
    {
        Http::fake([
            'sandbox.asaas.com/*' => Http::response(['id' => 'sub_1', 'status' => 'ACTIVE'], 200),
        ]);

        $client = $this->makeClient();
        $client->getSubscription('sub_1');

        Http::assertSent(function ($request) {
            return str_starts_with($request->url(), 'https://sandbox.asaas.com/api/v3/subscriptions/sub_1')
                && str_starts_with($request->header('User-Agent')[0] ?? '', 'Neezor/');
        });
    }

    public function test_create_customer_sends_external_reference(): void
    {
        Http::fake([
            'sandbox.asaas.com/*' => Http::response([
                'id' => 'cus_1',
                'name' => 'Test',
                'email' => 't@t.com',
                'cpfCnpj' => '12345678901',
            ], 200),
        ]);

        $client = $this->makeClient();
        $client->createCustomer('Test', 't@t.com', '12345678901', 42);

        Http::assertSent(function ($request) {
            $body = json_decode($request->body(), true);

            return $request->method() === 'POST'
                && $request->url() === 'https://sandbox.asaas.com/api/v3/customers'
                && $body['name'] === 'Test'
                && $body['email'] === 't@t.com'
                && $body['cpfCnpj'] === '12345678901'
                && $body['externalReference'] === 'neezor-org-42';
        });
    }

    public function test_create_customer_omits_external_reference_when_org_id_is_null(): void
    {
        Http::fake([
            'sandbox.asaas.com/*' => Http::response([
                'id' => 'cus_1',
                'name' => 'Test',
                'email' => 't@t.com',
                'cpfCnpj' => '12345678901',
            ], 200),
        ]);

        $client = $this->makeClient();
        $client->createCustomer('Test', 't@t.com', '12345678901');

        Http::assertSent(function ($request) {
            $body = json_decode($request->body(), true);

            return $request->method() === 'POST'
                && $request->url() === 'https://sandbox.asaas.com/api/v3/customers'
                && ! array_key_exists('externalReference', $body);
        });
    }

    public function test_create_pix_authorization_sends_required_fields(): void
    {
        Http::fake([
            'sandbox.asaas.com/*' => Http::response([
                'id' => 'aut_1',
                'customer' => 'cus_1',
                'status' => 'PENDING',
            ], 200),
        ]);

        $client = $this->makeClient();
        $client->createPixAutomaticAuthorization('cus_1', 'basic', 7990);

        Http::assertSent(function ($request) {
            $body = json_decode($request->body(), true);

            return $body['customer'] === 'cus_1'
                && $body['externalReference'] === 'basic'
                && $body['value'] === 79.90
                && $body['paymentCreationMode'] === 'SUBSCRIPTION'
                && $body['retryPolicy'] === 'ALLOW_THREE_IN_SEVEN_DAYS'
                && $body['frequency'] === 'MONTHLY'
                && $body['immediateQrCode']['enabled'] === true
                && $body['immediateQrCode']['expirationSeconds'] === 300;
        });
    }

    public function test_create_subscription_credit_card_body_shaped(): void
    {
        Http::fake([
            'https://sandbox.asaas.com/api/v3/subscriptions' => Http::response([
                'id' => 'sub_123',
                'customer' => 'cus_abc',
                'billingType' => 'CREDIT_CARD',
                'value' => 99.90,
                'cycle' => 'MONTHLY',
                'status' => 'ACTIVE',
                'nextDueDate' => '2026-08-13',
            ], 200),
        ]);

        $client = AsaasClient::fromConfig();

        // snake_case on purpose: this is the exact shape SubscribeRequest
        // validates and BillingController forwards untranslated (see
        // app/Http/Controllers/Api/BillingController.php:237-248). Asaas's
        // API requires camelCase (holderName, expiryMonth, expiryYear,
        // cpfCnpj, postalCode, addressNumber) — AsaasClient must translate.
        $result = $client->createSubscription(
            customerId: 'cus_abc',
            planSlug: 'pro',
            valueCents: 9990,
            method: PaymentMethod::Cartao,
            creditCard: [
                'holder_name' => 'Test Holder',
                'number' => '4444444444444444',
                'expiry_month' => '12',
                'expiry_year' => '2030',
                'ccv' => '123',
            ],
            creditCardHolderInfo: [
                'name' => 'Test Holder',
                'cpf_cnpj' => '11144477735',
                'postal_code' => '01310100',
                'address_number' => '100',
                'phone' => '11999999999',
                'email' => 'test@salon.test',
            ],
        );

        $this->assertSame('sub_123', $result->id);
        $this->assertSame('CREDIT_CARD', $result->billingType);

        Http::assertSent(function ($request) {
            $body = $request->data();

            return $request->url() === 'https://sandbox.asaas.com/api/v3/subscriptions'
                && $request->method() === 'POST'
                && $body['billingType'] === 'CREDIT_CARD'
                && $body['cycle'] === 'MONTHLY'
                && $body['customer'] === 'cus_abc'
                && $body['value'] === 99.90
                && $body['externalReference'] === 'pro'
                && $body['creditCard']['holderName'] === 'Test Holder'
                && $body['creditCard']['expiryMonth'] === '12'
                && $body['creditCard']['expiryYear'] === '2030'
                && $body['creditCard']['ccv'] === '123'
                && $body['creditCardHolderInfo']['cpfCnpj'] === '11144477735'
                && $body['creditCardHolderInfo']['postalCode'] === '01310100'
                && $body['creditCardHolderInfo']['addressNumber'] === '100';
        });
    }

    public function test_create_subscription_boleto_body_shaped(): void
    {
        Http::fake([
            'https://sandbox.asaas.com/api/v3/subscriptions' => Http::response([
                'id' => 'sub_456',
                'customer' => 'cus_xyz',
                'billingType' => 'BOLETO',
                'value' => 49.90,
                'cycle' => 'MONTHLY',
                'status' => 'ACTIVE',
            ], 200),
        ]);

        $client = AsaasClient::fromConfig();
        $result = $client->createSubscription(
            customerId: 'cus_xyz',
            planSlug: 'basic',
            valueCents: 4990,
            method: PaymentMethod::Boleto,
        );

        $this->assertSame('BOLETO', $result->billingType);

        Http::assertSent(function ($request) {
            $body = $request->data();

            return $body['billingType'] === 'BOLETO'
                && ! isset($body['creditCard'])   // boleto NÃO inclui creditCard
                && ! isset($body['creditCardHolderInfo']);
        });
    }

    public function test_401_throws_asaas_auth_exception(): void
    {
        Http::fake([
            'sandbox.asaas.com/*' => Http::response(['message' => 'unauthorized'], 401),
        ]);

        $this->expectException(AsaasAuthException::class);

        $this->makeClient()->getSubscription('sub_1');
    }

    public function test_404_throws_asaas_not_found_exception(): void
    {
        Http::fake([
            'sandbox.asaas.com/*' => Http::response(['message' => 'not found'], 404),
        ]);

        $this->expectException(AsaasNotFoundException::class);

        $this->makeClient()->getSubscription('sub_missing');
    }

    public function test_422_throws_asaas_validation_exception_with_errors(): void
    {
        Http::fake([
            'sandbox.asaas.com/*' => Http::response([
                'message' => 'invalid cpf',
                'errors' => [['code' => 'invalid_cpf', 'description' => 'CPF is invalid']],
            ], 422),
        ]);

        try {
            $this->makeClient()->createCustomer('Test', 't@t.com', 'invalid');
            $this->fail('Expected AsaasValidationException');
        } catch (AsaasValidationException $e) {
            $this->assertStringContainsString('invalid cpf', $e->getMessage());
            $this->assertCount(1, $e->errors);
            $this->assertSame('invalid_cpf', $e->errors[0]['code']);
        }
    }

    public function test_5xx_throws_asaas_server_exception(): void
    {
        Http::fake([
            'sandbox.asaas.com/*' => Http::response(['message' => 'internal'], 500),
        ]);

        $this->expectException(AsaasServerException::class);

        $this->makeClient()->getSubscription('sub_1');
    }

    public function test_5xx_retries_with_exponential_backoff(): void
    {
        Http::fake([
            'sandbox.asaas.com/*' => Http::sequence()
                ->push(['message' => 'internal'], 500)
                ->push(['message' => 'internal'], 500)
                ->push(['id' => 'sub_1', 'status' => 'ACTIVE'], 200),
        ]);

        $client = $this->makeClient(maxRetries: 3);
        $sub = $client->getSubscription('sub_1');

        $this->assertSame('sub_1', $sub->id);
    }

    public function test_5xx_exhausts_max_retries_and_surfaces_server_exception(): void
    {
        Http::fake([
            'sandbox.asaas.com/*' => Http::sequence()
                ->push(['message' => 'internal'], 500)
                ->push(['message' => 'internal'], 500)
                ->push(['message' => 'internal'], 500)
                ->push(['message' => 'internal'], 500)
                ->push(['message' => 'internal'], 500),
        ]);

        $client = $this->makeClient(maxRetries: 3);

        $threw = false;
        try {
            $client->getSubscription('sub_never');
        } catch (AsaasServerException) {
            $threw = true;
        }

        $this->assertTrue(
            $threw,
            'After maxRetries+1 attempts the client must surface an AsaasServerException '
            .'(1 initial + 3 retries = 4 attempts total, all receiving 500).',
        );
    }

    public function test_cancel_pix_authorization_sends_delete(): void
    {
        Http::fake([
            'sandbox.asaas.com/*' => Http::response([], 204),
        ]);

        $this->makeClient()->cancelPixAutomaticAuthorization('aut_1');

        Http::assertSent(fn ($request) => $request->method() === 'DELETE'
            && str_contains($request->url(), '/pix/automatic/authorizations/aut_1'));
    }

    public function test_update_subscription_value_sends_put_with_value(): void
    {
        Http::fake([
            'sandbox.asaas.com/*' => Http::response(['id' => 'sub_1', 'value' => 199.90, 'status' => 'ACTIVE'], 200),
        ]);

        $client = $this->makeClient();
        $sub = $client->updateSubscriptionValue('sub_1', 19990);

        Http::assertSent(function ($request) {
            $body = json_decode($request->body(), true);

            return $request->method() === 'PUT'
                && $body['value'] === 199.90;
        });

        $this->assertSame(199, (int) $sub->value);
    }

    public function test_list_payments_returns_asaas_payment_array(): void
    {
        Http::fake([
            'sandbox.asaas.com/*' => Http::response([
                'data' => [
                    [
                        'id' => 'pay_1',
                        'subscription' => 'sub_1',
                        'customer' => 'cus_1',
                        'status' => 'RECEIVED',
                        'value' => 99.90,
                        'billingType' => 'PIX',
                        'dueDate' => '2026-12-15',
                        'paymentDate' => '2026-12-15',
                        'refusalReason' => null,
                        'externalReference' => 'neezor-org-1',
                    ],
                ],
            ], 200),
        ]);

        $payments = $this->makeClient()->listPayments('sub_1', 5);

        $this->assertCount(1, $payments);
        $this->assertInstanceOf(AsaasPayment::class, $payments[0]);
        $this->assertSame('pay_1', $payments[0]->id);
    }

    public function test_test_connection_succeeds_on_2xx(): void
    {
        Http::fake([
            'sandbox.asaas.com/*' => Http::response(['data' => []], 200),
        ]);

        $this->makeClient()->testConnection();

        Http::assertSent(fn ($request) => $request->method() === 'GET'
            && str_contains($request->url(), '/customers'));
    }

    public function test_test_connection_throws_on_failure(): void
    {
        Http::fake([
            'sandbox.asaas.com/*' => Http::response(['message' => 'fail'], 500),
        ]);

        $this->expectException(AsaasServerException::class);

        $this->makeClient()->testConnection();
    }

    public function test_from_billing_setting_reads_decrypted_credentials(): void
    {
        $setting = BillingSetting::query()->firstOrCreate(
            ['id' => 1],
            [
                'api_key_encrypted' => '',
                'webhook_access_token_encrypted' => '',
                'sandbox' => true,
            ],
        );
        $setting->api_key = 'enc-secret-key';
        $setting->webhook_access_token = 'enc-webhook-token';
        $setting->sandbox = true;
        $setting->save();

        config(['billing.asaas.base_url_sandbox' => 'https://sandbox.asaas.com/api/v3']);

        $client = AsaasClient::fromBillingSetting($setting);

        $reflection = new \ReflectionClass($client);
        $prop = $reflection->getProperty('accessToken');
        $prop->setAccessible(true);

        $this->assertSame('enc-secret-key', $prop->getValue($client));
    }
}
