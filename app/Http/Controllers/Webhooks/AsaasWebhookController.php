<?php

namespace App\Http\Controllers\Webhooks;

use App\Enums\Billing\SubscriptionStatus;
use App\Http\Controllers\Controller;
use App\Models\AsaasWebhookEvent;
use App\Models\Organization;
use App\Models\Subscription;
use App\Services\Admin\AuditLogger;
use App\Services\Billing\BillingProviderResolver;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

final class AsaasWebhookController extends Controller
{
    public function handle(Request $request): JsonResponse
    {
        $eventType = 'unknown';
        $eventId = null;

        try {
            $payload = $request->json()->all();

            if (! is_array($payload) || empty($payload['event']) || empty($payload['id'])) {
                $eventId = is_array($payload) ? ($payload['id'] ?? null) : null;
                $eventType = is_array($payload) ? ($payload['event'] ?? 'unknown') : 'unknown';

                $this->recordAndLog([
                    'asaas_event_id' => $eventId ? (string) $eventId : 'malformed_'.uniqid('', true),
                    'event_type' => is_string($eventType) ? $eventType : 'unknown',
                    'payload' => is_array($payload) ? $payload : ['raw' => $request->getContent()],
                    'processed_at' => now(),
                    'processing_error' => 'malformed_payload',
                ]);

                return response()->json(['ok' => true]);
            }

            $eventType = (string) $payload['event'];
            $eventId = (string) $payload['id'];

            Log::info('[asaas.webhook] Received', [
                'event' => $eventType,
                'asaas_event_id' => $eventId,
            ]);

            $row = $this->insertIdempotencyRow($eventId, $eventType, $payload);

            if ($row === null) {
                Log::info('[asaas.webhook] Idempotent skip', [
                    'asaas_event_id' => $eventId,
                ]);

                return response()->json(['ok' => true]);
            }

            $this->dispatchEvent($row, $payload);

            return response()->json(['ok' => true]);
        } catch (Throwable $e) {
            $errorMessage = $e->getMessage();

            Log::error('[asaas.webhook] Processing error', [
                'event' => $eventType,
                'asaas_event_id' => $eventId,
                'exception' => $errorMessage,
            ]);

            try {
                $this->updateRowError($eventId, $eventType, $errorMessage);
            } catch (Throwable $inner) {
                Log::error('[asaas.webhook] Failed to record processing_error', [
                    'exception' => $inner->getMessage(),
                ]);
            }

            return response()->json(['ok' => true]);
        }
    }

    private function insertIdempotencyRow(string $eventId, string $eventType, array $payload): ?AsaasWebhookEvent
    {
        try {
            return AsaasWebhookEvent::create([
                'asaas_event_id' => $eventId,
                'event_type' => $eventType,
                'payload' => $payload,
            ]);
        } catch (QueryException $e) {
            if ($this->isUniqueViolation($e)) {
                return null;
            }

            throw $e;
        }
    }

    /**
     * Driver → unique-violation code matrix (PHPUnit runs against SQLite;
     * production runs PostgreSQL per README.md `DB_CONNECTION=pgsql`):
     *
     * - PostgreSQL: SQLSTATE `23505` (unique_violation)
     * - MySQL/MariaDB: SQLSTATE `23000` (integrity_constraint_violation,
     *   MySQL's class for all constraint violations) + driver error code
     *   `1062` (ER_DUP_ENTRY) in `errorInfo[1]`
     * - SQLite: SQLSTATE `23000` + driver error code `19`
     *   (SQLITE_CONSTRAINT) in `errorInfo[1]`, or the message fallback
     *   below (PDO's SQLite driver doesn't always populate `errorInfo`)
     *
     * If a new database driver is ever added, its unique-violation code
     * must be added here explicitly — this check does not fail open.
     */
    private function isUniqueViolation(QueryException $e): bool
    {
        $sqlState = $e->getCode();
        $errorInfo = $e->errorInfo ?? [];

        if (in_array($sqlState, ['23000', '23505'], true)) {
            return true;
        }

        if (isset($errorInfo[1]) && in_array((int) $errorInfo[1], [1062, 19], true)) {
            return true;
        }

        return str_contains($e->getMessage(), 'UNIQUE constraint failed')
            || str_contains($e->getMessage(), 'Duplicate entry');
    }

