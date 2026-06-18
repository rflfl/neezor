<?php

namespace App\Policies;

use App\Models\Appointment;
use App\Models\User;
use App\Services\TenantManager;
use Illuminate\Auth\Access\HandlesAuthorization;

class AppointmentPolicy
{
    use HandlesAuthorization;

    public function create(User $user): bool
    {
        $tenantId = TenantManager::getTenantId();

        return $tenantId && $user->belongsToOrganization($tenantId);
    }

    public function view(User $user, Appointment $appointment): bool
    {
        return $user->belongsToOrganization($appointment->organization_id);
    }

    public function update(User $user, Appointment $appointment): bool
    {
        return $user->belongsToOrganization($appointment->organization_id);
    }

    public function delete(User $user, Appointment $appointment): bool
    {
        return $user->belongsToOrganization($appointment->organization_id);
    }
}
