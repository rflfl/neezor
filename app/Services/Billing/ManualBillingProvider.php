<?php

namespace App\Services\Billing;

use App\Enums\Billing\SubscriptionStatus;
use App\Exceptions\Billing\NoActiveSubscriptionException;
use App\Exceptions\Billing\OrganizationSuspendedException;
use App\Exceptions\Billing\PlanArchivedException;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\Subscription;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class ManualBillingProvider implements BillingProvider
{
    public function listPlans(): array
    {
        return Plan::active()->orderBy('price_cents')->get()->all();
    }

    public function getCurrentSubscription(Organization $organization): ?Subscription
    {
        return Subscription::where('organization_id', $organization->id)
            ->latest()
            ->first();
    }

    public function startTrial(Organization $organization, Plan $plan, Carbon $trialEndsAt): Subscription
    {
        return DB::transaction(function () use ($organization, $plan, $trialEndsAt) {
            $subscription = Subscription::create([
                'organization_id' => $organization->id,
                'plan_id' => $plan->id,
                'status' => 'trialing',
                'trial_ends_at' => $trialEndsAt,
                'current_period_start' => now(),
                'current_period_end' => $trialEndsAt,
                'provider' => 'manual',
            ]);

            $organization->update([
                'plan' => $plan->slug,
                'status' => 'trial',
            ]);

            return $subscription;
        });
    }

    public function changePlan(Organization $organization, Plan $plan): Subscription
    {
        if ($organization->status === 'suspended') {
            throw new OrganizationSuspendedException;
        }

        if ($plan->archived_at !== null || ! $plan->is_active) {
            throw new PlanArchivedException;
        }

        return DB::transaction(function () use ($organization, $plan) {
            $subscription = $this->getCurrentSubscription($organization);

            if (! $subscription) {
                throw new NoActiveSubscriptionException;
            }

            $subscription->update([
                'plan_id' => $plan->id,
            ]);

            $organization->update([
                'plan' => $plan->slug,
            ]);

            return $subscription->fresh();
        });
    }

    public function cancel(Organization $organization): Subscription
    {
        if ($organization->status === 'suspended') {
            throw new OrganizationSuspendedException;
        }

        return DB::transaction(function () use ($organization) {
            $subscription = $this->getCurrentSubscription($organization);

            if (! $subscription) {
                throw new NoActiveSubscriptionException;
            }

            $subscription->update([
                'status' => 'canceled',
            ]);

            $organization->update([
                'status' => 'suspended',
            ]);

            return $subscription->fresh();
        });
    }

    public function resume(Organization $organization): Subscription
    {
        return DB::transaction(function () use ($organization) {
            $subscription = $this->getCurrentSubscription($organization);

            if (! $subscription) {
                throw new NoActiveSubscriptionException;
            }

            $subscription->update([
                'status' => 'active',
            ]);

            $organization->update([
                'status' => 'active',
            ]);

            return $subscription->fresh();
        });
    }

    public function extendTrial(Organization $organization, Carbon $newTrialEnd): Subscription
    {
        if ($organization->status === 'suspended') {
            throw new OrganizationSuspendedException;
        }

        return DB::transaction(function () use ($organization, $newTrialEnd) {
            $subscription = $this->getCurrentSubscription($organization);

            if (! $subscription) {
                throw new NoActiveSubscriptionException;
            }

            if ($subscription->status !== 'trialing') {
                throw new \RuntimeException('Cannot extend trial: subscription is not in trialing status.');
            }

            $subscription->update([
                'trial_ends_at' => $newTrialEnd,
                'current_period_end' => $newTrialEnd,
            ]);

            return $subscription->fresh();
        });
    }

    public function setStatus(Organization $organization, SubscriptionStatus $status): Subscription
    {
        return DB::transaction(function () use ($organization, $status) {
            $subscription = $this->getCurrentSubscription($organization);

            if (! $subscription) {
                throw new NoActiveSubscriptionException;
            }

            $subscription->update([
                'status' => $status->value,
            ]);

            $organization->update([
                'status' => $status->mirror()->value,
            ]);

            return $subscription->fresh();
        });
    }

    public function recordManualEvent(Organization $organization, array $payload): void
    {
        // No-op for MVP. The audit log consumer (task_06) will handle this.
    }

    public function driver(): string
    {
        return 'manual';
    }
}
