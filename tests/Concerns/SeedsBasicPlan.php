<?php

namespace Tests\Concerns;

use App\Models\Plan;
use App\Models\Subscription;

trait SeedsBasicPlan
{
    private const BASIC_PLAN_DEFAULT_FEATURES = [
        'max_customers' => 100,
        'max_professionals' => 5,
        'max_users' => 3,
        'max_services' => 20,
    ];

    protected function seedBasicPlanWithCapForKey(int $cap, string $capKey): Plan
    {
        $features = array_merge(self::BASIC_PLAN_DEFAULT_FEATURES, [$capKey => $cap]);

        $plan = Plan::updateOrCreate(
            ['slug' => 'basic'],
            [
                'name' => 'Basic',
                'price_cents' => 7900,
                'currency' => 'BRL',
                'description' => 'Plano básico',
                'is_active' => true,
                'archived_at' => null,
                'features' => $features,
                'trial_days' => 14,
            ],
        );

        Subscription::factory()->create([
            'organization_id' => $this->organization->id,
            'plan_id' => $plan->id,
            'status' => 'active',
        ]);

        return $plan;
    }
}
