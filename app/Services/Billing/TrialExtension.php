<?php

namespace App\Services\Billing;

use App\Domain\Organizations\OrganizationWriteGuard;
use App\Exceptions\Billing\InvalidTrialExtensionException;
use App\Exceptions\Billing\NoActiveSubscriptionException;
use App\Exceptions\Billing\OrganizationSuspendedException;
use App\Models\AuditLog;
use App\Models\Organization;
use App\Models\Subscription;
use Carbon\Carbon;

final class TrialExtension
{
    public function extend(Organization $organization, Carbon $newTrialEnd): Subscription
    {
        $result = app(OrganizationWriteGuard::class)->runForOrganization($organization, function (Organization $current) use ($newTrialEnd) {
            $subscription = Subscription::withoutGlobalScope('organization')
                ->where('organization_id', $current->id)
                ->latest('id')
                ->lockForUpdate()
                ->first();

            $restoreTrial = $subscription && $this->wasSuspendedByExpiration($subscription);

            if ($current->status === 'suspended' && ! $restoreTrial) {
                throw new OrganizationSuspendedException;
            }

            if (! $subscription) {
                throw new NoActiveSubscriptionException;
            }

            if ($subscription->status !== 'trialing' && ! $restoreTrial) {
                throw new InvalidTrialExtensionException('Só é possível estender assinaturas em trial ou suspensas por expiração do trial.');
            }

            if ($newTrialEnd->lte(now()) || ($subscription->trial_ends_at && $newTrialEnd->lte($subscription->trial_ends_at))) {
                throw new InvalidTrialExtensionException('A nova data deve ser posterior ao término atual do trial e à data de hoje.');
            }

            $subscription->update([
                'status' => 'trialing',
                'trial_ends_at' => $newTrialEnd,
                'current_period_end' => $newTrialEnd,
            ]);
            $current->update(['status' => 'trial']);

            return $subscription->fresh();
        });
        $organization->refresh();

        return $result;
    }

    private function wasSuspendedByExpiration(Subscription $subscription): bool
    {
        if ($subscription->status !== 'suspended'
            || ! $subscription->trial_ends_at?->isPast()
            || $subscription->last_charge_at !== null
            || $subscription->last_payment_failure_at !== null
            || $subscription->provider_subscription_id !== null
            || $subscription->cancel_at_period_end) {
            return false;
        }

        // Only a recorded trial expiration can reopen a suspended account.
        // Later administrative or payment events must keep their suspension.
        $lastEvent = AuditLog::query()
            ->where('target_type', Organization::class)
            ->where('target_id', $subscription->organization_id)
            ->where(function ($query) {
                $query->where('action', 'like', 'subscription.%')
                    ->orWhereIn('action', ['tenant.suspend', 'tenant.reactivate', 'tenant.change_status']);
            })
            ->latest('id')
            ->first();

        return $lastEvent?->action === 'subscription.trial_expired'
            && ($lastEvent->metadata['previous_trial_ends_at'] ?? null) === $subscription->trial_ends_at->toIso8601String();
    }
}
