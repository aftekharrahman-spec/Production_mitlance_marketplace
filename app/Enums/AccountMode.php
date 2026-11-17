<?php

namespace App\Enums;

/**
 * Marketplace users have a single account that operates in either buyer or seller mode.
 */
enum AccountMode: string
{
    case Buyer = 'buyer';
    case Seller = 'seller';
}
