<?php

namespace App\Services\Asaas;

use App\Enums\Billing\PaymentMethod;
use App\Exceptions\Asaas\AsaasAuthException;
use App\Exceptions\Asaas\AsaasNotFoundException;
use App\Exceptions\Asaas\AsaasServerException;
use App\Exceptions\Billing\AsaasValidationException;
use App\Models\BillingSetting;
use App\Services\Asaas\Dto\AsaasCustomer;
use App\Services\Asaas\Dto\AsaasPayment;
use App\Services\Asaas\Dto\AsaasPixAuthorization;
use App\Services\Asaas\Dto\AsaasSubscription;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

class AsaasClient
{
    public function __construct(
        private readonly string $baseUrl,
        private readonly string $accessToken,
        private readonly int $timeout = 15,
        private readonly int $maxRetries = 3,
    ) {}

    public static function fromConfig(): self
    {
        $config = config('billing.asaas', []);

        $sandbox = (bool) ($config['sandbox'] ?? true);
        $baseUrl = $sandbox
            ? (string) ($config['base_url_sandbox'] ?? 'https://sandbox.asaas.com/api/v3')
            : (string) ($config['base_url_production'] ?? 'https://api.asaas.com/v3');

        $timeout = (int) ($config['timeout'] ?? 15);
        if ($timeout < 1) {
            $timeout = 15;
        }

        $maxRetries = (int) ($config['retry_attempts'] ?? 3);
        if ($maxRetries < 0) {
            $maxRetries = 0;
        }

        return new self(
            baseUrl: $baseUrl,
            accessToken: (string) ($config['api_key'] ?? ''),
            timeout: $timeout,
            maxRetries: $maxRetries,
        );
    }

    /**
     * Builds a client from the DB-backed {@see BillingSetting} singleton,
     * falling back to `.env`/config values for any field the admin console
     * hasn't explicitly configured yet (`updated_by_user_id === null` means
     * the settings row is still at its migration default, never saved via
     * the admin panel).
     */
    public static function fromBillingSetting(BillingSetting $setting): self
    {
        $config = config('billing.asaas', []);

        $sandbox = $setting->updated_by_user_id !== null
            ? (bool) $setting->sandbox
            : (bool) ($config['sandbox'] ?? true);

        $baseUrl = $sandbox
            ? (string) ($config['base_url_sandbox'] ?? 'https://sandbox.asaas.com/api/v3')
            : (string) ($config['base_url_production'] ?? 'https://api.asaas.com/v3');

        $timeout = (int) ($config['timeout'] ?? 15);
        $maxRetries = (int) ($config['retry_attempts'] ?? 3);

        $accessToken = $setting->api_key !== ''
            ? $setting->api_key
            : (string) ($config['api_key'] ?? '');

        return new self(
            baseUrl: $baseUrl,
            accessToken: $accessToken,
            timeout: $timeout,
            maxRetries: $maxRetries,
        );
    }

    public function getSubscription(string $subscriptionId): AsaasSubscription
    {
        $payload = $this->request('GET', "/subscriptions/{$subscriptionId}");

        return AsaasSubscription::fromArray($payload);
    }

    public function createCustomer(string $name, string $email, string $cpfCnpj, ?int $organizationId = null): AsaasCustomer
    {
        $body = [
            'name' => $name,
            'email' => $email,
            'cpfCnpj' => $cpfCnpj,
        ];

        if ($organizationId !== null) {
            $body['externalReference'] = "neezor-org-{$organizationId}";
        }

        $payload = $this->request('POST', '/customers', $body);

        return AsaasCustomer::fromArray($payload);
    }

    public function createPixAutomaticAuthorization(string $customerId, string $planSlug, int $valueCents): AsaasPixAuthorization
    {
        $payload = $this->request('POST', '/pix/automatic/authorizations', [
            'customer' => $customerId,
            'externalReference' => $planSlug,
            'value' => $valueCents / 100,
            'paymentCreationMode' => 'SUBSCRIPTION',
            'retryPolicy' => 'ALLOW_THREE_IN_SEVEN_DAYS',
            'frequency' => 'MONTHLY',
            'immediateQrCode' => [
                'enabled' => true,
                'expirationSeconds' => 300,
            ],
        ]);

        return AsaasPixAuthorization::fromArray($payload);
    }

    public function createSubscription(
        string $customerId,
        string $planSlug,
        int $valueCents,
        PaymentMethod $method,
        ?array $creditCard = null,
        ?array $creditCardHolderInfo = null,
    ): AsaasSubscription {
        $body = [
            'customer' => $customerId,
            'billingType' => $method->asaasBillingType(),
            'value' => $valueCents / 100,
            'cycle' => 'MONTHLY',
            'externalReference' => $planSlug,
        ];

        if ($method === PaymentMethod::Cartao) {
            // Cartão: dados trafegam do client direto ao backend (Asaas não
            // oferece tokenização client-side — ver B-001 em
            // .specs/project/STATE.md). $creditCard/$creditCardHolderInfo
            // chegam aqui com as chaves em snake_case vindas da validação do
            // request (SubscribeRequest); a Asaas API exige camelCase.
            $body['creditCard'] = $this->mapCreditCardKeys($creditCard);
            $body['creditCardHolderInfo'] = $this->mapCreditCardHolderInfoKeys($creditCardHolderInfo);
        }

        $payload = $this->request('POST', '/subscriptions', $body);

        return AsaasSubscription::fromArray($payload);
    }

