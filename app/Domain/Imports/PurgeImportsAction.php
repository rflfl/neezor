<?php

namespace App\Domain\Imports;

use App\Models\ImportBatch;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

final class PurgeImportsAction
{
    public function execute(): array
    {
        DB::table('import_cleanup_status')->updateOrInsert(['id' => 1], ['started_at' => now()]);
        $failures = 0;
        $purged = 0;
        try {
            $inventory = app(ImportCleanupInventory::class);
            $pending = $inventory->pending();
            $observedAge = $inventory->metrics($pending)['oldest_age_seconds'];
            foreach ($pending as $item) {
                try {
                    if ($item['kind'] === 'batch') {
                        if (! $this->purgeBatch($item['id'])) {
                            continue;
                        }
                    } elseif ($item['kind'] === 'file') {
                        $this->removeFile($item['path']);
                    } else {
                        // A failed partial directory deletion stays eligible by its stamped name.
                        if (! File::deleteDirectory($item['path']) || File::isDirectory($item['path'])) {
                            throw new RuntimeException('cleanup_failed');
                        }
                    }
                    $purged++;
                } catch (Throwable) {
                    $failures++;
                    Log::error('import.cleanup_failed', ['import_id' => $item['id'] ?? null, 'kind' => $item['kind'], 'code' => 'cleanup_failed']);
                }
                // Measure at completion as well: an item can cross its deadline during IO.
                $observedAge = max($observedAge, $inventory->metrics([$item])['oldest_age_seconds']);
            }
            $metrics = $inventory->metrics($inventory->pending());
            $metrics['oldest_processed_age_seconds'] = $observedAge;
            $metrics['escalated'] = $metrics['escalated'] || $observedAge >= 47 * 3600 + 1800;
            $metrics['deadline_missed'] = $metrics['deadline_missed'] || $observedAge >= 48 * 3600;
        } catch (Throwable) {
            $failures++;
            DB::table('import_cleanup_status')->where('id', 1)->update(['failures' => $failures]);
            Log::error('import.cleanup_failed', ['code' => 'inventory_unavailable']);
            throw new RuntimeException('import_cleanup_unavailable');
        }
        $status = ['completed_at' => now(), 'failures' => $failures];
        if ($metrics['deadline_missed']) {
            $status['last_deadline_missed_at'] = now();
        }
        DB::table('import_cleanup_status')->where('id', 1)->update($status);
        $result = ['purged' => $purged, 'failures' => $failures] + $metrics;
        Log::info('import.cleanup_heartbeat', $result);
        if ($metrics['escalated']) {
            Log::critical('import.cleanup_overdue', $metrics);
        }

        return $result;
    }

    private function purgeBatch(string $id): bool
    {
        // Only this batch is locked: never acquire organization/catalog locks in reverse order.
        $batch = DB::transaction(function () use ($id): ?ImportBatch {
            $batch = ImportBatch::withoutGlobalScope('organization')->whereKey($id)->lockForUpdate()->first();
            if ($batch === null || $batch->purged_at !== null || $batch->uploaded_at->greaterThan(now()->subHours(47))) {
                return null;
            }
            if ($batch->private_path !== null) {
                $this->removeFile($batch->private_path);
            }
            $batch->rows()->delete();
            if ($batch->rows()->exists()) {
                throw new RuntimeException('cleanup_failed');
            }
            $batch->update(['private_path' => null, 'sheet_name' => null, 'file_hash' => '', 'revision_hash' => '', 'purged_at' => now(), 'state' => $batch->state === 'confirmed' ? 'confirmed' : 'expired']);

            return $batch;
        });
        if ($batch === null) {
            return false;
        }
        Log::info('import.purged', ['import_id' => $batch->id, 'organization_id' => $batch->organization_id, 'actor_id' => $batch->confirmed_by ?? $batch->uploaded_by, 'entity_type' => $batch->entity_type, 'state' => $batch->state, 'counts' => $batch->counts]);

        return true;
    }

    private function removeFile(string $path): void
    {
        $disk = Storage::disk('local');
        if ($disk->exists($path) && ! $disk->delete($path)) {
            throw new RuntimeException('cleanup_failed');
        }
        if ($disk->exists($path)) {
            throw new RuntimeException('cleanup_failed');
        }
    }
}
