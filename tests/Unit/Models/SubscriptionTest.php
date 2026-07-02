<?php

namespace Tests\Unit\Models;

use App\Models\Organization;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SubscriptionTest extends TestCase
{
    use RefreshDatabase;

    public function test_subscription_belongs_to_plan()
    {
        $plan = Plan::factory()->create();
        $subscription = Subscription::factory()->create([
            'plan_id' => $plan->id,
        ]);

        $this->assertInstanceOf(Plan::class, $subscription->plan);
        $this->assertTrue($subscription->plan->is($plan));
    }

    public function test_subscription_belongs_to_organization()
    {
        $org = Organization::factory()->create();
        $subscription = Subscription::factory()->create([
            'organization_id' => $org->id,
        ]);

        $this->assertInstanceOf(Organization::class, $subscription->organization);
        $this->assertTrue($subscription->organization->is($org));
    }

    public function test_expired_trial_returns_only_past_trialing_subscriptions()
    {
        $expiredOrg = Organization::factory()->create();
        $futureOrg = Organization::factory()->create();
        $activeOrg = Organization::factory()->create();

        $expired = Subscription::factory()->trialing()->create([
            'organization_id' => $expiredOrg->id,
            'trial_ends_at' => now()->subDay(),
        ]);
        Subscription::factory()->trialing()->create([
            'organization_id' => $futureOrg->id,
            'trial_ends_at' => now()->addDay(),
        ]);
        Subscription::factory()->create([
            'organization_id' => $activeOrg->id,
            'status' => 'active',
        ]);

        $ids = Subscription::withoutGlobalScope('organization')
            ->expiredTrial()
            ->get()
            ->pluck('id')
            ->toArray();

        $this->assertSame([$expired->id], $ids);
    }

    public function test_expired_trial_excludes_future_trialing_subscriptions()
    {
        $org = Organization::factory()->create();

        Subscription::factory()->trialing()->create([
            'organization_id' => $org->id,
            'trial_ends_at' => now()->addDay(),
        ]);

        $this->assertTrue(
            Subscription::withoutGlobalScope('organization')
                ->expiredTrial()
                ->get()
                ->isEmpty()
        );
    }

    public function test_expired_trial_excludes_non_trialing_subscriptions()
    {
        $org = Organization::factory()->create();

        Subscription::factory()->create([
            'organization_id' => $org->id,
            'status' => 'active',
        ]);

        $this->assertTrue(
            Subscription::withoutGlobalScope('organization')
                ->expiredTrial()
                ->get()
                ->isEmpty()
        );
    }

    public function test_cancellation_columns_are_mass_assignable_via_update()
    {
        $org = Organization::factory()->create();
        $subscription = Subscription::factory()->create([
            'organization_id' => $org->id,
        ]);

        $now = now();

        $subscription->update([
            'cancel_at_period_end' => true,
            'cancel_scheduled_at' => $now,
        ]);

        $fresh = $subscription->fresh();

        $this->assertTrue(
            (bool) $fresh->cancel_at_period_end,
            'cancel_at_period_end must round-trip as a real bool, not 0/1',
        );
        $this->assertNotNull(
            $fresh->cancel_scheduled_at,
            'cancel_scheduled_at must round-trip as a Carbon instance',
        );
        $this->assertTrue(
            $fresh->cancel_scheduled_at->equalTo($now->copy()->startOfSecond()),
            'cancel_scheduled_at must round-trip the same timestamp (Carbon equality)',
        );
    }

    public function test_cancellation_columns_can_be_cleared_via_update()
    {
        $org = Organization::factory()->create();
        $subscription = Subscription::factory()->create([
            'organization_id' => $org->id,
            'cancel_at_period_end' => true,
            'cancel_scheduled_at' => now(),
        ]);

        $subscription->update([
            'cancel_at_period_end' => false,
            'cancel_scheduled_at' => null,
        ]);

        $fresh = $subscription->fresh();

        $this->assertFalse((bool) $fresh->cancel_at_period_end);
        $this->assertNull($fresh->cancel_scheduled_at);
    }

    public function test_plan_changed_by_user_belongs_to_relation_returns_user()
    {
        $org = Organization::factory()->create();
        $actor = User::factory()->create();
        $subscription = Subscription::factory()->create([
            'organization_id' => $org->id,
            'plan_changed_by_user_id' => $actor->id,
        ]);

        $this->assertInstanceOf(User::class, $subscription->planChangedByUser);
        $this->assertTrue($subscription->planChangedByUser->is($actor));
    }

    public function test_plan_changed_by_user_belongs_to_relation_returns_null_when_unset()
    {
        $org = Organization::factory()->create();
        $subscription = Subscription::factory()->create([
            'organization_id' => $org->id,
            'plan_changed_by_user_id' => null,
        ]);

        $this->assertNull($subscription->planChangedByUser);
    }

    public function test_with_scheduled_cancellation_state_sets_both_columns()
    {
        $org = Organization::factory()->create();

        $subscription = Subscription::factory()
            ->withScheduledCancellation()
            ->create(['organization_id' => $org->id]);

        $fresh = $subscription->fresh();

        $this->assertTrue(
            (bool) $fresh->cancel_at_period_end,
            'withScheduledCancellation state must set cancel_at_period_end to true',
        );
        $this->assertNotNull(
            $fresh->cancel_scheduled_at,
            'withScheduledCancellation state must set cancel_scheduled_at to a non-null timestamp',
        );
    }

    public function test_with_scheduled_cancellation_state_preserves_base_attributes()
    {
        $org = Organization::factory()->create();
        $plan = Plan::factory()->create();

        $subscription = Subscription::factory()
            ->withScheduledCancellation()
            ->create([
                'organization_id' => $org->id,
                'plan_id' => $plan->id,
                'status' => 'active',
            ]);

        $fresh = $subscription->fresh();

        $this->assertSame($org->id, $fresh->organization_id);
        $this->assertSame($plan->id, $fresh->plan_id);
        $this->assertSame('active', $fresh->status);
        $this->assertNull(
            $fresh->plan_changed_by_user_id,
            'withScheduledCancellation must not set plan_changed_by_user_id',
        );
    }

    public function test_with_plan_changed_by_state_persists_user_id()
    {
        $org = Organization::factory()->create();
        $actor = User::factory()->create();

        $subscription = Subscription::factory()
            ->withPlanChangedBy($actor)
            ->create(['organization_id' => $org->id]);

        $fresh = $subscription->fresh();

        $this->assertSame(
            $actor->id,
            $fresh->plan_changed_by_user_id,
            'withPlanChangedBy state must persist the provided user id',
        );
        $this->assertTrue(
            $fresh->planChangedByUser->is($actor),
            'planChangedByUser relation must resolve to the actor passed to withPlanChangedBy',
        );
    }

    public function test_with_plan_changed_by_state_does_not_touch_cancellation_columns()
    {
        $org = Organization::factory()->create();
        $actor = User::factory()->create();

        $subscription = Subscription::factory()
            ->withPlanChangedBy($actor)
            ->create(['organization_id' => $org->id]);

        $fresh = $subscription->fresh();

        $this->assertFalse(
            (bool) $fresh->cancel_at_period_end,
            'withPlanChangedBy must not flip cancel_at_period_end',
        );
        $this->assertNull(
            $fresh->cancel_scheduled_at,
            'withPlanChangedBy must not set cancel_scheduled_at',
        );
    }

    public function test_factory_states_can_be_composed()
    {
        $org = Organization::factory()->create();
        $actor = User::factory()->create();

        $subscription = Subscription::factory()
            ->withScheduledCancellation()
            ->withPlanChangedBy($actor)
            ->create(['organization_id' => $org->id]);

        $fresh = $subscription->fresh();

        $this->assertTrue((bool) $fresh->cancel_at_period_end);
        $this->assertNotNull($fresh->cancel_scheduled_at);
        $this->assertSame($actor->id, $fresh->plan_changed_by_user_id);
    }
}
