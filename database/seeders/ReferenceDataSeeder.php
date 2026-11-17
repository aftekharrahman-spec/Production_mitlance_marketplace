<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Core reference data required by the application and test suite across all environments.
 */
class ReferenceDataSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            RolesAndPermissionsSeeder::class,
            TaxonomySeeder::class,
            CurrencySeeder::class,
        ]);
    }
}
