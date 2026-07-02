<?php

namespace App\Console\Commands;

use App\Enums\Billing\SubscriptionStatus;
use App\Models\Subscription;
use App\Services\Admin\AuditLogger;
use App\Services\Billing\BillingProvider;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class ExpireTrialsCommand extends Command
{
    protected $signature = 'subscriptions:expire-trials';

    protected $description = 'Transition trialing subscriptions to suspended when their trial_ends_at has passed.';

    public function __construct(
        private readonly BillingProvider $billing,
        private readonly AuditLogger $auditLogger,
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        $expired = Subscription::withoutGlobalScope('organization')
            ->expiredTrial()
            ->get();

        $failed = 0;

        foreach ($expired as $subscription) {
            try {
                $this->billing->setStatus($subscription->organization, SubscriptionStatus::Suspended);

                $this->auditLogger->log(
                    actor: null,
                    action: 'subscription.trial_expired',
                    target: $subscription->organization,
                    metadata: [
                        'system' => true,
                        'source' => 'scheduler',
                        'previous_trial_ends_at' => $subscription->trial_ends_at?->toIso8601String(),
                        'previous_status' => 'trialing',
                        'new_status' => 'suspended',
                    ],
                );
            } catch (\Throwable $e) {
                $failed++;

                Log::error('subscription.trial_expired.failed', [
                    'organization_id' => $subscription->organization_id,
                    'subscription_id' => $subscription->id,
                    'exception' => $e,
                ]);

                continue;
            }

            Log::info('subscription.trial_expired', [
                'organization_id' => $subscription->organization_id,
                'subscription_id' => $subscription->id,
                'previous_trial_ends_at' => $subscription->trial_ends_at?->toIso8601String(),
            ]);
        }

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }
}
