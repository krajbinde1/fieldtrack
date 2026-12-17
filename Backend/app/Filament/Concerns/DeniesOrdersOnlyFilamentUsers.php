<?php

namespace App\Filament\Concerns;

use App\Models\User;

trait DeniesOrdersOnlyFilamentUsers
{
    public static function canAccess(): bool
    {
        $user = auth()->user();
        if ($user instanceof User && $user->isFinanceTeam()) {
            return false;
        }

        return parent::canAccess();
    }
}
