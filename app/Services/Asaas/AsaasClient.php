<?php

namespace App\Services\Asaas;

use App\Services\Asaas\Dto\AsaasCustomer;
use App\Services\Asaas\Dto\AsaasPixAuthorization;
use App\Services\Asaas\Dto\AsaasSubscription;
use LogicException;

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

    public function getSubscription(string $subscriptionId): AsaasSubscription
    {
        $this->guardAsaasUnimplemented(__FUNCTION__, $subscriptionId);
    }

    public function createCustomer(string $name, string $email, string $cpfCnpj): AsaasCustomer
    {
        $this->guardAsaasUnimplemented(__FUNCTION__);
    }

    public function createPixAutomaticAuthorization(string $customerId, string $planSlug, int $valueCents): AsaasPixAuthorization
    {
        $this->guardAsaasUnimplemented(__FUNCTION__);
    }

    public function getPixAutomaticAuthorization(string $authorizationId): AsaasPixAuthorization
    {
        $this->guardAsaasUnimplemented(__FUNCTION__);
    }

    public function cancelPixAutomaticAuthorization(string $authorizationId): void
    {
        $this->guardAsaasUnimplemented(__FUNCTION__);
    }

    public function updateSubscriptionValue(string $subscriptionId, int $newValueCents): AsaasSubscription
    {
        $this->guardAsaasUnimplemented(__FUNCTION__);
    }

    public function cancelSubscription(string $subscriptionId): void
    {
        $this->guardAsaasUnimplemented(__FUNCTION__);
    }

    public function listPayments(string $subscriptionId, int $limit = 5): array
    {
        $this->guardAsaasUnimplemented(__FUNCTION__);
    }

    private function guardAsaasUnimplemented(string $method, string $context = ''): never
    {
        $suffix = $context !== '' ? sprintf(' (context: %s)', $context) : '';

        $message = sprintf(
            'AsaasClient::%s is not implemented%s. The Asaas HTTP client is planned for '
            .'Phase 3 (see .compozy/tasks/subscription-flow-phase-3-asaas/task_05.md). '
            .'Resolve by completing the Phase 3 implementation; do not invoke Asaas API '
            .'calls from this stub in production.',
            $method,
            $suffix,
        );

        if (app()->environment('production')) {
            throw new LogicException($message);
        }

        throw new \BadMethodCallException($message);
    }
}