    private function dispatchEvent(AsaasWebhookEvent $row, array $payload): void
    {
        $event = (string) ($payload['event'] ?? '');
        $subscriptionId = $payload['subscription'] ?? null;

        $subscription = null;
        if ($subscriptionId) {
            $subscription = Subscription::query()
                ->withoutGlobalScope('organization')
                ->where('provider_subscription_id', (string) $subscriptionId)
                ->first();
        }

        if (! $subscription && in_array($event, [
            'PAYMENT_RECEIVED', 'PAYMENT_CONFIRMED', 'PAYMENT_RECEIVED_IN_CASH',
            'PAYMENT_OVERDUE', 'PAYMENT_DELETED',
            'PAYMENT_REFUNDED', 'PAYMENT_REFUND_IN_PROGRESS',
            'PAYMENT_CHARGEBACK_REQUESTED', 'PAYMENT_CHARGEBACK_DISPUTE',
            'SUBSCRIPTION_DELETED', 'SUBSCRIPTION_INACTIVATED',
            'PIX_AUTOMATIC_RECURRING_AUTHORIZATION_ACTIVATED',
            'PIX_AUTOMATIC_RECURRING_AUTHORIZATION_CANCELLED',
            'PIX_AUTOMATIC_RECURRING_AUTHORIZATION_EXPIRED',
            'PIX_AUTOMATIC_RECURRING_AUTHORIZATION_REFUSED',
            'PIX_AUTOMATIC_RECURRING_AUTHORIZATION_CREATED',
            'PIX_AUTOMATIC_RECURRING_PAYMENT_INSTRUCTION_CREATED',
            'PIX_AUTOMATIC_RECURRING_PAYMENT_INSTRUCTION_SCHEDULED',
            'PIX_AUTOMATIC_RECURRING_PAYMENT_INSTRUCTION_REFUSED',
            'PIX_AUTOMATIC_RECURRING_PAYMENT_INSTRUCTION_CANCELLED',
            'PAYMENT_BOLETO_VIEWED',
            'PAYMENT_DUNNING_REQUESTED', 'PAYMENT_DUNNING_RECEIVED', 'PAYMENT_DUNNING_DONE',
        ], true) && ! empty($payload['customer'])) {
            $organization = Organization::query()
                ->where('provider_customer_id', (string) $payload['customer'])
                ->first();

            if ($organization) {
                DB::transaction(function () use ($organization, $subscriptionId, &$subscription) {
                    $subscription = Subscription::query()
                        ->withoutGlobalScope('organization')
                        ->where('organization_id', $organization->id)
                        ->orderByDesc('id')
                        ->lockForUpdate()
                        ->first();

                    if ($subscription && $subscriptionId && (string) $subscription->provider_subscription_id !== (string) $subscriptionId) {
                        $subscription->update([
                            'provider_subscription_id' => (string) $subscriptionId,
                        ]);
                    }
                });
            }
        }

        if (! $subscription) {
            $row->update([
                'processed_at' => now(),
                'processing_error' => 'unknown_subscription',
            ]);

            Log::info('[asaas.webhook] Unknown subscription', [
                'asaas_event_id' => $row->asaas_event_id,
                'event' => $event,
            ]);

            return;
        }

        $row->update([
            'organization_id' => $subscription->organization_id,
            'subscription_id' => $subscription->id,
        ]);

        $providerSubscriptionIdChanged = $subscription->wasChanged('provider_subscription_id');

        match ($event) {
            'PAYMENT_RECEIVED', 'PAYMENT_CONFIRMED', 'PAYMENT_RECEIVED_IN_CASH' => $this->handlePaymentReceived($row, $subscription, $payload),
            'PAYMENT_OVERDUE', 'PAYMENT_DELETED' => $this->handlePaymentOverdue($row, $subscription, $payload),
            'PAYMENT_REFUNDED', 'PAYMENT_REFUND_IN_PROGRESS' => $this->handlePaymentRefunded($row, $subscription, $payload),
            'PAYMENT_CHARGEBACK_REQUESTED', 'PAYMENT_CHARGEBACK_DISPUTE' => $this->handlePaymentChargeback($row, $subscription, $payload),
            'SUBSCRIPTION_DELETED' => $this->handleSubscriptionDeleted($row, $subscription, $payload),
            'SUBSCRIPTION_INACTIVATED' => $this->handleSubscriptionInactivated($row, $subscription, $payload),
            'PIX_AUTOMATIC_RECURRING_AUTHORIZATION_ACTIVATED' => $this->handlePixAuthorizationActivated($row, $subscription, $payload),
            'PIX_AUTOMATIC_RECURRING_AUTHORIZATION_CANCELLED' => $this->handlePixAuthorizationCancelled($row, $subscription, $payload),
            'PIX_AUTOMATIC_RECURRING_AUTHORIZATION_EXPIRED' => $this->handlePixAuthorizationExpired($row, $subscription, $payload),
            'PIX_AUTOMATIC_RECURRING_AUTHORIZATION_REFUSED' => $this->handlePixAuthorizationRefused($row, $subscription, $payload),
            'PIX_AUTOMATIC_RECURRING_AUTHORIZATION_CREATED' => $this->handlePixAuthorizationCreated($row, $subscription, $payload),
            'PIX_AUTOMATIC_RECURRING_PAYMENT_INSTRUCTION_CREATED' => $this->handlePaymentInstructionCreated($row, $subscription, $payload),
            'PIX_AUTOMATIC_RECURRING_PAYMENT_INSTRUCTION_SCHEDULED' => $this->handlePaymentInstructionScheduled($row, $subscription, $payload),
            'PIX_AUTOMATIC_RECURRING_PAYMENT_INSTRUCTION_REFUSED' => $this->handlePaymentInstructionRefused($row, $subscription, $payload),
            'PIX_AUTOMATIC_RECURRING_PAYMENT_INSTRUCTION_CANCELLED' => $this->handlePaymentInstructionCancelled($row, $subscription, $payload),
            'PAYMENT_BOLETO_VIEWED' => $this->handleBoletoViewed($row, $subscription, $payload),
            'PAYMENT_DUNNING_REQUESTED' => $this->handleDunningRequested($row, $subscription, $payload),
            'PAYMENT_DUNNING_RECEIVED' => $this->handleDunningReceived($row, $subscription, $payload),
            'PAYMENT_DUNNING_DONE' => $this->handleDunningDone($row, $subscription, $payload),
            default => $this->handleUnhandled($row, $event),
        };

        if ($providerSubscriptionIdChanged && $subscription->organization) {
            BillingProviderResolver::forget($subscription->organization);
        }
    }

