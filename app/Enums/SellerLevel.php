<?php

namespace App\Enums;

enum SellerLevel: string
{
    case New = 'new';
    case Level1 = 'level_1';
    case Level2 = 'level_2';
    case TopRated = 'top_rated';

    public function label(): string
    {
        return match ($this) {
            self::New => 'New Seller',
            self::Level1 => 'Level 1 Seller',
            self::Level2 => 'Level 2 Seller',
            self::TopRated => 'Top Rated Seller',
        };
    }

    public function maxActiveGigs(): int
    {
        return match ($this) {
            self::New => 7,
            self::Level1 => 10,
            self::Level2 => 20,
            self::TopRated => 30,
        };
    }
}
