<?php

namespace App\Enums;

enum JobDuration: string
{
    case LessThanWeek = 'less_than_week';
    case OneToFourWeeks = '1_to_4_weeks';
    case OneToThreeMonths = '1_to_3_months';
    case ThreePlusMonths = '3_plus_months';

    public function label(): string
    {
        return match ($this) {
            self::LessThanWeek => 'Less than 1 week',
            self::OneToFourWeeks => '1 to 4 weeks',
            self::OneToThreeMonths => '1 to 3 months',
            self::ThreePlusMonths => '3+ months',
        };
    }
}