    private function handlePaymentReceived(AsaasWebhookEvent $row, Subscription $subscription, array $payload): void
    {
        $previousStatus = $subscription->status;

        if ($previousStatus === SubscriptionStatus::Canceled->value) {
            $this->recordForensicSkip(
                row: $row,
                subscription: $subscription,
                payload: $payload,
                event: (string) $payload['event'],
                auditAction: 'subscription.payment_received_after_cancel',
            );

            return;
        }

        $chargeAt = data_get($payload, 'payment.paymentDate')
            ?? data_get($payload, 'payment.confirmedDate')
            ?? data_get($payload, 'payment.clientPaymentDate')
            ?? data_get($payload, 'dateCreated')
            ?? data_get($payload, 'eventDate')
            ?? now();

        DB::transaction(function () use ($subscription, $previousStatus, $payload, $chargeAt) {
            $subscription->update([
                'last_charge_at' => $chargeAt,
                'last_payment_status' => 'paid',
            ]);

            if ($previousStatus === SubscriptionStatus::PastDue->value) {
                $subscription->update(['status' => SubscriptionStatus::Active->value]);
                $subscription->organization?->update(['status' => 'active']);

                app(AuditLogger::class)->log(
                    actor: null,
                    action: 'subscription.payment_recovered',
                    target: $subscription->organization,
                    metadata: [
                        'asaas_event_id' => $payload['id'] ?? null,
                        'amount' => $payload['payment']['value'] ?? null,
                        'previous_status' => $previousStatus,
                        'recovery_window' => 'within_grace',
                        'source' => 'asaas_webhook',
                        'subscription_id' => $subscription->id,
                    ],
                );
            } elseif ($previousStatus === SubscriptionStatus::Suspended->value) {
                $subscription->update(['status' => SubscriptionStatus::Active->value]);
                $subscription->organization?->update(['status' => 'active']);

                app(AuditLogger::class)->log(
                    actor: null,
                    action: 'subscription.payment_recovered',
                    target: $subscription->organization,
                    metadata: [
                        'asaas_event_id' => $payload['id'] ?? null,
                        'amount' => $payload['payment']['value'] ?? null,
                        'previous_status' => $previousStatus,
                        'recovery_window' => 'post_grace',
                        'source' => 'asaas_webhook',
                        'subscription_id' => $subscription->id,
                    ],
                );
            } else {
                app(AuditLogger::class)->log(
                    actor: null,
                    action: 'subscription.payment_succeeded',
                    target: $subscription->organization,
                    metadata: [
                        'asaas_event_id' => $payload['id'] ?? null,
                        'amount' => $payload['payment']['value'] ?? null,
                        'previous_status' => $previousStatus,
                        'source' => 'asaas_webhook',
                        'subscription_id' => $subscription->id,
                    ],
                );
            }
        });

        $row->update([
            'processed_at' => now(),
            'processing_error' => null,
        ]);
    }

    private function handlePaymentOverdue(AsaasWebhookEvent $row, Subscription $subscription, array $payload): void
    {
        $eventName = $payload['event'] === 'PAYMENT_DELETED' ? 'PAYMENT_DELETED' : 'PAYMENT_OVERDUE';

        if (in_array($subscription->status, [
            SubscriptionStatus::Canceled->value,
            SubscriptionStatus::Suspended->value,
        ], true)) {
            $this->recordForensicSkip(
                row: $row,
                subscription: $subscription,
                payload: $payload,
                event: $eventName,
                auditAction: $subscription->status === SubscriptionStatus::Canceled->value
                    ? 'subscription.payment_failed_after_cancel'
                    : 'subscription.payment_failed_after_suspension',
            );

            return;
        }

        DB::transaction(function () use ($subscription, $payload, $eventName) {
            $subscription->update([
                'last_payment_status' => 'overdue',
                'last_payment_failure_at' => now(),
                'status' => SubscriptionStatus::PastDue->value,
            ]);

            app(AuditLogger::class)->log(
                actor: null,
                action: 'subscription.payment_failed',
                target: $subscription->organization,
                metadata: [
                    'asaas_event_id' => $payload['id'] ?? null,
                    'source_event' => $eventName,
                    'source' => 'asaas_webhook',
                    'subscription_id' => $subscription->id,
                ],
            );
        });

        $row->update([
            'processed_at' => now(),
            'processing_error' => null,
        ]);
    }

