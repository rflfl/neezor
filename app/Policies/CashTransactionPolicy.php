<?php

namespace App\Policies;

use App\Models\CashTransaction;
use App\Models\User;
use App\Services\TenantManager;
use Illuminate\Auth\Access\HandlesAuthorization;

class CashTransactionPolicy
{
    use HandlesAuthorization;

    public function create(User $user): bool
    {
        $tenantId = TenantManager::getTenantId();

        return $tenantId && $user->belongsToOrganization($tenantId);
    }

    public function view(User $user, CashTransaction $cashTransaction): bool
    {
        return $user->belongsToOrganization($cashTransaction->organization_id);
    }

    public function update(User $user, CashTransaction $cashTransaction): bool
    {
        return $user->belongsToOrganization($cashTransaction->organization_id);
    }

    public function delete(User $user, CashTransaction $cashTransaction): bool
    {
        return $user->belongsToOrganization($cashTransaction->organization_id);
    }
}
