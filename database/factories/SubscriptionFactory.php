<?php

namespace Database\Factories;

use App\Models\Organization;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class SubscriptionFactory extends Factory
{
    protected $model = Subscription::class;

    public function definition(): array
    {
        return [
            'organization_id' => Organization::factory(),
            'plan_id' => Plan::factory(),
            'status' => 'active',
            'trial_ends_at' => null,
            'current_period_start' => now(),
            'current_period_end' => now()->addMonth(),
            'last_charge_at' => null,
            'last_payment_status' => null,
            'last_payment_failure_at' => null,
            'provider' => 'manual',
            'provider_subscription_id' => null,
            'asaas_pix_authorization_id' => null,
            'cancel_at_period_end' => false,
            'cancel_scheduled_at' => null,
            'plan_changed_by_user_id' => null,
        ];
    }

    public function trialing(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => 'trialing',
            'trial_ends_at' => now()->addDays(14),
        ]);
    }

    public function canceled(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => 'canceled',
        ]);
    }

    public function withScheduledCancellation(): static
    {
        return $this->state(fn (array $attributes) => [
            'cancel_at_period_end' => true,
            'cancel_scheduled_at' => now(),
        ]);
    }

    public function withPlanChangedBy(User $user): static
    {
        return $this->state(fn (array $attributes) => [
            'plan_changed_by_user_id' => $user->id,
        ]);
    }
}
