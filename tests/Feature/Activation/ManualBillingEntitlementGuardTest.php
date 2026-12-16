<?php

namespace Tests\Feature\Activation;

use App\Exceptions\Billing\PlanArchivedException;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\Subscription;
use App\Services\Billing\ManualBillingProvider;
use App\Services\TenantManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ManualBillingEntitlementGuardTest extends TestCase
{
    use RefreshDatabase;

    public function test_trial_creation_uses_fresh_destination_and_restores_null_context(): void
    {
        $org = Organization::factory()->create();
        $plan = Plan::factory()->create();
        DB::table('plans')->where('id', $plan->id)->update(['slug' => 'fresh-slug']);
        TenantManager::clearCurrentTenant();
        $subscription = app(ManualBillingProvider::class)->startTrial($org, $plan, now()->addDays(7));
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
        $result = app(ManualBillingProvider::class)->changePlan($org, $next);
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
        $result = app(ManualBillingProvider::class)->changePlan($org, $next);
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
            app(ManualBillingProvider::class)->startTrial($org, $plan, now()->addDays(7));
            $this->fail('inactive plan admitted');
        } catch (PlanArchivedException) {
            $this->assertSame(0, Subscription::withoutGlobalScopes()->where('organization_id', $org->id)->count());
        }
        $this->assertSame($previous, TenantManager::getCurrentTenant());
    }
}
