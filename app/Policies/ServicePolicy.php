<?php

namespace App\Policies;

use App\Models\Service;
use App\Models\User;
use App\Services\TenantManager;
use Illuminate\Auth\Access\HandlesAuthorization;

class ServicePolicy
{
    use HandlesAuthorization;

    public function create(User $user): bool
    {
        $tenantId = TenantManager::getTenantId();

        return $tenantId && $user->belongsToOrganization($tenantId);
    }

    public function view(User $user, Service $service): bool
    {
        return $user->belongsToOrganization($service->organization_id);
    }

    public function update(User $user, Service $service): bool
    {
        return $user->belongsToOrganization($service->organization_id);
    }

    public function delete(User $user, Service $service): bool
    {
        return $user->belongsToOrganization($service->organization_id);
    }
}