    /**
     * @param  array<string, mixed>|null  $creditCard
     * @return array<string, mixed>|null
     */
    private function mapCreditCardKeys(?array $creditCard): ?array
    {
        if ($creditCard === null) {
            return null;
        }

        return [
            'holderName' => $creditCard['holder_name'] ?? $creditCard['holderName'] ?? null,
            'number' => $creditCard['number'] ?? null,
            'expiryMonth' => $creditCard['expiry_month'] ?? $creditCard['expiryMonth'] ?? null,
            'expiryYear' => $creditCard['expiry_year'] ?? $creditCard['expiryYear'] ?? null,
            'ccv' => $creditCard['ccv'] ?? null,
        ];
    }

    /**
     * @param  array<string, mixed>|null  $holderInfo
     * @return array<string, mixed>|null
     */
    private function mapCreditCardHolderInfoKeys(?array $holderInfo): ?array
    {
        if ($holderInfo === null) {
            return null;
        }

        return [
            'name' => $holderInfo['name'] ?? null,
            'email' => $holderInfo['email'] ?? null,
            'cpfCnpj' => $holderInfo['cpf_cnpj'] ?? $holderInfo['cpfCnpj'] ?? null,
            'postalCode' => $holderInfo['postal_code'] ?? $holderInfo['postalCode'] ?? null,
            'addressNumber' => $holderInfo['address_number'] ?? $holderInfo['addressNumber'] ?? null,
            'phone' => $holderInfo['phone'] ?? null,
        ];
    }

    public function getPixAutomaticAuthorization(string $authorizationId): AsaasPixAuthorization
    {
        $payload = $this->request('GET', "/pix/automatic/authorizations/{$authorizationId}");

        return AsaasPixAuthorization::fromArray($payload);
    }

    public function cancelPixAutomaticAuthorization(string $authorizationId): void
    {
        $this->request('DELETE', "/pix/automatic/authorizations/{$authorizationId}");
    }

    public function updateSubscriptionValue(string $subscriptionId, int $newValueCents): AsaasSubscription
    {
        $payload = $this->request('PUT', "/subscriptions/{$subscriptionId}", [
            'value' => $newValueCents / 100,
        ]);

        return AsaasSubscription::fromArray($payload);
    }

    public function cancelSubscription(string $subscriptionId): void
    {
        $this->request('DELETE', "/subscriptions/{$subscriptionId}");
    }

    public function listPayments(string $subscriptionId, int $limit = 5): array
    {
        $payload = $this->request('GET', '/payments', [
            'subscription' => $subscriptionId,
            'limit' => $limit,
        ]);

        $data = $payload['data'] ?? [];

        return array_map(
            static fn (array $row): AsaasPayment => AsaasPayment::fromArray($row),
            $data,
        );
    }

    public function testConnection(): void
    {
        $this->request('GET', '/customers', ['limit' => 1]);
    }

    private function request(string $method, string $path, ?array $body = null): array
    {
        $pending = Http::withHeaders($this->headers())
            ->acceptJson()
            ->asJson()
            ->timeout($this->timeout)
            ->retry($this->maxRetries, function (int $attempt): int {
                $delay = 1000 * (2 ** ($attempt - 1));

                return min($delay, 8000);
            }, throw: false)
            ->baseUrl($this->baseUrl);

        try {
            $response = match (strtoupper($method)) {
                'GET' => $pending->get($path, $body ?? []),
                'POST' => $pending->post($path, $body ?? []),
                'PUT' => $pending->put($path, $body ?? []),
                'DELETE' => $pending->delete($path, $body ?? []),
                default => throw new AsaasServerException("Unsupported HTTP method: {$method}"),
            };
        } catch (ConnectionException $e) {
            throw new AsaasServerException('Asaas connection failed: '.$e->getMessage(), $e);
        }

        return $this->handleResponse($response, $path, $method);
    }

    private function handleResponse(Response $response, string $path, string $method): array
    {
        $status = $response->status();

        if ($status >= 200 && $status < 300) {
            $body = $response->json();

            return is_array($body) ? $body : [];
        }

        if ($status === 401 || $status === 403) {
            throw new AsaasAuthException(
                "Asaas auth failed ({$method} {$path}): ".$response->body(),
            );
        }

        if ($status === 404) {
            throw new AsaasNotFoundException(
                "Asaas resource not found ({$method} {$path}): ".$response->body(),
            );
        }

        if ($status >= 400 && $status < 500) {
            $errors = $response->json('errors') ?? [];
            $message = $response->json('message') ?? $response->body();

            throw new AsaasValidationException(
                "Asaas validation failed ({$method} {$path}): {$message}",
                is_array($errors) ? $errors : [],
            );
        }

        throw new AsaasServerException(
            "Asaas server error ({$status}) on ({$method} {$path}): ".$response->body(),
        );
    }

    private function headers(): array
    {
        $appVersion = trim((string) config('app.version', '0.1.0'));

        return [
            'User-Agent' => "Neezor/{$appVersion}",
            'Content-Type' => 'application/json',
            'access_token' => $this->accessToken,
        ];
    }
}
