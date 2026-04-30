<?php

namespace App\Policies;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

class OrganizationPolicy
{
    use HandlesAuthorization;

    public function create(User $user): bool
    {
        return false; // Organization creation is restricted; adjust as needed
    }

    public function view(User $user, Organization $organization): bool
    {
        return $user->belongsToOrganization($organization->id);
    }

    public function update(User $user, Organization $organization): bool
    {
        return $user->isAdmin($organization->id);
    }

    public function delete(User $user, Organization $organization): bool
    {
        return $user->isAdmin($organization->id);
    }
}
