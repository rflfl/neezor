<?php

namespace App\Policies;

use App\Models\Organization;
use App\Models\User;

final class BillingPolicy extends OrganizationPolicy
{
    public function change(User $user, Organization $organization): bool
    {
        return $user->isAdmin($organization->id);
    }
}
