<?php

namespace App\Enums\Billing;

enum SubscriptionStatus: string
{
    case Trialing = 'trialing';
    case Active = 'active';
    case Suspended = 'suspended';
    case Canceled = 'canceled';
    case PastDue = 'past_due';

    /**
     * Translate a subscription status into the corresponding
     * organization-level status. `trialing` maps to `trial`; the
     * non-active terminal states (`canceled`, `past_due`) collapse
     * to `suspended` because the org mirror only carries three
     * values (`active`, `trial`, `suspended`).
     */
    public function mirror(): OrganizationStatus
    {
        return match ($this) {
            self::Trialing => OrganizationStatus::Trial,
            self::Active => OrganizationStatus::Active,
            self::Suspended, self::Canceled, self::PastDue => OrganizationStatus::Suspended,
        };
    }
}
