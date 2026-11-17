<?php

namespace App\Enums;

enum MessageType: string
{
    case Text = 'text';
    case CustomOffer = 'custom_offer';
    case System = 'system';
}
