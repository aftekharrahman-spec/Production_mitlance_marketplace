<?php

namespace App\Enums;

enum LedgerBucket: string
{
    case Clearing = 'clearing';
    case Escrow = 'escrow';
    case PendingClearance = 'pending_clearance';
    case Available = 'available';
    case Revenue = 'revenue';
}
