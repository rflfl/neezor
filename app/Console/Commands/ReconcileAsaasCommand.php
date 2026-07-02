<?php

namespace App\Console\Commands;

use App\Jobs\ReconcileAsaasRowJob;
use App\Models\Subscription;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

final class ReconcileAsaasCommand extends Command
{
    protected $signature = 'subscriptions:reconcile-asaas';

    protected $description = 'Reconcile local subscription state against Asaas (status, next charge, last charge).';

    private const RECONCILIABLE_STATUSES = ['active', 'past_due', 'trialing', 'suspended'];

    private const LAZY_CHUNK_SIZE = 200;

    public function handle(): int
    {
        $runId = uniqid('reconcile-asaas-', true);

        Log::withContext(['run_id' => $runId]);

        Log::info('[subscriptions:reconcile-asaas] Started');

        $dispatched = 0;
        $skipped = 0;

        Subscription::withoutGlobalScope('organization')
            ->where('provider', 'asaas')
            ->whereIn('status', self::RECONCILIABLE_STATUSES)
            ->orderBy('id')
            ->lazy(self::LAZY_CHUNK_SIZE)
            ->each(function (Subscription $subscription) use (&$dispatched, &$skipped) {
                if (! $subscription->provider_subscription_id) {
                    Log::warning('[subscriptions:reconcile-asaas] Skipped (no provider_subscription_id)', [
                        'subscription_id' => $subscription->id,
                        'organization_id' => $subscription->organization_id,
                    ]);
                    $skipped++;

                    return;
                }

                ReconcileAsaasRowJob::dispatch($subscription->id);
                $dispatched++;
            });

        Log::info('[subscriptions:reconcile-asaas] Finalized', [
            'dispatched_jobs' => $dispatched,
            'skipped' => $skipped,
        ]);

        return self::SUCCESS;
    }
}
