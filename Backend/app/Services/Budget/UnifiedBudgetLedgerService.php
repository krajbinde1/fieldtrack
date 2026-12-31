<?php

namespace App\Services\Budget;

use App\Models\Center;
use App\Models\CenterBudget;
use App\Models\CenterBudgetWithdrawal;
use App\Models\CenterFundCredit;
use App\Models\CenterInterestPaymentAllocation;
use App\Support\BudgetPaymentReference;
use App\Support\CenterFinancialPeriod;
use App\Support\CenterFundReference;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;

final class UnifiedBudgetLedgerService
{
    public function __construct(private readonly CenterBudgetCalculator $calculator) {}

    /**
     * @param  list<array<string, mixed>>  $entries
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function build(int $centerId, array $entries, array $filters = []): array
    {
        $from = isset($filters['from']) && $filters['from'] !== '' ? (string) $filters['from'] : null;
        $to = isset($filters['to']) && $filters['to'] !== '' ? (string) $filters['to'] : null;
        $type = isset($filters['transaction_type']) ? trim((string) $filters['transaction_type']) : '';
        $fundReference = isset($filters['fund_reference']) ? trim((string) $filters['fund_reference']) : '';

        $asOf = $this->calculator->businessDate();
        $current = $this->calculator->snapshot($centerId, $asOf);
        $lots = [];
        foreach ($this->calculator->fundWiseDetails($centerId, $asOf) as $lot) {
            $lots[(string) $lot['lot_id']] = $lot;
        }
        $credits = CenterFundCredit::query()->where('center_id', $centerId)->get()->keyBy('id');
        $returns = CenterBudgetWithdrawal::query()->where('center_id', $centerId)->get()->keyBy('id');
        $allocations = $this->allocationsByReturn($centerId);

        $rows = [];
        foreach ($entries as $entry) {
            $rowType = (string) ($entry['transaction_type'] ?? '');
            if ($rowType === 'expense_payment') {
                continue;
            }
            foreach ($this->decorate($entry, $credits, $returns, $lots, $allocations) as $row) {
                $rows[] = $row;
            }
        }

        $periodRows = array_values(array_filter($rows, function (array $row) use ($from, $to): bool {
            $date = (string) ($row['date'] ?? '');
            if ($from !== null && $date < $from) {
                return false;
            }
            if ($to !== null && $date > $to) {
                return false;
            }

            return true;
        }));

        $filtered = array_values(array_filter($periodRows, function (array $row) use ($type, $fundReference): bool {
            if ($type !== '' && ($row['display_type'] ?? $row['transaction_type'] ?? '') !== $type && ($row['transaction_type'] ?? '') !== $type) {
                return false;
            }
            if ($fundReference !== '') {
                $haystack = strtolower(trim(($row['fund_reference'] ?? '').' '.($row['transaction_reference'] ?? '').' '.($row['reference'] ?? '')));
                if (! str_contains($haystack, strtolower($fundReference))) {
                    return false;
                }
            }

            return true;
        }));

        $principal = '0.00';
        $monthly = '0.00';
        $interest = '0.00';
        foreach ($lots as $lot) {
            $principal = Money::add($principal, $lot['principal_outstanding'] ?? '0.00');
            $monthly = Money::add($monthly, $lot['monthly_interest'] ?? '0.00');
            $interest = Money::add($interest, $lot['interest_outstanding'] ?? '0.00');
        }

        $budget = CenterBudget::query()->where('center_id', $centerId)->first();
        $openingPrincipal = $budget instanceof CenterBudget && $budget->isActive() ? Money::decimal($budget->opening_principal) : '0.00';
        $openingDate = $budget instanceof CenterBudget && $budget->isActive() ? $budget->opening_as_of?->toDateString() : null;
        $legacy = $this->calculator->legacyDailyAccruedInterest($centerId, $asOf, $openingPrincipal, $openingDate);
        $currentAccrued = $current['total_accrued_interest'] ?? '0.00';
        $legacyDifference = Money::sub($currentAccrued, Money::add($legacy, $current['opening_accrued_interest'] ?? '0.00'));

        return [
            'entries' => $filtered,
            'period_totals' => $this->periodTotals($periodRows),
            'current' => [
                'available_budget' => $current['actual_available_budget'] ?? $current['available_budget'] ?? '0.00',
                'balance_outstanding' => Money::add($principal, $interest),
                'monthly_rate' => $current['monthly_rate'] ?? '0.00',
                'current_monthly_interest' => $monthly,
                'outstanding_company_principal' => $principal,
                'outstanding_accrued_interest' => $interest,
            ],
            'summary' => $current,
            'legacy_interest' => [
                'legacy_accrued' => Money::add($legacy, $current['opening_accrued_interest'] ?? '0.00'),
                'current_accrued' => $currentAccrued,
                'difference' => $legacyDifference,
                'settled' => $current['interest_settled'] ?? $current['interest_paid'] ?? '0.00',
            ],
            'filters' => [
                'from' => $from,
                'to' => $to,
                'transaction_type' => $type,
                'fund_reference' => $fundReference,
            ],
            'as_of' => $asOf,
        ];
    }

    /**
     * Display payload for the shared Budget Ledger PDF. Values come from the existing ledger.
     *
     * @param  array<string, mixed>  $ledger
     * @return array<string, mixed>
     */
    public function pdfDocument(int $centerId, array $ledger): array
    {
        $center = Center::query()->with('scheme')->find($centerId);
        $from = $ledger['filters']['from'] ?? null;
        $to = $ledger['filters']['to'] ?? null;
        $asOf = (string) ($ledger['as_of'] ?? $this->calculator->businessDate());
        $current = $ledger['current'] ?? [];
        $period = $ledger['period_totals'] ?? [];
        $logoPath = public_path('brand/skillnexus-logo.png');
        $rows = [];
        foreach ($ledger['entries'] ?? [] as $row) {
            $rows[] = [
                'date' => $this->displayDate($row['date'] ?? null),
                'particulars' => (string) ($row['particulars'] ?? $row['description'] ?? ''),
                'fund_reference' => filled($row['fund_reference'] ?? null) ? (string) $row['fund_reference'] : '—',
                'debit' => $this->displayMoney($row['debit'] ?? null),
                'credit' => $this->displayMoney($row['credit'] ?? null),
                'principal_outstanding' => $this->displayMoney($row['principal_outstanding'] ?? null),
                'duration' => filled($row['duration'] ?? null) ? (string) $row['duration'] : '—',
                'monthly_interest' => $this->displayMoney($row['monthly_interest'] ?? null),
                'interest_outstanding' => $this->displayMoney($row['interest_outstanding'] ?? null),
                'status' => filled($row['row_status'] ?? null) ? (string) $row['row_status'] : '—',
            ];
        }

        return [
            'title' => 'BUDGET LEDGER REPORT',
            'organization_name' => $center?->scheme?->pia_legal_name ?: ($center?->scheme?->name ?: (string) config('brand.developer', 'SkillNexus ERP')),
            'center_name' => $center?->name ?: '—',
            'financial_year' => $this->financialYearLabel(is_string($from) ? $from : null, is_string($to) ? $to : null),
            'period_label' => $this->periodLabel(is_string($from) ? $from : null, is_string($to) ? $to : null),
            'generated_at' => now('Asia/Kolkata')->format('d-m-Y H:i'),
            'calculation_date' => $this->displayDate($asOf),
            'logo' => is_file($logoPath) ? 'data:image/png;base64,'.base64_encode((string) file_get_contents($logoPath)) : null,
            'available_fund' => $this->displayMoney($current['available_budget'] ?? '0.00'),
            'total_debt' => $this->displayMoney($current['balance_outstanding'] ?? '0.00'),
            'period_totals' => [
                'fund_received' => $this->displayMoney($period['fund_received'] ?? '0.00'),
                'income_received' => $this->displayMoney($period['income_received'] ?? '0.00'),
                'interest_returned' => $this->displayMoney($period['interest_returned'] ?? '0.00'),
                'principal_returned' => $this->displayMoney($period['principal_returned'] ?? '0.00'),
            ],
            'debt' => [
                'principal_outstanding' => $this->displayMoney($current['outstanding_company_principal'] ?? '0.00'),
                'interest_outstanding' => $this->displayMoney($current['outstanding_accrued_interest'] ?? '0.00'),
                'total_debt' => $this->displayMoney($current['balance_outstanding'] ?? '0.00'),
                'monthly_rate' => ($current['monthly_rate'] ?? '—').'%',
                'monthly_interest' => $this->displayMoney($current['current_monthly_interest'] ?? '0.00'),
            ],
            'rows' => $rows,
        ];
    }

