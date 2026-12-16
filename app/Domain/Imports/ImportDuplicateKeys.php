<?php

namespace App\Domain\Imports;

use App\Domain\Customers\ImportCustomerNormalizer;
use App\Domain\Services\ImportServiceNormalizer;
use App\Models\Customer;
use App\Models\Service;
use App\Services\TenantManager;
use LogicException;

final class ImportDuplicateKeys
{
    public function forOrganization(string $entity, int $organizationId): array
    {
        if (TenantManager::getTenantId() !== $organizationId) {
            throw new LogicException('import_tenant_required');
        }
        $model = $entity === 'customers' ? Customer::class : Service::class;
        $field = $entity === 'customers' ? 'phone' : 'name';
        $keys = [];
        $model::withTrashed()->where('organization_id', $organizationId)->select(['id', $field])
            ->chunkById(500, function ($records) use (&$keys, $entity, $field) {
                foreach ($records as $record) {
                    $key = $entity === 'customers' ? ImportCustomerNormalizer::phoneKey($record->$field) : ImportServiceNormalizer::nameKey($record->$field);
                    $keys[$key] = true;
                }
            });

        return $keys;
    }
}
