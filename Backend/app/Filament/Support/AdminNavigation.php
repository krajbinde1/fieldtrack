<?php

namespace App\Filament\Support;

use App\Models\User;

final class AdminNavigation
{
    public static function isAdmin(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->isAdmin();
    }

    public static function hideMergedItem(): bool
    {
        return self::isAdmin();
    }

    public static function registerMergedItem(bool $otherwise): bool
    {
        return $otherwise && ! self::hideMergedItem();
    }
}