    private function handlePaymentRefunded(AsaasWebhookEvent $row, Subscription $subscription, array $payload): void
    {
        if (in_array($subscription->status, [
            SubscriptionStatus::Canceled->value,
            SubscriptionStatus::Suspended->value,
        ], true)) {
            $this->recordForensicSkip(
                row: $row,
                subscription: $subscription,
                payload: $payload,
                event: (string) $payload['event'],
                auditAction: $subscription->status === SubscriptionStatus::Canceled->value
                    ? 'subscription.charge_refunded_after_cancel'
                    : 'subscription.charge_refunded_after_suspension',
            );

            return;
        }

        DB::transaction(function () use ($subscription, $payload) {
            $subscription->update([
                'last_payment_status' => 'refunded',
            ]);

            app(AuditLogger::class)->log(
                actor: null,
                action: 'subscription.charge_refunded',
                target: $subscription->organization,
                metadata: [
                    'asaas_event_id' => $payload['id'] ?? null,
                    'source' => 'asaas_webhook',
                    'subscription_id' => $subscription->id,
                ],
            );
        });

        $row->update([
            'processed_at' => now(),
            'processing_error' => null,
        ]);
    }

    private function handlePaymentChargeback(AsaasWebhookEvent $row, Subscription $subscription, array $payload): void
    {
        $eventName = $payload['event'] === 'PAYMENT_CHARGEBACK_DISPUTE' ? 'PAYMENT_CHARGEBACK_DISPUTE' : 'PAYMENT_CHARGEBACK_REQUESTED';

        if (in_array($subscription->status, [
            SubscriptionStatus::Canceled->value,
            SubscriptionStatus::Suspended->value,
        ], true)) {
            $this->recordForensicSkip(
                row: $row,
                subscription: $subscription,
                payload: $payload,
                event: $eventName,
                auditAction: $subscription->status === SubscriptionStatus::Canceled->value
                    ? 'subscription.charge_chargeback_after_cancel'
                    : 'subscription.charge_chargeback_after_suspension',
            );

            return;
        }

        DB::transaction(function () use ($subscription, $payload, $eventName) {
            $subscription->update([
                'last_payment_status' => 'chargeback',
            ]);

            app(AuditLogger::class)->log(
                actor: null,
                action: 'subscription.charge_chargeback',
                target: $subscription->organization,
                metadata: [
                    'asaas_event_id' => $payload['id'] ?? null,
                    'source_event' => $eventName,
                    'source' => 'asaas_webhook',
                    'subscription_id' => $subscription->id,
                ],
            );
        });

        $row->update([
            'processed_at' => now(),
            'processing_error' => null,
        ]);
    }

    private function handleSubscriptionDeleted(AsaasWebhookEvent $row, Subscription $subscription, array $payload): void
    {
        if (in_array($subscription->status, [
            SubscriptionStatus::Canceled->value,
            SubscriptionStatus::Suspended->value,
        ], true)) {
            $this->recordForensicSkip(
                row: $row,
                subscription: $subscription,
                payload: $payload,
                event: 'SUBSCRIPTION_DELETED',
                auditAction: $subscription->status === SubscriptionStatus::Canceled->value
                    ? 'subscription.cancellation_finalized_after_cancel'
                    : 'subscription.cancellation_finalized_after_suspension',
            );

            return;
        }

        DB::transaction(function () use ($subscription, $payload) {
            $subscription->update([
                'status' => SubscriptionStatus::Canceled->value,
            ]);
            $subscription->organization?->update(['status' => 'suspended']);

            app(AuditLogger::class)->log(
                actor: null,
                action: 'subscription.cancellation_finalized',
                target: $subscription->organization,
                metadata: [
                    'asaas_event_id' => $payload['id'] ?? null,
                    'source' => 'asaas_webhook',
                    'subscription_id' => $subscription->id,
                ],
            );
        });

        $row->update([
            'processed_at' => now(),
            'processing_error' => null,
        ]);
    }

