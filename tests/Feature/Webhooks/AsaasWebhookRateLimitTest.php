<?php

namespace Tests\Feature\Webhooks;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Verifies the `throttle:600,1` middleware on POST /api/webhooks/asaas
 * (routes/webhooks.php) is actually enforced. Requests carry no valid
 * auth/payload — throttle runs before `asaas.webhook` in the middleware
 * stack, so the rate limit is what stops them, not the auth check.
 */
class AsaasWebhookRateLimitTest extends TestCase
{
    use RefreshDatabase;

    public function test_requests_beyond_the_limit_receive_429(): void
    {
        for ($i = 0; $i < 600; $i++) {
            $response = $this->postJson('/api/webhooks/asaas', []);
            $this->assertNotSame(429, $response->status(), "request {$i} should not be throttled yet");
        }

        $response = $this->postJson('/api/webhooks/asaas', []);

        $response->assertStatus(429);
    }
}
