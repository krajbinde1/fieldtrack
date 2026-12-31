<?php

namespace App\Services\Budget;

use App\Enums\CenterIncomeStatus;
use App\Enums\ExpensePaymentStatus;
use App\Models\CenterBudget;
use App\Models\CenterBudgetReservation;
use App\Models\CenterBudgetSetting;
use App\Models\CenterBudgetWithdrawal;
use App\Models\CenterFundCredit;
use App\Models\CenterIncome;
use App\Models\CenterInterestPaymentAllocation;
use App\Models\CenterInterestSettlement;
use App\Models\CenterPrincipalRepayment;
use App\Models\ExpenseClaim;
use App\Models\ExpenseInterestRate;
use App\Models\ExpensePayment;
use App\Models\FundRaiseRequest;
use App\Support\AttendanceCalendar;
use App\Support\Money;
use Illuminate\Support\Carbon;

/**
 * Shared center budget, principal, and simple-interest calculator.
 * Simple interest uses completed calendar months plus additional days.
 * Monthly Interest = current principal × configured monthly rate.
 * Daily Interest = Monthly Interest ÷ 30.
 */
final class CenterBudgetCalculator
{
    public const MONTHLY_RATE = '2.00';

    /**
     * @return array<string, mixed>
     */
    public function snapshot(int $centerId, ?string $asOf = null): array
    {
        $asOfDate = $this->businessDate($asOf);
        $settings = CenterBudgetSetting::current();
        $budget = CenterBudget::query()->where('center_id', $centerId)->first();
        $active = $budget instanceof CenterBudget && $budget->isActive();
        $openingDate = $active ? $budget->opening_as_of?->toDateString() : null;
        $openingAvailable = $active ? Money::decimal($budget->opening_available_budget) : '0.00';
        $openingPrincipal = $active ? Money::decimal($budget->opening_principal) : '0.00';
        $openingAccrued = $active ? Money::decimal($budget->opening_accrued_interest) : '0.00';

        $credits = $this->fundCredits($centerId, $asOfDate);
        $incomes = $this->incomeCredits($centerId, $asOfDate, $openingDate);
        $paid = $this->paidExpenses($centerId, $asOfDate, $openingDate);
        $withdrawals = $this->withdrawals($centerId, $asOfDate);
        $reserved = $this->reservedAmount($centerId, $asOfDate);
        $principalRepaid = $this->principalRepaid($centerId, $asOfDate);
        $surplusReturned = $this->surplusReturned($centerId, $asOfDate);
        $outstanding = Money::sub(Money::add($openingPrincipal, $credits), $principalRepaid);
        if (Money::compare($outstanding, '0.00') < 0) {
            $outstanding = '0.00';
        }
        $accrued = Money::add($openingAccrued, $this->accruedInterest($centerId, $asOfDate, $openingPrincipal, $openingDate));
        $settled = $this->interestSettled($centerId, $asOfDate);
        $interestOutstanding = Money::sub($accrued, $settled);
        if (Money::compare($interestOutstanding, '0.00') < 0) {
            $interestOutstanding = '0.00';
        }
        $actualAvailable = Money::sub(
            Money::sub(
                Money::sub(
                    Money::sub(Money::add(Money::add($openingAvailable, $credits), $incomes), $paid),
                    $settled,
                ),
                $principalRepaid,
            ),
            $surplusReturned,
        );
        $available = Money::sub($actualAvailable, $reserved);
        $pendingRequests = FundRaiseRequest::query()
            ->where('center_id', $centerId)
            ->whereNotIn('status', ['budget_credited', 'rejected'])
            ->count();

        return [
            'center_id' => $centerId,
            'as_of' => $asOfDate,
            'activated' => $active,
            'enforcement_enabled' => (bool) $settings->budget_enforcement_enabled && $active,
            'cutover_date' => $settings->cutover_date?->toDateString(),
            'opening_status' => $budget?->opening_status ?? 'unverified',
            'opening_available_budget' => $openingAvailable,
            'opening_principal' => $openingPrincipal,
            'opening_accrued_interest' => $openingAccrued,
            'available_budget' => $available,
            'actual_available_budget' => $actualAvailable,
            'total_company_fund_credited' => $credits,
            'total_income_received' => $incomes,
            'total_paid_expenses' => $paid,
            'reserved_budget' => $reserved,
            'total_withdrawal_to_company' => $withdrawals,
            'principal_returned' => $principalRepaid,
            'interest_paid' => $settled,
            'authorized_adjustments' => '0.00',
            'outstanding_company_principal' => $outstanding,
            'current_monthly_interest' => $this->monthlyInterest($outstanding),
            'total_accrued_interest' => $accrued,
            'interest_settled' => $settled,
            'outstanding_accrued_interest' => $interestOutstanding,
            'balance_outstanding' => Money::add($outstanding, $interestOutstanding),
            'pending_fund_raise_requests' => $pendingRequests,
            'monthly_rate' => $this->monthlyRate(),
            'next_interest_calculation_date' => Money::isPositive($outstanding)
                ? Carbon::parse($asOfDate, AttendanceCalendar::TIMEZONE)->addDay()->toDateString()
                : null,
            'day_count_convention' => 'calendar months plus 30-day additional days',
        ];
    }