    private function displayMoney(mixed $value): string
    {
        if ($value === null || $value === '' || $value === '—') {
            return '—';
        }
        $formatter = new \NumberFormatter('en_IN', \NumberFormatter::DECIMAL);
        $formatter->setAttribute(\NumberFormatter::MIN_FRACTION_DIGITS, 2);
        $formatter->setAttribute(\NumberFormatter::MAX_FRACTION_DIGITS, 2);

        return '₹'.$formatter->format((float) $value);
    }

    private function displayDate(mixed $value): string
    {
        $text = trim((string) $value);
        if ($text === '' || $text === '—') {
            return '—';
        }
        try {
            return Carbon::parse(substr($text, 0, 10))->format('d-m-Y');
        } catch (\Throwable) {
            return $text;
        }
    }

    private function financialYearLabel(?string $from, ?string $to): string
    {
        $anchor = $from ?: $to;
        if ($anchor === null || $anchor === '') {
            [$start] = CenterFinancialPeriod::financialYearRange(Carbon::now('Asia/Kolkata'));

            return 'FY '.$start->format('Y').'-'.$start->copy()->addYear()->format('y');
        }
        [$start] = CenterFinancialPeriod::financialYearRange(Carbon::parse($anchor));

        return 'FY '.$start->format('Y').'-'.$start->copy()->addYear()->format('y');
    }

