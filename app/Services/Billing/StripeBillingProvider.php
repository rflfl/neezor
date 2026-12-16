<?php

namespace App\Services\Billing;

use App\Enums\Billing\PaymentMethod;
use App\Enums\Billing\SubscriptionStatus;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Admin\AuditLogger;
use BadMethodCallException;
use Carbon\Carbon;

class StripeBillingProvider implements BillingProvider
{
    public static function for(Organization $organization): BillingProvider
    {
        return BillingProviderResolver::for($organization);
    }

    public function __construct(protected AuditLogger $auditLogger) {}

    public function listPlans(): array
    {
        throw new BadMethodCallException('Stripe integration is not implemented. Planned for Phase 4+ (see ADR-003).');
    }

    public function getCurrentSubscription(Organization $organization): ?Subscription
    {
        throw new BadMethodCallException('Stripe integration is not implemented. Planned for Phase 4+ (see ADR-003).');
    }

    public function startTrial(Organization $organization, Plan $plan, Carbon $trialEndsAt, ?User $actor = null): Subscription
    {
        throw new BadMethodCallException('Stripe integration is not implemented. Planned for Phase 4+ (see ADR-003).');
    }

    public function changePlan(Organization $organization, Plan $plan, ?User $actor = null): Subscription
    {
        throw new BadMethodCallException('Stripe integration is not implemented. Planned for Phase 4+ (see ADR-003).');
    }

    public function cancel(Organization $organization): Subscription
    {
        throw new BadMethodCallException('Stripe integration is not implemented. Planned for Phase 4+ (see ADR-003).');
    }

    public function resume(Organization $organization): Subscription
    {
        throw new BadMethodCallException('Stripe integration is not implemented. Planned for Phase 4+ (see ADR-003).');
    }

    public function extendTrial(Organization $organization, Carbon $newTrialEnd): Subscription
    {
        throw new BadMethodCallException('Stripe integration is not implemented. Planned for Phase 4+ (see ADR-003).');
    }

    public function setStatus(Organization $organization, SubscriptionStatus $status): Subscription
    {
        throw new BadMethodCallException('Stripe integration is not implemented. Planned for Phase 4+ (see ADR-003).');
    }

    public function recordManualEvent(Organization $organization, array $payload): void
    {
        throw new BadMethodCallException('Stripe integration is not implemented. Planned for Phase 4+ (see ADR-003).');
    }

    public function subscribe(
        Organization $organization,
        string $document,
        string $email,
        ?User $actor = null,
        ?PaymentMethod $method = null,
        ?array $creditCard = null,
        ?array $creditCardHolderInfo = null,
        ?int $expectedPlanId = null,
    ): array {
        throw new BadMethodCallException('Stripe integration is not implemented. Planned for Phase 4+ (see ADR-003).');
    }

    public function getAuthorizationStatus(Organization $organization): string
    {
        return 'none';
    }

    public function driver(): string
    {
        return 'stripe';
    }
}
