<?php

namespace Tests\Unit\Services\Asaas;

use App\Services\Asaas\AsaasClient;
use Tests\TestCase;

class AsaasClientFromConfigTest extends TestCase
{
    private function makeAsaasConfig(array $overrides = []): array
    {
        return array_merge([
            'api_key' => 'my-asaas-token',
            'sandbox' => true,
            'base_url_sandbox' => 'https://sandbox.asaas.com/api/v3',
            'base_url_production' => 'https://api.asaas.com/v3',
            'webhook_access_token' => null,
            'timeout' => 15,
            'retry_attempts' => 3,
            'retry_delay_ms' => 1000,
        ], $overrides);
    }

    private function readProperty(AsaasClient $client, string $name): mixed
    {
        $reflection = new \ReflectionClass($client);
        $property = $reflection->getProperty($name);
        $property->setAccessible(true);

        return $property->getValue($client);
    }

    public function test_sandbox_true_uses_sandbox_base_url_from_config(): void
    {
        config(['billing.asaas' => $this->makeAsaasConfig([
            'sandbox' => true,
            'base_url_sandbox' => 'https://sandbox.asaas.com/api/v3',
        ])]);

        $client = AsaasClient::fromConfig();

        $this->assertSame('https://sandbox.asaas.com/api/v3', $this->readProperty($client, 'baseUrl'));
        $this->assertSame('my-asaas-token', $this->readProperty($client, 'accessToken'));
    }

    public function test_sandbox_false_uses_production_base_url_from_config(): void
    {
        config(['billing.asaas' => $this->makeAsaasConfig([
            'sandbox' => false,
            'base_url_production' => 'https://api.asaas.com/v3',
        ])]);

        $client = AsaasClient::fromConfig();

        $this->assertSame('https://api.asaas.com/v3', $this->readProperty($client, 'baseUrl'));
    }

    public function test_custom_base_urls_override_defaults(): void
    {
        config(['billing.asaas' => $this->makeAsaasConfig([
            'sandbox' => true,
            'base_url_sandbox' => 'https://custom.sandbox.test/v3',
            'base_url_production' => 'https://custom.prod.test/v3',
        ])]);

        $client = AsaasClient::fromConfig();

        $this->assertSame('https://custom.sandbox.test/v3', $this->readProperty($client, 'baseUrl'));
    }

    public function test_timeout_and_retry_attempts_are_propagated_from_config(): void
    {
        config(['billing.asaas' => $this->makeAsaasConfig([
            'timeout' => 42,
            'retry_attempts' => 7,
        ])]);

        $client = AsaasClient::fromConfig();

        $this->assertSame(42, $this->readProperty($client, 'timeout'));
        $this->assertSame(7, $this->readProperty($client, 'maxRetries'));
    }

    public function test_invalid_timeout_and_retry_attempts_fall_back_to_defaults(): void
    {
        config(['billing.asaas' => $this->makeAsaasConfig([
            'timeout' => 0,
            'retry_attempts' => -5,
        ])]);

        $client = AsaasClient::fromConfig();

        $this->assertSame(15, $this->readProperty($client, 'timeout'));
        $this->assertSame(0, $this->readProperty($client, 'maxRetries'));
    }

    public function test_access_token_is_propagated_from_config(): void
    {
        config(['billing.asaas' => $this->makeAsaasConfig([
            'api_key' => 'my-asaas-token',
        ])]);

        $client = AsaasClient::fromConfig();

        $this->assertSame('my-asaas-token', $this->readProperty($client, 'accessToken'));
    }
}
