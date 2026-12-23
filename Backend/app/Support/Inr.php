<?php

namespace App\Support;

/**
 * Indian rupee display helpers. Stored amounts are never changed.
 */
final class Inr
{
    public static function compact(string|int|float|null $amount): string
    {
        $minor = self::minor($amount);
        $negative = $minor < 0;
        $absMinor = abs($minor);
        $rupees = $absMinor / 100;

        if ($rupees < 1000) {
            return self::signed($negative, self::trimNumber($rupees, 2));
        }

        $units = [
            ['limit' => 100000, 'divisor' => 1000, 'suffix' => 'K'],
            ['limit' => 10000000, 'divisor' => 100000, 'suffix' => 'Lac'],
            ['limit' => PHP_FLOAT_MAX, 'divisor' => 10000000, 'suffix' => 'Cr'],
        ];

        foreach ($units as $index => $unit) {
            if ($rupees >= $unit['limit'] && $index < count($units) - 1) {
                continue;
            }

            $scaled = round($rupees / $unit['divisor'], 2);
            if ($scaled >= 100 && $index < count($units) - 1) {
                continue;
            }

            $suffix = $unit['suffix'] === 'K' ? 'K' : ' '.$unit['suffix'];

            return self::signed($negative, self::trimNumber($scaled, 2).$suffix);
        }

        return self::signed($negative, self::trimNumber($rupees, 2));
    }

    public static function detailed(string|int|float|null $amount): string
    {
        $decimal = Money::decimal(self::safeAmount($amount));
        $negative = str_starts_with($decimal, '-');
        $decimal = ltrim($decimal, '-');
        [$whole, $fraction] = array_pad(explode('.', $decimal, 2), 2, '00');
        $fraction = str_pad(substr($fraction, 0, 2), 2, '0');
        $whole = ltrim($whole, '0') ?: '0';

        if (strlen($whole) > 3) {
            $lastThree = substr($whole, -3);
            $rest = substr($whole, 0, -3);
            $rest = preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $rest) ?? $rest;
            $grouped = $rest.','.$lastThree;
        } else {
            $grouped = $whole;
        }

        return self::signed($negative, $grouped.'.'.$fraction, false);
    }

    private static function signed(bool $negative, string $formatted, bool $symbolAlready = false): string
    {
        $body = $symbolAlready ? $formatted : '₹'.$formatted;

        return $negative && $formatted !== '0' && $formatted !== '0.00' ? '-'.$body : $body;
    }

    private static function trimNumber(float $value, int $decimals): string
    {
        $formatted = number_format($value, $decimals, '.', '');

        return rtrim(rtrim($formatted, '0'), '.') ?: '0';
    }

    private static function minor(string|int|float|null $amount): int
    {
        return Money::minor(self::safeAmount($amount));
    }

    private static function safeAmount(string|int|float|null $amount): string|int|float
    {
        if ($amount === null || $amount === '') {
            return 0;
        }

        return $amount;
    }
}
