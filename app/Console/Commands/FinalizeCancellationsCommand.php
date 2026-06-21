<?php

namespace App\Console\Commands;

use App\Enums\Billing\SubscriptionStatus;
use App\Models\Subscription;
use App\Services\Admin\AuditLogger;
use App\Services\Billing\BillingProvider;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

final class FinalizeCancellationsCommand extends Command
{
    protected $signature = 'subscriptions:finalize-cancellations';

    protected $description = 'Transition scheduled cancellations to canceled when their current_period_end has passed.';

    public function __construct(
        private readonly BillingProvider $billing,
        private readonly AuditLogger $auditLogger,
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
                        'scheduled_at' => $scheduledAt?->toIso8601String(),
                        'deadline' => $deadline->toIso8601String(),
                    ],
                );
            } catch (\Throwable $e) {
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
}
