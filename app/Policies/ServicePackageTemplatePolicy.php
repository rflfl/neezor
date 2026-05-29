<?php

namespace App\Policies;

use App\Models\ServicePackageTemplate;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

class ServicePackageTemplatePolicy
{
    use HandlesAuthorization;

    public function create(User $user): bool
    {
        $tenantId = \App\Services\TenantManager::getTenantId();
        return $tenantId && $user->isAdmin($tenantId);
    }

    public function view(User $user, ServicePackageTemplate $template): bool
    {
        if (!$template->organization_id) {
            return false;
        }
        return $user->belongsToOrganization($template->organization_id);
    }

    public function update(User $user, ServicePackageTemplate $template): bool
    {
        $tenantId = \App\Services\TenantManager::getTenantId();
        return $tenantId
            && $user->isAdmin($tenantId)
            && $template->organization_id === $tenantId;
    }

    public function delete(User $user, ServicePackageTemplate $template): bool
    {
        $tenantId = \App\Services\TenantManager::getTenantId();
        return $tenantId
            && $user->isAdmin($tenantId)
            && $template->organization_id === $tenantId;
    }
}