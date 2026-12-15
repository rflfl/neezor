<?php

namespace Tests\Unit\Support\Billing;

use App\Support\Billing\PlanDefaults;
use Tests\TestCase;

class PlanDefaultsTest extends TestCase
{
    public function test_basic_launch_defaults_match_documented_values(): void
    {
        $this->assertSame([
            'price_cents' => 5990,
            'trial_days' => 14,
            'features' => [
                'max_customers' => null,
                'max_professionals' => 5,
                'max_users' => 3,
                'max_services' => 20,
            ],
        ], PlanDefaults::BASIC);
    }

    public function test_pro_launch_defaults_match_documented_values(): void
    {
        $this->assertSame([
            'price_cents' => 14990,
            'trial_days' => 14,
            'features' => [
                'max_customers' => null,
                'max_professionals' => 25,
                'max_users' => 10,
                'max_services' => 100,
            ],
        ], PlanDefaults::PRO);
    }

    public function test_enterprise_launch_defaults_match_documented_values(): void
    {
        $this->assertSame([
            'price_cents' => 44990,
            'trial_days' => 14,
            'features' => [
                'max_customers' => null,
                'max_professionals' => 200,
                'max_users' => 50,
                'max_services' => 5000,
            ],
        ], PlanDefaults::ENTERPRISE);
    }

    public function test_launch_plans_index_contains_all_three_tiers(): void
    {
        $this->assertSame(['basic', 'pro', 'enterprise'], array_keys(PlanDefaults::LAUNCH_PLANS));
        $this->assertSame(PlanDefaults::BASIC, PlanDefaults::LAUNCH_PLANS['basic']);
        $this->assertSame(PlanDefaults::PRO, PlanDefaults::LAUNCH_PLANS['pro']);
        $this->assertSame(PlanDefaults::ENTERPRISE, PlanDefaults::LAUNCH_PLANS['enterprise']);
    }

    public function test_for_slug_returns_matching_launch_plan(): void
    {
        $this->assertSame(PlanDefaults::BASIC, PlanDefaults::forSlug('basic'));
        $this->assertSame(PlanDefaults::PRO, PlanDefaults::forSlug('pro'));
        $this->assertSame(PlanDefaults::ENTERPRISE, PlanDefaults::forSlug('enterprise'));
    }

    public function test_for_slug_throws_for_unknown_slug(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Unknown plan slug [mystery]');

        PlanDefaults::forSlug('mystery');
    }
}
