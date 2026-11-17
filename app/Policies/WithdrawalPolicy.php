<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\User;
use App\Models\Withdrawal;

class WithdrawalPolicy
{
    public function view(User $user, Withdrawal $withdrawal): bool
    {
        if ($withdrawal->user_id === $user->id) {
            return true;
        }

        return $user->can(Permission::WithdrawalsApprove->value);
    }

    public function cancel(User $user, Withdrawal $withdrawal): bool
    {
        return ! $user->isStaff() && $withdrawal->user_id === $user->id;
    }

    public function moderate(User $user, Withdrawal $withdrawal): bool
    {
        return $user->can(Permission::WithdrawalsApprove->value);
    }
}
