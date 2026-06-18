<?php

namespace App\Policies;

use App\Models\ServicePackagePurchase;
use App\Models\User;
use App\Services\TenantManager;
use Illuminate\Auth\Access\HandlesAuthorization;

class ServicePackagePurchasePolicy
{
    use HandlesAuthorization;

    public function create(User $user): bool
    {
        $tenantId = TenantManager::getTenantId();

        return $tenantId && $user->isAdmin($tenantId);
    }

    public function view(User $user, ServicePackagePurchase $purchase): bool
    {
        return $user->belongsToOrganization($purchase->organization_id);
    }

    public function update(User $user, ServicePackagePurchase $purchase): bool
    {
        return $user->belongsToOrganization($purchase->organization_id);
    }

    public function delete(User $user, ServicePackagePurchase $purchase): bool
    {
        return $user->belongsToOrganization($purchase->organization_id);
    }
}