    private function periodLabel(?string $from, ?string $to): string
    {
        if (($from === null || $from === '') && ($to === null || $to === '')) {
            return 'All dates';
        }

        return $this->displayDate($from).' to '.$this->displayDate($to);
    }

    /**
     * @param  array<string, mixed>  $entry
     * @param  \Illuminate\Support\Collection<int, CenterFundCredit>  $credits
     * @param  \Illuminate\Support\Collection<int, CenterBudgetWithdrawal>  $returns
     * @param  array<string, array<string, mixed>>  $lots
     * @param  array<int, list<array<string, mixed>>>  $allocations
     * @return list<array<string, mixed>>
     */
    private function decorate(array $entry, $credits, $returns, array $lots, array $allocations): array
    {
        $type = (string) ($entry['transaction_type'] ?? '');
        $entry['transaction_reference'] = (string) ($entry['reference'] ?? '');
        $entry['fund_reference'] = '';
        $entry['fund_id'] = null;
        $entry['principal_outstanding'] = null;
        $entry['duration'] = null;
        $entry['monthly_interest'] = null;
        $entry['interest_outstanding'] = null;
        $entry['row_status'] = '';
        $entry['row_status_code'] = '';
        $entry['display_type'] = $type;
        $entry['particulars'] = $this->particulars($type, $entry);
        $entry['interest_breakdown'] = [];
        $entry['count_in_totals'] = true;

        if ($type === 'company_fund_credit') {
            $credit = $credits->get((int) ($entry['source_id'] ?? 0));
            if ($credit instanceof CenterFundCredit) {
                $lot = $lots[(string) $credit->id] ?? [];
                $period = $lot['periods'][0] ?? [];
                $entry['credit_id'] = $credit->id;
                $entry['fund_id'] = (string) $credit->id;
                $entry['fund_reference'] = CenterFundReference::display($credit->fund_reference, $credit->reference);
                $entry['transaction_reference'] = $this->transactionReference($credit->utr, $credit->payment_mode, $credit->reference);
                $entry['principal_outstanding'] = $period['principal'] ?? Money::decimal($credit->amount);
                $entry['duration'] = $period['duration'] ?? '0M 0D';
                $entry['monthly_interest'] = $period['monthly_interest'] ?? $this->calculator->monthlyInterest(Money::decimal($credit->amount));
                $entry['interest_outstanding'] = $period['interest_outstanding'] ?? '0.00';
                $entry['row_status'] = $period['status'] ?? 'Active';
                $entry['row_status_code'] = $period['status_code'] ?? 'active';
                if (($lot['fund_status_code'] ?? '') === 'closed') {
                    $entry['row_status'] = empty($period['active']) ? ($period['status'] ?? 'Closed') : 'Closed';
                    $entry['row_status_code'] = empty($period['active']) ? ($period['status_code'] ?? 'closed') : 'closed';
                }
            }

            return [$entry];
        }

        if ($type === 'income_credit') {
            $entry['particulars'] = 'Income Received';
            $entry['row_status'] = 'Received';
            $entry['row_status_code'] = 'received';

            return [$entry];
        }

        if ($type === 'interest_payment') {
            $withdrawal = $returns->get((int) ($entry['source_id'] ?? 0));
            $rows = [];
            $breakdown = $withdrawal instanceof CenterBudgetWithdrawal ? ($allocations[(int) $withdrawal->id] ?? []) : [];
            if ($breakdown === []) {
                $entry['particulars'] = 'Interest Return';
                $entry['return_id'] = $withdrawal?->id;
                $entry['row_status'] = 'Paid';
                $entry['row_status_code'] = 'paid';
                if ($withdrawal instanceof CenterBudgetWithdrawal) {
                    $entry['transaction_reference'] = $this->transactionReference($withdrawal->utr, $withdrawal->payment_mode, $withdrawal->reference);
                    $fundId = $withdrawal->opening_principal ? 'opening' : (string) ($withdrawal->center_fund_credit_id ?? '');
                    $entry['fund_id'] = $fundId !== '' ? $fundId : null;
                    $entry['fund_reference'] = $lots[$fundId]['fund_reference'] ?? '';
                }

                return [$entry];
            }
            foreach ($breakdown as $index => $allocation) {
                $row = $entry;
                $row['particulars'] = 'Interest Return';
                $row['return_id'] = $withdrawal?->id;
                $row['fund_id'] = $allocation['fund_id'];
                $row['fund_reference'] = $allocation['fund_reference'];
                $row['debit'] = $allocation['amount'];
                $row['credit'] = '0.00';
                $row['row_status'] = 'Paid';
                $row['row_status_code'] = 'paid';
                $row['interest_breakdown'] = $breakdown;
                $row['count_in_totals'] = $index === 0;
                $row['transaction_reference'] = $withdrawal instanceof CenterBudgetWithdrawal
                    ? $this->transactionReference($withdrawal->utr, $withdrawal->payment_mode, $withdrawal->reference)
                    : (string) ($entry['reference'] ?? '');
                $rows[] = $row;
            }

            return $rows;
        }

        if (in_array($type, ['principal_return', 'withdrawal_to_company'], true)) {
            $withdrawal = $returns->get((int) ($entry['source_id'] ?? 0));
            if ($withdrawal instanceof CenterBudgetWithdrawal) {
                $fundId = $withdrawal->opening_principal ? 'opening' : (string) ($withdrawal->center_fund_credit_id ?? '');
                $lot = $lots[$fundId] ?? [];
                $period = $this->periodForWithdrawal($lot['periods'] ?? [], (int) $withdrawal->id);
                $remaining = $period['remaining_after'] ?? ($lot['principal_outstanding'] ?? '0.00');
                $partial = Money::isPositive($remaining);
                $entry['return_id'] = $withdrawal->id;
                $entry['fund_id'] = $fundId !== '' ? $fundId : null;
                $entry['fund_reference'] = $lot['fund_reference'] ?? ($withdrawal->opening_principal ? 'OPENING' : '');
                $entry['transaction_reference'] = $this->transactionReference($withdrawal->utr, $withdrawal->payment_mode, $withdrawal->reference);
                $entry['display_type'] = $partial ? 'partial_principal_return' : 'full_principal_return';
                $entry['particulars'] = $partial ? 'Partial Principal Return' : 'Full Principal Return';
                $entry['principal_outstanding'] = $remaining;
                if ($partial) {
                    $active = $period['next'] ?? [];
                    $entry['duration'] = $active['duration'] ?? '0M 0D';
                    $entry['monthly_interest'] = $active['monthly_interest'] ?? $this->calculator->monthlyInterest((string) $remaining);
                    $entry['interest_outstanding'] = $active['interest_outstanding'] ?? '0.00';
                    $entry['row_status'] = $active['status'] ?? 'Active';
                    $entry['row_status_code'] = $active['status_code'] ?? 'active';
                } else {
                    $entry['duration'] = '0M 0D';
                    $entry['monthly_interest'] = '0.00';
                    $entry['interest_outstanding'] = $lot['interest_outstanding'] ?? '0.00';
                    $closed = ! Money::isPositive($lot['interest_outstanding'] ?? '0.00');
                    $entry['row_status'] = $closed ? 'Closed' : 'Interest Pending';
                    $entry['row_status_code'] = $closed ? 'closed' : 'interest_pending';
                }
            }

            return [$entry];
        }

        if ($type === 'opening_balance') {
            $entry['fund_reference'] = 'OPENING';
            $entry['fund_id'] = 'opening';
            $entry['particulars'] = 'Opening Balance';
        }

        return [$entry];
    }

