<?php

namespace App\Support;

use App\Models\ExpenseClaim;
use App\Models\ExpensePayment;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

final class ExpensePaymentReference
{
    public const PATTERN = '/^PAY-\d{4}-\d{6}$/';

    public static function enabled(): bool
    {
        return Schema::hasTable('expense_payment_reference_sequences')
            && Schema::hasColumn('expense_payments', 'payment_reference')
            && Schema::hasColumn('expense_claims', 'payment_reference');
    }

    public static function valid(?string $value): bool
    {
        return is_string($value) && preg_match(self::PATTERN, $value) === 1;
    }

    public static function display(?string $value): string
    {
        $reference = trim((string) $value);

        return $reference !== '' ? $reference : '—';
    }

    public static function expenseDate(ExpenseClaim $claim): ?string
    {
        $claim->loadMissing('items');
        $dates = $claim->items
            ->map(fn ($item) => $item->expense_date?->toDateString())
            ->filter()
            ->sort()
            ->values();

        return $dates->first();
    }

    public static function yearFromExpenseDate(?string $expenseDate): ?int
    {
        if (! is_string($expenseDate) || preg_match('/^(\d{4})-\d{2}-\d{2}/', $expenseDate, $matches) !== 1) {
            return null;
        }
        $year = (int) $matches[1];

        return $year >= 2000 ? $year : null;
    }

    public static function next(int $year): string
    {
        if (! self::enabled()) {
            throw new RuntimeException('Payment IDs are not available until the payment reference migration is applied.');
        }
        if ($year < 2000) {
            throw new RuntimeException('Payment ID year must come from the original expense date.');
        }

        return DB::transaction(function () use ($year): string {
            $row = DB::table('expense_payment_reference_sequences')->where('year', $year)->lockForUpdate()->first();
            if ($row === null) {
                try {
                    DB::table('expense_payment_reference_sequences')->insert([
                        'year' => $year,
                        'last_number' => 0,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                } catch (\Throwable) {
                    // Another request created the year row first.
                }
                $row = DB::table('expense_payment_reference_sequences')->where('year', $year)->lockForUpdate()->first();
            }
            if ($row === null) {
                throw new RuntimeException('Unable to allocate a payment ID.');
            }
            $next = ((int) $row->last_number) + 1;
            DB::table('expense_payment_reference_sequences')->where('year', $year)->update([
                'last_number' => $next,
                'updated_at' => now(),
            ]);

            return sprintf('PAY-%d-%06d', $year, $next);
        });
    }

    public static function assignToPayment(ExpensePayment $payment): ?string
    {
        if (! self::enabled()) {
            return $payment->payment_reference;
        }
        $existing = trim((string) $payment->payment_reference);
        if ($existing !== '') {
            return $existing;
        }
        $payment->loadMissing('claim.items');
        $claim = $payment->claim;
        if (! $claim instanceof ExpenseClaim) {
            return null;
        }
        $year = self::yearFromExpenseDate(self::expenseDate($claim));
        if ($year === null) {
            return null;
        }

        return DB::transaction(function () use ($payment, $year): ?string {
            $locked = ExpensePayment::query()->whereKey($payment->id)->lockForUpdate()->first();
            if (! $locked instanceof ExpensePayment) {
                return null;
            }
            $current = trim((string) $locked->payment_reference);
            if ($current !== '') {
                $payment->payment_reference = $current;

                return $current;
            }
            $reference = self::next($year);
            $locked->forceFill(['payment_reference' => $reference])->save();
            $payment->payment_reference = $reference;

            return $reference;
        });
    }

    public static function assignToClaim(ExpenseClaim $claim): ?string
    {
        if (! self::enabled()) {
            return $claim->payment_reference ?? null;
        }
        $claim->loadMissing(['payment', 'items']);
        if ($claim->payment instanceof ExpensePayment) {
            return self::assignToPayment($claim->payment);
        }
        $existing = trim((string) ($claim->payment_reference ?? ''));
        if ($existing !== '') {
            return $existing;
        }
        $year = self::yearFromExpenseDate(self::expenseDate($claim));
        if ($year === null) {
            return null;
        }

        return DB::transaction(function () use ($claim, $year): ?string {
            $locked = ExpenseClaim::query()->whereKey($claim->id)->lockForUpdate()->first();
            if (! $locked instanceof ExpenseClaim) {
                return null;
            }
            $current = trim((string) ($locked->payment_reference ?? ''));
            if ($current !== '') {
                $claim->payment_reference = $current;

                return $current;
            }
            $reference = self::next($year);
            $locked->forceFill(['payment_reference' => $reference])->save();
            $claim->payment_reference = $reference;

            return $reference;
        });
    }

    public static function forLedger(?ExpensePayment $payment, ExpenseClaim $claim): string
    {
        if ($payment instanceof ExpensePayment && filled($payment->payment_reference ?? null)) {
            return (string) $payment->payment_reference;
        }
        if (filled($claim->payment_reference ?? null)) {
            return (string) $claim->payment_reference;
        }

        return '—';
    }
}
