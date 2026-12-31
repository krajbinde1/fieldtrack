<?php

namespace App\Services\Budget;

use App\Models\CenterBudgetWithdrawal;
use App\Models\CenterFundCredit;
use App\Models\CenterInterestPaymentAllocation;
use App\Support\BudgetPaymentReference;
use App\Support\CenterFundReference;
use App\Support\Money;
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
        $fundStatus = isset($filters['fund_status']) ? trim((string) $filters['fund_status']) : '';
        $reviewStatus = isset($filters['review_status']) ? strtolower(trim((string) $filters['review_status'])) : '';

        $current = $this->calculator->snapshot($centerId);
        $lots = [];
        foreach ($this->calculator->fundWiseDetails($centerId) as $lot) {
            $lots[(string) $lot['lot_id']] = $lot;
        }
        $credits = CenterFundCredit::query()
            ->where('center_id', $centerId)
            ->get()
            ->keyBy('id');
        $returns = CenterBudgetWithdrawal::query()
            ->where('center_id', $centerId)
            ->get()
            ->keyBy('id');
        $allocations = $this->allocationsByReturn($centerId);

        $rows = [];
        foreach ($entries as $entry) {
            $rowType = (string) ($entry['transaction_type'] ?? '');
            if ($rowType === 'expense_payment') {
                continue;
            }
            $rows[] = $this->decorate($entry, $credits, $returns, $lots, $allocations);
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

        $filtered = array_values(array_filter($periodRows, function (array $row) use ($type, $fundReference, $fundStatus, $reviewStatus, $lots): bool {
            if ($type !== '' && ($row['transaction_type'] ?? '') !== $type) {
                return false;
            }
            if ($fundReference !== '') {
                $haystack = strtolower(trim(($row['fund_reference'] ?? '').' '.($row['transaction_reference'] ?? '').' '.($row['reference'] ?? '')));
                if (! str_contains($haystack, strtolower($fundReference))) {
                    return false;
                }
            }
            if ($fundStatus !== '') {
                if (($row['transaction_type'] ?? '') === 'interest_payment') {
                    $matched = false;
                    foreach ($row['interest_breakdown'] ?? [] as $allocation) {
                        $lot = $lots[(string) ($allocation['fund_id'] ?? '')] ?? [];
                        if (($lot['fund_status_code'] ?? '') === $fundStatus) {
                            $matched = true;
                            break;
                        }
                    }
                    if (! $matched) {
                        return false;
                    }
                } elseif (($row['fund_status_code'] ?? '') !== $fundStatus) {
                    return false;
                }
            }
            if (in_array($reviewStatus, ['pending_review', 'acknowledged', 'disputed'], true)) {
                if (! in_array($row['transaction_type'] ?? '', ['company_fund_credit', 'interest_payment', 'principal_return', 'withdrawal_to_company'], true)) {
                    return false;
                }
                if (($row['review_status'] ?? '') !== $reviewStatus) {
                    return false;
                }
            }

            return true;
        }));

        return [
            'entries' => $filtered,
            'period_totals' => $this->periodTotals($periodRows),
            'current' => [
                'available_budget' => $current['actual_available_budget'] ?? $current['available_budget'] ?? '0.00',
                'balance_outstanding' => $current['balance_outstanding'] ?? '0.00',
                'monthly_rate' => $current['monthly_rate'] ?? '0.00',
                'current_monthly_interest' => $current['current_monthly_interest'] ?? '0.00',
                'outstanding_company_principal' => $current['outstanding_company_principal'] ?? '0.00',
                'outstanding_accrued_interest' => $current['outstanding_accrued_interest'] ?? '0.00',
            ],
            'summary' => $current,
            'filters' => [
                'from' => $from,
                'to' => $to,
                'transaction_type' => $type,
                'fund_reference' => $fundReference,
                'fund_status' => $fundStatus,
                'review_status' => $reviewStatus,
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $entry
     * @param  \Illuminate\Support\Collection<int, CenterFundCredit>  $credits
     * @param  \Illuminate\Support\Collection<int, CenterBudgetWithdrawal>  $returns
     * @param  array<string, array<string, mixed>>  $lots
     * @param  array<int, list<array<string, mixed>>>  $allocations
     * @return array<string, mixed>
     */
    private function decorate(array $entry, $credits, $returns, array $lots, array $allocations): array
    {
        $type = (string) ($entry['transaction_type'] ?? '');
        $entry['transaction_reference'] = (string) ($entry['reference'] ?? '');
        $entry['fund_reference'] = '';
        $entry['fund_id'] = null;
        $entry['principal_outstanding'] = null;
        $entry['monthly_interest'] = null;
        $entry['interest_outstanding'] = null;
        $entry['fund_status'] = '';
        $entry['fund_status_code'] = '';
        $entry['interest_breakdown'] = [];
        $entry['acknowledgement_status'] = $entry['review_status_label'] ?? '';

        if ($type === 'company_fund_credit') {
            $credit = $credits->get((int) ($entry['source_id'] ?? 0));
            if ($credit instanceof CenterFundCredit) {
                $lot = $lots[(string) $credit->id] ?? [];
                $entry['credit_id'] = $credit->id;
                $entry['fund_id'] = (string) $credit->id;
                $entry['fund_reference'] = CenterFundReference::display($credit->fund_reference, $credit->reference);
                $entry['transaction_reference'] = BudgetPaymentReference::display($credit->utr, $credit->payment_mode) !== '-'
                    ? (string) BudgetPaymentReference::display($credit->utr, $credit->payment_mode)
                    : (string) $credit->reference;
                $entry['principal_outstanding'] = $lot['principal_outstanding'] ?? Money::decimal($credit->remaining_principal);
                $entry['monthly_interest'] = $lot['monthly_interest'] ?? $this->calculator->monthlyInterest((string) $entry['principal_outstanding']);
                $entry['interest_outstanding'] = $lot['interest_outstanding'] ?? '0.00';
                $entry['fund_status'] = $lot['fund_status'] ?? $lot['status'] ?? '';
                $entry['fund_status_code'] = $lot['fund_status_code'] ?? '';
            }

            return $entry;
        }

        if (in_array($type, ['interest_payment', 'principal_return', 'withdrawal_to_company'], true)) {
            $withdrawal = $returns->get((int) ($entry['source_id'] ?? 0));
            if ($withdrawal instanceof CenterBudgetWithdrawal) {
                $entry['return_id'] = $withdrawal->id;
                $entry['parent_return_reference'] = $withdrawal->reference;
                $entry['transaction_reference'] = BudgetPaymentReference::display($withdrawal->utr, $withdrawal->payment_mode) !== '-'
                    ? (string) BudgetPaymentReference::display($withdrawal->utr, $withdrawal->payment_mode)
                    : (string) $withdrawal->reference;
                if ($type === 'interest_payment') {
                    $entry['fund_reference'] = 'All Funds';
                    $entry['interest_breakdown'] = $allocations[(int) $withdrawal->id] ?? [];
                } else {
                    $fundId = $withdrawal->opening_principal ? 'opening' : (string) ($withdrawal->center_fund_credit_id ?? '');
                    $lot = $lots[$fundId] ?? [];
                    $entry['fund_id'] = $fundId !== '' ? $fundId : null;
                    $entry['fund_reference'] = $lot['fund_reference'] ?? ($withdrawal->opening_principal ? 'OPENING' : '');
                    $entry['fund_status'] = $lot['fund_status'] ?? '';
                    $entry['fund_status_code'] = $lot['fund_status_code'] ?? '';
                    if ($entry['fund_reference'] === '' && $withdrawal->center_fund_credit_id) {
                        $credit = $credits->get((int) $withdrawal->center_fund_credit_id);
                        $entry['fund_reference'] = $credit instanceof CenterFundCredit
                            ? CenterFundReference::display($credit->fund_reference, $credit->reference)
                            : '';
                    }
                }
            }

            return $entry;
        }

        if ($type === 'opening_balance') {
            $entry['fund_reference'] = 'OPENING';
            $entry['fund_id'] = 'opening';
        }

        return $entry;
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
            $type = (string) ($row['transaction_type'] ?? '');
            if ($type === 'company_fund_credit') {
                $totals['fund_received'] = Money::add($totals['fund_received'], $row['credit'] ?? '0.00');
            } elseif ($type === 'income_credit') {
                $totals['income_received'] = Money::add($totals['income_received'], $row['credit'] ?? '0.00');
            } elseif ($type === 'interest_payment') {
                $totals['interest_returned'] = Money::add($totals['interest_returned'], $row['debit'] ?? '0.00');
            } elseif (in_array($type, ['principal_return', 'withdrawal_to_company'], true)) {
                $totals['principal_returned'] = Money::add($totals['principal_returned'], $row['debit'] ?? '0.00');
            }
        }

        return $totals;
    }
}
