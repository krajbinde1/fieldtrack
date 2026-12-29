<?php

namespace App\Services\Expenses;

use App\Models\ExpenseClaim;
use App\Models\User;
use App\Support\Money;

final class ExpenseInterestReportService
{
    public function __construct(
        private readonly ExpenseInterestCalculator $calculator,
        private readonly ExpenseInterestAccess $access,
        private readonly IncomeAdjustmentService $adjustments,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return array{title: string, columns: list<string>, rows: list<list<string>>, totals: list<string>, summary: array<string, mixed>}
     */
    public function build(User $actor, array $filters): array
    {
        abort_unless($this->access->canView($actor), 403);
        $asOf = $this->calculator->businessDate(isset($filters['as_of']) ? (string) $filters['as_of'] : null);
        $centerId = ! empty($filters['center_id']) ? (int) $filters['center_id'] : null;
        $centerIds = $this->access->centerIds($actor);
        if ($centerId !== null) {
            $this->access->assertCenter($actor, $centerId);
            $centerIds = [$centerId];
        }

        $claims = ExpenseClaim::query()
            ->with(['center', 'payment', 'items'])
            ->whereIn('center_id', $centerIds === [] ? [-1] : $centerIds)
            ->whereIn('payment_status', ['paid', 'settled_via_wallet'])
            ->orderBy('center_id')
            ->orderBy('id')
            ->get()
            ->filter(function (ExpenseClaim $claim) use ($asOf, $filters): bool {
                $recorded = $this->calculator->recordedPaidDate($claim) ?? $claim->actual_paid_date?->toDateString();
                if ($recorded !== null && $recorded > $asOf) {
                    return false;
                }
                $paidDate = $claim->actual_paid_date?->toDateString() ?? $recorded;
                if (! empty($filters['from']) && ($paidDate === null || $paidDate < (string) $filters['from'])) {
                    return false;
                }
                if (! empty($filters['to']) && ($paidDate === null || $paidDate > (string) $filters['to'])) {
                    return false;
                }

                return true;
            });

        $rows = [];
        $paid = '0.00';
        $adjusted = '0.00';
        $active = '0.00';
        $unverified = '0.00';
        $accrued = '0.00';
        $monthly = '0.00';
        foreach ($claims as $claim) {
            $statement = $this->calculator->statement($claim, $asOf);
            if (! empty($filters['interest_status']) && $statement['interest_status'] !== $filters['interest_status']) {
                continue;
            }
            $paid = Money::add($paid, $statement['original_paid_amount']);
            $adjusted = Money::add($adjusted, $statement['adjusted_principal']);
            $active = Money::add($active, $statement['active_principal']);
            $unverified = Money::add($unverified, $statement['unverified_principal']);
            $accrued = Money::add($accrued, $statement['accrued_interest']);
            $monthly = Money::add($monthly, $statement['current_monthly_interest']);
            $rows[] = [
                $statement['claim_number'],
                $claim->center?->name ?? '—',
                $statement['title'],
                Money::inr($statement['original_paid_amount']),
                $statement['actual_paid_date'] ?? 'Pending verification',
                $statement['monthly_interest_rate'].'%',
                Money::inr($statement['adjusted_principal']),
                Money::inr($statement['active_principal']),
                Money::inr($statement['accrued_interest']),
                Money::inr($statement['total_including_interest']),
                $statement['interest_status_label'],
                $statement['closure_date'] ?? '—',
            ];
        }

        $income = $this->adjustments->incomeSummary(
            $actor,
            $centerId,
            $asOf,
            ! empty($filters['income_from']) ? (string) $filters['income_from'] : null,
            ! empty($filters['income_to']) ? (string) $filters['income_to'] : null,
        );
        $including = Money::add($paid, $accrued);
        $outstanding = Money::sub($including, $adjusted);

        return [
            'title' => 'Expense Interest Report',
            'columns' => [
                'Expense Reference',
                'Center',
                'Expense Title',
                'Original Paid Amount',
                'Actual Paid Date',
                'Monthly Interest Rate',
                'Adjusted Principal',
                'Active Principal',
                'Accrued Interest',
                'Total Expense Including Interest',
                'Interest Status',
                'Closure Date',
            ],
            'rows' => $rows,
            'totals' => [
                '',
                '',
                'Date-filtered totals',
                Money::inr($paid),
                '',
                '',
                Money::inr($adjusted),
                Money::inr($active),
                Money::inr($accrued),
                Money::inr($including),
                '',
                '',
            ],
            'summary' => [
                'total_expenses' => Money::inr($including),
                'paid_amount' => Money::inr($adjusted),
                'pending_payment' => Money::inr($active),
                'item_count' => count($rows),
                'total_paid_expenses' => Money::inr($paid),
                'total_accrued_interest' => Money::inr($accrued),
                'total_expenses_including_interest' => Money::inr($including),
                'interest_active_principal' => Money::inr($active),
                'net_outstanding_including_interest' => Money::inr($outstanding),
                'current_monthly_interest' => Money::inr($monthly),
                'unverified_principal' => Money::inr($unverified),
                'unallocated_income' => Money::inr($income['available_unadjusted_income']),
                'lifetime_note' => 'Totals above follow the selected paid-date filters. Lifetime center totals are shown separately.',
                'as_of' => $asOf,
            ],
        ];
    }
}
