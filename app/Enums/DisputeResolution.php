<?php

namespace App\Enums;

enum DisputeResolution: string
{
    case ReleaseToSeller = 'release_to_seller';
    case FullRefund = 'full_refund';
    case PartialSplit = 'partial_split';
    case Withdrawn = 'withdrawn';

    public function label(): string
    {
        return match ($this) {
            self::ReleaseToSeller => 'Full Release to Seller',
            self::FullRefund => 'Full Refund to Buyer',
            self::PartialSplit => 'Partial Split Settlement',
            self::Withdrawn => 'Withdrawn by Claimant',
        };
    }
}
