<?php

namespace App\Domain\Imports;

use App\Models\ImportBatch;
use Illuminate\Support\Facades\Log;

final class ImportExpiration
{
    // Caller holds the organization guard and the batch lock.
    public function apply(ImportBatch $batch, ?int $actorId = null): bool
    {
        if ($batch->state === 'confirmed') {
            return false;
        }
        if ($batch->state === 'expired' || $batch->uploaded_at->addHours(24)->lessThanOrEqualTo(now())) {
            if ($batch->state !== 'expired') {
                $batch->update(['state' => 'expired']);
                Log::info('import.confirm_result', ['import_id' => $batch->id, 'organization_id' => $batch->organization_id, 'actor_id' => $actorId, 'entity_type' => $batch->entity_type, 'state' => 'expired', 'counts' => $batch->counts]);
            }

            return true;
        }

        return false;
    }
}
