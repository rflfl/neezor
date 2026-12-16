<?php

namespace App\Domain\Organizations;

use App\Domain\Billing\CurrentEntitlementSnapshot;
use App\Exceptions\Billing\PlanLimitExceededException;
use App\Models\Customer;
use App\Models\Service;
use App\Services\TenantManager;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

final class WriteCatalogAction
{
    public function execute(string $model, string $operation, array $values = [], ?int $id = null): Customer|Service|null
    {
        return app(OrganizationWriteGuard::class)->run(TenantManager::getTenantId(), function () use ($model, $operation, $values, $id) {
            $snapshot = CurrentEntitlementSnapshot::capture(TenantManager::getTenantId());
            $record = $operation === 'create' ? new $model : $model::whereKey($id)->lockForUpdate()->firstOrFail();
            if ($operation === 'create' && ! Auth::user()?->is_super_admin) {
                $resource = $model === Customer::class ? 'customers' : 'services';
                $cap = $snapshot->cap($resource);
                $used = $snapshot->usage($resource);
                if ($cap !== null && $used >= $cap) {
                    throw new PlanLimitExceededException($resource, $cap, $used);
                }
            }
            if ($operation === 'delete') {
                $record->delete();

                return null;
            }
            if ($model === Service::class && (isset($values['professional_percentage']) || isset($values['salon_percentage']))) {
                $professional = (float) ($values['professional_percentage'] ?? $record->professional_percentage);
                $salon = (float) ($values['salon_percentage'] ?? $record->salon_percentage);
                if (round($professional + $salon, 2) !== 100.00) {
                    throw ValidationException::withMessages(['salon_percentage' => ['A soma dos percentuais deve ser 100%']]);
                }
            }
            $categories = $values['category_ids'] ?? null;
            unset($values['category_ids']);
            $record->fill($values)->save();
            if ($model === Service::class && $categories !== null) {
                $record->categories()->sync($categories);
            }

            return $record;
        });
    }
}
