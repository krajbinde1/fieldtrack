<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * Decimal money kept as integer paise so wallet math never uses binary floats.
 */
final class Money
{
    public static function decimal(string|int|float|null $amount): string
    {
        return self::fromMinor(self::minor($amount));
    }

    public static function minor(string|int|float|null $amount): int
    {
        if ($amount === null || $amount === '') {
            return 0;
        }

        if (is_int($amount)) {
            return $amount * 100;
        }

        if (is_float($amount)) {
            return (int) round($amount * 100);
        }

        $value = trim($amount);
        if (! preg_match('/^-?\d+(\.\d+)?$/', $value)) {
            throw new InvalidArgumentException('Invalid amount.');
        }

        $negative = str_starts_with($value, '-');
        $value = ltrim($value, '-');
        [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '');
        $digits = str_pad(preg_replace('/\D/', '', $fraction) ?? '', 3, '0');
        $cents = (int) substr($digits, 0, 2);
        if (($digits[2] ?? '0') >= '5') {
            $cents++;
        }

        $minor = ((int) $whole * 100) + $cents;
        if ($cents === 100) {
            $minor = ((int) $whole + 1) * 100;
        }

        return $negative ? -$minor : $minor;
    }

    public static function fromMinor(int $minor): string
    {
        $negative = $minor < 0;
        $minor = abs($minor);
        $formatted = intdiv($minor, 100).'.'.str_pad((string) ($minor % 100), 2, '0', STR_PAD_LEFT);

        return $negative && $formatted !== '0.00' ? '-'.$formatted : $formatted;
    }

    public static function add(string|int|float|null $left, string|int|float|null $right): string
    {
        return self::fromMinor(self::minor($left) + self::minor($right));
    }

    public static function sub(string|int|float|null $left, string|int|float|null $right): string
    {
        return self::fromMinor(self::minor($left) - self::minor($right));
    }

    public static function compare(string|int|float|null $left, string|int|float|null $right): int
    {
        return self::minor($left) <=> self::minor($right);
    }

    public static function isPositive(string|int|float|null $amount): bool
    {
        return self::minor($amount) > 0;
    }

    public static function inr(string|int|float|null $amount): string
    {
        $decimal = self::decimal($amount);
        $negative = str_starts_with($decimal, '-');
        $decimal = ltrim($decimal, '-');

        return ($negative ? '-₹' : '₹').number_format((float) $decimal, 2, '.', ',');
    }

    public static function indianDecimal(string|int|float|null $amount): string
    {
        $decimal = self::decimal($amount);
        $negative = str_starts_with($decimal, '-');
        $decimal = ltrim($decimal, '-');
        [$whole, $fraction] = array_pad(explode('.', $decimal, 2), 2, '00');
        $fraction = str_pad(substr($fraction, 0, 2), 2, '0');
        $lastThree = substr($whole, -3);
        $leading = substr($whole, 0, -3);
        if ($leading !== '') {
            $leading = preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $leading) ?? $leading;
            $whole = $leading.','.$lastThree;
        }

        return ($negative && $whole.'.'.$fraction !== '0.00' ? '-' : '').$whole.'.'.$fraction;
    }

    public static function inrIndian(string|int|float|null $amount): string
    {
        $formatted = self::indianDecimal($amount);
        if (str_starts_with($formatted, '-')) {
            return '-₹'.substr($formatted, 1);
        }

        return '₹'.$formatted;
    }
}
