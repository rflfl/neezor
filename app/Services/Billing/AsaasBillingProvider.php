<?php

namespace App\Services\Billing;

use App\Domain\Billing\CurrentEntitlementSnapshot;
use App\Domain\Organizations\OrganizationWriteGuard;
use App\Enums\Billing\PaymentMethod;
use App\Enums\Billing\SubscriptionStatus;
use App\Exceptions\Billing\AsaasValidationException;
use App\Exceptions\Billing\CardResumeNotSupportedException;
use App\Exceptions\Billing\NoActiveSubscriptionException;
use App\Exceptions\Billing\OrganizationSuspendedException;
use App\Exceptions\Billing\PlanArchivedException;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Admin\AuditLogger;
use App\Services\Asaas\AsaasClient;
use App\Services\Asaas\Dto\AsaasPayment;
use App\Services\Asaas\Dto\AsaasPixAuthorization;
use App\Services\Asaas\Dto\AsaasSubscription;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use LogicException;
use Throwable;

class AsaasBillingProvider implements BillingProvider
{
    public static function for(Organization $organization): BillingProvider
    {
        return BillingProviderResolver::for($organization);
    }

    public function __construct(
        protected AuditLogger $auditLogger,
        protected ?AsaasClient $asaasClient = null,
    ) {}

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

