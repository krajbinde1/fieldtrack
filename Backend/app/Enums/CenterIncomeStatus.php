<?php

namespace App\Enums;

enum CenterIncomeStatus: string
{
    case Draft = 'draft';
    case Verified = 'verified';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::Verified => 'Verified',
            self::Cancelled => 'Cancelled',
        };
    }
}