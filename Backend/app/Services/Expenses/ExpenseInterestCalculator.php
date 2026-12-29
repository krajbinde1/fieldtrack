<?php

namespace App\Services\Expenses;

use App\Enums\ExpenseClaimStatus;
use App\Enums\ExpenseInterestStatus;
use App\Enums\ExpensePaymentStatus;
use App\Models\ExpenseClaim;
use App\Models\ExpenseInterestRate;
use App\Models\IncomeAdjustmentLine;
use App\Models\IncomeAdjustmentReversal;
use App\Support\AttendanceCalendar;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Shared simple-interest calculator. Daily interest uses a 30-day month and integer paise.
 * Interest on a closed principal stops on the effective adjustment date.
 */
final class ExpenseInterestCalculator
{
    public const DEFAULT_RATE = '2.00';

    /**
     * @return array<string, mixed>
     */
    public function statement(ExpenseClaim $claim, ?string $asOf = null): array
    {
        $asOfDate = $this->businessDate($asOf);
        $paid = $this->isPaid($claim);
        $principal = $this->paidPrincipal($claim);
        $verified = $claim->paid_date_verified_at !== null && $claim->actual_paid_date !== null;
        $recorded = $this->recordedPaidDate($claim);
        $lines = $this->activeLines($claim, $asOfDate);
        $adjusted = '0.00';
        foreach ($lines as $line) {
            if (($line['reversed_on'] ?? null) === null) {
                $adjusted = Money::add($adjusted, $line['amount']);
            }
        }
        if (Money::compare($adjusted, $principal) > 0) {
            $adjusted = $principal;
        }
        $active = Money::sub($principal, $adjusted);
        $status = $this->status($paid, $verified, $principal, $adjusted);
        $rate = $this->rateOn($asOfDate);
        $accrued = '0.00';
        $closureDate = null;
        if ($paid && $verified && $claim->actual_paid_date !== null) {
            $paidDate = $claim->actual_paid_date->toDateString();
            $cutover = app(\App\Services\Budget\CenterBudgetCalculator::class)->cutoverDate();
            $interestDisabled = app(\App\Services\Budget\CenterBudgetCalculator::class)->expenseInterestDisabled();
            if ($interestDisabled && $paidDate >= $cutover) {
                $accrued = '0.00';
                $active = '0.00';
                $status = ExpenseInterestStatus::NotApplicable;
            } else {
                $accrualAsOf = $asOfDate;
                if ($interestDisabled) {
                    $dayBefore = Carbon::parse($cutover, AttendanceCalendar::TIMEZONE)->subDay()->toDateString();
                    if ($accrualAsOf > $dayBefore) {
                        $accrualAsOf = $dayBefore;
                    }
                }
                $accrued = $this->accrued($principal, $paidDate, $accrualAsOf, $lines);
            }
            if ($status === ExpenseInterestStatus::Closed) {
                $closureDate = collect($lines)->max('effective_date');
            }
        }

        return [
            'expense_claim_id' => $claim->id,
            'claim_number' => $claim->claim_number,
            'center_id' => $claim->center_id,
            'title' => $this->title($claim),
            'payment_type_label' => $this->paymentTypeLabel($claim),
            'original_paid_amount' => $principal,
            'recorded_paid_date' => $recorded,
            'actual_paid_date' => $claim->actual_paid_date?->toDateString(),
            'paid_date_verified' => $verified,
            'monthly_interest_rate' => $rate,
            'adjusted_principal' => $adjusted,
            'active_principal' => $verified ? $active : '0.00',
            'unverified_principal' => $paid && ! $verified ? $principal : '0.00',
            'accrued_interest' => $accrued,
            'total_including_interest' => Money::add($principal, $accrued),
            'interest_status' => $status->value,
            'interest_status_label' => $status->label(),
            'closure_date' => $closureDate,
            'current_monthly_interest' => $verified ? $this->monthlyInterest($active, $rate) : '0.00',
            'as_of' => $asOfDate,
            'adjustments' => $lines,
        ];
    }

    public function accrued(string $principal, string $paidDate, string $asOf, array $lines): string
    {
        $start = Carbon::parse($paidDate, AttendanceCalendar::TIMEZONE)->startOfDay();
        $end = Carbon::parse($asOf, AttendanceCalendar::TIMEZONE)->startOfDay();
        if ($end->lt($start)) {
            return '0.00';
        }

        $events = [];
        foreach ($lines as $line) {
            $events[$line['effective_date']]['reduce'] = Money::add($events[$line['effective_date']]['reduce'] ?? '0.00', $line['amount']);
            if (! empty($line['reversed_on'])) {
                $events[$line['reversed_on']]['restore'] = Money::add($events[$line['reversed_on']]['restore'] ?? '0.00', $line['amount']);
            }
        }

        $rates = $this->rates();
        $active = Money::decimal($principal);
        $numerator = 0;
        for ($day = $start->copy(); $day->lte($end); $day->addDay()) {
            $key = $day->toDateString();
            if (isset($events[$key]['reduce'])) {
                $active = Money::sub($active, $events[$key]['reduce']);
                if (Money::compare($active, '0.00') < 0) {
                    $active = '0.00';
                }
            }
            if (isset($events[$key]['restore'])) {
                $active = Money::add($active, $events[$key]['restore']);
                if (Money::compare($active, $principal) > 0) {
                    $active = Money::decimal($principal);
                }
            }
            $rateHundredths = Money::minor($this->rateForDay($rates, $key));
            $numerator += Money::minor($active) * $rateHundredths;
        }

        return $this->roundInterest($numerator);
    }