    public function monthlyRate(): string
    {
        return $this->rateOn($this->businessDate());
    }

    public function rateOn(string $date): string
    {
        $match = ExpenseInterestRate::query()
            ->whereDate('effective_date', '<=', $date)
            ->orderByDesc('effective_date')
            ->orderByDesc('id')
            ->value('monthly_rate');
        if ($match !== null && $match !== '') {
            return Money::decimal($match);
        }

        $rate = CenterBudgetSetting::current()->monthly_rate;

        return Money::decimal($rate !== null && $rate !== '' ? $rate : self::MONTHLY_RATE);
    }

    public function monthlyInterest(string $principal): string
    {
        return $this->monthlyInterestAt($principal, $this->monthlyRate());
    }

    public function monthlyInterestAt(string $principal, string $rate): string
    {
        $numerator = Money::minor($principal) * Money::minor($rate);

        return Money::fromMinor(intdiv($numerator + 5000, 10000));
    }

    /**
     * @return array{months: int, days: int, label: string}
     */
    public function periodDuration(string $start, string $asOf): array
    {
        if ($asOf < $start) {
            return ['months' => 0, 'days' => 0, 'label' => '0M 0D'];
        }
        $startDate = Carbon::parse($start, AttendanceCalendar::TIMEZONE)->startOfDay();
        $asOfDate = Carbon::parse($asOf, AttendanceCalendar::TIMEZONE)->startOfDay();
        $months = 0;
        while ($this->anniversary($startDate, $months + 1)->lte($asOfDate)) {
            $months++;
        }
        $days = (int) $this->anniversary($startDate, $months)->diffInDays($asOfDate);

        return [
            'months' => $months,
            'days' => $days,
            'label' => $months.'M '.$days.'D',
        ];
    }

    public function periodInterest(string $principal, string $start, string $asOf): string
    {
        if ($asOf < $start || ! Money::isPositive($principal)) {
            return '0.00';
        }
        $duration = $this->periodDuration($start, $asOf);
        $startDate = Carbon::parse($start, AttendanceCalendar::TIMEZONE)->startOfDay();
        $monthMinor = 0;
        for ($month = 1; $month <= $duration['months']; $month++) {
            $anniversary = $this->anniversary($startDate, $month)->toDateString();
            $monthMinor += Money::minor($this->monthlyInterestAt($principal, $this->rateOn($anniversary)));
        }
        $dayNumerator = 0;
        $anchor = $this->anniversary($startDate, $duration['months']);
        for ($day = 1; $day <= $duration['days']; $day++) {
            $date = $anchor->copy()->addDays($day)->toDateString();
            $dayNumerator += Money::minor($this->monthlyInterestAt($principal, $this->rateOn($date)));
        }
        $dayMinor = intdiv($dayNumerator + 15, 30);

        return Money::fromMinor($monthMinor + $dayMinor);
    }

