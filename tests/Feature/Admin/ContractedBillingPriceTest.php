<?php

namespace Tests\Feature\Admin;

use App\Exceptions\Billing\AsaasValidationException;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Admin\AuditLogger;
use App\Services\Asaas\AsaasClient;
use App\Services\Asaas\Dto\AsaasPixAuthorization;
use App\Services\Billing\AsaasBillingProvider;
use App\Services\TenantManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia;
use Mockery;

class ContractedBillingPriceTest extends AdminTestCase
{
    public function test_catalog_price_edit_preserves_existing_contract_and_prices_new_signups_at_the_new_value(): void
    {
        Http::preventStrayRequests();
        $plan = Plan::factory()->create(['price_cents' => 5990]);
        $org = Organization::factory()->create(['status' => 'active']);
        $subscription = Subscription::factory()->create(['organization_id' => $org->id, 'plan_id' => $plan->id]);

        $this->actingAs($this->superAdmin)->from('/admin/billing/plans')
            ->putJson("/api/admin/billing/plans/{$plan->id}", ['price_cents' => 9990])->assertRedirect();

        $this->assertSame(9990, $plan->fresh()->price_cents);
        $this->assertSame(5990, $subscription->fresh()->billingPriceCents());
        $this->get('/admin/billing/plans')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('mrr_preview.total_mrr_cents', 5990));
        $new = Subscription::factory()->create(['plan_id' => $plan->id]);
        $this->assertSame(9990, $new->billingPriceCents());
        Http::assertNothingSent();

        TenantManager::setCurrentTenant($org);
        $user = User::factory()->create();
        $this->actingAs($user)->getJson('/api/billing/snapshot')->assertOk()
            ->assertJsonPath('subscription.plan.price_cents', 5990)
            ->assertJsonPath('payment_method.next_charge_cents', 5990);
    }

    public function test_checkout_sends_the_contracted_price_after_catalog_price_changes(): void
    {
        $plan = Plan::factory()->create(['price_cents' => 5990]);
        $org = Organization::factory()->create(['plan' => $plan->slug, 'provider_customer_id' => 'cus_contract']);
        Subscription::factory()->trialing()->create(['organization_id' => $org->id, 'plan_id' => $plan->id]);
        $plan->update(['price_cents' => 9990]);
        $client = Mockery::mock(AsaasClient::class);
        $client->shouldReceive('createPixAutomaticAuthorization')->once()->with('cus_contract', $plan->slug, 5990)
            ->andReturn(new AsaasPixAuthorization(
                id: 'auth_contract', customer: 'cus_contract', status: 'PENDING',
                qrCodePayload: 'payload', qrCodeImage: 'image', expiresAt: now()->addMinutes(5)->toIso8601String(),
            ));
        $provider = new AsaasBillingProvider(app(AuditLogger::class), $client);

        $provider->subscribe($org, '12345678909', 'contract@example.test');
        $this->assertSame(9990, $plan->fresh()->price_cents);
    }

    public function test_provider_rejects_a_plan_that_changed_after_request_validation(): void
    {
        Http::preventStrayRequests();
        $org = Organization::factory()->create();
        Subscription::factory()->create(['organization_id' => $org->id]);
        $other = Plan::factory()->create();
        try {
            app(AsaasBillingProvider::class)->subscribe($org, '12345678909', 'contract@example.test', expectedPlanId: $other->id);
            $this->fail('Checkout must reject a stale plan selection.');
        } catch (AsaasValidationException $exception) {
            $this->assertStringContainsString('plano atual mudou', $exception->getMessage());
        }
        Http::assertNothingSent();
    }

    public function test_price_migration_snapshots_existing_and_scheduled_plans(): void
    {
        $migration = require database_path('migrations/2026_12_16_000002_snapshot_subscription_prices.php');
        $migration->down();
        $plan = Plan::factory()->create(['price_cents' => 5990]);
        $scheduled = Plan::factory()->create(['price_cents' => 9990]);
        $id = DB::table('subscriptions')->insertGetId([
            'organization_id' => $this->superAdmin->organizations()->first()?->id ?? Organization::factory()->create()->id,
            'plan_id' => $plan->id, 'scheduled_plan_id' => $scheduled->id, 'status' => 'active',
        ]);

        $migration->up();
        $plan->update(['price_cents' => 14990]);
        $scheduled->update(['price_cents' => 19990]);

        $subscription = Subscription::withoutGlobalScope('organization')->findOrFail($id);
        $this->assertSame(5990, $subscription->billingPriceCents());
        $this->assertSame(9990, $subscription->scheduledBillingPriceCents());
    }

    public function test_scheduled_plan_change_preserves_the_price_quoted_at_selection(): void
    {
        Http::preventStrayRequests();
        $org = Organization::factory()->create(['status' => 'active']);
        $subscription = Subscription::factory()->create(['organization_id' => $org->id, 'current_period_end' => now()->subDay()]);
        $plan = Plan::factory()->create(['price_cents' => 9990]);
        app(AsaasBillingProvider::class)->changePlan($org, $plan);
        $this->assertSame(9990, $subscription->fresh()->scheduled_price_cents);
        $plan->update(['price_cents' => 14990]);

        $this->artisan('subscriptions:apply-scheduled-plan-changes')->assertSuccessful();

        $this->assertSame($plan->id, $subscription->fresh()->plan_id);
        $this->assertSame(9990, $subscription->fresh()->billingPriceCents());
        $this->assertNull($subscription->fresh()->scheduled_price_cents);
        Http::assertNothingSent();
    }
}
