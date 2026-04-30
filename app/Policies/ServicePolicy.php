<?php

namespace App\Policies;

use App\Models\User;
use App\Models\Service;
use Illuminate\Auth\Access\HandlesAuthorization;

class ServicePolicy
{
    use HandlesAuthorization;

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