    private function handleSubscriptionInactivated(AsaasWebhookEvent $row, Subscription $subscription, array $payload): void
    {
        if (in_array($subscription->status, [
            SubscriptionStatus::Canceled->value,
            SubscriptionStatus::Suspended->value,
        ], true)) {
            $this->recordForensicSkip(
                row: $row,
                subscription: $subscription,
                payload: $payload,
                event: 'SUBSCRIPTION_INACTIVATED',
                auditAction: $subscription->status === SubscriptionStatus::Canceled->value
                    ? 'subscription.suspended_by_asaas_after_cancel'
                    : 'subscription.suspended_by_asaas_after_suspension',
            );

            return;
        }

        DB::transaction(function () use ($subscription, $payload) {
            $subscription->update([
                'status' => SubscriptionStatus::Suspended->value,
            ]);
            $subscription->organization?->update(['status' => 'suspended']);

            app(AuditLogger::class)->log(
                actor: null,
                action: 'subscription.suspended_by_asaas',
                target: $subscription->organization,
                metadata: [
                    'asaas_event_id' => $payload['id'] ?? null,
                    'source' => 'asaas_webhook',
                    'subscription_id' => $subscription->id,
                ],
            );
        });

        $row->update([
            'processed_at' => now(),
            'processing_error' => null,
        ]);
    }

    private function handlePixAuthorizationActivated(AsaasWebhookEvent $row, Subscription $subscription, array $payload): void
    {
        $authId = (string) (
            $payload['authorization']['id']
            ?? $payload['authorizationId']
            ?? ''
        );

        if ($authId === '') {
            $row->update([
                'processed_at' => now(),
                'processing_error' => 'missing_authorization_id',
            ]);

            Log::warning('[asaas.webhook] pix_authorization_activated missing authorization id', [
                'asaas_event_id' => $payload['id'] ?? null,
                'subscription_id' => $subscription->id,
            ]);

            return;
        }

        DB::transaction(function () use ($subscription, $authId, $payload) {
            $activatedAt = data_get($payload, 'authorization.activatedDate')
                ?? data_get($payload, 'authorization.createdDate')
                ?? now();

            $updates = [
                'asaas_pix_authorization_id' => $authId,
                'last_charge_at' => $activatedAt,
            ];

            if ($subscription->status === SubscriptionStatus::Trialing->value) {
                $updates['status'] = SubscriptionStatus::Active->value;
            }

            $subscription->update($updates);

            app(AuditLogger::class)->log(
                actor: null,
                action: 'subscription.pix_authorization_activated',
                target: $subscription->organization,
                metadata: [
                    'asaas_event_id' => $payload['id'] ?? null,
                    'authorization_id' => $authId,
                    'source' => 'asaas_webhook',
                    'subscription_id' => $subscription->id,
                    'activated_at' => is_string($activatedAt) ? $activatedAt : $activatedAt->toIso8601String(),
                ],
            );
        });

        $row->update([
            'processed_at' => now(),
            'processing_error' => null,
        ]);
    }

    private function handlePixAuthorizationCancelled(AsaasWebhookEvent $row, Subscription $subscription, array $payload): void
    {
        $authId = (string) (
            $payload['authorization']['id']
            ?? $payload['authorizationId']
            ?? ''
        );

        if (in_array($subscription->status, [
            SubscriptionStatus::Canceled->value,
            SubscriptionStatus::Suspended->value,
        ], true)) {
            $this->recordForensicSkip(
                row: $row,
                subscription: $subscription,
                payload: $payload,
                event: 'PIX_AUTOMATIC_RECURRING_AUTHORIZATION_CANCELLED',
                auditAction: $subscription->status === SubscriptionStatus::Canceled->value
                    ? 'subscription.pix_authorization_cancelled_after_cancel'
                    : 'subscription.pix_authorization_cancelled_after_suspension',
            );

            return;
        }

        DB::transaction(function () use ($subscription, $payload, $authId) {
            $updates = [
                'last_payment_status' => 'overdue',
                'last_payment_failure_at' => now(),
                'status' => SubscriptionStatus::PastDue->value,
            ];
            if ($authId !== '' && (string) $subscription->asaas_pix_authorization_id === $authId) {
                $updates['asaas_pix_authorization_id'] = null;
            }
            $subscription->update($updates);

            app(AuditLogger::class)->log(
                actor: null,
                action: 'subscription.pix_authorization_cancelled',
                target: $subscription->organization,
                metadata: [
                    'asaas_event_id' => $payload['id'] ?? null,
                    'authorization_id' => $authId,
                    'source' => 'asaas_webhook',
                    'subscription_id' => $subscription->id,
                ],
            );
        });

        $row->update([
            'processed_at' => now(),
            'processing_error' => null,
        ]);
    }

