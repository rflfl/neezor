<?php

namespace App\Policies;

use App\Models\User;
use App\Models\Customer;
use Illuminate\Auth\Access\HandlesAuthorization;

class CustomerPolicy
{
    use HandlesAuthorization;

    public function create(User $user): bool
    {
        $tenantId = \App\Services\TenantManager::getTenantId();
        return $tenantId && $user->belongsToOrganization($tenantId);
    }

    public function view(User $user, Customer $customer): bool
    {
        return $user->belongsToOrganization($customer->organization_id);
    }

    public function update(User $user, Customer $customer): bool
    {
        return $user->belongsToOrganization($customer->organization_id);
    }

    public function delete(User $user, Customer $customer): bool
    {
        return $user->belongsToOrganization($customer->organization_id);
    }
}
