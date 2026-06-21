<?php

namespace App\Services\Billing;

use App\Enums\Billing\SubscriptionStatus;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Admin\AuditLogger;
use Carbon\Carbon;

interface BillingProvider
{
    public function __construct(AuditLogger $auditLogger);

    /** @return Plan[] */
    public function listPlans(): array;

    public function getCurrentSubscription(Organization $organization): ?Subscription;

    public function startTrial(Organization $organization, Plan $plan, Carbon $trialEndsAt, ?User $actor = null): Subscription;

    public function changePlan(Organization $organization, Plan $plan, ?User $actor = null): Subscription;

    public function cancel(Organization $organization): Subscription;

    public function resume(Organization $organization): Subscription;

    public function extendTrial(Organization $organization, Carbon $newTrialEnd): Subscription;

    public function setStatus(Organization $organization, SubscriptionStatus $status): Subscription;

    public function recordManualEvent(Organization $organization, array $payload): void;

    public function driver(): string;
}
