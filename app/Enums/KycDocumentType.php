<?php

namespace App\Enums;

enum KycDocumentType: string
{
    case Passport = 'passport';
    case NationalId = 'national_id';
    case DriversLicense = 'drivers_license';

    public function label(): string
    {
        return match ($this) {
            self::Passport => 'Passport',
            self::NationalId => 'National ID Card',
            self::DriversLicense => "Driver's License",
        };
    }

    public function requiresBackSide(): bool
    {
        return $this !== self::Passport;
    }
}
