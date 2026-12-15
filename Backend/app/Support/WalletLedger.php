<?php

namespace App\Support;

/**
 * Allows the wallet service to persist a balance while every other write is rejected.
 */
final class WalletLedger
{
    private static int $depth = 0;

    public static function allow(callable $callback): mixed
    {
        self::$depth++;

        try {
            return $callback();
        } finally {
            self::$depth--;
        }
    }

    public static function allowsBalanceChange(): bool
    {
        return self::$depth > 0;
    }
}