    private function handlePixAuthorizationExpired(AsaasWebhookEvent $row, Subscription $subscription, array $payload): void
    {
        $authId = (string) (
            $payload['authorization']['id']
            ?? $payload['authorizationId']
            ?? ''
        );

        if (in_array($subscription->status, [
            SubscriptionStatus::Canceled->value,
            SubscriptionStatus::Suspended->value,
        ], true)) {
            $this->recordForensicSkip(
                row: $row,
                subscription: $subscription,
                payload: $payload,
                event: 'PIX_AUTOMATIC_RECURRING_AUTHORIZATION_EXPIRED',
                auditAction: $subscription->status === SubscriptionStatus::Canceled->value
                    ? 'subscription.pix_authorization_expired_after_cancel'
                    : 'subscription.pix_authorization_expired_after_suspension',
            );

            return;
        }

        DB::transaction(function () use ($subscription, $payload, $authId) {
            $updates = [
                'last_payment_status' => 'overdue',
                'last_payment_failure_at' => now(),
                'status' => SubscriptionStatus::PastDue->value,
            ];
            if ($authId !== '' && (string) $subscription->asaas_pix_authorization_id === $authId) {
                $updates['asaas_pix_authorization_id'] = null;
            }
            $subscription->update($updates);

            app(AuditLogger::class)->log(
                actor: null,
                action: 'subscription.pix_authorization_expired',
                target: $subscription->organization,
                metadata: [
                    'asaas_event_id' => $payload['id'] ?? null,
                    'authorization_id' => $authId,
                    'source' => 'asaas_webhook',
                    'subscription_id' => $subscription->id,
                ],
            );
        });

        $row->update([
            'processed_at' => now(),
            'processing_error' => null,
        ]);
    }

    private function handlePixAuthorizationRefused(AsaasWebhookEvent $row, Subscription $subscription, array $payload): void
    {
        $authId = (string) (
            $payload['authorization']['id']
            ?? $payload['authorizationId']
            ?? ''
        );

        $refusalCode = data_get($payload, 'authorization.refusalReason.code')
            ?? data_get($payload, 'refusalReason.code')
            ?? 'unknown';

        if (in_array($subscription->status, [
            SubscriptionStatus::Canceled->value,
            SubscriptionStatus::Suspended->value,
        ], true)) {
            $this->recordForensicSkip(
                row: $row,
                subscription: $subscription,
                payload: $payload,
                event: 'PIX_AUTOMATIC_RECURRING_AUTHORIZATION_REFUSED',
                auditAction: $subscription->status === SubscriptionStatus::Canceled->value
                    ? 'subscription.pix_authorization_refused_after_cancel'
                    : 'subscription.pix_authorization_refused_after_suspension',
            );

            return;
        }

        DB::transaction(function () use ($subscription, $payload, $refusalCode, $authId) {
            $updates = [
                'last_payment_status' => $refusalCode,
                'last_payment_failure_at' => now(),
                'status' => SubscriptionStatus::PastDue->value,
            ];
            if ($authId !== '' && (string) $subscription->asaas_pix_authorization_id === $authId) {
                $updates['asaas_pix_authorization_id'] = null;
            }
            $subscription->update($updates);

            app(AuditLogger::class)->log(
                actor: null,
                action: 'subscription.pix_authorization_refused',
                target: $subscription->organization,
                metadata: [
                    'asaas_event_id' => $payload['id'] ?? null,
                    'authorization_id' => $authId,
                    'refusal_reason_code' => $refusalCode,
                    'source' => 'asaas_webhook',
                    'subscription_id' => $subscription->id,
                ],
            );
        });

        $row->update([
            'processed_at' => now(),
            'processing_error' => null,
        ]);
    }

    private function handlePixAuthorizationCreated(AsaasWebhookEvent $row, Subscription $subscription, array $payload): void
    {
        $authId = (string) (
            $payload['authorization']['id']
            ?? $payload['authorizationId']
            ?? ''
        );

        if (in_array($subscription->status, [
            SubscriptionStatus::Canceled->value,
            SubscriptionStatus::Suspended->value,
        ], true)) {
            $this->recordForensicSkip(
                row: $row,
                subscription: $subscription,
                payload: $payload,
                event: 'PIX_AUTOMATIC_RECURRING_AUTHORIZATION_CREATED',
                auditAction: $subscription->status === SubscriptionStatus::Canceled->value
                    ? 'subscription.pix_authorization_created_after_cancel'
                    : 'subscription.pix_authorization_created_after_suspension',
            );

            return;
        }

        DB::transaction(function () use ($subscription, $payload, $authId) {
            if ($authId !== '') {
                $subscription->update([
                    'asaas_pix_authorization_id' => $authId,
                ]);
            }

            app(AuditLogger::class)->log(
                actor: null,
                action: 'subscription.pix_authorization_created',
                target: $subscription->organization,
                metadata: [
                    'asaas_event_id' => $payload['id'] ?? null,
                    'authorization_id' => $authId,
                    'source' => 'asaas_webhook',
                    'subscription_id' => $subscription->id,
                ],
            );
        });

        $row->update([
            'processed_at' => now(),
            'processing_error' => null,
        ]);
    }

