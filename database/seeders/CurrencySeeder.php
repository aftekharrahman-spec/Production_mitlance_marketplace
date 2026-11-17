<?php

namespace Database\Seeders;

use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Reference display currencies with illustrative FX conversion rates anchored to USD.
 */
class CurrencySeeder extends Seeder
{
    public function run(): void
    {
        $now = CarbonImmutable::now();

        $rows = [
            ['code' => 'USD', 'name' => 'US Dollar', 'symbol' => '$', 'rate_from_usd' => 1.000000, 'decimal_places' => 2, 'is_base' => true],
            ['code' => 'EUR', 'name' => 'Euro', 'symbol' => '€', 'rate_from_usd' => 0.920000, 'decimal_places' => 2, 'is_base' => false],
            ['code' => 'GBP', 'name' => 'British Pound', 'symbol' => '£', 'rate_from_usd' => 0.790000, 'decimal_places' => 2, 'is_base' => false],
            ['code' => 'CAD', 'name' => 'Canadian Dollar', 'symbol' => 'C$', 'rate_from_usd' => 1.380000, 'decimal_places' => 2, 'is_base' => false],
            ['code' => 'AUD', 'name' => 'Australian Dollar', 'symbol' => 'A$', 'rate_from_usd' => 1.520000, 'decimal_places' => 2, 'is_base' => false],
            ['code' => 'BDT', 'name' => 'Bangladeshi Taka', 'symbol' => '৳', 'rate_from_usd' => 119.500000, 'decimal_places' => 2, 'is_base' => false],
            ['code' => 'INR', 'name' => 'Indian Rupee', 'symbol' => '₹', 'rate_from_usd' => 84.400000, 'decimal_places' => 2, 'is_base' => false],
            ['code' => 'AED', 'name' => 'UAE Dirham', 'symbol' => 'AED ', 'rate_from_usd' => 3.672500, 'decimal_places' => 2, 'is_base' => false],
            ['code' => 'SGD', 'name' => 'Singapore Dollar', 'symbol' => 'S$', 'rate_from_usd' => 1.340000, 'decimal_places' => 2, 'is_base' => false],
            ['code' => 'JPY', 'name' => 'Japanese Yen', 'symbol' => '¥', 'rate_from_usd' => 153.500000, 'decimal_places' => 0, 'is_base' => false],
        ];

        foreach ($rows as $row) {
            DB::table('currencies')->updateOrInsert(
                ['code' => $row['code']],
                [
                    ...$row,
                    'is_active' => true,
                    'rate_updated_at' => $now,
                    'updated_at' => $now,
                    'created_at' => $now,
                ],
            );
        }

        Cache::forget('currencies.active');
    }
}
