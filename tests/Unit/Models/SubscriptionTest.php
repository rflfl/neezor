<?php

namespace Tests\Unit\Models;

use App\Models\Organization;
use App\Models\Plan;
use App\Models\Subscription;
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
}
