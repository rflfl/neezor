<?php

namespace App\Jobs;

use App\Enums\Billing\SubscriptionStatus;
use App\Exceptions\Asaas\AsaasServerException;
use App\Models\Organization;
use App\Models\Subscription;
use App\Services\Admin\AuditLogger;
use App\Services\Asaas\AsaasClient;
use App\Services\Asaas\Dto\AsaasSubscription;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Reconcile a single Asaas subscription row.
 *
 * Extracted from the per-row loop body of
 * {@see ReconcileAsaasCommand} so the command can
 * dispatch one job per row and let the worker pool process them in
 * parallel. The job encapsulates the same `applyCosmeticDrift` +
 * `applyStatusDrift` + audit log logic verbatim; only the counter
 * accounting (which lived in the command) was removed because the per-run
 * summary now lives in the worker logs and the command's "Finalized"
 * message only reports the dispatched-job count.
 *
 * The job runs synchronously in the test suite (`QUEUE_CONNECTION=sync`
 * in `phpunit.xml`), so the existing 26 command tests continue to assert
 * the same end-to-end side effects without modification.
 */
final class ReconcileAsaasRowJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    private const PAST_DUE_GRACE_DAYS = 7;

    public function __construct(
        public readonly int $subscriptionId,
    ) {}

    public function handle(AsaasClient $asaasClient, AuditLogger $auditLogger): void
    {
        $subscription = Subscription::withoutGlobalScope('organization')
            ->find($this->subscriptionId);

        if (! $subscription) {
            Log::warning('[subscriptions:reconcile-asaas] Subscription not found', [
                'subscription_id' => $this->subscriptionId,
            ]);

            return;
        }

        try {
            if (! $subscription->provider_subscription_id) {
                Log::warning('[subscriptions:reconcile-asaas] Skipped (no provider_subscription_id)', [
                    'subscription_id' => $subscription->id,
                    'organization_id' => $subscription->organization_id,
                ]);

                return;
            }

            $remote = $asaasClient->getSubscription($subscription->provider_subscription_id);

            $this->applyCosmeticDrift($subscription, $remote);

            $organization = $subscription->organization;
            if ($organization) {
                $this->applyStatusDrift($subscription, $remote, $organization, $auditLogger);
            }

            Log::info('[subscriptions:reconcile-asaas] Reconciled', [
                'subscription_id' => $subscription->id,
                'organization_id' => $subscription->organization_id,
                'asaas_status' => $remote->status,
                'local_status' => $subscription->fresh()->status,
            ]);
        } catch (Throwable $e) {
            $transient = $this->isTransientFailure($e);

            Log::error('[subscriptions:reconcile-asaas] Failed', [
                'subscription_id' => $subscription->id,
                'organization_id' => $subscription->organization_id,
                'exception' => $e->getMessage(),
                'transient' => $transient,
            ]);
        }
    }

    private function isTransientFailure(Throwable $e): bool
    {
        return $e instanceof AsaasServerException
            || $e instanceof QueryException
            || $e instanceof ConnectionException;
    }

    /**
     * Cosmetic drift = changes that do NOT change business state (status,
     * payment failure) and therefore do not write an audit row. The
     * `AsaasSubscription` DTO exposes `nextDueDate`; the local
     * `subscriptions.next_charge_at` column was added in the round-15 fix
     * and is the canonical field for the "Próxima cobrança" widget. When
     * the local and remote next-charge dates diverge, persist the remote
     * value locally (without an audit row, since this is a cosmetic
     * reconciliation, not a state transition).
     *
     * Parse failures are logged at `warning` level (round 18 fix) so an
     * operator can observe the failure rate over time. The row is neither
     * counted as `processed` nor `failed` (the job has no counters — the
     * per-row outcome is captured in the "Reconciled" / "Failed" log
     * lines).
     */
    private function applyCosmeticDrift(Subscription $local, AsaasSubscription $remote): void
    {
        if ($remote->nextDueDate === null) {
            return;
        }

        try {
            $remoteNext = Carbon::parse($remote->nextDueDate);
        } catch (Throwable $e) {
            Log::warning('[subscriptions:reconcile-asaas] Failed to parse remote nextDueDate', [
                'subscription_id' => $local->id,
                'remote_next_due_date' => $remote->nextDueDate,
                'exception' => $e->getMessage(),
            ]);

            return;
        }

        $localNext = $local->next_charge_at;

        $drift = $localNext === null
            || ! $localNext->equalTo($remoteNext);

        if (! $drift) {
            return;
        }

        $local->update(['next_charge_at' => $remoteNext]);

        Log::debug('[subscriptions:reconcile-asaas] Cosmetic drift persisted', [
            'subscription_id' => $local->id,
            'local_next' => $localNext?->toIso8601String(),
            'remote_next' => $remoteNext->toIso8601String(),
        ]);
    }

    private function applyStatusDrift(
        Subscription $local,
        AsaasSubscription $remote,
        Organization $org,
        AuditLogger $auditLogger,
    ): void {
        $previousStatus = $local->status;

        if ($remote->isOverdue() && in_array($local->status, [
            SubscriptionStatus::Active->value,
            SubscriptionStatus::Trialing->value,
        ], true)) {
            DB::transaction(function () use ($local, $org, $previousStatus, $remote, $auditLogger) {
                $local->update([
                    'last_payment_status' => 'overdue',
                    'last_payment_failure_at' => now(),
                    'status' => SubscriptionStatus::PastDue->value,
                ]);

                $auditLogger->log(
                    actor: null,
                    action: 'subscription.payment_failed',
                    target: $org,
                    metadata: [
                        'system' => true,
                        'source' => 'reconcile_asaas',
                        'previous_status' => $previousStatus,
                        'new_status' => SubscriptionStatus::PastDue->value,
                        'asaas_status' => $remote->status,
                        'subscription_id' => $local->id,
                        'note' => 'webhook_lost_detected_by_reconciliation',
                    ],
                );
            });

            Log::info('[subscriptions:reconcile-asaas] Drift detected', [
                'subscription_id' => $local->id,
                'organization_id' => $local->organization_id,
                'previous_status' => $previousStatus,
                'new_status' => SubscriptionStatus::PastDue->value,
                'reason' => 'overdue_drift_from_active_or_trialing',
            ]);

            return;
        }

        if ($remote->isOverdue() && $local->status === SubscriptionStatus::PastDue->value) {
            $lastFailure = $local->last_payment_failure_at;

            $beyondGrace = $lastFailure !== null
                && $lastFailure->lt(now()->subDays(self::PAST_DUE_GRACE_DAYS));

            if ($beyondGrace) {
                DB::transaction(function () use ($local, $org, $previousStatus, $remote, $auditLogger) {
                    $local->update(['status' => SubscriptionStatus::Suspended->value]);
                    $org->update(['status' => 'suspended']);

                    $auditLogger->log(
                        actor: null,
                        action: 'subscription.suspended_for_nonpayment',
                        target: $org,
                        metadata: [
                            'system' => true,
                            'source' => 'reconcile_asaas',
                            'previous_status' => $previousStatus,
                            'new_status' => SubscriptionStatus::Suspended->value,
                            'grace_days' => self::PAST_DUE_GRACE_DAYS,
                            'asaas_status' => $remote->status,
                            'subscription_id' => $local->id,
                        ],
                    );
                });

                Log::info('[subscriptions:reconcile-asaas] Drift detected', [
                    'subscription_id' => $local->id,
                    'organization_id' => $local->organization_id,
                    'previous_status' => $previousStatus,
                    'new_status' => SubscriptionStatus::Suspended->value,
                    'reason' => 'overdue_beyond_grace',
                ]);
            }

            return;
        }

        if ($remote->isActive() && $local->status === SubscriptionStatus::Trialing->value) {
            DB::transaction(function () use ($local, $org, $previousStatus, $remote, $auditLogger) {
                $local->update(['status' => SubscriptionStatus::Active->value]);
                $org->update(['status' => 'active']);

                $auditLogger->log(
                    actor: null,
                    action: 'subscription.payment_recovered',
                    target: $org,
                    metadata: [
                        'system' => true,
                        'source' => 'reconcile_asaas',
                        'previous_status' => $previousStatus,
                        'new_status' => SubscriptionStatus::Active->value,
                        'asaas_status' => $remote->status,
                        'subscription_id' => $local->id,
                        'note' => 'trial_conversion_detected_by_reconciliation',
                    ],
                );
            });

            Log::info('[subscriptions:reconcile-asaas] Drift detected', [
                'subscription_id' => $local->id,
                'organization_id' => $local->organization_id,
                'previous_status' => $previousStatus,
                'new_status' => SubscriptionStatus::Active->value,
                'reason' => 'recovered_from_trialing',
            ]);

            return;
        }

        if ($remote->isActive() && $local->status === SubscriptionStatus::PastDue->value) {
            DB::transaction(function () use ($local, $org, $previousStatus, $remote, $auditLogger) {
                $local->update(['status' => SubscriptionStatus::Active->value]);
                $org->update(['status' => 'active']);

                $auditLogger->log(
                    actor: null,
                    action: 'subscription.payment_recovered',
                    target: $org,
                    metadata: [
                        'system' => true,
                        'source' => 'reconcile_asaas',
                        'previous_status' => $previousStatus,
                        'new_status' => SubscriptionStatus::Active->value,
                        'asaas_status' => $remote->status,
                        'subscription_id' => $local->id,
                    ],
                );
            });

            Log::info('[subscriptions:reconcile-asaas] Drift detected', [
                'subscription_id' => $local->id,
                'organization_id' => $local->organization_id,
                'previous_status' => $previousStatus,
                'new_status' => SubscriptionStatus::Active->value,
                'reason' => 'recovered_from_past_due',
            ]);

            return;
        }

        if ($remote->isInactive() && $local->status === SubscriptionStatus::Active->value) {
            DB::transaction(function () use ($local, $org, $previousStatus, $remote, $auditLogger) {
                $local->update(['status' => SubscriptionStatus::Suspended->value]);
                $org->update(['status' => 'suspended']);

                $auditLogger->log(
                    actor: null,
                    action: 'subscription.asaas_state_drift',
                    target: $org,
                    metadata: [
                        'system' => true,
                        'source' => 'reconcile_asaas',
                        'previous_status' => $previousStatus,
                        'new_status' => SubscriptionStatus::Suspended->value,
                        'asaas_status' => $remote->status,
                        'subscription_id' => $local->id,
                    ],
                );
            });

            Log::info('[subscriptions:reconcile-asaas] Drift detected', [
                'subscription_id' => $local->id,
                'organization_id' => $local->organization_id,
                'previous_status' => $previousStatus,
                'new_status' => SubscriptionStatus::Suspended->value,
                'reason' => 'inactive_asaas_state',
            ]);

            return;
        }

        if ($remote->isActive() && $local->status === SubscriptionStatus::Suspended->value) {
            DB::transaction(function () use ($local, $org, $previousStatus, $remote, $auditLogger) {
                $local->update(['status' => SubscriptionStatus::Active->value]);
                $org->update(['status' => 'active']);

                $auditLogger->log(
                    actor: null,
                    action: 'subscription.payment_recovered',
                    target: $org,
                    metadata: [
                        'system' => true,
                        'source' => 'reconcile_asaas',
                        'previous_status' => $previousStatus,
                        'new_status' => SubscriptionStatus::Active->value,
                        'recovery_window' => 'post_grace',
                        'asaas_status' => $remote->status,
                        'subscription_id' => $local->id,
                    ],
                );
            });

            Log::info('[subscriptions:reconcile-asaas] Drift detected', [
                'subscription_id' => $local->id,
                'organization_id' => $local->organization_id,
                'previous_status' => $previousStatus,
                'new_status' => SubscriptionStatus::Active->value,
                'reason' => 'recovered_from_suspended',
            ]);
        }
    }
}
