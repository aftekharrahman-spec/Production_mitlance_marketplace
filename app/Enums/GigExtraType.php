<?php

namespace App\Enums;

enum GigExtraType: string
{
    case ExtraFastDelivery = 'extra_fast_delivery';
    case AdditionalRevision = 'additional_revision';
    case SourceFiles = 'source_files';
    case CommercialUse = 'commercial_use';
    case Custom = 'custom';

    public function label(): string
    {
        return match ($this) {
            self::ExtraFastDelivery => 'Extra Fast Delivery',
            self::AdditionalRevision => 'Additional Revision',
            self::SourceFiles => 'Source Files',
            self::CommercialUse => 'Commercial Use License',
            self::Custom => 'Custom Extra',
        };
    }
}
