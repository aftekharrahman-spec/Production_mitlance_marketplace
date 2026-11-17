<?php

namespace Tests;

use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /**
     * Roles, permissions and taxonomy are reference data required across features,
     * so they are seeded automatically whenever RefreshDatabase migrates.
     */
    protected bool $seed = true;

    protected string $seeder = ReferenceDataSeeder::class;
}
