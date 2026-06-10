<?php

namespace App\Policies;

use App\Models\CashRegister;
use App\Models\User;
use App\Services\TenantManager;
use Illuminate\Auth\Access\HandlesAuthorization;

class CashRegisterPolicy
{
    use HandlesAuthorization;

    public function create(User $user): bool
    {
        $tenantId = TenantManager::getTenantId();

        return $tenantId && $user->belongsToOrganization($tenantId);
    }

    public function view(User $user, CashRegister $cashRegister): bool
    {
        return $user->belongsToOrganization($cashRegister->organization_id);
    }

    public function update(User $user, CashRegister $cashRegister): bool
    {
        return $user->belongsToOrganization($cashRegister->organization_id);
    }

    public function delete(User $user, CashRegister $cashRegister): bool
    {
        return $user->belongsToOrganization($cashRegister->organization_id);
    }

    public function closeStale(User $user, CashRegister $cashRegister): bool
    {
        return $user->isAdmin($cashRegister->organization_id);
    }

    public function viewStale(User $user): bool
    {
        return $user->isAdmin(TenantManager::getTenantId());
    }
}
