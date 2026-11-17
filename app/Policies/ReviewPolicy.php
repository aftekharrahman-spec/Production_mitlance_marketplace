<?php

namespace App\Policies;

use App\Models\Review;
use App\Models\User;

class ReviewPolicy
{
    public function reply(User $user, Review $review): bool
    {
        return ! $user->isStaff()
            && $review->reviewee_id === $user->id
            && $review->replied_at === null;
    }
}
