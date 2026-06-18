<?php

namespace App\Policies;

use App\Models\Professional;
use App\Models\User;
use App\Services\TenantManager;
use Illuminate\Auth\Access\HandlesAuthorization;

class ProfessionalPolicy
{
    use HandlesAuthorization;

    public function create(User $user): bool
    {
        $tenantId = TenantManager::getTenantId();

        return $tenantId && $user->belongsToOrganization($tenantId);
    }

    public function view(User $user, Professional $professional): bool
    {
        return $user->belongsToOrganization($professional->organization_id);
    }

    public function update(User $user, Professional $professional): bool
    {
        return $user->belongsToOrganization($professional->organization_id);
    }

    public function delete(User $user, Professional $professional): bool
    {
        return $user->belongsToOrganization($professional->organization_id);
    }
}
