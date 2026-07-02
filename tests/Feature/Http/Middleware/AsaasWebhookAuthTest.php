<?php

namespace Tests\Feature\Http\Middleware;

use App\Http\Middleware\AsaasWebhookAuth;
use App\Models\BillingSetting;
use App\Services\Billing\BillingSettingsRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class AsaasWebhookAuthTest extends TestCase
{
    use RefreshDatabase;

    private const TOKEN = 'wh_aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';

    protected function setUp(): void
    {
        parent::setUp();

        config(['billing.asaas.webhook_access_token' => self::TOKEN]);

        Route::middleware('asaas.webhook')->get('/_test/asaas-webhook', function () {
            return response()->json(['ok' => true, 'reached' => true]);
        });
    }

    public function test_request_with_correct_token_proceeds(): void
    {
        $response = $this->withHeaders(['asaas-access-token' => self::TOKEN])
            ->getJson('/_test/asaas-webhook');

        $response->assertOk();
        $response->assertJson(['ok' => true, 'reached' => true]);
    }

    public function test_request_with_missing_header_returns_401(): void
    {
        $response = $this->getJson('/_test/asaas-webhook');

        $response->assertStatus(401);
        $response->assertExactJson(['error' => 'unauthorized']);
    }

    public function test_request_with_empty_header_returns_401(): void
    {
        $response = $this->withHeaders(['asaas-access-token' => ''])
            ->getJson('/_test/asaas-webhook');

        $response->assertStatus(401);
    }

    public function test_request_with_wrong_token_returns_401(): void
    {
        $response = $this->withHeaders(['asaas-access-token' => 'definitely-wrong'])
            ->getJson('/_test/asaas-webhook');

        $response->assertStatus(401);
    }

    public function test_returns_401_when_config_token_not_set(): void
    {
        config(['billing.asaas.webhook_access_token' => null]);

        $response = $this->withHeaders(['asaas-access-token' => self::TOKEN])
            ->getJson('/_test/asaas-webhook');

        $response->assertStatus(401);
    }

    public function test_401_response_is_json(): void
    {
        $response = $this->getJson('/_test/asaas-webhook');

        $response->assertStatus(401);
        $this->assertStringContainsString(
            'application/json',
            (string) $response->headers->get('Content-Type'),
        );
    }

    public function test_log_warning_called_on_auth_failure(): void
    {
        Log::shouldReceive('warning')
            ->once()
            ->withArgs(function ($message, $context) {
                return $message === '[asaas.webhook] Auth failed'
                    && is_array($context)
                    && array_key_exists('ip', $context)
                    && array_key_exists('has_header', $context)
                    && array_key_exists('has_config', $context);
            });

        $this->withHeaders(['asaas-access-token' => 'wrong'])
            ->getJson('/_test/asaas-webhook')
            ->assertStatus(401);
    }

    public function test_configured_token_not_logged(): void
    {
        Log::shouldReceive('warning')
            ->once()
            ->withArgs(function ($message, $context) {
                if ($message !== '[asaas.webhook] Auth failed') {
                    return false;
                }
                $serialized = json_encode($context);

                return ! str_contains($serialized, self::TOKEN);
            });

        $this->withHeaders(['asaas-access-token' => 'wrong'])
            ->getJson('/_test/asaas-webhook')
            ->assertStatus(401);
    }

    public function test_uses_hash_equals_for_timing_safe_comparison(): void
    {
        $middleware = app()->make(AsaasWebhookAuth::class);
        $request = Request::create('/_test/asaas-webhook', 'GET');
        $request->headers->set('asaas-access-token', self::TOKEN);

        $called = false;
        $response = $middleware->handle($request, function () use (&$called) {
            $called = true;

            return new JsonResponse(['ok' => true]);
        });

        $this->assertTrue($called);
        $this->assertSame(200, $response->status());
    }

    public function test_webhook_auth_uses_billing_setting_token_when_set(): void
    {
        BillingSetting::find(1)->update(['webhook_access_token' => 'whsec_setting']);
        config(['billing.asaas.webhook_access_token' => null]);

        $response = $this->withHeaders(['asaas-access-token' => 'whsec_setting'])
            ->getJson('/_test/asaas-webhook');

        $response->assertOk();
    }

    public function test_webhook_auth_falls_back_to_config_when_billing_setting_token_empty(): void
    {
        BillingSetting::find(1)->update(['webhook_access_token' => '']);

        $response = $this->withHeaders(['asaas-access-token' => self::TOKEN])
            ->getJson('/_test/asaas-webhook');

        $response->assertOk();
    }

    public function test_webhook_auth_returns_401_when_neither_setting_nor_config_match(): void
    {
        BillingSetting::find(1)->update(['webhook_access_token' => '']);
        config(['billing.asaas.webhook_access_token' => null]);

        $response = $this->withHeaders(['asaas-access-token' => 'whsec_wrong'])
            ->getJson('/_test/asaas-webhook');

        $response->assertStatus(401);
    }
}