    /**
     * @param  list<array<string, mixed>>  $periods
     * @return array<string, mixed>
     */
    private function periodForWithdrawal(array $periods, int $withdrawalId): array
    {
        foreach ($periods as $index => $period) {
            if ((int) ($period['withdrawal_id'] ?? 0) !== $withdrawalId) {
                continue;
            }
            $remaining = Money::sub($period['principal'] ?? '0.00', $period['principal_returned'] ?? '0.00');
            if (Money::compare($remaining, '0.00') < 0) {
                $remaining = '0.00';
            }

            return [
                'remaining_after' => $remaining,
                'closed' => $period,
                'next' => $periods[$index + 1] ?? [],
            ];
        }

        return [];
    }

    /**
     * @param  array<string, mixed>  $entry
     */
    private function particulars(string $type, array $entry): string
    {
        return match ($type) {
            'company_fund_credit' => 'Fund Credit',
            'income_credit' => 'Income Received',
            'interest_payment' => 'Interest Return',
            'principal_return', 'withdrawal_to_company' => 'Partial Principal Return',
            'authorized_reversal', 'reversal' => 'Authorized Adjustment',
            default => (string) ($entry['description'] ?? $type),
        };
    }

    private function transactionReference(mixed $utr, mixed $mode, mixed $fallback): string
    {
        $display = BudgetPaymentReference::display($utr, $mode);

        return $display !== '-' ? (string) $display : (string) $fallback;
    }

