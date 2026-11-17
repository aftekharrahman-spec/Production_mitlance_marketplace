<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\KycVerification;
use App\Models\User;

class KycVerificationPolicy
{
    public function viewDocument(User $user, KycVerification $kyc): bool
    {
        return $kyc->user_id === $user->id || $user->can(Permission::KycReview->value);
    }

    public function review(User $user): bool
    {
        return $user->can(Permission::KycReview->value);
    }
}
