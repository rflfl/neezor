<?php

namespace App\Policies;

use App\Models\ExpenseCategory;
use App\Models\User;
use App\Services\TenantManager;
use Illuminate\Auth\Access\HandlesAuthorization;

class ExpenseCategoryPolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user): bool
    {
        $tenantId = TenantManager::getTenantId();

        return $tenantId && $user->belongsToOrganization($tenantId);
    }

    public function view(User $user, ExpenseCategory $category): bool
    {
        if (! $category->organization_id) {
            return false;
        }

        return $user->belongsToOrganization($category->organization_id);
    }

    public function create(User $user): bool
    {
        $tenantId = TenantManager::getTenantId();

        return $tenantId && $user->isAdmin($tenantId);
    }

    public function update(User $user, ExpenseCategory $category): bool
    {
        return $user->isAdmin($category->organization_id);
    }

    public function delete(User $user, ExpenseCategory $category): bool
    {
        return $user->isAdmin($category->organization_id);
    }
}
