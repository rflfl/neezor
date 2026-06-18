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
}
