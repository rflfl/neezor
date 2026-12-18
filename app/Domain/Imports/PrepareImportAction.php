<?php

namespace App\Domain\Imports;

use App\Domain\Billing\CurrentEntitlementSnapshot;
use App\Domain\Organizations\OrganizationWriteGuard;
use App\Models\ImportBatch;
use App\Services\TenantManager;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

final class PrepareImportAction
{
    public function execute(int $actorId, string $entity, UploadedFile $file): ImportBatch
    {
        $uploaded = now()->toImmutable();
        $organizationId = TenantManager::getTenantId();
        app(ImportAttemptQuota::class)->admit($organizationId, $actorId, 'upload');
        $id = (string) Str::uuid();
        $format = strtolower($file->getClientOriginalExtension());
        $path = 'imports/'.$organizationId.'/'.$uploaded->getTimestamp().'-'.$id.'.'.(in_array($format, ['csv', 'xlsx'], true) ? $format : 'invalid');
        $disk = Storage::disk('local');
        try {
            if (! in_array($format, ['csv', 'xlsx'], true)) {
                throw new ImportFileException('invalid_format');
            }
            if ($file->getSize() > 5 * 1024 * 1024) {
                throw new ImportFileException('file_size_limit');
            }
            $review = app(ImportReviewParser::class)->parse($file->getRealPath(), $format, $entity, $organizationId, $uploaded->getTimestamp());
            if ($disk->putFileAs(dirname($path), $file, basename($path), ['visibility' => 'private']) === false) {
                throw new RuntimeException('private_storage_failed');
            }

            return app(OrganizationWriteGuard::class)->run($organizationId, function () use ($organizationId, $actorId, $entity, $format, $file, $id, $path, $review, $uploaded) {
                $snapshot = CurrentEntitlementSnapshot::capture($organizationId);
                $batch = ImportBatch::create([
                    'id' => $id, 'organization_id' => $organizationId, 'uploaded_by' => $actorId,
                    'entity_type' => $entity, 'format' => $format, 'state' => 'ready', 'revision' => 1,
                    'file_hash' => hash_file('sha256', $file->getRealPath()),
                    'revision_hash' => ImportReviewHash::make($review),
                    'private_path' => $path, 'sheet_name' => $review['sheet_name'], 'counts' => $review['counts'],
                    'entitlements' => ['plan_id' => $snapshot->plan?->id, 'services_cap' => $snapshot->cap('services')],
                    'uploaded_at' => $uploaded, 'expires_at' => $uploaded->addHours(24), 'purge_at' => $uploaded->addHours(48),
                ]);
                foreach ($review['rows'] as $row) {
                    $batch->rows()->create(['revision' => 1, 'line_number' => $row['line_number'], 'classification' => $row['classification'], 'values' => $row['values'], 'reasons' => $row['reasons']]);
                }

                return $batch;
            });
        } catch (Throwable $exception) {
            try {
                $disk->delete($path);
            } catch (Throwable) {
                Log::error('import.cleanup_failed', ['import_id' => $id, 'organization_id' => $organizationId, 'code' => 'storage_unavailable']);
            }
            if ($exception instanceof ImportFileException) {
                throw $exception;
            }
            Log::warning('import.prepare_failed', ['import_id' => $id, 'organization_id' => $organizationId, 'actor_id' => $actorId, 'entity_type' => $entity, 'state' => 'failed', 'counts' => $review['counts'] ?? ['considered' => 0, 'create' => 0, 'duplicate' => 0, 'error' => 0], 'code' => 'prepare_failed']);
            throw new HttpException(503, 'import_unavailable');
        }
    }
}