    private function handlePaymentInstructionCreated(AsaasWebhookEvent $row, Subscription $subscription, array $payload): void
    {
        if (in_array($subscription->status, [
            SubscriptionStatus::Canceled->value,
            SubscriptionStatus::Suspended->value,
        ], true)) {
            $this->recordForensicSkip(
                row: $row,
                subscription: $subscription,
                payload: $payload,
                event: (string) $payload['event'],
                auditAction: $subscription->status === SubscriptionStatus::Canceled->value
                    ? 'subscription.payment_instruction_created_after_cancel'
                    : 'subscription.payment_instruction_created_after_suspension',
            );

            return;
        }

        $nextChargeAt = data_get($payload, 'paymentInstruction.dueDate')
            ?? data_get($payload, 'paymentInstruction.scheduledDate')
            ?? data_get($payload, 'dueDate');

        $nextChargeAtCarbon = $nextChargeAt !== null ? Carbon::parse($nextChargeAt) : null;

        DB::transaction(function () use ($subscription, $payload, $nextChargeAtCarbon) {
            if ($nextChargeAtCarbon) {
                $subscription->update([
                    'next_charge_at' => $nextChargeAtCarbon,
                ]);
            }

            app(AuditLogger::class)->log(
                actor: null,
                action: 'subscription.payment_instruction_created',
                target: $subscription->organization,
                metadata: [
                    'asaas_event_id' => $payload['id'] ?? null,
                    'source' => 'asaas_webhook',
                    'subscription_id' => $subscription->id,
                    'next_charge_at' => $nextChargeAtCarbon?->toIso8601String(),
                ],
            );
        });

        $row->update([
            'processed_at' => now(),
            'processing_error' => null,
        ]);
    }

    private function handlePaymentInstructionScheduled(AsaasWebhookEvent $row, Subscription $subscription, array $payload): void
    {
        if (in_array($subscription->status, [
            SubscriptionStatus::Canceled->value,
            SubscriptionStatus::Suspended->value,
        ], true)) {
            $this->recordForensicSkip(
                row: $row,
                subscription: $subscription,
                payload: $payload,
                event: 'PIX_AUTOMATIC_RECURRING_PAYMENT_INSTRUCTION_SCHEDULED',
                auditAction: $subscription->status === SubscriptionStatus::Canceled->value
                    ? 'subscription.payment_instruction_scheduled_after_cancel'
                    : 'subscription.payment_instruction_scheduled_after_suspension',
            );

            return;
        }

        DB::transaction(function () use ($subscription, $payload) {
            app(AuditLogger::class)->log(
                actor: null,
                action: 'subscription.payment_instruction_scheduled',
                target: $subscription->organization,
                metadata: [
                    'asaas_event_id' => $payload['id'] ?? null,
                    'source' => 'asaas_webhook',
                    'subscription_id' => $subscription->id,
                ],
            );
        });

        $row->update([
            'processed_at' => now(),
            'processing_error' => null,
        ]);
    }

    private function handlePaymentInstructionRefused(AsaasWebhookEvent $row, Subscription $subscription, array $payload): void
    {
        $refusalCode = data_get($payload, 'paymentInstruction.refusalReason.code')
            ?? data_get($payload, 'refusalReason.code')
            ?? 'unknown';

        if (in_array($subscription->status, [
            SubscriptionStatus::Canceled->value,
            SubscriptionStatus::Suspended->value,
        ], true)) {
            $this->recordForensicSkip(
                row: $row,
                subscription: $subscription,
                payload: $payload,
                event: 'PIX_AUTOMATIC_RECURRING_PAYMENT_INSTRUCTION_REFUSED',
                auditAction: $subscription->status === SubscriptionStatus::Canceled->value
                    ? 'subscription.payment_instruction_refused_after_cancel'
                    : 'subscription.payment_instruction_refused_after_suspension',
            );

            return;
        }

        DB::transaction(function () use ($subscription, $payload, $refusalCode) {
            $subscription->update([
                'last_payment_status' => $refusalCode,
                'last_payment_failure_at' => now(),
                'status' => SubscriptionStatus::PastDue->value,
            ]);

            app(AuditLogger::class)->log(
                actor: null,
                action: 'subscription.payment_instruction_refused',
                target: $subscription->organization,
                metadata: [
                    'asaas_event_id' => $payload['id'] ?? null,
                    'refusal_reason_code' => $refusalCode,
                    'source' => 'asaas_webhook',
                    'subscription_id' => $subscription->id,
                ],
            );
        });

        $row->update([
            'processed_at' => now(),
            'processing_error' => null,
        ]);
    }

    private function handlePaymentInstructionCancelled(AsaasWebhookEvent $row, Subscription $subscription, array $payload): void
    {
        if (in_array($subscription->status, [
            SubscriptionStatus::Canceled->value,
            SubscriptionStatus::Suspended->value,
        ], true)) {
            $this->recordForensicSkip(
                row: $row,
                subscription: $subscription,
                payload: $payload,
                event: 'PIX_AUTOMATIC_RECURRING_PAYMENT_INSTRUCTION_CANCELLED',
                auditAction: $subscription->status === SubscriptionStatus::Canceled->value
                    ? 'subscription.payment_instruction_cancelled_after_cancel'
                    : 'subscription.payment_instruction_cancelled_after_suspension',
            );

            return;
        }

        DB::transaction(function () use ($subscription, $payload) {
            app(AuditLogger::class)->log(
                actor: null,
                action: 'subscription.payment_instruction_cancelled',
                target: $subscription->organization,
                metadata: [
                    'asaas_event_id' => $payload['id'] ?? null,
                    'source' => 'asaas_webhook',
                    'subscription_id' => $subscription->id,
                ],
            );
        });

        $row->update([
            'processed_at' => now(),
            'processing_error' => null,
        ]);
    }

