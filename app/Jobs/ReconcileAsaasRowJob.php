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
use Exception;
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

    /**
     * Maximum attempts (initial + retries) for transient failures.
     * Combined with the AsaasClient's HTTP-level exponential backoff,
     * the worst-case retry sequence for one row is 10s + 30s + 60s = 100s
     * of backoff sleep on top of three Asaas API attempts each capped
     * by the client's 7s exponential backoff (1+2+4=7s).
     */
    public int $tries = 3;

    /**
     * Cap on exception retries independent of `$tries` (Laravel 9+).
     * Matches `$tries` because a programming-error `Error` (TypeError,
     * ArgumentCountError) is NOT an `Exception` and is re-thrown to
     * the queue worker, bypassing this counter entirely.
     */
    public int $maxExceptions = 3;

    /**
     * Per-attempt wall-clock timeout (seconds). The AsaasClient's
     * default HTTP timeout is 15s; doubling gives the HTTP round-trip
     * + DB write + audit log headroom before the worker kills the job.
     */
    public int $timeout = 30;

    public function __construct(
        public readonly int $subscriptionId,
    ) {}

    /**
     * Per-attempt backoff schedule (seconds). The schedule mirrors the
     * AsaasClient's HTTP-level exponential pattern: first retry is fast
     * (10s), subsequent retries are slower (30s, 60s) to ride out
     * longer DB outages without thrashing the queue table.
     *
     * @return list<int>
     */
    public function backoff(): array
    {
        return [10, 30, 60];
    }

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
            if ($subscription->provider !== 'asaas') {
                Log::warning('[subscriptions:reconcile-asaas] Skipped (provider changed since dispatch)', [
                    'subscription_id' => $subscription->id,
                    'organization_id' => $subscription->organization_id,
                    'current_provider' => $subscription->provider,
                ]);

                return;
            }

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
                $this->applyPriceDrift($subscription, $remote, $organization, $auditLogger);
            }

            Log::info('[subscriptions:reconcile-asaas] Reconciled', [
                'subscription_id' => $subscription->id,
                'organization_id' => $subscription->organization_id,
                'asaas_status' => $remote->status,
                'local_status' => $subscription->fresh()->status,
            ]);
        } catch (Exception $e) {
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

    /**
     * Detect price drift left behind by a `changePlan()` call whose
     * `updateSubscriptionValue` remote call failed (see
     * `AsaasBillingProvider::changePlan`, which already audit-logs
     * `subscription.asaas_price_drift` at failure time). This is a
     * flag-only check — the job does NOT call `updateSubscriptionValue`
     * to "fix" the remote automatically, to avoid retrying against a
     * plan Asaas may be permanently rejecting; an operator resolves it
     * from the audit trail.
     *
     * The target price is the scheduled plan's price when a plan change
     * is pending (`scheduled_plan_id` set), since `changePlan()` pushes
     * the new value to Asaas immediately even though the local `plan_id`
     * only cuts over at `scheduled_plan_starts_at` — comparing against
     * the current `plan_id` during that window would be a false positive.
     *
     * Known precision limit: `AsaasSubscription::$value` is cast to
     * `int` (whole reais) in the DTO, so this comparison is only exact
     * for plans priced in whole reais (all current plans are).
     */
    private function applyPriceDrift(
        Subscription $local,
        AsaasSubscription $remote,
        Organization $org,
        AuditLogger $auditLogger,
    ): void {
        $targetPlan = $local->scheduled_plan_id !== null ? $local->scheduledPlan : $local->plan;

        if ($targetPlan === null) {
            return;
        }

        $expectedCents = $targetPlan->price_cents;
        $remoteCents = $remote->value * 100;

        if ($expectedCents === $remoteCents) {
            return;
        }

        $auditLogger->log(
            actor: null,
            action: 'subscription.asaas_price_drift',
            target: $org,
            metadata: [
                'system' => true,
                'source' => 'reconcile_asaas',
                'subscription_id' => $local->id,
                'expected_price_cents' => $expectedCents,
                'remote_price_cents' => $remoteCents,
                'target_plan_id' => $targetPlan->id,
            ],
        );

        Log::warning('[subscriptions:reconcile-asaas] Price drift detected', [
            'subscription_id' => $local->id,
            'organization_id' => $local->organization_id,
            'expected_price_cents' => $expectedCents,
            'remote_price_cents' => $remoteCents,
        ]);
    }

    private function applyStatusDrift(
        Subscription $local,
        AsaasSubscription $remote,
        Organization $org,
        AuditLogger $auditLogger,
    ): void {
        DB::transaction(function () use ($local, $remote, $org, $auditLogger) {
            $locked = Subscription::query()
                ->withoutGlobalScope('organization')
                ->where('id', $local->id)
                ->lockForUpdate()
                ->first();

            if (! $locked) {
                return;
            }

            $previousStatus = $locked->status;
            $lockedOrg = $locked->organization ?? $org;

            if ($remote->isOverdue() && in_array($locked->status, [
                SubscriptionStatus::Active->value,
                SubscriptionStatus::Trialing->value,
            ], true)) {
                $locked->update([
                    'last_payment_status' => 'overdue',
                    'last_payment_failure_at' => now(),
                    'status' => SubscriptionStatus::PastDue->value,
                ]);

                $auditLogger->log(
                    actor: null,
                    action: 'subscription.payment_failed',
                    target: $lockedOrg,
                    metadata: [
                        'system' => true,
                        'source' => 'reconcile_asaas',
                        'previous_status' => $previousStatus,
                        'new_status' => SubscriptionStatus::PastDue->value,
                        'asaas_status' => $remote->status,
                        'subscription_id' => $locked->id,
                        'note' => 'webhook_lost_detected_by_reconciliation',
                    ],
                );

                Log::info('[subscriptions:reconcile-asaas] Drift detected', [
                    'subscription_id' => $locked->id,
                    'organization_id' => $locked->organization_id,
                    'previous_status' => $previousStatus,
                    'new_status' => SubscriptionStatus::PastDue->value,
                    'reason' => 'overdue_drift_from_active_or_trialing',
                ]);

                return;
            }

            if ($remote->isOverdue() && $locked->status === SubscriptionStatus::PastDue->value) {
                $lastFailure = $locked->last_payment_failure_at;

                $beyondGrace = $lastFailure !== null
                    && $lastFailure->lt(now()->subDays(self::PAST_DUE_GRACE_DAYS));

                if ($beyondGrace) {
                    $locked->update(['status' => SubscriptionStatus::Suspended->value]);
                    $lockedOrg->update(['status' => 'suspended']);

                    $auditLogger->log(
                        actor: null,
                        action: 'subscription.suspended_for_nonpayment',
                        target: $lockedOrg,
                        metadata: [
                            'system' => true,
                            'source' => 'reconcile_asaas',
                            'previous_status' => $previousStatus,
                            'new_status' => SubscriptionStatus::Suspended->value,
                            'grace_days' => self::PAST_DUE_GRACE_DAYS,
                            'asaas_status' => $remote->status,
                            'subscription_id' => $locked->id,
                        ],
                    );

                    Log::info('[subscriptions:reconcile-asaas] Drift detected', [
                        'subscription_id' => $locked->id,
                        'organization_id' => $locked->organization_id,
                        'previous_status' => $previousStatus,
                        'new_status' => SubscriptionStatus::Suspended->value,
                        'reason' => 'overdue_beyond_grace',
                    ]);
                }

                return;
            }

            if ($remote->isActive() && $locked->status === SubscriptionStatus::Trialing->value) {
                $locked->update(['status' => SubscriptionStatus::Active->value]);
                $lockedOrg->update(['status' => 'active']);

                $auditLogger->log(
                    actor: null,
                    action: 'subscription.payment_recovered',
                    target: $lockedOrg,
                    metadata: [
                        'system' => true,
                        'source' => 'reconcile_asaas',
                        'previous_status' => $previousStatus,
                        'new_status' => SubscriptionStatus::Active->value,
                        'asaas_status' => $remote->status,
                        'subscription_id' => $locked->id,
                        'note' => 'trial_conversion_detected_by_reconciliation',
                    ],
                );

                Log::info('[subscriptions:reconcile-asaas] Drift detected', [
                    'subscription_id' => $locked->id,
                    'organization_id' => $locked->organization_id,
                    'previous_status' => $previousStatus,
                    'new_status' => SubscriptionStatus::Active->value,
                    'reason' => 'recovered_from_trialing',
                ]);

                return;
            }

            if ($remote->isActive() && $locked->status === SubscriptionStatus::PastDue->value) {
                $locked->update(['status' => SubscriptionStatus::Active->value]);
                $lockedOrg->update(['status' => 'active']);

                $auditLogger->log(
                    actor: null,
                    action: 'subscription.payment_recovered',
                    target: $lockedOrg,
                    metadata: [
                        'system' => true,
                        'source' => 'reconcile_asaas',
                        'previous_status' => $previousStatus,
                        'new_status' => SubscriptionStatus::Active->value,
                        'asaas_status' => $remote->status,
                        'subscription_id' => $locked->id,
                    ],
                );

                Log::info('[subscriptions:reconcile-asaas] Drift detected', [
                    'subscription_id' => $locked->id,
                    'organization_id' => $locked->organization_id,
                    'previous_status' => $previousStatus,
                    'new_status' => SubscriptionStatus::Active->value,
                    'reason' => 'recovered_from_past_due',
                ]);

                return;
            }

            if ($remote->isInactive() && $locked->status === SubscriptionStatus::Active->value) {
                $locked->update(['status' => SubscriptionStatus::Suspended->value]);
                $lockedOrg->update(['status' => 'suspended']);

                $auditLogger->log(
                    actor: null,
                    action: 'subscription.asaas_state_drift',
                    target: $lockedOrg,
                    metadata: [
                        'system' => true,
                        'source' => 'reconcile_asaas',
                        'previous_status' => $previousStatus,
                        'new_status' => SubscriptionStatus::Suspended->value,
                        'asaas_status' => $remote->status,
                        'subscription_id' => $locked->id,
                    ],
                );

                Log::info('[subscriptions:reconcile-asaas] Drift detected', [
                    'subscription_id' => $locked->id,
                    'organization_id' => $locked->organization_id,
                    'previous_status' => $previousStatus,
                    'new_status' => SubscriptionStatus::Suspended->value,
                    'reason' => 'inactive_asaas_state',
                ]);

                return;
            }

            if ($remote->isActive() && $locked->status === SubscriptionStatus::Suspended->value) {
                $locked->update(['status' => SubscriptionStatus::Active->value]);
                $lockedOrg->update(['status' => 'active']);

                $auditLogger->log(
                    actor: null,
                    action: 'subscription.payment_recovered',
                    target: $lockedOrg,
                    metadata: [
                        'system' => true,
                        'source' => 'reconcile_asaas',
                        'previous_status' => $previousStatus,
                        'new_status' => SubscriptionStatus::Active->value,
                        'recovery_window' => 'post_grace',
                        'asaas_status' => $remote->status,
                        'subscription_id' => $locked->id,
                    ],
                );

                Log::info('[subscriptions:reconcile-asaas] Drift detected', [
                    'subscription_id' => $locked->id,
                    'organization_id' => $locked->organization_id,
                    'previous_status' => $previousStatus,
                    'new_status' => SubscriptionStatus::Active->value,
                    'reason' => 'recovered_from_suspended',
                ]);
            }
        });
    }
}
