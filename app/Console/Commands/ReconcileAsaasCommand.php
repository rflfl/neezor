<?php

namespace App\Console\Commands;

use App\Enums\Billing\SubscriptionStatus;
use App\Exceptions\Asaas\AsaasServerException;
use App\Models\Organization;
use App\Models\Subscription;
use App\Services\Admin\AuditLogger;
use App\Services\Asaas\AsaasClient;
use App\Services\Asaas\Dto\AsaasSubscription;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Database\QueryException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

final class ReconcileAsaasCommand extends Command
{
    protected $signature = 'subscriptions:reconcile-asaas';

    protected $description = 'Reconcile local subscription state against Asaas (status, next charge, last charge).';

    private const RECONCILIABLE_STATUSES = ['active', 'past_due', 'trialing', 'suspended'];

    private const PAST_DUE_GRACE_DAYS = 7;

    public function __construct(
        private readonly AsaasClient $asaasClient,
        private readonly AuditLogger $auditLogger,
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        $runId = uniqid('reconcile-asaas-', true);

        Log::withContext(['run_id' => $runId]);

        Log::info('[subscriptions:reconcile-asaas] Started');

        $subscriptions = Subscription::withoutGlobalScope('organization')
            ->where('provider', 'asaas')
            ->whereIn('status', self::RECONCILIABLE_STATUSES)
            ->get();

        $failed = 0;
        $transientFailed = 0;
        $processed = 0;

        foreach ($subscriptions as $subscription) {
            try {
                if (! $subscription->provider_subscription_id) {
                    Log::warning('[subscriptions:reconcile-asaas] Skipped (no provider_subscription_id)', [
                        'subscription_id' => $subscription->id,
                        'organization_id' => $subscription->organization_id,
                    ]);

                    continue;
                }

                $remote = $this->asaasClient->getSubscription($subscription->provider_subscription_id);

                $this->applyCosmeticDrift($subscription, $remote);

                $organization = $subscription->organization;
                if ($organization) {
                    $this->applyStatusDrift($subscription, $remote, $organization);
                }

                $processed++;

                Log::info('[subscriptions:reconcile-asaas] Reconciled', [
                    'subscription_id' => $subscription->id,
                    'organization_id' => $subscription->organization_id,
                    'asaas_status' => $remote->status,
                    'local_status' => $subscription->fresh()->status,
                ]);
            } catch (Throwable $e) {
                $transient = $this->isTransientFailure($e);
                if ($transient) {
                    $transientFailed++;
                } else {
                    $failed++;
                }

                Log::error('[subscriptions:reconcile-asaas] Failed', [
                    'subscription_id' => $subscription->id,
                    'organization_id' => $subscription->organization_id,
                    'exception' => $e->getMessage(),
                    'transient' => $transient,
                ]);

                continue;
            }
        }

        Log::info('[subscriptions:reconcile-asaas] Finalized', [
            'processed' => $processed,
            'failed' => $failed,
            'transient_failed' => $transientFailed,
        ]);

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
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
     */
    private function applyCosmeticDrift(Subscription $local, AsaasSubscription $remote): void
    {
        if ($remote->nextDueDate === null) {
            return;
        }

        try {
            $remoteNext = Carbon::parse($remote->nextDueDate);
        } catch (Throwable) {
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

    private function applyStatusDrift(Subscription $local, AsaasSubscription $remote, Organization $org): void
    {
        $previousStatus = $local->status;

        if ($remote->isOverdue() && in_array($local->status, [
            SubscriptionStatus::Active->value,
            SubscriptionStatus::Trialing->value,
        ], true)) {
            DB::transaction(function () use ($local, $org, $previousStatus, $remote) {
                $local->update([
                    'last_payment_status' => 'overdue',
                    'last_payment_failure_at' => now(),
                    'status' => SubscriptionStatus::PastDue->value,
                ]);

                $this->auditLogger->log(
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
                DB::transaction(function () use ($local, $org, $previousStatus, $remote) {
                    $local->update(['status' => SubscriptionStatus::Suspended->value]);
                    $org->update(['status' => 'suspended']);

                    $this->auditLogger->log(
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
            DB::transaction(function () use ($local, $org, $previousStatus, $remote) {
                $local->update(['status' => SubscriptionStatus::Active->value]);
                $org->update(['status' => 'active']);

                $this->auditLogger->log(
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
            DB::transaction(function () use ($local, $org, $previousStatus, $remote) {
                $local->update(['status' => SubscriptionStatus::Active->value]);
                $org->update(['status' => 'active']);

                $this->auditLogger->log(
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
            DB::transaction(function () use ($local, $org, $previousStatus, $remote) {
                $local->update(['status' => SubscriptionStatus::Suspended->value]);
                $org->update(['status' => 'suspended']);

                $this->auditLogger->log(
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
            DB::transaction(function () use ($local, $org, $previousStatus, $remote) {
                $local->update(['status' => SubscriptionStatus::Active->value]);
                $org->update(['status' => 'active']);

                $this->auditLogger->log(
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
