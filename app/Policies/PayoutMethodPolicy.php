<?php

namespace App\Policies;

use App\Models\PayoutMethod;
use App\Models\User;

class PayoutMethodPolicy
{
    public function manage(User $user, PayoutMethod $method): bool
    {
        return ! $user->isStaff() && $method->user_id === $user->id;
    }
}
