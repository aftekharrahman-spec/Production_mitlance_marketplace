<?php

namespace App\Actions\Sellers;

use App\Enums\AccountMode;
use App\Enums\Role;
use App\Models\SellerProfile;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ActivateSellerAccount
{
    public function handle(User $user): SellerProfile
    {
        return DB::transaction(function () use ($user) {
            if (! $user->isSeller()) {
                $user->assignRole(Role::Seller->value);
            }

            $user->forceFill(['active_mode' => AccountMode::Seller])->save();

            return SellerProfile::query()->firstOrCreate(
                ['user_id' => $user->id],
                ['display_name' => $user->name],
            );
        });
    }
}
