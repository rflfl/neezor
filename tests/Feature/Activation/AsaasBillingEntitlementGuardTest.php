<?php

namespace Tests\Feature\Activation;

use App\Domain\Organizations\OrganizationWriteGuard;
use App\Exceptions\Billing\PlanArchivedException;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\Subscription;
use App\Services\Admin\AuditLogger;
use App\Services\Asaas\AsaasClient;
use App\Services\Asaas\Dto\AsaasSubscription;
use App\Services\Billing\AsaasBillingProvider;
use App\Services\TenantManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AsaasBillingEntitlementGuardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $client = \Mockery::mock(AsaasClient::class);
        $this->app->instance(AsaasBillingProvider::class, new AsaasBillingProvider(app(AuditLogger::class), $client));
    }

    public function test_trial_creation_uses_fresh_destination_and_restores_null_context(): void
    {
        $org = Organization::factory()->create();
        $plan = Plan::factory()->create();
        DB::table('plans')->where('id', $plan->id)->update(['slug' => 'fresh-slug']);
        TenantManager::clearCurrentTenant();
        $subscription = app(AsaasBillingProvider::class)->startTrial($org, $plan, now()->addDays(7));
        $this->assertSame($plan->id, $subscription->plan_id);
        $this->assertSame('fresh-slug', $org->fresh()->plan);
        $this->assertNull(TenantManager::getCurrentTenant());
    }

    public function test_change_rereads_subscription_status_and_preserves_fallback_when_scheduling(): void
    {
        $previous = TenantManager::getCurrentTenant();
        $org = Organization::factory()->create(['plan' => 'basic']);
        $current = Plan::factory()->create();
        $next = Plan::factory()->create();
        $subscription = Subscription::factory()->create(['organization_id' => $org->id, 'plan_id' => $current->id, 'status' => 'trialing']);
        $org->setRelation('subscription', $subscription);
        DB::table('subscriptions')->where('id', $subscription->id)->update(['status' => 'active', 'current_period_end' => '2027-01-01 00:00:00']);
        $result = app(AsaasBillingProvider::class)->changePlan($org, $next);
        $this->assertSame($current->id, $result->plan_id);
        $this->assertSame($next->id, $result->scheduled_plan_id);
        $this->assertSame('2027-01-01 00:00:00', $result->scheduled_plan_starts_at->toDateTimeString());
        $this->assertSame('basic', $org->fresh()->plan);
        $this->assertSame($previous, TenantManager::getCurrentTenant());
    }

    public function test_immediate_change_updates_fallback_using_fresh_plan(): void
    {
        $org = Organization::factory()->create();
        $current = Plan::factory()->create();
        $next = Plan::factory()->create();
        Subscription::factory()->create(['organization_id' => $org->id, 'plan_id' => $current->id, 'status' => 'trialing']);
        DB::table('plans')->where('id', $next->id)->update(['slug' => 'new-fallback']);
        $result = app(AsaasBillingProvider::class)->changePlan($org, $next);
        $this->assertSame($next->id, $result->plan_id);
        $this->assertNull($result->scheduled_plan_id);
        $this->assertSame('new-fallback', $org->fresh()->plan);
    }

    public function test_archived_destination_is_rejected_from_database_and_context_restored(): void
    {
        $previous = TenantManager::getCurrentTenant();
        $org = Organization::factory()->create();
        $plan = Plan::factory()->create();
        DB::table('plans')->where('id', $plan->id)->update(['is_active' => false]);
        try {
            app(AsaasBillingProvider::class)->startTrial($org, $plan, now()->addDays(7));
            $this->fail('inactive plan admitted');
        } catch (PlanArchivedException) {
            $this->assertSame(0, Subscription::withoutGlobalScopes()->where('organization_id', $org->id)->count());
        }
        $this->assertSame($previous, TenantManager::getCurrentTenant());
    }

    public function test_gateway_is_outside_guard_and_local_decision_rereads_after_call(): void
    {
        $org = Organization::factory()->create(['plan' => 'basic']);
        $current = Plan::factory()->create();
        $next = Plan::factory()->create();
        $subscription = Subscription::factory()->create(['organization_id' => $org->id, 'plan_id' => $current->id, 'status' => 'trialing', 'provider_subscription_id' => 'sub_fake']);
        $client = \Mockery::mock(AsaasClient::class);
        $client->shouldReceive('updateSubscriptionValue')->once()->with('sub_fake', $next->price_cents)->andReturnUsing(function () use ($org, $subscription, $next) {
            $this->assertFalse(OrganizationWriteGuard::isActive($org->id));
            DB::table('subscriptions')->where('id', $subscription->id)->update(['status' => 'active', 'current_period_end' => '2027-02-01 00:00:00']);
            DB::table('plans')->where('id', $next->id)->update(['slug' => 'gateway-fresh']);

            return AsaasSubscription::fromArray(['id' => 'sub_fake']);
        });
        $result = (new AsaasBillingProvider(app(AuditLogger::class), $client))->changePlan($org, $next);
        $this->assertSame($current->id, $result->plan_id);
        $this->assertSame($next->id, $result->scheduled_plan_id);
        $this->assertSame('2027-02-01 00:00:00', $result->scheduled_plan_starts_at->toDateTimeString());
        $this->assertSame('basic', $org->fresh()->plan);
    }

    public function test_destination_inactivated_during_gateway_is_rejected_locally(): void
    {
        $org = Organization::factory()->create();
        $current = Plan::factory()->create();
        $next = Plan::factory()->create();
        $subscription = Subscription::factory()->create(['organization_id' => $org->id, 'plan_id' => $current->id, 'status' => 'trialing', 'provider_subscription_id' => 'sub_fake']);
        $client = \Mockery::mock(AsaasClient::class);
        $client->shouldReceive('updateSubscriptionValue')->once()->andReturnUsing(function () use ($next) {
            DB::table('plans')->where('id', $next->id)->update(['is_active' => false]);

            return AsaasSubscription::fromArray(['id' => 'sub_fake']);
        });
        try {
            (new AsaasBillingProvider(app(AuditLogger::class), $client))->changePlan($org, $next);
            $this->fail('inactive destination admitted');
        } catch (PlanArchivedException) {
            $this->assertSame($current->id, $subscription->fresh()->plan_id);
            $this->assertNull($subscription->fresh()->scheduled_plan_id);
        }
    }
}