    public function monthlyInterest(string $principal, string $rate): string
    {
        $numerator = Money::minor($principal) * Money::minor($rate);

        return Money::fromMinor(intdiv($numerator + 5000, 10000));
    }

    public function rateOn(string $date): string
    {
        return $this->rateForDay($this->rates(), $date);
    }

    public function isPaid(ExpenseClaim $claim): bool
    {
        return $claim->status !== ExpenseClaimStatus::Rejected
            && in_array($claim->payment_status, [ExpensePaymentStatus::Paid, ExpensePaymentStatus::SettledViaWallet], true);
    }

    public function paidPrincipal(ExpenseClaim $claim): string
    {
        $claim->loadMissing('payment');
        if ($claim->payment !== null) {
            return Money::decimal($claim->payment->amount);
        }

        return Money::decimal($claim->total_amount);
    }

    public function recordedPaidDate(ExpenseClaim $claim): ?string
    {
        $claim->loadMissing('payment');
        if ($claim->payment?->paid_on !== null) {
            return $claim->payment->paid_on->toDateString();
        }

        return $claim->wallet_settled_at?->timezone(AttendanceCalendar::TIMEZONE)->toDateString();
    }

    public function businessDate(?string $date = null): string
    {
        if ($date === null || trim($date) === '') {
            return AttendanceCalendar::today()->toDateString();
        }

        return Carbon::parse($date, AttendanceCalendar::TIMEZONE)->toDateString();
    }

    /**
     * @return list<array{id: int, amount: string, effective_date: string, reversed_on: ?string, income_reference: ?string, adjustment_reference: ?string, finance_user: ?string}>
     */
    private function activeLines(ExpenseClaim $claim, string $asOf): array
    {
        $lines = IncomeAdjustmentLine::query()
            ->with(['adjustment.createdBy', 'income', 'reversals'])
            ->where('expense_claim_id', $claim->id)
            ->whereDate('effective_date', '<=', $asOf)
            ->orderBy('effective_date')
            ->orderBy('id')
            ->get();

        return $lines->map(function (IncomeAdjustmentLine $line) use ($asOf): ?array {
            $reversal = $line->reversals
                ->first(fn (IncomeAdjustmentReversal $row): bool => $row->status === 'executed'
                    && $row->effective_date !== null
                    && $row->effective_date->toDateString() <= $asOf);

            return [
                'id' => $line->id,
                'amount' => Money::decimal($line->amount),
                'effective_date' => $line->effective_date->toDateString(),
                'reversed_on' => $reversal instanceof IncomeAdjustmentReversal
                    ? $reversal->effective_date->toDateString()
                    : null,
                'income_reference' => $line->income?->reference,
                'adjustment_reference' => $line->adjustment?->reference,
                'finance_user' => $line->adjustment?->createdBy?->name,
            ];
        })->values()->all();
    }

    private function status(bool $paid, bool $verified, string $principal, string $adjusted): ExpenseInterestStatus
    {
        if (! $paid) {
            return ExpenseInterestStatus::NotApplicable;
        }
        if (! $verified) {
            return ExpenseInterestStatus::VerificationPending;
        }
        if (Money::compare($adjusted, '0.00') <= 0) {
            return ExpenseInterestStatus::Active;
        }
        if (Money::compare($adjusted, $principal) >= 0) {
            return ExpenseInterestStatus::Closed;
        }

        return ExpenseInterestStatus::PartiallyClosed;
    }

    /**
     * @return Collection<int, ExpenseInterestRate>
     */
    private function rates(): Collection
    {
        return ExpenseInterestRate::query()->orderBy('effective_date')->get();
    }

    /**
     * @param  Collection<int, ExpenseInterestRate>  $rates
     */
    private function rateForDay(Collection $rates, string $day): string
    {
        $match = $rates->filter(fn (ExpenseInterestRate $rate): bool => $rate->effective_date?->toDateString() <= $day)->last();

        return $match instanceof ExpenseInterestRate
            ? Money::decimal((string) $match->monthly_rate)
            : self::DEFAULT_RATE;
    }

    private function roundInterest(int $numerator): string
    {
        $denominator = 100 * 100 * 30;

        return Money::fromMinor(intdiv($numerator + intdiv($denominator, 2), $denominator));
    }

    private function title(ExpenseClaim $claim): string
    {
        $claim->loadMissing('items');
        $description = trim((string) ($claim->items->first()?->description ?? ''));

        return $description !== '' ? $description : (string) $claim->claim_number;
    }

    private function paymentTypeLabel(ExpenseClaim $claim): string
    {
        return match ($claim->verifiedPaymentMethod()) {
            'wallet' => 'Settled with Center Wallet',
            'vendor_payment' => 'Direct Paid to Vendor',
            default => 'Review required',
        };
    }
}
