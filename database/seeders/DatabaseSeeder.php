<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            ReferenceDataSeeder::class,
            CmsSeeder::class,
            KbSeeder::class,
            StarterAccountsSeeder::class,
            StarterGigsSeeder::class,
            StarterContestsSeeder::class,
        ]);

        if (! app()->isProduction()) {
            $this->call([
                DemoUsersSeeder::class,
                DemoGigsSeeder::class,
                DemoJobsSeeder::class,
            ]);
        }
    }
}
