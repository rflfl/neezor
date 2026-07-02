<?php

namespace App\Console\Commands;

use App\Models\Plan;
use App\Models\Subscription;
use App\Services\Admin\AuditLogger;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

final class ApplyScheduledPlanChangesCommand extends Command
{
    protected $signature = 'subscriptions:apply-scheduled-plan-changes';

    protected $description = 'Apply scheduled plan changes when their scheduled_plan_starts_at has passed.';

    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        $subscriptions = Subscription::withoutGlobalScope('organization')
            ->whereNotNull('scheduled_plan_id')
            ->whereNotNull('scheduled_plan_starts_at')
            ->where('scheduled_plan_starts_at', '<', now())
            ->get();

        $failed = 0;

        foreach ($subscriptions as $subscription) {
            try {
                $organization = $subscription->organization;
                $newPlan = Plan::find($subscription->scheduled_plan_id);

                if (! $newPlan) {
                    Log::warning('[subscriptions:apply-scheduled-plan-changes] Scheduled plan not found', [
                        'subscription_id' => $subscription->id,
                        'scheduled_plan_id' => $subscription->scheduled_plan_id,
                    ]);

                    $subscription->update([
                        'scheduled_plan_id' => null,
                        'scheduled_plan_starts_at' => null,
                    ]);

                    continue;
                }

                $previousPlanSlug = $subscription->plan?->slug;
                $scheduledStartsAt = $subscription->scheduled_plan_starts_at;

                DB::transaction(function () use ($subscription, $organization, $newPlan, $previousPlanSlug) {
                    $subscription->update([
                        'plan_id' => $newPlan->id,
                        'scheduled_plan_id' => null,
                        'scheduled_plan_starts_at' => null,
                        'current_period_start' => now(),
                        'current_period_end' => now()->addMonth(),
                    ]);

                    $organization->update([
                        'plan' => $newPlan->slug,
                    ]);

                    $this->auditLogger->log(
                        actor: null,
                        action: 'subscription.scheduled_plan_applied',
                        target: $organization,
                        metadata: [
                            'system' => true,
                            'source' => 'scheduler',
                            'from_plan' => $previousPlanSlug,
                            'to_plan' => $newPlan->slug,
                            'scheduled_plan_starts_at' => $scheduledStartsAt?->toIso8601String(),
                        ],
                    );
                });

                Log::info('[subscriptions:apply-scheduled-plan-changes] Applied', [
                    'subscription_id' => $subscription->id,
                    'organization_id' => $subscription->organization_id,
                    'from_plan' => $previousPlanSlug,
                    'to_plan' => $newPlan->slug,
                ]);
            } catch (\Throwable $e) {
                $failed++;

                Log::error('[subscriptions:apply-scheduled-plan-changes] Failed', [
                    'subscription_id' => $subscription->id,
                    'organization_id' => $subscription->organization_id,
                    'exception' => $e->getMessage(),
                ]);

                continue;
            }
        }

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }
}
