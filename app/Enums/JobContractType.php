<?php

namespace App\Enums;

enum JobContractType: string
{
    case Fixed = 'fixed';
    case Hourly = 'hourly';

    public function label(): string
    {
        return match ($this) {
            self::Fixed => 'Fixed Price',
            self::Hourly => 'Hourly Contract',
        };
    }
}
