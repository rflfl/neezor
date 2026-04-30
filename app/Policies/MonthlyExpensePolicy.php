<?php

namespace App\Policies;

use App\Models\User;
use App\Models\MonthlyExpense;
use Illuminate\Auth\Access\HandlesAuthorization;

class MonthlyExpensePolicy
{
    use HandlesAuthorization;

    public function view(User $user, MonthlyExpense $monthlyExpense): bool
    {
        return $user->id === $monthlyExpense->user_id;
    }

    public function update(User $user, MonthlyExpense $monthlyExpense): bool
    {
        return $user->id === $monthlyExpense->user_id;
    }

    public function delete(User $user, MonthlyExpense $monthlyExpense): bool
    {
        return $user->id === $monthlyExpense->user_id;
    }
}
