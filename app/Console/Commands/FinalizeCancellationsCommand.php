<?php

namespace App\Console\Commands;

use App\Enums\Billing\SubscriptionStatus;
use App\Models\Subscription;
use App\Services\Admin\AuditLogger;
use App\Services\Asaas\AsaasClient;
use App\Services\Billing\BillingProvider;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

final class FinalizeCancellationsCommand extends Command
{
    protected $signature = 'subscriptions:finalize-cancellations';

    protected $description = 'Transition scheduled cancellations to canceled when their current_period_end has passed.';

    public function __construct(
        private readonly BillingProvider $billing,
        private readonly AuditLogger $auditLogger,
        private readonly AsaasClient $asaasClient,
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        $subscriptions = Subscription::withoutGlobalScope('organization')
            ->where('cancel_at_period_end', true)
            ->where('current_period_end', '<', now())
            ->get();

        $failed = 0;

        foreach ($subscriptions as $subscription) {
            try {
                $organization = $subscription->organization;

                $scheduledAt = $subscription->cancel_scheduled_at;
                $deadline = $subscription->current_period_end;

                DB::transaction(function () use ($organization, $subscription, $scheduledAt, $deadline) {
                    $this->billing->setStatus($organization, SubscriptionStatus::Canceled);

                    $subscription->update([
                        'cancel_at_period_end' => false,
                        'cancel_scheduled_at' => null,
                    ]);

                    $this->auditLogger->log(
                        actor: null,
                        action: 'subscription.cancellation_finalized',
                        target: $organization,
                        metadata: [
                            'system' => true,
                            'source' => 'scheduler',
                            'previous_status' => 'active',
                            'new_status' => 'canceled',
                            'provider' => $subscription->provider,
                            'scheduled_at' => $scheduledAt?->toIso8601String(),
                            'deadline' => $deadline->toIso8601String(),
                        ],
                    );
                });

                if ($subscription->provider === 'asaas') {
                    $this->cancelAsaasSubscription($subscription);
                }
            } catch (Throwable $e) {
                $failed++;

                Log::error('[subscriptions:finalize-cancellations] Failed', [
                    'subscription_id' => $subscription->id,
                    'organization_id' => $subscription->organization_id,
                    'exception' => $e->getMessage(),
                ]);

                continue;
            }

            Log::info('[subscriptions:finalize-cancellations] Finalized', [
                'subscription_id' => $subscription->id,
                'organization_id' => $subscription->organization_id,
            ]);
        }

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }

    /**
     * Cancel the Asaas-side recurring authorization and subscription for an
     * Asaas tenant whose scheduled cancellation has reached its deadline.
     *
     * The local `Subscription` row is already in `canceled` by the time this
     * runs; if either Asaas call fails we log the error and keep going, so
     * the local cancellation is the primary outcome and the daily Asaas
     * reconciliation (`subscriptions:reconcile-asaas`) can close the gap.
     */
    private function cancelAsaasSubscription(Subscription $subscription): void
    {
        try {
            if ($subscription->asaas_pix_authorization_id !== null) {
                $this->asaasClient->cancelPixAutomaticAuthorization(
                    $subscription->asaas_pix_authorization_id,
                );
            }

            if ($subscription->provider_subscription_id !== null) {
                $this->asaasClient->cancelSubscription(
                    $subscription->provider_subscription_id,
                );
            }

            Log::info('[subscriptions:finalize-cancellations] Asaas cancelled', [
                'subscription_id' => $subscription->id,
                'asaas_subscription_id' => $subscription->provider_subscription_id,
            ]);
        } catch (Throwable $e) {
            Log::error('[subscriptions:finalize-cancellations] Asaas cancel failed', [
                'subscription_id' => $subscription->id,
                'organization_id' => $subscription->organization_id,
                'exception' => $e->getMessage(),
            ]);
        }
    }
}
