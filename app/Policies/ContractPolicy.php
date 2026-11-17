<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\Contract;
use App\Models\User;

class ContractPolicy
{
    public function view(User $user, Contract $contract): bool
    {
        if ($contract->buyer_id === $user->id || $contract->seller_id === $user->id) {
            return true;
        }

        return $user->can(Permission::FinanceView->value)
            || $user->can(Permission::TicketsManage->value)
            || $user->can(Permission::DisputesMediate->value)
            || $user->can(Permission::DisputesResolve->value);
    }

    public function actAsBuyer(User $user, Contract $contract): bool
    {
        return ! $user->isStaff() && $contract->buyer_id === $user->id;
    }

    public function actAsSeller(User $user, Contract $contract): bool
    {
        return ! $user->isStaff() && $contract->seller_id === $user->id;
    }
}
