<?php

namespace App\Services\Billing;

use App\Domain\Billing\CurrentEntitlementSnapshot;
use App\Domain\Organizations\OrganizationWriteGuard;
use App\Enums\Billing\PaymentMethod;
use App\Enums\Billing\SubscriptionStatus;
use App\Exceptions\Billing\AsaasValidationException;
use App\Exceptions\Billing\NoActiveSubscriptionException;
use App\Exceptions\Billing\OrganizationSuspendedException;
use App\Exceptions\Billing\PlanArchivedException;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Admin\AuditLogger;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class ManualBillingProvider implements BillingProvider
{
    public static function for(Organization $organization): BillingProvider
    {
        return BillingProviderResolver::for($organization);
    }

    public function __construct(protected AuditLogger $auditLogger) {}

    public function listPlans(): array
    {
        return Plan::active()->orderBy('price_cents')->get()->all();
    }

    public function getCurrentSubscription(Organization $organization): ?Subscription
    {
        return Subscription::query()
            ->withoutGlobalScope('organization')
            ->where('organization_id', $organization->id)
            ->latest('id')
            ->first();
    }

    public function startTrial(Organization $organization, Plan $plan, Carbon $trialEndsAt, ?User $actor = null): Subscription
    {
        $subscription = app(OrganizationWriteGuard::class)->runForOrganization($organization, function () use ($organization, $plan, $trialEndsAt) {
            $snapshot = CurrentEntitlementSnapshot::capture($organization->id, [$plan->id]);
            $organization = $snapshot->organization;
            $plan = $snapshot->plans[$plan->id] ?? throw new PlanArchivedException;
            if ($plan->archived_at !== null || ! $plan->is_active) {
                throw new PlanArchivedException;
            }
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

        $this->auditLogger->log(
            actor: $actor ?? auth()->user(),
            action: 'subscription.started',
            target: $organization,
            metadata: [
                'plan' => $plan->slug,
                'trial_days' => $plan->trial_days,
                'trial_ends_at' => $trialEndsAt->toIso8601String(),
                'source' => 'signup',
            ],
        );

        return $subscription;
    }

    public function changePlan(Organization $organization, Plan $plan, ?User $actor = null): Subscription
    {
        return app(OrganizationWriteGuard::class)->runForOrganization($organization, function () use ($plan, $actor, $organization) {
            $snapshot = CurrentEntitlementSnapshot::capture($organization->id, [$plan->id]);
            $organization = $snapshot->organization;
            $subscription = $snapshot->subscription;
            $plan = $snapshot->plans[$plan->id] ?? throw new PlanArchivedException;
            if ($organization->status === 'suspended') {
                throw new OrganizationSuspendedException;
            }
            if ($plan->archived_at !== null || ! $plan->is_active) {
                throw new PlanArchivedException;
            }
            if ($subscription === null) {
                throw new NoActiveSubscriptionException;
            }

            if ($subscription->status === 'trialing') {
                $subscription->update([
                    'plan_id' => $plan->id,
                    'scheduled_plan_id' => null,
                    'scheduled_plan_starts_at' => null,
                ]);

                $organization->update([
                    'plan' => $plan->slug,
                ]);
            } else {
                $scheduledStartsAt = $subscription->current_period_end ?? now();

                $subscription->update([
                    'scheduled_plan_id' => $plan->id,
                    'scheduled_plan_starts_at' => $scheduledStartsAt,
                ]);
            }

            if ($actor !== null) {
                $subscription->forceFill(['plan_changed_by_user_id' => $actor->id])->save();
            }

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

    public function subscribe(
        Organization $organization,
        string $document,
        string $email,
        ?User $actor = null,
        ?PaymentMethod $method = null,            // ignored by Manual
        ?array $creditCard = null,                // ignored by Manual
        ?array $creditCardHolderInfo = null,      // ignored by Manual
    ): array {
        throw new AsaasValidationException(
            'The subscribe flow is only available for Asaas tenants. Pre-release tenants continue to pay the founder manually.',
        );
    }

    public function getAuthorizationStatus(Organization $organization): string
    {
        return 'none';
    }

    public function driver(): string
    {
        return 'manual';
    }
}
