<?php

namespace App\Domain\Imports;

use App\Domain\Billing\CurrentEntitlementSnapshot;
use App\Domain\Organizations\OrganizationWriteGuard;
use App\Models\ImportBatch;
use App\Services\TenantManager;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

final class RefreshImportAction
{
    public function execute(string $id, int $actorId): ImportBatch
    {
        $organizationId = TenantManager::getTenantId();
        $initial = ImportBatch::findOrFail($id);
        $guard = app(OrganizationWriteGuard::class);
        // Expiration and terminal checks precede any access to retained content.
        $error = $guard->run($organizationId, function () use ($id, $actorId) {
            $batch = ImportBatch::whereKey($id)->lockForUpdate()->firstOrFail();

            return app(ImportExpiration::class)->apply($batch, $actorId) ? 'preview_expired' : ($batch->state === 'confirmed' ? 'preview_changed' : null);
        });
        if ($error !== null) {
            throw new ImportOperationException($error, 409);
        }
        try {
            $disk = Storage::disk('local');
            $path = $disk->path($initial->private_path);
            if (! hash_equals($initial->file_hash, hash_file('sha256', $path))) {
                throw new \RuntimeException('import_file_changed');
            }
            $review = app(ImportReviewParser::class)->parse($path, $initial->format, $initial->entity_type, $organizationId, $initial->uploaded_at->getTimestamp());
            $result = $guard->run($organizationId, function () use ($id, $actorId, $initial, $review, $organizationId) {
                $snapshot = CurrentEntitlementSnapshot::capture($organizationId);
                $batch = ImportBatch::whereKey($id)->lockForUpdate()->firstOrFail();
                if (app(ImportExpiration::class)->apply($batch, $actorId)) {
                    return 'preview_expired';
                }
                if ($batch->state === 'confirmed' || $batch->revision !== $initial->revision) {
                    return 'preview_changed';
                }
                $revision = $batch->revision + 1;
                $batch->rows()->delete();
                foreach ($review['rows'] as $row) {
                    $batch->rows()->create(['revision' => $revision, 'line_number' => $row['line_number'], 'classification' => $row['classification'], 'values' => $row['values'], 'reasons' => $row['reasons']]);
                }
                $batch->update(['state' => 'ready', 'revision' => $revision, 'revision_hash' => ImportReviewHash::make($review), 'sheet_name' => $review['sheet_name'], 'counts' => $review['counts'], 'entitlements' => ['plan_id' => $snapshot->plan?->id, 'services_cap' => $snapshot->cap('services')], 'failure_code' => null]);

                return $batch;
            });
        } catch (Throwable) {
            try {
                $guard->run($organizationId, function () use ($id, $initial, $actorId) {
                    $batch = ImportBatch::whereKey($id)->lockForUpdate()->firstOrFail();
                    if (! app(ImportExpiration::class)->apply($batch, $actorId) && $batch->state !== 'confirmed' && $batch->revision === $initial->revision) {
                        $batch->update(['state' => 'failed', 'failure_code' => 'refresh_failed']);
                    }
                });
            } catch (Throwable) {
                // A database outage can also prevent recording the recoverable failure.
            }
            Log::warning('import.refresh_failed', ['import_id' => $id, 'organization_id' => $organizationId, 'actor_id' => $actorId, 'entity_type' => $initial->entity_type, 'state' => 'failed', 'counts' => $initial->counts, 'code' => 'refresh_failed']);
            throw new ImportOperationException('import_unavailable', 503);
        }
        if (is_string($result)) {
            throw new ImportOperationException($result, 409);
        }

        return $result;
    }
}
