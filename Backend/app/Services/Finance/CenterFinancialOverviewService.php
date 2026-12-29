<?php

namespace App\Services\Finance;

use App\Enums\CenterExpenseCategory;
use App\Enums\CenterIncomeStatus;
use App\Enums\ExpenseClassification;
use App\Enums\ExpenseClaimStatus;
use App\Enums\ExpensePaymentStatus;
use App\Models\CenterIncome;
use App\Models\ExpenseClaim;
use App\Models\ExpenseItem;
use App\Models\PayrollPayment;
use App\Models\User;
use App\Services\Expenses\ExpenseInterestCalculator;
use App\Services\OrganizationAccessService;
use App\Support\CenterFinancialPeriod;
use App\Support\Money;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;

class CenterFinancialOverviewService
{
    public function __construct(
        private readonly OrganizationAccessService $access,
        private readonly ExpenseInterestCalculator $calculator,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function overview(User $actor, int $centerId, ?string $period, ?string $from, ?string $to): array
    {
        $this->assertCenterAccess($actor, $centerId);
        $window = CenterFinancialPeriod::resolve($period, $from, $to);

        $totalIncome = $this->incomeTotal($centerId, $window['from_date'], $window['to_date']);
        [$asset, $operatingItems, $unclassified] = $this->splitExpenseTotals(
            $centerId,
            $window['from_date'],
            $window['to_date'],
        );
        $salaryPayroll = $this->payrollSalaryTotal($centerId, $window['from_date'], $window['to_date']);
        $operating = round($operatingItems + $salaryPayroll, 2);
        $totalExpenses = round($asset + $operating, 2);
        $net = round($totalIncome - $totalExpenses, 2);
        $margin = $totalIncome > 0 ? round(($net / $totalIncome) * 100, 2) : null;
        $asOf = $this->calculator->businessDate(null);
        $accrued = $this->accruedInterest($centerId, $window['from_date'], $window['to_date'], $asOf);
        $including = Money::add(Money::decimal($totalExpenses), $accrued);

        return [
            'center_id' => $centerId,
            'period' => $window['period'],
            'from' => $window['from'],
            'to' => $window['to'],
            'total_income' => $totalIncome,
            'total_expenses' => $totalExpenses,
            'original_expenses' => $totalExpenses,
            'accrued_interest' => (float) $accrued,
            'total_expenses_including_interest' => (float) $including,
            'interest_as_of' => $asOf,
            'asset_expenses' => $asset,
            'operating_expenses' => $operating,
            'salary_expenses' => $salaryPayroll,
            'operating_expense_items' => $operatingItems,
            'net_profit_loss' => $net,
            'profit_loss_margin' => $margin,
            'is_profit' => $net > 0,
            'is_loss' => $net < 0,
            'is_break_even' => abs($net) < 0.005,
            'outstanding_payments' => $this->outstandingPayments($centerId),
            'unclassified_expense_amount' => $unclassified,
        ];
    }

    /**
     * @return array{title: string, columns: list<string>, rows: list<list<string>>, totals: list<string>}
     */
    public function report(User $actor, int $centerId, ?string $period, ?string $from, ?string $to): array
    {
        $summary = $this->overview($actor, $centerId, $period, $from, $to);
        $rows = [
            ['Total Income', number_format((float) $summary['total_income'], 2, '.', '')],
            ['Asset Expenses', number_format((float) $summary['asset_expenses'], 2, '.', '')],
            ['Operating Expenses (items)', number_format((float) $summary['operating_expense_items'], 2, '.', '')],
            ['Salary (payroll)', number_format((float) $summary['salary_expenses'], 2, '.', '')],
            ['Total Operating Expenses', number_format((float) $summary['operating_expenses'], 2, '.', '')],
            ['Total Expenses', number_format((float) $summary['total_expenses'], 2, '.', '')],
            ['Net Profit / Loss', number_format((float) $summary['net_profit_loss'], 2, '.', '')],
            ['Profit / Loss Margin (%)', $summary['profit_loss_margin'] === null ? '—' : number_format((float) $summary['profit_loss_margin'], 2, '.', '')],
            ['Outstanding payments', number_format((float) $summary['outstanding_payments'], 2, '.', '')],
        ];

        return [
            'title' => 'Center Financial Overview',
            'columns' => ['Metric', 'Amount (₹)'],
            'rows' => $rows,
            'totals' => [],
            'summary' => $summary,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function transactions(User $actor, int $centerId, string $type, ?string $period, ?string $from, ?string $to): array
    {
        $this->assertCenterAccess($actor, $centerId);
        $window = CenterFinancialPeriod::resolve($period, $from, $to);

        return match ($type) {
            'income' => $this->incomeRows($centerId, $window['from_date'], $window['to_date']),
            'asset' => $this->expenseRows($centerId, $window['from_date'], $window['to_date'], ExpenseClassification::Asset),
            'operating' => $this->expenseRows($centerId, $window['from_date'], $window['to_date'], ExpenseClassification::Operating),
            'salary' => $this->salaryRows($centerId, $window['from_date'], $window['to_date']),
            default => [],
        };
    }

    private function assertCenterAccess(User $actor, int $centerId): void
    {
        abort_unless($this->access->centerQuery($actor)->whereKey($centerId)->exists(), 403);
    }

    private function incomeTotal(int $centerId, ?CarbonInterface $from, ?CarbonInterface $to): float
    {
        return (float) CenterIncome::query()
            ->where('center_id', $centerId)
            ->where('status', CenterIncomeStatus::Verified)
            ->when($from, fn (Builder $q) => $q->whereDate('income_date', '>=', $from))
            ->when($to, fn (Builder $q) => $q->whereDate('income_date', '<=', $to))
            ->sum('amount');
    }

    /**
     * @return array{0: float, 1: float, 2: float} asset, operating (excl. salary), unclassified included in operating
     */
    private function splitExpenseTotals(int $centerId, ?CarbonInterface $from, ?CarbonInterface $to): array
    {
        $items = $this->approvedExpenseItemsQuery($centerId, $from, $to)
            ->with('claim:id,expense_classification')
            ->get();

        $asset = 0.0;
        $operating = 0.0;
        $unclassified = 0.0;

        foreach ($items as $item) {
            if ($item->type === CenterExpenseCategory::StaffSalary) {
                continue;
            }
            $classification = $this->resolveItemClassification($item);
            $amount = (float) $item->amount;
            if ($item->expense_classification === null && $item->claim?->expense_classification === null) {
                $unclassified += $amount;
            }
            if ($classification === ExpenseClassification::Asset) {
                $asset += $amount;
            } else {
                $operating += $amount;
            }
        }

        return [round($asset, 2), round($operating, 2), round($unclassified, 2)];
    }

    private function resolveItemClassification(ExpenseItem $item): ExpenseClassification
    {
        if ($item->expense_classification instanceof ExpenseClassification) {
            return $item->expense_classification;
        }
        $claimClass = $item->claim?->expense_classification;
        if ($claimClass instanceof ExpenseClassification) {
            return $claimClass;
        }

        return ExpenseClassification::Operating;
    }

    private function payrollSalaryTotal(int $centerId, ?CarbonInterface $from, ?CarbonInterface $to): float
    {
        return (float) PayrollPayment::query()
            ->where('center_id', $centerId)
            ->where('kind', 'salary')
            ->when($from, fn (Builder $q) => $q->whereDate('payment_date', '>=', $from))
            ->when($to, fn (Builder $q) => $q->whereDate('payment_date', '<=', $to))
            ->sum('amount');
    }

    private function accruedInterest(int $centerId, ?CarbonInterface $from, ?CarbonInterface $to, string $asOf): string
    {
        $claimIds = $this->approvedExpenseItemsQuery($centerId, $from, $to)
            ->pluck('expense_claim_id')
            ->unique()
            ->filter()
            ->all();
        $accrued = '0.00';
        foreach (ExpenseClaim::query()->whereIn('id', $claimIds === [] ? [-1] : $claimIds)->get() as $claim) {
            $accrued = Money::add($accrued, $this->calculator->statement($claim, $asOf)['accrued_interest']);
        }

        return $accrued;
    }

    private function outstandingPayments(int $centerId): float
    {
        return (float) ExpenseClaim::query()
            ->where('center_id', $centerId)
            ->where('status', ExpenseClaimStatus::Approved->value)
            ->where('payment_status', ExpensePaymentStatus::Unpaid->value)
            ->sum('total_amount');
    }

    private function approvedExpenseItemsQuery(int $centerId, ?CarbonInterface $from, ?CarbonInterface $to): Builder
    {
        return ExpenseItem::query()
            ->whereHas('claim', function (Builder $claim) use ($centerId): void {
                $claim->where('center_id', $centerId)
                    ->where('status', ExpenseClaimStatus::Approved->value);
            })
            ->when($from, fn (Builder $q) => $q->whereDate('expense_date', '>=', $from))
            ->when($to, fn (Builder $q) => $q->whereDate('expense_date', '<=', $to));
    }

    /** @return list<array<string, mixed>> */
    private function incomeRows(int $centerId, ?CarbonInterface $from, ?CarbonInterface $to): array
    {
        return CenterIncome::query()
            ->where('center_id', $centerId)
            ->where('status', CenterIncomeStatus::Verified)
            ->when($from, fn (Builder $q) => $q->whereDate('income_date', '>=', $from))
            ->when($to, fn (Builder $q) => $q->whereDate('income_date', '<=', $to))
            ->orderByDesc('income_date')
            ->get()
            ->map(fn (CenterIncome $row): array => [
                'id' => $row->id,
                'date' => $row->income_date?->toDateString(),
                'category' => $row->category,
                'reference' => $row->reference,
                'description' => $row->description,
                'amount' => (float) $row->amount,
            ])
            ->all();
    }

    /** @return list<array<string, mixed>> */
    private function expenseRows(int $centerId, ?CarbonInterface $from, ?CarbonInterface $to, ExpenseClassification $classification): array
    {
        $items = $this->approvedExpenseItemsQuery($centerId, $from, $to)
            ->with('claim:id,claim_number,expense_classification')
            ->orderByDesc('expense_date')
            ->get()
            ->filter(function (ExpenseItem $item) use ($classification): bool {
                if ($classification === ExpenseClassification::Operating && $item->type === CenterExpenseCategory::StaffSalary) {
                    return false;
                }

                return $this->resolveItemClassification($item) === $classification;
            });

        return $items->map(fn (ExpenseItem $item): array => [
            'id' => $item->id,
            'claim_number' => $item->claim?->claimNumber(),
            'date' => $item->expense_date?->toDateString(),
            'category' => $item->typeLabel(),
            'description' => $item->description,
            'amount' => (float) $item->amount,
        ])->all();
    }

    /** @return list<array<string, mixed>> */
    private function salaryRows(int $centerId, ?CarbonInterface $from, ?CarbonInterface $to): array
    {
        return PayrollPayment::query()
            ->where('center_id', $centerId)
            ->where('kind', 'salary')
            ->when($from, fn (Builder $q) => $q->whereDate('payment_date', '>=', $from))
            ->when($to, fn (Builder $q) => $q->whereDate('payment_date', '<=', $to))
            ->orderByDesc('payment_date')
            ->get()
            ->map(fn (PayrollPayment $p): array => [
                'id' => $p->id,
                'date' => $p->payment_date?->toDateString(),
                'reference' => $p->reference_number,
                'description' => $p->remarks ?? 'Salary payment',
                'amount' => (float) $p->amount,
            ])
            ->all();
    }
}