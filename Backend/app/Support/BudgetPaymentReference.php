<?php

namespace App\Support;

use Illuminate\Validation\ValidationException;

final class BudgetPaymentReference
{
    /**
     * @return list<string>
     */
    public static function modes(): array
    {
        return ['bank_transfer', 'neft', 'rtgs', 'imps', 'upi', 'cheque', 'cash'];
    }

    public static function normalizeMode(mixed $value): string
    {
        $mode = strtolower(trim((string) $value));
        if ($mode === '') {
            return 'bank_transfer';
        }
        if (! in_array($mode, self::modes(), true)) {
            throw ValidationException::withMessages(['payment_mode' => 'Select a valid payment mode.']);
        }

        return $mode;
    }

    public static function requiresReference(string $mode): bool
    {
        return $mode !== 'cash';
    }

    public static function fieldLabel(string $mode): string
    {
        return match ($mode) {
            'upi' => 'Transaction ID',
            'cheque' => 'Cheque Number',
            'cash' => '',
            default => 'UTR Number',
        };
    }

    public static function missingMessage(string $mode): string
    {
        return match ($mode) {
            'upi' => 'Enter the UPI Transaction ID.',
            'cheque' => 'Enter the Cheque Number.',
            'cash' => '',
            default => 'Enter the UTR Number.',
        };
    }

    public static function duplicateMessage(string $mode): string
    {
        return match ($mode) {
            'upi' => 'This Transaction ID has already been posted for the center.',
            'cheque' => 'This Cheque Number has already been posted for the center.',
            default => 'This UTR has already been posted for the center.',
        };
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function resolve(array $payload, string $field = 'utr'): ?string
    {
        $mode = self::normalizeMode($payload['payment_mode'] ?? null);
        $raw = trim((string) ($payload[$field] ?? $payload['utr'] ?? $payload['reference'] ?? $payload['transaction_id'] ?? $payload['cheque_number'] ?? ''));
        if ($mode === 'cash') {
            return null;
        }
        if ($raw === '') {
            throw ValidationException::withMessages([$field => self::missingMessage($mode)]);
        }

        return $raw;
    }

    public static function display(?string $value, ?string $mode = null): string
    {
        if ($mode === 'cash' || $value === null || trim($value) === '') {
            return '-';
        }

        return $value;
    }
}
