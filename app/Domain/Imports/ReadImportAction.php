<?php

namespace App\Domain\Imports;

use App\Domain\Organizations\OrganizationWriteGuard;
use App\Models\ImportBatch;
use App\Services\TenantManager;

final class ReadImportAction
{
    public function execute(string $id, int $actorId, bool $rows = false, int $page = 1): array
    {
        $result = app(OrganizationWriteGuard::class)->run(TenantManager::getTenantId(), function () use ($id, $actorId, $rows, $page): array {
            $batch = ImportBatch::whereKey($id)->lockForUpdate()->firstOrFail();
            if ($rows && $batch->purged_at !== null) {
                return ['error' => 'content_purged', 'status' => 410];
            }
            $expired = app(ImportExpiration::class)->apply($batch, $actorId);
            if (! $rows) {
                return $batch->preview() + ['summary' => $batch->summary];
            }
            if ($expired) {
                return ['error' => 'preview_expired', 'status' => 409];
            }

            // Materialize inside the batch lock so purge/refresh cannot mix revisions.
            return $batch->rows()->where('revision', $batch->revision)->orderBy('line_number')
                ->paginate(100, ['line_number', 'classification', 'values', 'reasons'], 'page', $page)->toArray();
        });
        if (isset($result['error'])) {
            // Expiration must commit even though the HTTP outcome is a conflict.
            throw new ImportOperationException($result['error'], $result['status']);
        }

        return $result;
    }
}
