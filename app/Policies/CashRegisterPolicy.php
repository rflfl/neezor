<?php

namespace App\Policies;

use App\Models\User;
use App\Models\CashRegister;
use Illuminate\Auth\Access\HandlesAuthorization;

class CashRegisterPolicy
{
    use HandlesAuthorization;

    public function create(User $user): bool
    {
        $tenantId = \App\Services\TenantManager::getTenantId();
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
}
