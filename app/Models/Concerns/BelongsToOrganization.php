<?php

namespace App\Models\Concerns;

use App\Models\Organization;
use App\Services\TenantManager;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

trait BelongsToOrganization
{
    protected static function bootBelongsToOrganization(): void
    {
        static::addGlobalScope('organization', function (Builder $builder) {
            $tenantId = TenantManager::getTenantId();
            if ($tenantId) {
                $builder->where($builder->getModel()->getTable() . '.organization_id', $tenantId);
            }
        });

        static::creating(function ($model) {
            if (! empty($model->organization_id)) {
                return;
            }

            if (TenantManager::hasTenant()) {
                $model->organization_id = TenantManager::getTenantId();

                return;
            }

            throw new \RuntimeException(
                static::class.' must be created with an explicit organization_id; '
                .'admin code paths are running in no-tenant mode and the global scope '
                .'cannot auto-fill it.'
            );
        });
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }
}
