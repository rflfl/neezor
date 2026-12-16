<?php

namespace App\Domain\Imports;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

final class CheckImportCleanupAction
{
    public function execute(): array
    {
        $status = DB::table('import_cleanup_status')->where('id', 1)->first();
        $inventory = app(ImportCleanupInventory::class);
        $metrics = $inventory->metrics($inventory->pending());
        // Two missed one-minute ticks. This check must also run outside the scheduler.
        $missing = $status?->completed_at === null || CarbonImmutable::parse($status->completed_at)->lessThanOrEqualTo(now()->subMinutes(2));
        $result = ['heartbeat_missing' => $missing, 'failures' => (int) ($status->failures ?? 0), 'last_deadline_missed_at' => $status->last_deadline_missed_at ?? null] + $metrics;
        $result['healthy'] = ! $missing && $result['failures'] === 0 && ! $metrics['escalated'];
        Log::log($result['healthy'] ? 'info' : ($metrics['escalated'] ? 'critical' : 'error'), 'import.cleanup_health', $result);

        return $result;
    }
}
