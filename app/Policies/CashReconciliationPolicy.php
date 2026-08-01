<?php

namespace App\Policies;

use App\Models\CashReconciliation;
use App\Models\User;
use App\Services\TenantManager;
use Illuminate\Auth\Access\HandlesAuthorization;

class CashReconciliationPolicy
{
    use HandlesAuthorization;

    public function create(User $user): bool
    {
        $tenantId = TenantManager::getTenantId();

        return $tenantId && $user->belongsToOrganization($tenantId);
    }

    public function view(User $user, CashReconciliation $cashReconciliation): bool
    {
        return $user->belongsToOrganization($cashReconciliation->organization_id);
    }
}
