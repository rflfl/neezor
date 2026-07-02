<?php

namespace Tests\Concerns;

use App\Models\Plan;
use App\Models\Subscription;
use App\Support\Billing\PlanDefaults;

trait SeedsBasicPlan
{
    private const RESOURCE_CAP_KEYS = [
        'customers' => 'max_customers',
        'professionals' => 'max_professionals',
        'services' => 'max_services',
        'users' => 'max_users',
    ];

    protected function seedBasicPlanWithCap(int $cap, string $resource): Plan
    {
        $capKey = self::RESOURCE_CAP_KEYS[$resource]
            ?? throw new \InvalidArgumentException("Unknown resource [{$resource}]");

        $features = array_merge(PlanDefaults::BASIC['features'], [$capKey => $cap]);

        $plan = Plan::updateOrCreate(
            ['slug' => 'basic'],
            [
                'name' => 'Basic',
                'price_cents' => PlanDefaults::BASIC['price_cents'],
                'currency' => 'BRL',
                'description' => 'Plano básico',
                'is_active' => true,
                'archived_at' => null,
                'features' => $features,
                'trial_days' => PlanDefaults::BASIC['trial_days'],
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