    /**
     * @return array<int, list<array<string, mixed>>>
     */
    private function allocationsByReturn(int $centerId): array
    {
        if (! Schema::hasTable('center_interest_payment_allocations')) {
            return [];
        }
        $credits = CenterFundCredit::query()->where('center_id', $centerId)->get()->keyBy('id');
        $grouped = [];
        foreach (CenterInterestPaymentAllocation::query()->where('center_id', $centerId)->orderBy('id')->get() as $row) {
            $returnId = (int) ($row->center_budget_withdrawal_id ?? 0);
            if ($returnId <= 0) {
                continue;
            }
            $credit = $row->center_fund_credit_id ? $credits->get((int) $row->center_fund_credit_id) : null;
            $grouped[$returnId][] = [
                'fund_id' => $row->opening_principal ? 'opening' : (string) $row->center_fund_credit_id,
                'fund_reference' => $row->opening_principal
                    ? 'OPENING'
                    : CenterFundReference::display($credit?->fund_reference, $credit?->reference),
                'amount' => Money::decimal($row->amount),
                'allocated_on' => $row->allocated_on?->toDateString(),
            ];
        }

        return $grouped;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array<string, string>
     */
    private function periodTotals(array $rows): array
    {
        $totals = [
            'fund_received' => '0.00',
            'income_received' => '0.00',
            'interest_returned' => '0.00',
            'principal_returned' => '0.00',
        ];
        foreach ($rows as $row) {
            if (($row['count_in_totals'] ?? true) !== true) {
                continue;
            }
            $type = (string) ($row['transaction_type'] ?? '');
            if ($type === 'company_fund_credit') {
                $totals['fund_received'] = Money::add($totals['fund_received'], $row['credit'] ?? '0.00');
            } elseif ($type === 'income_credit') {
                $totals['income_received'] = Money::add($totals['income_received'], $row['credit'] ?? '0.00');
            } elseif ($type === 'interest_payment') {
                $amount = $row['interest_breakdown'] !== []
                    ? array_reduce($row['interest_breakdown'], fn (string $carry, array $item): string => Money::add($carry, $item['amount'] ?? '0.00'), '0.00')
                    : ($row['debit'] ?? '0.00');
                $totals['interest_returned'] = Money::add($totals['interest_returned'], $amount);
            } elseif (in_array($type, ['principal_return', 'withdrawal_to_company'], true)) {
                $totals['principal_returned'] = Money::add($totals['principal_returned'], $row['debit'] ?? '0.00');
            }
        }

        return $totals;
    }
}
