<?php

namespace App\Enums;

enum GigRequirementType: string
{
    case FreeText = 'free_text';
    case MultipleChoice = 'multiple_choice';
    case File = 'file';
    case Url = 'url';

    public function label(): string
    {
        return match ($this) {
            self::FreeText => 'Free Text',
            self::MultipleChoice => 'Multiple Choice',
            self::File => 'File / Attachment',
            self::Url => 'Link / URL',
        };
    }
}
