<?php

namespace App\Policies;

use App\Models\DailyServiceEntry;
use App\Models\User;
use App\Services\TenantManager;
use Illuminate\Auth\Access\HandlesAuthorization;

class DailyServiceEntryPolicy
{
    use HandlesAuthorization;

    public function create(User $user): bool
    {
        $tenantId = TenantManager::getTenantId();

        return $tenantId && $user->belongsToOrganization($tenantId);
    }

    public function view(User $user, DailyServiceEntry $entry): bool
    {
        return $user->belongsToOrganization($entry->organization_id);
    }

    public function update(User $user, DailyServiceEntry $entry): bool
    {
        return $user->belongsToOrganization($entry->organization_id);
    }

    public function delete(User $user, DailyServiceEntry $entry): bool
    {
        return $user->belongsToOrganization($entry->organization_id);
    }
}
