<?php

namespace App\Policies;

use App\Models\CustomOffer;
use App\Models\User;

class CustomOfferPolicy
{
    public function accept(User $user, CustomOffer $offer): bool
    {
        return ! $user->isStaff() && $offer->buyer_id === $user->id;
    }

    public function decline(User $user, CustomOffer $offer): bool
    {
        return ! $user->isStaff() && $offer->buyer_id === $user->id;
    }

    public function withdraw(User $user, CustomOffer $offer): bool
    {
        return ! $user->isStaff() && $offer->seller_id === $user->id;
    }
}
