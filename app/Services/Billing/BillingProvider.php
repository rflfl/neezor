<?php

namespace App\Services\Billing;

use App\Enums\Billing\SubscriptionStatus;
use App\Exceptions\Billing\AsaasValidationException;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Admin\AuditLogger;
use Carbon\Carbon;

interface BillingProvider
{
    public function __construct(AuditLogger $auditLogger);

    /**
     * Resolve the BillingProvider that serves the given organization.
     *
     * The lookup is cached per organization for
     * {@see BillingProviderResolver::CACHE_TTL_SECONDS} seconds; cache must be
     * invalidated via {@see BillingProviderResolver::forget()} when a code path
     * changes the subscription's `provider` column.
     *
     * Implementations delegate to {@see BillingProviderResolver::for()} so the
     * resolution lives in exactly one place. ADR-005; see
     * `.compozy/tasks/subscription-flow-phase-3-asaas/adrs/adr-005.md`.
     */
    public static function for(Organization $organization): self;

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

    /**
     * Start the Pix Automático subscribe flow. Returns a payload with the
     * `qr_code_payload`, `qr_code_image`, `authorization_id`, and `expires_at`
     * keys, ready to be rendered by the front-end modal.
     *
     * Only Asaas tenants reach this code path. Manual tenants are routed away
     * by the controller before the call; the manual implementation throws
     * {@see AsaasValidationException} as a defensive
     * guard so a misrouted request fails loudly with a 422, not a 500.
     *
     * @return array<string, mixed>
     *
     * @throws AsaasValidationException When Asaas
     *                                  rejects the request (invalid CPF/CNPJ, missing consent, etc.).
     */
    public function subscribe(Organization $organization, string $document, string $email, ?User $actor = null): array;

    /**
     * Return the current Pix Automático authorization status for the modal
     * spinner. One of `awaiting_authorization`, `authorized`, `expired`, or
     * `failed`. The controller returns this string plus a 3-second poll
     * interval to the front-end.
     */
    public function getAuthorizationStatus(Organization $organization): string;
}
