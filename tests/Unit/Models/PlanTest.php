<?php

namespace Tests\Unit\Models;

use App\Models\Plan;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PlanTest extends TestCase
{
    use RefreshDatabase;

    public function test_active_scope_returns_only_active_non_archived_plans()
    {
        $active = Plan::factory()->create(['is_active' => true, 'archived_at' => null]);
        $archived = Plan::factory()->archived()->create();
        $inactive = Plan::factory()->inactive()->create();

        $activePlans = Plan::active()->get();

        $this->assertCount(1, $activePlans);
        $this->assertTrue($activePlans->contains($active));
        $this->assertFalse($activePlans->contains($archived));
        $this->assertFalse($activePlans->contains($inactive));
    }

    public function test_price_cents_is_cast_to_integer()
    {
        $plan = Plan::factory()->create(['price_cents' => 9900]);

        $this->assertIsInt($plan->price_cents);
        $this->assertSame(9900, $plan->price_cents);
    }

    public function test_archived_at_is_cast_to_carbon()
    {
        $plan = Plan::factory()->archived()->create();

        $this->assertInstanceOf(Carbon::class, $plan->archived_at);
    }

    public function test_is_active_is_cast_to_boolean()
    {
        $plan = Plan::factory()->create(['is_active' => true]);

        $this->assertTrue($plan->is_active);
    }
}
