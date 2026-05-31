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
            if (empty($model->organization_id) && TenantManager::hasTenant()) {
                $model->organization_id = TenantManager::getTenantId();
            }
        });
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }
}
