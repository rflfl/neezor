<?php

namespace App\Domain\Imports;

use App\Domain\Billing\CurrentEntitlementSnapshot;
use App\Domain\Organizations\OrganizationWriteGuard;
use App\Domain\Services\ImportServiceNormalizer;
use App\Models\Customer;
use App\Models\ImportBatch;
use App\Models\Service;
use App\Services\TenantManager;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

final class ConfirmImportAction
{
    public function execute(string $id, int $revision, int $actorId): array
    {
        $organizationId = TenantManager::getTenantId();
        app(ImportAttemptQuota::class)->admit($organizationId, $actorId, 'confirm');
        $initial = ImportBatch::findOrFail($id);
        if ($initial->state === 'confirmed') {
            return $initial->summary;
        }
        try {
            $path = $initial->private_path;
            $fileHash = $path !== null && Storage::disk('local')->exists($path) ? hash_file('sha256', Storage::disk('local')->path($path)) : null;
            $result = app(OrganizationWriteGuard::class)->run($organizationId, function () use ($organizationId, $id, $revision, $actorId, $fileHash) {
                $snapshot = CurrentEntitlementSnapshot::capture($organizationId);
                $batch = ImportBatch::whereKey($id)->lockForUpdate()->firstOrFail();
                if ($batch->state === 'confirmed') {
                    return $batch->summary;
                }
                if ($batch->state === 'expired' || $batch->expires_at->lessThanOrEqualTo(now())) {
                    $batch->update(['state' => 'expired']);

                    return ['error' => 'preview_expired', 'status' => 409];
                }
                if ($batch->revision !== $revision) {
                    return ['error' => 'revision_mismatch', 'status' => 409];
                }
                if ($batch->state !== 'ready') {
                    return ['error' => 'preview_changed', 'status' => 409];
                }
                if ($batch->counts['error'] > 0) {
                    return ['error' => 'preview_has_errors', 'status' => 422];
                }
                if ($batch->counts['create'] === 0) {
                    return ['error' => 'nothing_to_create', 'status' => 422];
                }
                if ($fileHash === null) {
                    throw new \RuntimeException('import_file_unavailable');
                }
                $rows = $batch->rows()->where('revision', $revision)->orderBy('line_number')->get();
                $originalRows = $rows->map(function ($row) use ($batch) {
                    $key = $batch->entity_type === 'customers' ? ($row->values['phone'] ?? null) : (isset($row->values['name']) ? ImportServiceNormalizer::nameKey($row->values['name']) : null);

                    return ['line_number' => $row->line_number, 'classification' => $row->classification, 'values' => $row->values, 'key' => $key, 'reasons' => $row->reasons];
                })->all();
                $hash = ImportReviewHash::make(['sheet_name' => $batch->sheet_name, 'rows' => $originalRows, 'counts' => $batch->counts, 'can_confirm' => true]);
                $changed = ! hash_equals($batch->file_hash, $fileHash) || ! hash_equals($batch->revision_hash, $hash);
                $existing = app(ImportDuplicateKeys::class)->forOrganization($batch->entity_type, $organizationId);
                $seen = [];
                foreach ($originalRows as $row) {
                    $key = $row['key'];
                    $classification = isset($existing[$key]) || isset($seen[$key]) ? 'duplicate' : 'create';
                    $seen[$key] = true;
                    $changed = $changed || $classification !== $row['classification'];
                }
                $cap = $snapshot->cap($batch->entity_type);
                if ($cap !== null && $snapshot->usage($batch->entity_type) + $batch->counts['create'] > $cap) {
                    $changed = true;
                }
                if ($changed) {
                    $batch->update(['state' => 'stale']);

                    return ['error' => 'preview_changed', 'status' => 409];
                }
                $model = $batch->entity_type === 'customers' ? Customer::class : Service::class;
                foreach ($rows as $row) {
                    if ($row->classification === 'create') {
                        $model::create($row->values);
                    }
                }
                $confirmedAt = now();
                $summary = ['id' => $batch->id, 'entity_type' => $batch->entity_type, 'state' => 'confirmed', 'considered' => $batch->counts['considered'], 'created' => $batch->counts['create'], 'duplicates' => $batch->counts['duplicate'], 'confirmed_at' => $confirmedAt->toIso8601String()];
                $batch->update(['state' => 'confirmed', 'confirmed_by' => $actorId, 'confirmed_at' => $confirmedAt, 'summary' => $summary, 'failure_code' => null]);

                return $batch->fresh()->summary;
            });
        } catch (HttpException $exception) {
            throw $exception;
        } catch (Throwable) {
            $recovered = null;
            try {
                $recovered = app(OrganizationWriteGuard::class)->run($organizationId, function () use ($id, $initial) {
                    $batch = ImportBatch::whereKey($id)->lockForUpdate()->firstOrFail();
                    if (! in_array($batch->state, ['confirmed', 'expired'], true) && $batch->revision === $initial->revision) {
                        $batch->update(['state' => 'failed', 'failure_code' => 'confirm_failed']);
                    }

                    return $batch;
                });
            } catch (Throwable) {
                // Database outage may also prevent recording the recoverable failure.
            }
            if ($recovered?->state === 'confirmed') {
                return $recovered->summary;
            }
            Log::warning('import.confirm_failed', ['import_id' => $id, 'organization_id' => $organizationId, 'actor_id' => $actorId, 'entity_type' => $initial->entity_type, 'state' => $recovered?->state ?? 'failed', 'counts' => $initial->counts, 'code' => 'confirm_failed']);
            throw new ImportOperationException('import_unavailable', 503);
        }
        if (($result['error'] ?? null) === 'preview_expired' || ! isset($result['error'])) {
            Log::info('import.confirm_result', ['import_id' => $id, 'organization_id' => $organizationId, 'actor_id' => $actorId, 'entity_type' => $initial->entity_type, 'state' => isset($result['error']) ? 'expired' : 'confirmed', 'counts' => $initial->counts]);
        }
        if (isset($result['error'])) {
            throw new ImportOperationException($result['error'], $result['status']);
        }

        return $result;
    }
}