    private function handleBoletoViewed(AsaasWebhookEvent $row, Subscription $subscription, array $payload): void
    {
        $this->recordInformationalEvent(
            row: $row,
            subscription: $subscription,
            payload: $payload,
            event: 'PAYMENT_BOLETO_VIEWED',
            auditAction: 'subscription.boleto_viewed',
        );
    }

    private function handleDunningRequested(AsaasWebhookEvent $row, Subscription $subscription, array $payload): void
    {
        $this->recordInformationalEvent(
            row: $row,
            subscription: $subscription,
            payload: $payload,
            event: 'PAYMENT_DUNNING_REQUESTED',
            auditAction: 'subscription.dunning_requested',
        );
    }

    private function handleDunningReceived(AsaasWebhookEvent $row, Subscription $subscription, array $payload): void
    {
        $this->recordInformationalEvent(
            row: $row,
            subscription: $subscription,
            payload: $payload,
            event: 'PAYMENT_DUNNING_RECEIVED',
            auditAction: 'subscription.dunning_received',
        );
    }

    private function handleDunningDone(AsaasWebhookEvent $row, Subscription $subscription, array $payload): void
    {
        $this->recordInformationalEvent(
            row: $row,
            subscription: $subscription,
            payload: $payload,
            event: 'PAYMENT_DUNNING_DONE',
            auditAction: 'subscription.dunning_done',
        );
    }

    /**
     * Log-only handler for informational Asaas events that should NOT
     * change the local subscription status. Writes an audit row and marks
     * the webhook event as processed.
     */
    private function recordInformationalEvent(
        AsaasWebhookEvent $row,
        Subscription $subscription,
        array $payload,
        string $event,
        string $auditAction,
    ): void {
        DB::transaction(function () use ($row, $subscription, $payload, $event, $auditAction) {
            $row->update([
                'processed_at' => now(),
                'processing_error' => null,
            ]);

            app(AuditLogger::class)->log(
                actor: null,
                action: $auditAction,
                target: $subscription->organization,
                metadata: [
                    'asaas_event_id' => $payload['id'] ?? null,
                    'source_event' => $event,
                    'source' => 'asaas_webhook',
                    'subscription_id' => $subscription->id,
                ],
            );
        });

        Log::info("[asaas.webhook] informational event processed: {$event}", [
            'event' => $event,
            'asaas_event_id' => $payload['id'] ?? null,
            'subscription_id' => $subscription->id,
        ]);
    }

    private function recordForensicSkip(
        AsaasWebhookEvent $row,
        Subscription $subscription,
        array $payload,
        string $event,
        string $auditAction,
    ): void {
        $terminalStatus = $subscription->status;

        DB::transaction(function () use ($row, $subscription, $payload, $event, $auditAction, $terminalStatus) {
            $row->update([
                'processed_at' => now(),
                'processing_error' => "subscription_{$terminalStatus}",
            ]);

            app(AuditLogger::class)->log(
                actor: null,
                action: $auditAction,
                target: $subscription->organization,
                metadata: [
                    'asaas_event_id' => $payload['id'] ?? null,
                    'source_event' => $event,
                    'source' => 'asaas_webhook',
                    'previous_status' => $terminalStatus,
                    'subscription_id' => $subscription->id,
                ],
            );
        });

        Log::info("[asaas.webhook] event ignored for {$terminalStatus} subscription", [
            'event' => $event,
            'asaas_event_id' => $payload['id'] ?? null,
            'subscription_id' => $subscription->id,
        ]);
    }

    private function handleUnhandled(AsaasWebhookEvent $row, string $event): void
    {
        $row->update([
            'processed_at' => now(),
            'processing_error' => 'unhandled_event_type',
        ]);

        Log::info('[asaas.webhook] Unhandled event type', [
            'event' => $event,
            'asaas_event_id' => $row->asaas_event_id,
        ]);
    }

    private function recordAndLog(array $attributes): void
    {
        try {
            AsaasWebhookEvent::create($attributes);
        } catch (Throwable $e) {
            Log::warning('[asaas.webhook] Failed to record malformed payload', [
                'exception' => $e->getMessage(),
            ]);
        }
    }

    private function updateRowError(?string $eventId, string $eventType, string $error): void
    {
        if (! $eventId) {
            return;
        }

        AsaasWebhookEvent::query()
            ->where('asaas_event_id', $eventId)
            ->update([
                'processed_at' => now(),
                'processing_error' => $error,
            ]);
    }
}
