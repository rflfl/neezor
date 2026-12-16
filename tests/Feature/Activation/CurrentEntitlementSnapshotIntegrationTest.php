<?php

namespace Tests\Feature\Activation;

use App\Domain\Billing\CurrentEntitlementSnapshot;
use App\Domain\Organizations\OrganizationWriteGuard;
use App\Models\Plan;
use App\Models\Service;
use App\Models\Subscription;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use LogicException;
use Tests\TestCase;

class CurrentEntitlementSnapshotIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private function capture(array $ids = []): CurrentEntitlementSnapshot
    {
        return (new OrganizationWriteGuard)->run($this->organization->id, fn () => CurrentEntitlementSnapshot::capture($this->organization->id, $ids));
    }

    public function test_latest_subscription_wins_over_preloaded_relation(): void
    {
        $old = Plan::factory()->create(['features' => ['max_services' => 2]]);
        $new = Plan::factory()->create(['features' => ['max_services' => 7]]);
        Subscription::factory()->create(['organization_id' => $this->organization->id, 'plan_id' => $old->id]);
        $this->organization->load('subscriptions');
        $this->organization->subscriptions()->delete();
        $latest = Subscription::factory()->create(['organization_id' => $this->organization->id, 'plan_id' => $new->id]);
        $snapshot = $this->capture();
        $this->assertSame($latest->id, $snapshot->subscription->id);
        $this->assertSame($new->id, $snapshot->plan->id);
        $this->assertSame(7, $snapshot->cap('services'));
    }

    public function test_plan_features_are_read_again_without_cached_model(): void
    {
        $plan = Plan::factory()->create(['features' => ['max_services' => 2]]);
        Subscription::factory()->create(['organization_id' => $this->organization->id, 'plan_id' => $plan->id]);
        DB::table('plans')->where('id', $plan->id)->update(['features' => json_encode(['max_services' => 9])]);
        $this->assertSame(9, $this->capture()->cap('services'));
        $this->assertSame(2, $plan->features->max_services);
    }

    public function test_fallback_slug_is_read_without_subscription(): void
    {
        $plan = Plan::factory()->create(['slug' => 'snapshot-fallback', 'features' => ['max_services' => 4]]);
        $this->organization->update(['plan' => $plan->slug]);
        $snapshot = $this->capture();
        $this->assertNull($snapshot->subscription);
        $this->assertSame($plan->id, $snapshot->plan->id);
        $this->assertSame(4, $snapshot->cap('services'));
    }

    public function test_negative_fallback_does_not_reuse_previous_plan(): void
    {
        $this->organization->update(['plan' => 'absent-snapshot-plan']);
        $snapshot = $this->capture();
        $this->assertNull($snapshot->plan);
        $this->assertSame([], $snapshot->plans);
        $this->assertNull($snapshot->cap('services'));
    }

    public function test_multiple_plans_are_read_in_increasing_id_order(): void
    {
        $first = Plan::factory()->create();
        $second = Plan::factory()->create();
        $snapshot = $this->capture([$second->id, $first->id, $second->id]);
        $this->assertSame([$first->id, $second->id], array_keys($snapshot->plans));
    }

    public function test_current_usage_preserves_organization_scope_and_soft_deletes(): void
    {
        Service::factory()->create();
        $deleted = Service::factory()->create();
        $deleted->delete();
        $snapshot = $this->capture();
        $this->assertSame(1, $snapshot->usage('services'));
        $this->assertNull($snapshot->cap('customers'));
    }

    public function test_guard_activity_expires_after_transaction(): void
    {
        $this->capture();
        $this->assertFalse(OrganizationWriteGuard::isActive($this->organization->id));
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('entitlement_snapshot_requires_guard');
        CurrentEntitlementSnapshot::capture($this->organization->id);
    }
}
