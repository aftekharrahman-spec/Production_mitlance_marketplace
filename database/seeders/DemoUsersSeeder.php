<?php

namespace Database\Seeders;

use App\Enums\AccountMode;
use App\Enums\Role;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Local/demo accounts — one per role. Password for all: "password".
 * Never run in production.
 */
class DemoUsersSeeder extends Seeder
{
    public function run(): void
    {
        $accounts = [
            ['Super Admin', 'superadmin', 'superadmin@hirely.test', [Role::SuperAdmin], true],
            ['Ava Admin', 'admin', 'admin@hirely.test', [Role::Admin], true],
            ['Sam Support', 'support', 'support@hirely.test', [Role::Support], true],
            ['Sofia Seller', 'sofia', 'seller@hirely.test', [Role::Buyer, Role::Seller], false],
            ['Ben Buyer', 'ben', 'buyer@hirely.test', [Role::Buyer], false],
        ];

        foreach ($accounts as [$name, $username, $email, $roles, $isStaff]) {
            $user = User::factory()->create([
                'name' => $name,
                'username' => $username,
                'email' => $email,
            ]);

            $user->forceFill([
                'is_staff' => $isStaff,
                'active_mode' => in_array(Role::Seller, $roles, true) ? AccountMode::Seller : AccountMode::Buyer,
            ])->save();

            $user->syncRoles(array_map(fn (Role $r) => $r->value, $roles));
        }

        User::factory(20)->create()->each(fn (User $u) => $u->assignRole(Role::Buyer->value));
    }
}
