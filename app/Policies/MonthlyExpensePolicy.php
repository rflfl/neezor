<?php

namespace App\Policies;

use App\Models\User;
use App\Models\MonthlyExpense;
use Illuminate\Auth\Access\HandlesAuthorization;

class MonthlyExpensePolicy
{
    use HandlesAuthorization;

    public function create(User $user): bool
    {
        $tenantId = \App\Services\TenantManager::getTenantId();
        return $tenantId && $user->belongsToOrganization($tenantId);
    }

    public function view(User $user, MonthlyExpense $monthlyExpense): bool
    {
        return $user->belongsToOrganization($monthlyExpense->organization_id);
    }

    public function update(User $user, MonthlyExpense $monthlyExpense): bool
    {
        return $user->belongsToOrganization($monthlyExpense->organization_id);
    }

    public function delete(User $user, MonthlyExpense $monthlyExpense): bool
    {
        return $user->belongsToOrganization($monthlyExpense->organization_id);
    }
}
