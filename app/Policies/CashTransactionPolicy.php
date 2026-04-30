<?php

namespace App\Policies;

use App\Models\User;
use App\Models\CashTransaction;
use Illuminate\Auth\Access\HandlesAuthorization;

class CashTransactionPolicy
{
    use HandlesAuthorization;

    public function view(User $user, CashTransaction $cashTransaction): bool
    {
        return $user->belongsToOrganization($cashTransaction->organization_id);
    }

    public function update(User $user, CashTransaction $cashTransaction): bool
    {
        return $user->belongsToOrganization($cashTransaction->organization_id);
    }

    public function delete(User $user, CashTransaction $cashTransaction): bool
    {
        return $user->belongsToOrganization($cashTransaction->organization_id);
    }
}