    public function accruedInterest(int $centerId, string $asOf, string $openingPrincipal, ?string $openingDate): string
    {
        $total = '0.00';
        foreach ($this->lots($centerId, $asOf, $openingPrincipal, $openingDate) as $lot) {
            foreach ($this->interestPeriodsForLot($centerId, $lot, $asOf) as $period) {
                $total = Money::add($total, $period['interest_accrued']);
            }
        }

        return $total;
    }

    public function legacyDailyAccruedInterest(int $centerId, string $asOf, string $openingPrincipal, ?string $openingDate): string
    {
        $lots = $this->lots($centerId, $asOf, $openingPrincipal, $openingDate);
        if ($lots === []) {
            return '0.00';
        }
        $start = collect($lots)->min('start');
        $end = Carbon::parse($asOf, AttendanceCalendar::TIMEZONE)->startOfDay();
        $cursor = Carbon::parse($start, AttendanceCalendar::TIMEZONE)->startOfDay();
        if ($end->lt($cursor)) {
            return '0.00';
        }

        $repayments = $this->repayments($centerId, $asOf);
        $numerator = 0;
        for ($day = $cursor->copy(); $day->lte($end); $day->addDay()) {
            $key = $day->toDateString();
            foreach ($repayments as $repayment) {
                if ($repayment->repaid_on?->toDateString() !== $key) {
                    continue;
                }
                $this->applyRepayment($lots, $repayment);
            }
            $outstandingMinor = 0;
            foreach ($lots as $lot) {
                if ($lot['start'] <= $key) {
                    $outstandingMinor += Money::minor($lot['remaining']);
                }
            }
            $numerator += $outstandingMinor * Money::minor($this->rateOn($key));
        }

        return $this->roundInterest($numerator);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function fundWiseDetails(int $centerId, ?string $asOf = null): array
    {
        $asOfDate = $this->businessDate($asOf);
        $budget = CenterBudget::query()->where('center_id', $centerId)->first();
        $active = $budget instanceof CenterBudget && $budget->isActive();
        $openingDate = $active ? $budget->opening_as_of?->toDateString() : null;
        $openingPrincipal = $active ? Money::decimal($budget->opening_principal) : '0.00';
        $openingAccrued = $active ? Money::decimal($budget->opening_accrued_interest) : '0.00';
        $lots = $this->lots($centerId, $asOfDate, $openingPrincipal, $openingDate);
        $repayments = $this->repayments($centerId, $asOfDate);
        $paidInterest = $this->interestSettled($centerId, $asOfDate);
        $allocatedPaid = $this->allocatedInterestByLot($centerId, $asOfDate);
        $allocatedTotal = '0.00';
        foreach ($allocatedPaid as $allocatedAmount) {
            $allocatedTotal = Money::add($allocatedTotal, $allocatedAmount);
        }
        $unallocatedPaid = Money::sub($paidInterest, $allocatedTotal);
        if (Money::compare($unallocatedPaid, '0.00') < 0) {
            $unallocatedPaid = '0.00';
        }
        $rows = [];
        foreach ($lots as $lot) {
            $returned = '0.00';
            $principalOutstanding = $lot['remaining'];
            foreach ($repayments as $repayment) {
                $match = $repayment->opening_principal
                    ? $lot['opening']
                    : (string) $repayment->center_fund_credit_id === $lot['id'];
                if ($match) {
                    $returned = Money::add($returned, $repayment->amount);
                    $principalOutstanding = Money::sub($principalOutstanding, $repayment->amount);
                }
            }
            if (Money::compare($principalOutstanding, '0.00') < 0) {
                $principalOutstanding = '0.00';
            }
            $credit = $lot['opening'] ? null : CenterFundCredit::query()->find((int) $lot['id']);
            $original = $lot['opening']
                ? $openingPrincipal
                : ($credit instanceof CenterFundCredit ? Money::decimal($credit->amount) : Money::add($principalOutstanding, $returned));
            $periods = $this->interestPeriodsForLot($centerId, $lot, $asOfDate);
            $accrued = '0.00';
            foreach ($periods as $period) {
                $accrued = Money::add($accrued, $period['interest_accrued']);
            }
            if ($lot['opening'] && Money::isPositive($openingAccrued)) {
                $accrued = Money::add($accrued, $openingAccrued);
            }
            $paid = $allocatedPaid[$lot['id']] ?? '0.00';
            if (Money::compare($paid, $accrued) > 0) {
                $paid = $accrued;
            }
            $remainingAccrued = Money::sub($accrued, $paid);
            $legacyPaid = Money::compare($unallocatedPaid, $remainingAccrued) > 0 ? $remainingAccrued : $unallocatedPaid;
            $paid = Money::add($paid, $legacyPaid);
            $unallocatedPaid = Money::sub($unallocatedPaid, $legacyPaid);
            $interestOutstanding = Money::sub($accrued, $paid);
            $periods = $this->allocateRecoveredInterest($periods, $paid, $lot['opening'] ? $openingAccrued : '0.00');
            $active = collect($periods)->first(fn (array $period): bool => ! empty($period['active']));
            $status = $this->fundStatus($returned, $principalOutstanding, $interestOutstanding);
            $fundReference = $lot['opening']
                ? 'OPENING'
                : \App\Support\CenterFundReference::display($credit?->fund_reference, $credit?->reference ?? $lot['id']);
            $rows[] = [
                'lot_id' => $lot['id'],
                'credit_id' => $lot['opening'] ? null : (int) $lot['id'],
                'reference' => $fundReference,
                'fund_reference' => $fundReference,
                'transaction_reference' => $lot['opening'] ? 'OPENING' : (string) ($credit?->reference ?? $lot['id']),
                'original_credit_date' => $lot['start'],
                'original_amount' => $original,
                'principal_returned' => $returned,
                'principal_outstanding' => $principalOutstanding,
                'monthly_interest' => $this->monthlyInterest($principalOutstanding),
                'interest_accrued' => $accrued,
                'interest_paid' => $paid,
                'interest_outstanding' => $interestOutstanding,
                'duration' => $active['duration'] ?? ($periods[array_key_last($periods)]['duration'] ?? '0M 0D'),
                'periods' => $periods,
                'interest_calculated_through' => $asOfDate,
                'next_interest_calculation_date' => Money::isPositive($principalOutstanding)
                    ? Carbon::parse($asOfDate, AttendanceCalendar::TIMEZONE)->addDay()->toDateString()
                    : null,
                'status' => $status['label'],
                'fund_status' => $status['label'],
                'fund_status_code' => $status['code'],
            ];
        }

        return $rows;
    }

    /**
     * Date-wise and fund-wise simple-interest history using the same 30-day engine.
     *
     * @return list<array<string, mixed>>
     */
    public function interestHistory(int $centerId, ?string $from = null, ?string $asOf = null): array
    {
        $asOfDate = $this->businessDate($asOf);
        $fromDate = $from !== null && trim($from) !== '' ? $this->businessDate($from) : null;
        $budget = CenterBudget::query()->where('center_id', $centerId)->first();
        $active = $budget instanceof CenterBudget && $budget->isActive();
        $openingDate = $active ? $budget->opening_as_of?->toDateString() : null;
        $openingPrincipal = $active ? Money::decimal($budget->opening_principal) : '0.00';
        $lots = $this->lots($centerId, $asOfDate, $openingPrincipal, $openingDate);
        if ($lots === []) {
            return [];
        }
        $start = collect($lots)->min('start');
        $end = Carbon::parse($asOfDate, AttendanceCalendar::TIMEZONE)->startOfDay();
        $cursor = Carbon::parse($start, AttendanceCalendar::TIMEZONE)->startOfDay();
        if ($end->lt($cursor)) {
            return [];
        }
        $repayments = $this->repayments($centerId, $asOfDate);
        $references = [];
        foreach ($lots as $lot) {
            $credit = $lot['opening'] ? null : CenterFundCredit::query()->find((int) $lot['id']);
            $references[$lot['id']] = $lot['opening']
                ? 'OPENING'
                : \App\Support\CenterFundReference::display($credit?->fund_reference, $credit?->reference ?? $lot['id']);
        }
        $accruedByLot = [];
        $roundedByLot = [];
        foreach ($lots as $lot) {
            $accruedByLot[$lot['id']] = 0;
            $roundedByLot[$lot['id']] = '0.00';
        }
        $rows = [];
        for ($day = $cursor->copy(); $day->lte($end); $day->addDay()) {
            $key = $day->toDateString();
            foreach ($repayments as $repayment) {
                if ($repayment->repaid_on?->toDateString() !== $key) {
                    continue;
                }
                $this->applyRepayment($lots, $repayment);
            }
            $rate = $this->rateOn($key);
            foreach ($lots as $lot) {
                if ($lot['start'] > $key) {
                    continue;
                }
                $accruedByLot[$lot['id']] += Money::minor($lot['remaining']) * Money::minor($rate);
                $rounded = $this->roundInterest($accruedByLot[$lot['id']]);
                $delta = Money::sub($rounded, $roundedByLot[$lot['id']]);
                $roundedByLot[$lot['id']] = $rounded;
                if ($fromDate !== null && $key < $fromDate) {
                    continue;
                }
                if (! Money::isPositive($delta) && ! Money::isPositive($lot['remaining'])) {
                    continue;
                }
                $rows[] = [
                    'date' => $key,
                    'lot_id' => $lot['id'],
                    'reference' => $references[$lot['id']] ?? (string) $lot['id'],
                    'principal_outstanding' => $lot['remaining'],
                    'monthly_rate' => $rate,
                    'interest_accrued' => $delta,
                    'interest_calculated_through' => $key,
                ];
            }
        }

        return $rows;
    }

    /**
     * @return array{code: string, label: string}
     */
    public function fundStatus(string $principalReturned, string $principalOutstanding, string $interestOutstanding): array
    {
        $principalOpen = Money::isPositive($principalOutstanding);
        $interestOpen = Money::isPositive($interestOutstanding);
        if (! $principalOpen && ! $interestOpen) {
            return ['code' => 'closed', 'label' => 'Closed'];
        }
        if (! $principalOpen && $interestOpen) {
            return ['code' => 'interest_pending', 'label' => 'Interest Pending'];
        }
        if (Money::isPositive($principalReturned) && $principalOpen) {
            return ['code' => 'partially_returned', 'label' => 'Partially Returned'];
        }

        return ['code' => 'active', 'label' => 'Active'];
    }

    public function businessDate(?string $asOf = null): string
    {
        if ($asOf === null || trim($asOf) === '') {
            return AttendanceCalendar::today()->toDateString();
        }

        return Carbon::parse($asOf, AttendanceCalendar::TIMEZONE)->toDateString();
    }

    public function enforcementActive(int $centerId): bool
    {
        $settings = CenterBudgetSetting::current();
        if (! $settings->budget_enforcement_enabled) {
            return false;
        }
        $budget = CenterBudget::query()->where('center_id', $centerId)->first();

        return $budget instanceof CenterBudget && $budget->isActive();
    }

    public function expenseInterestDisabled(): bool
    {
        return CenterBudgetSetting::current()->expense_interest_disabled_at !== null;
    }

    public function cutoverDate(): string
    {
        return CenterBudgetSetting::current()->cutover_date?->toDateString()
            ?? AttendanceCalendar::today()->toDateString();
    }

    private function fundCredits(int $centerId, string $asOf): string
    {
        $total = '0.00';
        foreach (CenterFundCredit::query()
            ->where('center_id', $centerId)
            ->whereNull('reversed_at')
            ->whereDate('credited_on', '<=', $asOf)
            ->get() as $credit) {
            $total = Money::add($total, $credit->amount);
        }

        return $total;
    }

    private function incomeCredits(int $centerId, string $asOf, ?string $openingDate): string
    {
        $query = CenterIncome::query()
            ->where('center_id', $centerId)
            ->where('status', CenterIncomeStatus::Verified)
            ->whereDate('income_date', '<=', $asOf);
        if ($openingDate !== null) {
            $query->whereDate('income_date', '>', $openingDate);
        }
        $total = '0.00';
        foreach ($query->get() as $income) {
            $total = Money::add($total, $income->amount);
        }

        return $total;
    }

    /**
     * @return list<array{date: string, reference: string, description: string, amount: string, source_id: int}>
     */
    public function paidExpenseMovements(int $centerId, ?string $asOf = null, ?string $openingDate = null): array
    {
        $asOfDate = $this->businessDate($asOf);
        $rows = [];
        $paidClaimIds = [];
        foreach (ExpensePayment::query()
            ->with('claim')
            ->where('center_id', $centerId)
            ->whereDate('paid_on', '<=', $asOfDate)
            ->get() as $payment) {
            $claim = $payment->claim;
            if (! $claim instanceof ExpenseClaim || $claim->status !== \App\Enums\ExpenseClaimStatus::Approved) {
                continue;
            }
            $paidOn = $payment->paid_on?->toDateString();
            if ($paidOn === null || ($openingDate !== null && $paidOn <= $openingDate)) {
                continue;
            }
            $paidClaimIds[$claim->id] = true;
            $rows[] = [
                'date' => $paidOn,
                'reference' => (string) $claim->claim_number,
                'description' => 'Expense payment '.$claim->claim_number,
                'amount' => Money::decimal($payment->amount),
                'source_id' => (int) $claim->id,
                'classification' => $claim->expense_classification?->value ?? 'operating',
            ];
        }

        $claims = ExpenseClaim::query()
            ->with(['payment'])
            ->where('center_id', $centerId)
            ->whereIn('payment_status', [ExpensePaymentStatus::Paid, ExpensePaymentStatus::SettledViaWallet])
            ->get();
        foreach ($claims as $claim) {
            if (isset($paidClaimIds[$claim->id]) || $claim->payment !== null) {
                continue;
            }
            $paidOn = $this->paidDate($claim);
            if ($paidOn === null || $paidOn > $asOfDate) {
                continue;
            }
            if ($openingDate !== null && $paidOn <= $openingDate) {
                continue;
            }
            $rows[] = [
                'date' => $paidOn,
                'reference' => (string) $claim->claim_number,
                'description' => 'Expense payment '.$claim->claim_number,
                'amount' => Money::decimal($claim->total_amount),
                'source_id' => (int) $claim->id,
                'classification' => $claim->expense_classification?->value ?? 'operating',
            ];
        }

        usort($rows, fn (array $left, array $right): int => [$left['date'], $left['source_id']] <=> [$right['date'], $right['source_id']]);

        return $rows;
    }

    private function paidExpenses(int $centerId, string $asOf, ?string $openingDate): string
    {
        $total = '0.00';
        foreach ($this->paidExpenseMovements($centerId, $asOf, $openingDate) as $row) {
            $total = Money::add($total, $row['amount']);
        }

        return $total;
    }

    private function withdrawals(int $centerId, string $asOf): string
    {
        $total = '0.00';
        foreach (CenterBudgetWithdrawal::query()
            ->where('center_id', $centerId)
            ->whereNull('reversed_at')
            ->whereDate('withdrawn_on', '<=', $asOf)
            ->get() as $row) {
            $total = Money::add($total, $row->amount);
        }

        return $total;
    }

    private function reservedAmount(int $centerId, string $asOf): string
    {
        $end = Carbon::parse($asOf, AttendanceCalendar::TIMEZONE)->endOfDay();
        $total = '0.00';
        foreach (CenterBudgetReservation::query()
            ->where('center_id', $centerId)
            ->where('reserved_at', '<=', $end)
            ->get() as $row) {
            if ($row->released_at !== null && $row->released_at->lte($end)) {
                continue;
            }
            if ($row->utilized_at !== null && $row->utilized_at->lte($end)) {
                continue;
            }
            $total = Money::add($total, $row->amount);
        }

        return $total;
    }

    private function principalRepaid(int $centerId, string $asOf): string
    {
        $total = '0.00';
        foreach ($this->repayments($centerId, $asOf) as $row) {
            $total = Money::add($total, $row->amount);
        }

        return $total;
    }

    private function surplusReturned(int $centerId, string $asOf): string
    {
        $total = '0.00';
        foreach (CenterBudgetWithdrawal::query()
            ->where('center_id', $centerId)
            ->whereNull('reversed_at')
            ->whereDate('withdrawn_on', '<=', $asOf)
            ->get() as $row) {
            $total = Money::add($total, $row->surplus_returned ?? '0.00');
        }

        return $total;
    }

    /**
     * @return array<string, string>
     */
    private function allocatedInterestByLot(int $centerId, string $asOf): array
    {
        if (! \Illuminate\Support\Facades\Schema::hasTable('center_interest_payment_allocations')) {
            return [];
        }
        $paid = [];
        foreach (CenterInterestPaymentAllocation::query()
            ->where('center_id', $centerId)
            ->whereDate('allocated_on', '<=', $asOf)
            ->get() as $row) {
            $lotId = $row->opening_principal ? 'opening' : (string) $row->center_fund_credit_id;
            $paid[$lotId] = Money::add($paid[$lotId] ?? '0.00', $row->amount);
        }

        return $paid;
    }

    private function interestSettled(int $centerId, string $asOf): string
    {
        $total = '0.00';
        foreach (CenterInterestSettlement::query()
            ->where('center_id', $centerId)
            ->whereDate('settled_on', '<=', $asOf)
            ->when(
                \Illuminate\Support\Facades\Schema::hasColumn('center_interest_settlements', 'reversed_at'),
                fn ($query) => $query->whereNull('reversed_at'),
            )
            ->get() as $row) {
            $total = Money::add($total, $row->amount);
        }

        return $total;
    }

    /**
     * @return list<array{id: string, start: string, remaining: string, opening: bool}>
     */
    private function lots(int $centerId, string $asOf, string $openingPrincipal, ?string $openingDate): array
    {
        $lots = [];
        if ($openingDate !== null && Money::isPositive($openingPrincipal)) {
            $lots[] = [
                'id' => 'opening',
                'start' => $openingDate,
                'remaining' => Money::decimal($openingPrincipal),
                'opening' => true,
            ];
        }
        foreach (CenterFundCredit::query()
            ->where('center_id', $centerId)
            ->whereNull('reversed_at')
            ->whereDate('credited_on', '<=', $asOf)
            ->orderBy('credited_on')
            ->orderBy('id')
            ->get() as $credit) {
            $lots[] = [
                'id' => (string) $credit->id,
                'start' => $credit->credited_on->toDateString(),
                'remaining' => Money::decimal($credit->amount),
                'opening' => false,
            ];
        }

        return $lots;
    }

    /**
     * @param  list<array{id: string, start: string, remaining: string, opening: bool}>  $lots
     */
    private function applyRepayment(array &$lots, CenterPrincipalRepayment $repayment): void
    {
        foreach ($lots as &$lot) {
            $match = $repayment->opening_principal
                ? $lot['opening']
                : (string) $repayment->center_fund_credit_id === $lot['id'];
            if (! $match) {
                continue;
            }
            $lot['remaining'] = Money::sub($lot['remaining'], $repayment->amount);
            if (Money::compare($lot['remaining'], '0.00') < 0) {
                $lot['remaining'] = '0.00';
            }
        }
        unset($lot);
    }

    /**
     * @return \Illuminate\Support\Collection<int, CenterPrincipalRepayment>
     */
    private function repayments(int $centerId, string $asOf)
    {
        return CenterPrincipalRepayment::query()
            ->where('center_id', $centerId)
            ->whereDate('repaid_on', '<=', $asOf)
            ->when(
                \Illuminate\Support\Facades\Schema::hasColumn('center_principal_repayments', 'reversed_at'),
                fn ($query) => $query->whereNull('reversed_at'),
            )
            ->orderBy('repaid_on')
            ->orderBy('id')
            ->get();
    }

    private function paidDate(ExpenseClaim $claim): ?string
    {
        if ($claim->actual_paid_date !== null) {
            return $claim->actual_paid_date->toDateString();
        }
        if ($claim->payment?->paid_on !== null) {
            return Carbon::parse($claim->payment->paid_on)->toDateString();
        }
        if ($claim->wallet_settled_at !== null) {
            return Carbon::parse($claim->wallet_settled_at, AttendanceCalendar::TIMEZONE)->toDateString();
        }

        return null;
    }

    private function roundInterest(int $numerator): string
    {
        $denominator = 100 * 100 * 30;

        return Money::fromMinor(intdiv($numerator + intdiv($denominator, 2), $denominator));
    }

    private function anniversary(Carbon $start, int $months): Carbon
    {
        return $start->copy()->addMonthsNoOverflow($months);
    }

    /**
     * @param  array{id: string, start: string, remaining: string, opening: bool}  $lot
     * @return list<array<string, mixed>>
     */
    public function interestPeriodsForLot(int $centerId, array $lot, string $asOf): array
    {
        $principal = Money::decimal($lot['remaining']);
        $periodStart = $lot['start'];
        $periods = [];
        $sequence = 1;
        foreach ($this->repayments($centerId, $asOf) as $repayment) {
            $match = $repayment->opening_principal
                ? $lot['opening']
                : (string) $repayment->center_fund_credit_id === $lot['id'];
            if (! $match) {
                continue;
            }
            $end = $repayment->repaid_on?->toDateString() ?? $asOf;
            if ($end < $periodStart) {
                continue;
            }
            $duration = $this->periodDuration($periodStart, $end);
            $periods[] = [
                'sequence' => $sequence,
                'start' => $periodStart,
                'end' => $end,
                'principal' => $principal,
                'duration' => $duration['label'],
                'monthly_interest' => $this->monthlyInterestAt($principal, $this->rateOn($end)),
                'interest_accrued' => $this->periodInterest($principal, $periodStart, $end),
                'repayment_id' => $repayment->id,
                'withdrawal_id' => $repayment->center_budget_withdrawal_id,
                'principal_returned' => Money::decimal($repayment->amount),
                'active' => false,
            ];
            $principal = Money::sub($principal, $repayment->amount);
            if (Money::compare($principal, '0.00') < 0) {
                $principal = '0.00';
            }
            $periodStart = $end;
            $sequence++;
            if (! Money::isPositive($principal)) {
                break;
            }
        }
        if (Money::isPositive($principal) && $periodStart <= $asOf) {
            $duration = $this->periodDuration($periodStart, $asOf);
            $periods[] = [
                'sequence' => $sequence,
                'start' => $periodStart,
                'end' => null,
                'principal' => $principal,
                'duration' => $duration['label'],
                'monthly_interest' => $this->monthlyInterestAt($principal, $this->rateOn($asOf)),
                'interest_accrued' => $this->periodInterest($principal, $periodStart, $asOf),
                'repayment_id' => null,
                'withdrawal_id' => null,
                'principal_returned' => '0.00',
                'active' => true,
            ];
        }

        return $periods;
    }

    /**
     * @param  list<array<string, mixed>>  $periods
     * @return list<array<string, mixed>>
     */
    public function allocateRecoveredInterest(array $periods, string $recovered, string $openingAccrued = '0.00'): array
    {
        $remaining = Money::decimal($recovered);
        foreach ($periods as $index => $period) {
            $accrued = $period['interest_accrued'];
            if ($index === 0 && Money::isPositive($openingAccrued)) {
                $accrued = Money::add($accrued, $openingAccrued);
                $periods[$index]['interest_accrued'] = $accrued;
            }
            $paid = Money::compare($remaining, $accrued) > 0 ? $accrued : $remaining;
            $outstanding = Money::sub($accrued, $paid);
            $remaining = Money::sub($remaining, $paid);
            $periods[$index]['interest_paid'] = $paid;
            $periods[$index]['interest_outstanding'] = $outstanding;
            if (! empty($period['active'])) {
                $periods[$index]['status'] = 'Active';
                $periods[$index]['status_code'] = 'active';
            } elseif (Money::isPositive($outstanding)) {
                $periods[$index]['status'] = 'Interest Pending';
                $periods[$index]['status_code'] = 'interest_pending';
            } elseif (! Money::isPositive($period['principal']) || Money::compare(Money::sub($period['principal'], $period['principal_returned'] ?? '0.00'), '0.00') <= 0) {
                $periods[$index]['status'] = Money::isPositive($outstanding) ? 'Interest Pending' : 'Settled Period';
                $periods[$index]['status_code'] = Money::isPositive($outstanding) ? 'interest_pending' : 'settled_period';
            } else {
                $periods[$index]['status'] = 'Settled Period';
                $periods[$index]['status_code'] = 'settled_period';
            }
        }

        return $periods;
    }
}
