<?php

namespace App\Enums\Billing;

enum OrganizationStatus: string
{
    case Active = 'active';
    case Trial = 'trial';
    case Suspended = 'suspended';

    /**
     * Reverse-derive a subscription status from an organization
     * status. `trial` maps to `trialing`; `suspended` maps to
     * `suspended` (the super-admin API never produces
     * `canceled` or `past_due` from the change-status endpoint,
     * and Phase 2 PSP webhooks will use the `SubscriptionStatus`
     * enum directly).
     */
    public function toSubscriptionStatus(): SubscriptionStatus
    {
        return match ($this) {
            self::Active => SubscriptionStatus::Active,
            self::Trial => SubscriptionStatus::Trialing,
            self::Suspended => SubscriptionStatus::Suspended,
        };
    }
}
