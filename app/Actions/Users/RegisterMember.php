<?php

namespace App\Actions\Users;

use App\Enums\AccountMode;
use App\Enums\Role;
use App\Models\PlatformSetting;
use App\Models\SellerProfile;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class RegisterMember
{
    /**
     * Create a marketplace member. Every member can buy; choosing "sell" also grants the seller role.
     *
     * @param  array{name: string, username: string, email: string, password: string}  $attributes
     */
    public function handle(array $attributes, AccountMode $intent = AccountMode::Buyer): User
    {
        return DB::transaction(function () use ($attributes, $intent) {
            $user = User::create($attributes);

            $roles = [Role::Buyer->value];

            if ($intent === AccountMode::Seller) {
                $roles[] = Role::Seller->value;
            }

            $user->assignRole($roles);

            $updates = ['active_mode' => $intent];
            if (! PlatformSetting::shouldVerifyEmailOnRegistration()) {
                // Auto-verify when outbound SMTP is not active so new users aren't trapped waiting for an undelivered email.
                $updates['email_verified_at'] = now();
            }

            $user->forceFill($updates)->save();

            if ($intent === AccountMode::Seller) {
                SellerProfile::query()->create([
                    'user_id' => $user->id,
                    'display_name' => $user->name,
                ]);
            }

            return $user;
        });
    }
}