    /** Must run inside the organization guard, which fixes the lock order: organization, then subscription. */
    private function lockCurrentSubscription(Organization $organization): Subscription
    {
        return Subscription::query()
            ->withoutGlobalScope('organization')
            ->where('organization_id', $organization->id)
            ->latest('id')
            ->lockForUpdate()
            ->first() ?? throw new NoActiveSubscriptionException;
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
                'price_cents' => $plan->price_cents,
                'status' => SubscriptionStatus::Trialing->value,
                'trial_ends_at' => $trialEndsAt,
                'current_period_start' => now(),
                'current_period_end' => $trialEndsAt,
                'provider' => $this->driver(),
            ]);

            $organization->update([
                'plan' => $plan->slug,
                'status' => 'trial',
            ]);

            return $subscription;
        });

        BillingProviderResolver::forget($organization);

        $this->auditLogger->log(
            actor: $actor ?? auth()->user(),
            action: 'subscription.started',
            target: $organization,
            metadata: [
                'plan' => $plan->slug,
                'trial_days' => $plan->trial_days,
                'trial_ends_at' => $trialEndsAt->toIso8601String(),
                'provider' => $this->driver(),
                'source' => 'signup',
            ],
        );

        return $subscription;
    }

    public function changePlan(Organization $organization, Plan $plan, ?User $actor = null): Subscription
    {
        if ($organization->status === 'suspended') {
            throw new OrganizationSuspendedException;
        }

        if ($plan->archived_at !== null || ! $plan->is_active) {
            throw new PlanArchivedException;
        }

        $subscription = $this->getCurrentSubscription($organization);

        if (! $subscription) {
            throw new NoActiveSubscriptionException;
        }

        $client = $this->asaasClient();

        if ($subscription->provider_subscription_id !== null) {
            try {
                $client->updateSubscriptionValue(
                    $subscription->provider_subscription_id,
                    $plan->price_cents,
                );
            } catch (Throwable $e) {
                Log::warning('[asaas.billing] changePlan: failed to update remote subscription value', [
                    'organization_id' => $organization->id,
                    'subscription_id' => $subscription->id,
                    'exception' => $e->getMessage(),
                ]);

                $this->auditLogger->log(
                    actor: $actor,
                    action: 'subscription.asaas_price_drift',
                    target: $organization,
                    metadata: [
                        'source' => 'asaas_billing_provider',
                        'subscription_id' => $subscription->id,
                        'old_plan_id' => $subscription->plan_id,
                        'new_plan_id' => $plan->id,
                        'new_price_cents' => $plan->price_cents,
                        'error' => $e->getMessage(),
                    ],
                );
            }
        }

        $result = app(OrganizationWriteGuard::class)->runForOrganization($organization, function () use ($plan, $actor, $organization) {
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
                    'price_cents' => $plan->price_cents,
                    'scheduled_price_cents' => null,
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
                    'scheduled_price_cents' => $plan->price_cents,
                    'scheduled_plan_starts_at' => $scheduledStartsAt,
                ]);
            }

            if ($actor !== null) {
                $subscription->forceFill(['plan_changed_by_user_id' => $actor->id])->save();
            }

            return $subscription->fresh();
        });

        BillingProviderResolver::forget($organization);

        return $result;
    }

    public function cancel(Organization $organization): Subscription
    {
        $result = app(OrganizationWriteGuard::class)->runForOrganization($organization, function (Organization $current) {
            if ($current->status === 'suspended') {
                throw new OrganizationSuspendedException;
            }

            $subscription = $this->lockCurrentSubscription($current);

            $subscription->update([
                'status' => SubscriptionStatus::Canceled->value,
            ]);

            $current->update([
                'status' => 'suspended',
            ]);

            return $subscription->fresh();
        });
        $organization->refresh();

        $this->cancelOnAsaas($result, $organization);

        BillingProviderResolver::forget($organization);

        return $result;
    }

    public function resume(Organization $organization): Subscription
    {
        $subscription = $this->getCurrentSubscription($organization);

        if (! $subscription) {
            throw new NoActiveSubscriptionException;
        }

        $method = $subscription->subscriptionMethod();

        if ($method === PaymentMethod::Cartao) {
            // recreateSubscriptionOnAsaas() never re-collects card data (there is
            // no stored PAN/token to reuse — see CardResumeNotSupportedException),
            // so a Cartao resume would otherwise reach Asaas without a `creditCard`
            // payload and fail with an opaque remote validation error.
            throw new CardResumeNotSupportedException;
        }

        $newRemoteId = null;

        try {
            $newRemoteId = $method === PaymentMethod::PixAutomatico
                ? $this->recreateAuthorizationOnAsaas($subscription, $organization)
                : $this->recreateSubscriptionOnAsaas($subscription, $organization);

            $result = app(OrganizationWriteGuard::class)->runForOrganization($organization, function (Organization $current) use ($subscription, $newRemoteId, $method) {
                // Same row whose remote counterpart was recreated above.
                $subscription = Subscription::withoutGlobalScope('organization')->whereKey($subscription->id)->lockForUpdate()->firstOrFail();
                $attributes = [
                    'status' => SubscriptionStatus::Active->value,
                ];

                if ($newRemoteId !== null) {
                    if ($method === PaymentMethod::PixAutomatico) {
                        $attributes['asaas_pix_authorization_id'] = $newRemoteId;
                    } else {
                        $attributes['provider_subscription_id'] = $newRemoteId;
                    }
                }

                $subscription->update($attributes);

                $current->update([
                    'status' => 'active',
                ]);

                return $subscription->fresh();
            });
            // No query here: a failure after the commit would cancel the remote that is now in use.
            $organization->setAttribute('status', 'active')->syncOriginalAttribute('status');

            BillingProviderResolver::forget($organization);

            return $result;
        } catch (Throwable $e) {
            // Rollback: cartao/boleto re-cria a subscription Asaas; Pix re-cria a authorization.
            // O método rollbackOrphanedAuthorization atual só sabe cancelar authorization.
            // Para cartao/boleto, precisamos cancelar a subscription Asaas criada.
            $this->rollbackOrphanedRemote($organization, $subscription, $newRemoteId, $e, $method ?? PaymentMethod::PixAutomatico);

            throw $e;
        }
    }

    /**
     * Cancel a remote resource (Asaas Pix authorization OR Asaas subscription)
     * that was created by a failed `resume()` transaction. Logs an audit row
     * when the rollback itself fails so the operator can reconcile manually.
     */
    private function rollbackOrphanedRemote(
        Organization $organization,
        Subscription $subscription,
        ?string $newRemoteId,
        Throwable $originalError,
        PaymentMethod $method,
    ): void {
        if ($newRemoteId === null) {
            return;
        }

        try {
            $client = $this->asaasClient();

            if ($method === PaymentMethod::PixAutomatico) {
                $client->cancelPixAutomaticAuthorization($newRemoteId);
            } else {
                $client->cancelSubscription($newRemoteId);
            }
        } catch (Throwable $rollbackError) {
            Log::error('[asaas.billing] resume rollback failed: orphaned remote resource', [
                'organization_id' => $organization->id,
                'subscription_id' => $subscription->id,
                'method' => $method->value,
                'orphaned_remote_id' => $newRemoteId,
                'original_error' => $originalError->getMessage(),
                'rollback_error' => $rollbackError->getMessage(),
            ]);

            try {
                $this->auditLogger->log(
                    actor: auth()->user(),
                    action: 'subscription.asaas_resume_orphan',
                    target: $organization,
                    metadata: [
                        'source' => 'asaas_billing_provider',
                        'subscription_id' => $subscription->id,
                        'method' => $method->value,
                        'orphaned_remote_id' => $newRemoteId,
                        'original_error' => $originalError->getMessage(),
                        'rollback_error' => $rollbackError->getMessage(),
                    ],
                );
            } catch (Throwable $auditError) {
                Log::error('[asaas.billing] resume rollback audit log write failed', [
                    'organization_id' => $organization->id,
                    'subscription_id' => $subscription->id,
                    'audit_error' => $auditError->getMessage(),
                ]);
            }
        }
    }

    public function extendTrial(Organization $organization, Carbon $newTrialEnd): Subscription
    {
        return app(TrialExtension::class)->extend($organization, $newTrialEnd);
    }

    public function setStatus(Organization $organization, SubscriptionStatus $status): Subscription
    {
        $result = app(OrganizationWriteGuard::class)->runForOrganization($organization, function (Organization $current) use ($status) {
            $subscription = $this->lockCurrentSubscription($current);

            $subscription->update([
                'status' => $status->value,
            ]);

            $current->update([
                'status' => $status->mirror()->value,
            ]);

            return $subscription->fresh();
        });
        $organization->refresh();

        BillingProviderResolver::forget($organization);

        return $result;
    }

    public function recordManualEvent(Organization $organization, array $payload): void
    {
        // No-op for MVP. The audit log consumer (task_06) will handle this.
    }

    public function driver(): string
    {
        return 'asaas';
    }

    /**
     * Start the subscribe flow for the chosen payment method.
     *
     * Calls the Asaas HTTP client to create a customer (if the org does not
     * already have an `provider_customer_id`) and then dispatches to the
     * method-specific flow (Pix Automático, Cartão or Boleto).
     *
     * The default method is Pix Automático, keeping full backward compatibility
     * with legacy callers that omit the method argument.
     *
     * @return array<string, mixed>
     *
     * @throws AsaasValidationException When the Asaas API rejects the request.
     */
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
        $client = $this->asaasClient();
        $plan = $this->resolvePlanForSubscribe($organization);
        if ($expectedPlanId !== null && $plan->id !== $expectedPlanId) {
            throw new AsaasValidationException('O plano atual mudou. Atualize a página antes de ativar a cobrança.');
        }
        $customerId = $this->ensureAsaasCustomer($organization, $email, $document, $client);

        // Default: Pix Automático (mantém compat total com chamadas legadas).
        $method ??= PaymentMethod::PixAutomatico;

        return match ($method) {
            PaymentMethod::PixAutomatico => $this->subscribePix($organization, $plan, $customerId, $client, $actor),
            PaymentMethod::Cartao => $this->subscribeCartao($organization, $plan, $customerId, $client, $actor, $creditCard, $creditCardHolderInfo),
            PaymentMethod::Boleto => $this->subscribeBoleto($organization, $plan, $customerId, $client, $actor),
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function subscribePix(
        Organization $organization,
        Plan $plan,
        string $customerId,
        AsaasClient $client,
        ?User $actor,
    ): array {
        $authorization = $this->requestPixAuthorization($customerId, $plan, $client);

        $this->persistAuthorizationOnSubscription($organization, $authorization);

        $this->auditLogger->log(
            actor: $actor ?? auth()->user(),
            action: 'subscription.pix_authorization_requested',
            target: $organization,
            metadata: [
                'plan' => $plan->slug,
                'provider' => 'asaas',
                'payment_method' => PaymentMethod::PixAutomatico->value,
                'customer_id' => $customerId,
                'authorization_id' => $authorization->id,
                'source' => 'subscribe_flow',
            ],
        );

        return [
            'id' => $authorization->id,
            'method' => PaymentMethod::PixAutomatico->value,
            'qr_code_payload' => $authorization->qrCodePayload,
            'qr_code_image' => $authorization->qrCodeImage,
            'expires_at' => $authorization->expiresAt,
        ];
    }

    /**
     * Subscribe a tenant to a recurring credit card plan via Asaas.
     * Asaas does not offer client-side tokenization (see B-001 in
     * .specs/project/STATE.md), so the card data submitted by the front-end
     * (raw PAN/CVV, never persisted) is forwarded to Asaas as-is here.
     *
     * The Asaas subscription is created BEFORE the local DB write so a
     * remote failure (Asaas 422) does not persist a half-state locally.
     *
     * @return array<string, mixed>
     *
     * @throws AsaasValidationException When Asaas rejects the token/holder info.
     */
    private function subscribeCartao(
        Organization $organization,
        Plan $plan,
        string $customerId,
        AsaasClient $client,
        ?User $actor,
        ?array $creditCard,
        ?array $creditCardHolderInfo,
    ): array {
        $asaasSubscription = $client->createSubscription(
            $customerId,
            (string) $plan->slug,
            (int) $plan->price_cents,
            PaymentMethod::Cartao,
            $creditCard,
            $creditCardHolderInfo,
        );

        $this->persistAsaasSubscription($organization, $asaasSubscription, PaymentMethod::Cartao);

        $this->auditLogger->log(
            actor: $actor ?? auth()->user(),
            action: 'subscription.payment_method_activated',
            target: $organization,
            metadata: [
                'plan' => $plan->slug,
                'provider' => 'asaas',
                'payment_method' => PaymentMethod::Cartao->value,
                'customer_id' => $customerId,
                'subscription_id' => $asaasSubscription->id,
                'source' => 'subscribe_flow',
            ],
        );

        return [
            'id' => $asaasSubscription->id,
            'method' => PaymentMethod::Cartao->value,
            'subscription_id' => $asaasSubscription->id,
            'status' => $asaasSubscription->status,
            'due_date' => $asaasSubscription->nextDueDate,
            'next_charge_at' => $asaasSubscription->nextDueDate,
        ];
    }

    /**
     * Subscribe a tenant to a recurring boleto plan via Asaas.
     * The boleto URL and barcode are fetched on-demand from the first
     * payment of the subscription (Asaas returns them in the payment
     * resource, not the subscription resource). URLs expire, so we never
     * persist them locally — the front-end calls a follow-up endpoint when
     * it needs to display the boleto.
     *
     * @return array<string, mixed>
     *
     * @throws AsaasValidationException When Asaas rejects the request.
     */
    private function subscribeBoleto(
        Organization $organization,
        Plan $plan,
        string $customerId,
        AsaasClient $client,
        ?User $actor,
    ): array {
        $asaasSubscription = $client->createSubscription(
            $customerId,
            (string) $plan->slug,
            (int) $plan->price_cents,
            PaymentMethod::Boleto,
        );

        $this->persistAsaasSubscription($organization, $asaasSubscription, PaymentMethod::Boleto);

        // Fetch the first payment to surface boleto URL + barcode + due date.
        $firstPayment = $this->fetchFirstPaymentForSubscription($client, $asaasSubscription->id);

        $this->auditLogger->log(
            actor: $actor ?? auth()->user(),
            action: 'subscription.payment_method_activated',
            target: $organization,
            metadata: [
                'plan' => $plan->slug,
                'provider' => 'asaas',
                'payment_method' => PaymentMethod::Boleto->value,
                'customer_id' => $customerId,
                'subscription_id' => $asaasSubscription->id,
                'payment_id' => $firstPayment?->id,
                'source' => 'subscribe_flow',
            ],
        );

        return [
            'id' => $asaasSubscription->id,
            'method' => PaymentMethod::Boleto->value,
            'subscription_id' => $asaasSubscription->id,
            'status' => $asaasSubscription->status,
            'due_date' => $firstPayment?->dueDate,
            'next_charge_at' => $asaasSubscription->nextDueDate,
            'boleto_url' => $firstPayment?->bankSlipUrl,
            'boleto_barcode' => $firstPayment?->identificationField,
        ];
    }

    /**
     * Persist the Asaas subscription id + payment method on the local
     * subscription. Sets `provider = 'asaas'` so the resolver routes the
     * org to the Asaas driver on subsequent calls. Invalidates the
     * resolver cache so the next `BillingProviderResolver::for()` rebuilds
     * the resolution with the new provider value instead of returning the
     * stale provider for up to 60s.
     */
    private function persistAsaasSubscription(
        Organization $organization,
        AsaasSubscription $asaasSubscription,
        PaymentMethod $method,
    ): void {
        $subscription = $this->findSubscription($organization);

        if (! $subscription) {
            return;
        }

        $attributes = [
            'provider' => 'asaas',
            'provider_subscription_id' => $asaasSubscription->id,
            'payment_method' => $method->value,
        ];

        if ($asaasSubscription->nextDueDate !== null) {
            $attributes['next_charge_at'] = Carbon::parse($asaasSubscription->nextDueDate);
        }

        $subscription->update($attributes);

        BillingProviderResolver::forget($organization);
    }

    /**
     * Fetch the first payment for an Asaas subscription (used to surface
     * boleto URL + barcode on the subscribe response). Returns null when
     * the subscription has no payments yet (rare but possible right after
     * creation — the front-end can poll for it).
     */
    private function fetchFirstPaymentForSubscription(AsaasClient $client, string $subscriptionId): ?AsaasPayment
    {
        $payments = $client->listPayments($subscriptionId, limit: 1);

        return $payments[0] ?? null;
    }

    /**
     * Resolve the current Pix Automático authorization status for the modal
     * spinner. Returns one of `awaiting_authorization`, `authorized`,
     * `suspended`, or `failed`. For orgs that have not started the subscribe
     * flow, returns `none`.
     *
     * The status is derived from {@see SubscriptionStatus} (not from the
     * presence of `asaas_pix_authorization_id`) so that a subscription that
     * has been authorized but later transitioned to a non-active state
     * (e.g. `past_due` after a `PAYMENT_OVERDUE` webhook, or `suspended`/
     * `canceled` after a `pix/automatic/authorization/revoked` event) still
     * reports the correct state to the polling front-end.
     */
    public function getAuthorizationStatus(Organization $organization): string
    {
        $subscription = $this->findSubscription($organization);

        if (! $subscription) {
            return 'none';
        }

        $status = SubscriptionStatus::tryFrom($subscription->status);

        return match ($status) {
            SubscriptionStatus::PastDue => 'failed',
            SubscriptionStatus::Suspended, SubscriptionStatus::Canceled => 'suspended',
            SubscriptionStatus::Active => 'authorized',
            SubscriptionStatus::Trialing => $subscription->asaas_pix_authorization_id !== null
                ? 'authorized'
                : 'awaiting_authorization',
            default => 'none',
        };
    }

    /**
     * Resolve the {@see AsaasClient} to use for outbound calls. The
     * constructor injection keeps the seam testable (a Mockery mock can be
     * passed in). Otherwise, build a client from the DB-backed
     * {@see BillingSetting} (admin console), falling back to `.env`/config
     * for any field not yet configured there — see
     * {@see AsaasClient::fromBillingSetting()}.
     *
     * This is resolved lazily, on first actual use, rather than via the
     * `AsaasClient::class` container singleton: Laravel's console kernel
     * eagerly instantiates every registered Artisan command (several of
     * which type-hint this provider) on every `php artisan` invocation, so
     * a DB-touching container binding would run a query before migrations
     * or the DB connection are even ready.
     */
    private function asaasClient(): AsaasClient
    {
        if ($this->asaasClient !== null) {
            return $this->asaasClient;
        }

        $settings = app(BillingSettingsRepository::class);

        return AsaasClient::fromBillingSetting($settings->get());
    }

    /**
     * Resolve the plan the tenant is subscribing to. The controller already
     * validates `plan_id` via {@see SubscribeRequest};
     * this is the defensive re-read from the org's current subscription when
     * no `plan_id` is supplied.
     *
     * @throws AsaasValidationException When no plan can be resolved.
     */
    private function resolvePlanForSubscribe(Organization $organization): Plan
    {
        $subscription = $this->findSubscription($organization);
        $plan = $subscription?->plan ?? Plan::where('slug', $organization->plan)->first();

        if (! $plan || ! $plan->is_active || $plan->archived_at !== null) {
            throw new AsaasValidationException('Não é possível ativar a cobrança: o plano atual não está disponível.');
        }

        $plan = clone $plan;
        if ($subscription !== null) {
            $plan->price_cents = $subscription->billingPriceCents();
        }

        return $plan;
    }

    /**
     * Resolve the Asaas customer ID. If the org already has one persisted
     * (from a previous subscribe attempt or a webhook), reuse it. Otherwise
     * call `AsaasClient::createCustomer` and persist the returned ID.
     *
     * The whole body is wrapped in a single `DB::transaction` and acquires a
     * row-level lock on the `Organization` row via
     * `Organization::lockForUpdate()` at the start. This serializes
     * concurrent `subscribe()` calls for the same organization: a second
     * concurrent call queues at the lock; when the first transaction
     * commits and the lock is released, the second call wakes, re-reads
     * the just-written `provider_customer_id`, and reuses it instead of
     * invoking `createCustomer` again. Without the lock, the check-then-act
     * pattern could let two concurrent requests each observe a `null`
     * `provider_customer_id`, each call `createCustomer`, and each get
     * back a distinct Asaas customer — the local DB would only persist
     * one of them, and the other would be orphaned on the Asaas side,
     * silently breaking webhook routing.
     *
     * The remote `AsaasClient::createCustomer` HTTP call is inside the
     * transaction, so the row-level lock is held for the duration of the
     * HTTP round-trip (typically 100-500ms for Asaas). This is the
     * simpler and safer design: the second concurrent request blocks
     * for that window. For a SaaS billing endpoint that is hit at most
     * once per trial-end per org, this is acceptable.
     *
     * The HTTP call to Asaas and the local `Organization::update` are
     * inside the same `DB::transaction` so a failure in the local write
     * rolls back the transaction and re-throws — but the remote Asaas
     * customer is still created (HTTP calls are not part of the local
     * transaction). To keep the partial-failure window from producing
     * a duplicate Asaas customer on the next `subscribe()` retry, the
     * post-commit `$fresh->fresh()->provider_customer_id` re-read is
     * the source of truth: if it is empty, the local commit was lost
     * (DB connection drop, mid-write server restart, etc.) and we
     * throw a `LogicException` so the controller surfaces a 5xx rather
     * than silently leaving the org with a stale `null` and inviting a
     * duplicate customer on retry.
     */
    private function ensureAsaasCustomer(Organization $organization, string $email, string $document, AsaasClient $client): string
    {
        try {
            $customerId = DB::transaction(function () use ($organization, $client, $email, $document) {
                $fresh = Organization::query()
                    ->lockForUpdate()
                    ->find($organization->id);

                $existing = $fresh->provider_customer_id;

                if (is_string($existing) && $existing !== '') {
                    if ($fresh->billing_document === null) {
                        $fresh->update(['billing_document' => $document]);
                    }

                    return $existing;
                }

                try {
                    $created = $client->createCustomer(
                        $organization->name,
                        $email,
                        $document,
                        $organization->id,
                    );
                } catch (Throwable $e) {
                    if (! $e instanceof AsaasValidationException) {
                        Log::error('[asaas.billing] createCustomer failed', [
                            'organization_id' => $organization->id,
                            'exception' => $e->getMessage(),
                        ]);
                    }
                    throw $e;
                }

                $fresh->update([
                    'provider_customer_id' => $created->id,
                    'billing_document' => $document,
                ]);

                $persisted = $fresh->fresh()->provider_customer_id;

                if (! is_string($persisted) || $persisted === '') {
                    Log::error('[asaas.billing] createCustomer succeeded but provider_customer_id was not persisted', [
                        'organization_id' => $organization->id,
                        'remote_customer_id' => $created->id,
                    ]);

                    throw new LogicException(
                        'Asaas customer was created remotely but could not be persisted '
                        .'on the local organization. The subscribe flow must be retried '
                        .'manually after the local database is healthy; an automatic '
                        .'retry would produce a duplicate Asaas customer.'
                    );
                }

                return $created->id;
            });
        } catch (Throwable $e) {
            if (! $e instanceof AsaasValidationException && ! $e instanceof LogicException) {
                Log::error('[asaas.billing] ensureAsaasCustomer failed', [
                    'organization_id' => $organization->id,
                    'exception' => $e->getMessage(),
                ]);
            }
            throw $e;
        }

        return $customerId;
    }

    /**
     * Request a Pix Automático authorization for the given plan.
     */
    private function requestPixAuthorization(string $customerId, Plan $plan, AsaasClient $client): AsaasPixAuthorization
    {
        return $client->createPixAutomaticAuthorization(
            $customerId,
            (string) $plan->slug,
            (int) $plan->price_cents,
        );
    }

    /**
     * Persist the Asaas authorization identifier on the local subscription so
     * the polling endpoint and the webhook handler can correlate events. A
     * no-op when the org has no subscription (the request reaches `subscribe`
     * from a trialing/suspended org that has the subscription row already).
     *
     * The customer identifier is not persisted here — it is already stored
     * on the `Organization::provider_customer_id` column by
     * {@see ensureAsaasCustomer} and recorded in the audit log written by
     * `subscribe()`, so duplicating it on the subscription row would be
     * redundant.
     *
     * Also sets `provider = 'asaas'` on the subscription row so subsequent
     * `BillingProviderResolver::resolveFresh` calls map the org to the
     * Asaas driver instead of the `manual` driver that `startTrial` wrote at
     * signup. The `BillingProviderResolver` cache is invalidated so the next
     * `for()` call rebuilds the resolution with the new provider value
     * instead of returning the stale `manual` provider for up to 60s.
     */
    private function persistAuthorizationOnSubscription(Organization $organization, AsaasPixAuthorization $authorization): void
    {
        $subscription = $this->findSubscription($organization);

        if (! $subscription) {
            return;
        }

        $subscription->update([
            'provider' => 'asaas',
            'asaas_pix_authorization_id' => $authorization->id,
        ]);

        BillingProviderResolver::forget($organization);
    }

    /**
     * Find the local subscription for the given organization, bypassing the
     * `BelongsToOrganization` global scope (the caller may or may not have
     * set the tenant; the provider must work in both cases).
     */
    private function findSubscription(Organization $organization): ?Subscription
    {
        return Subscription::query()
            ->withoutGlobalScope('organization')
            ->where('organization_id', $organization->id)
            ->latest('id')
            ->first();
    }

    /**
     * Mirror a local cancellation to the Asaas side. The local DB
     * transaction has already committed; if either Asaas call fails, log
     * the drift and write a `subscription.asaas_cancel_drift` audit row
     * so the operator can resolve it manually (the daily
     * `subscriptions:reconcile-asaas` cycle will also detect the drift
     * if the local status is `canceled` but the Asaas subscription is
     * still active).
     *
     * The Asaas HTTP calls are kept outside the `DB::transaction` to
     * avoid holding the subscription row lock for the round-trip.
     */
    private function cancelOnAsaas(Subscription $subscription, Organization $organization): void
    {
        $client = $this->asaasClient();

        $errors = [];

        if ($subscription->asaas_pix_authorization_id !== null) {
            try {
                $client->cancelPixAutomaticAuthorization(
                    $subscription->asaas_pix_authorization_id,
                );
            } catch (Throwable $e) {
                $errors[] = [
                    'call' => 'cancelPixAutomaticAuthorization',
                    'authorization_id' => $subscription->asaas_pix_authorization_id,
                    'exception' => $e->getMessage(),
                ];
            }
        }

        if ($subscription->provider_subscription_id !== null) {
            try {
                $client->cancelSubscription($subscription->provider_subscription_id);
            } catch (Throwable $e) {
                $errors[] = [
                    'call' => 'cancelSubscription',
                    'subscription_id' => $subscription->provider_subscription_id,
                    'exception' => $e->getMessage(),
                ];
            }
        }

        if ($errors === []) {
            return;
        }

        Log::error('[asaas.billing] cancel drift: Asaas side did not accept cancellation', [
            'organization_id' => $organization->id,
            'subscription_id' => $subscription->id,
            'errors' => $errors,
        ]);

        $this->auditLogger->log(
            actor: auth()->user(),
            action: 'subscription.asaas_cancel_drift',
            target: $organization,
            metadata: [
                'source' => 'asaas_billing_provider',
                'subscription_id' => $subscription->id,
                'errors' => $errors,
            ],
        );
    }

    /**
     * Recreate a Pix Automático authorization for a resumed Asaas
     * subscription. Returns the new authorization id when one is created,
     * or `null` when the org has no `provider_customer_id` yet (e.g. the
     * subscription was never linked to Asaas) — in that case the local
     * `resume` proceeds without a new authorization id.
     *
     * The Asaas HTTP call is made before the local DB transaction; if it
     * fails, the local subscription is left in its current (canceled)
     * status and the exception bubbles up to the controller, which is the
     * safe direction (we never want the tenant to see "active" locally
     * while Asaas is unaware of any active authorization).
     */
    private function recreateAuthorizationOnAsaas(Subscription $subscription, Organization $organization): ?string
    {
        $customerId = $organization->provider_customer_id;

        if (! is_string($customerId) || $customerId === '') {
            return null;
        }

        $plan = $subscription->plan;

        if ($plan === null) {
            return null;
        }

        $client = $this->asaasClient();

        $authorization = $client->createPixAutomaticAuthorization(
            $customerId,
            (string) $plan->slug,
            (int) $subscription->billingPriceCents(),
        );

        return $authorization->id;
    }

    /**
     * Recreate an Asaas subscription for a resumed tenant that uses
     * cartao/boleto (not Pix Automático — that path uses
     * `recreateAuthorizationOnAsaas`).
     *
     * Returns the new subscription id when one is created, or null when
     * the org has no `provider_customer_id` yet (the local `resume`
     * proceeds without a new subscription id in that case).
     *
     * For cartao: a brand-new card token must be supplied by the
     * front-end via the resume endpoint; the simplest resume keeps using
     * the existing remote subscription's payment method by re-creating
     * with the same `billingType` and letting Asaas re-tokenize. The
     * front-end route should be: when the user re-activates, they go
     * through the same `subscribe` flow with the same cartao/boleto
     * choice and the provider will go through `subscribeCartao` /
     * `subscribeBoleto` again — this helper is reserved for the
     * reconciliation job and admin re-activation flows.
     *
     * @throws AsaasValidationException When Asaas rejects the request.
     */
    private function recreateSubscriptionOnAsaas(Subscription $subscription, Organization $organization): ?string
    {
        $customerId = $organization->provider_customer_id;

        if (! is_string($customerId) || $customerId === '') {
            return null;
        }

        $plan = $subscription->plan;

        if ($plan === null) {
            return null;
        }

        $method = $subscription->subscriptionMethod();

        if ($method === PaymentMethod::PixAutomatico) {
            // Pix path: caller should use recreateAuthorizationOnAsaas instead.
            return null;
        }

        $client = $this->asaasClient();

        $asaasSubscription = $client->createSubscription(
            $customerId,
            (string) $plan->slug,
            (int) $subscription->billingPriceCents(),
            $method,
        );

        return $asaasSubscription->id;
    }
}
