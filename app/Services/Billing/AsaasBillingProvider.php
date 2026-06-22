<?php

namespace App\Services\Billing;

use App\Enums\Billing\SubscriptionStatus;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Admin\AuditLogger;
use BadMethodCallException;
use Carbon\Carbon;
use LogicException;

class AsaasBillingProvider implements BillingProvider
{
    public static function for(Organization $organization): BillingProvider
    {
        return BillingProviderResolver::for($organization);
    }

    public function __construct(protected AuditLogger $auditLogger) {}

    public function listPlans(): array
    {
        $this->guardAsaasUnimplemented(__FUNCTION__);
    }

    public function getCurrentSubscription(Organization $organization): ?Subscription
    {
        $this->guardAsaasUnimplemented(__FUNCTION__);
    }

    public function startTrial(Organization $organization, Plan $plan, Carbon $trialEndsAt, ?User $actor = null): Subscription
    {
        $this->guardAsaasUnimplemented(__FUNCTION__);
    }

    public function changePlan(Organization $organization, Plan $plan, ?User $actor = null): Subscription
    {
        $this->guardAsaasUnimplemented(__FUNCTION__);
    }

    public function cancel(Organization $organization): Subscription
    {
        $this->guardAsaasUnimplemented(__FUNCTION__);
    }

    public function resume(Organization $organization): Subscription
    {
        $this->guardAsaasUnimplemented(__FUNCTION__);
    }

    public function extendTrial(Organization $organization, Carbon $newTrialEnd): Subscription
    {
        $this->guardAsaasUnimplemented(__FUNCTION__);
    }

    public function setStatus(Organization $organization, SubscriptionStatus $status): Subscription
    {
        $this->guardAsaasUnimplemented(__FUNCTION__);
    }

    public function recordManualEvent(Organization $organization, array $payload): void
    {
        $this->guardAsaasUnimplemented(__FUNCTION__);
    }

    public function driver(): string
    {
        return 'asaas';
    }

    /**
     * Fail loudly when the Asaas provider is invoked before the Phase 3
     * implementation (AsaasClient, BillingProviderResolver, DTOs, and the
     * `subscriptions.asaas_*` migrations) is merged. The message is
     * non-stale (it references Phase 3, not Phase 2), names the failing
     * method, and points to the task that will deliver the real behavior.
     *
     * In production, a real Asaas tenant hitting this method is a
     * configuration / deployment bug, not a runtime condition, so we throw
     * `\LogicException` (the PHP SPL exception for "this code path must
     * never execute"). In non-production environments we keep
     * `BadMethodCallException` so test runs and local debugging can
     * distinguish the stub from a genuine application error.
     */
    private function guardAsaasUnimplemented(string $method): never
    {
        $message = sprintf(
            'AsaasBillingProvider::%s is not implemented. The Asaas integration '
            .'is planned for Phase 3 (see .compozy/tasks/subscription-flow-phase-3-asaas/task_07.md). '
            .'Resolve by completing the Phase 3 implementation; do not route Asaas '
            .'tenants to this stub in production.',
            $method,
        );

        if (app()->environment('production')) {
            throw new LogicException($message);
        }

        throw new BadMethodCallException($message);
    }
}
