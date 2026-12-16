<?php

namespace Tests\Feature\Api;

use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Billing\AsaasBillingProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Mockery;
use Tests\TestCase;

class SubscribePlanValidationTest extends TestCase
{
    use RefreshDatabase;

    public function test_checkout_rejects_a_different_plan_without_contacting_asaas(): void
    {
        $this->assertCheckoutRejected(Plan::factory()->create(), Plan::factory()->create());
    }

    public function test_checkout_rejects_the_current_archived_plan(): void
    {
        $plan = Plan::factory()->create(['archived_at' => now()]);
        $this->assertCheckoutRejected($plan, $plan);
    }

    public function test_checkout_rejects_the_current_inactive_plan(): void
    {
        $plan = Plan::factory()->create(['is_active' => false]);
        $this->assertCheckoutRejected($plan, $plan);
    }

    private function assertCheckoutRejected(Plan $currentPlan, Plan $submittedPlan): void
    {
        Http::preventStrayRequests();
        $user = User::factory()->create();
        Subscription::factory()->create([
            'organization_id' => $this->organization->id, 'plan_id' => $currentPlan->id,
        ]);
        $provider = Mockery::mock(AsaasBillingProvider::class);
        $provider->shouldReceive('subscribe')->never();
        $this->app->instance(AsaasBillingProvider::class, $provider);

        $this->actingAs($user)->postJson('/api/billing/subscribe', [
            'document' => '12345678909', 'consent' => true, 'plan_id' => $submittedPlan->id,
        ])->assertUnprocessable()->assertJsonValidationErrors('plan_id');

        Http::assertNothingSent();
    }
}
