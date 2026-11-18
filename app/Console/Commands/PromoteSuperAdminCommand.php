<?php

namespace App\Console\Commands;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Console\Command;

class PromoteSuperAdminCommand extends Command
{
    protected $signature = 'admin:promote {email : Email address of an existing registered user to grant Super Admin access}';

    protected $description = 'Promote an existing marketplace user to Super Admin staff status.';

    public function handle(): int
    {
        $email = strtolower(trim((string) $this->argument('email')));
        $user = User::query()->where('email', $email)->first();

        if (! $user) {
            $this->error("No user found with email [{$email}]. Register at /register first, then re-run this command.");

            return self::FAILURE;
        }

        $user->forceFill([
            'is_staff' => true,
            'email_verified_at' => $user->email_verified_at ?? now(),
        ])->save();

        $user->syncRoles([Role::SuperAdmin->value]);

        $this->info("User [{$user->email}] has been promoted to Super Admin.");

        return self::SUCCESS;
    }
}
