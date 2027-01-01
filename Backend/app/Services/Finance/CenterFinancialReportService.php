<?php

namespace App\Services\Finance;

use App\Enums\ExpenseClassification;
use App\Enums\ExpenseClaimStatus;
use App\Enums\ExpensePaymentStatus;
use App\Models\Center;
use App\Enums\CenterIncomeStatus;
use App\Models\CenterBudget;
use App\Models\CenterBudgetWithdrawal;
use App\Models\CenterFundCredit;
use App\Models\CenterIncome;
use App\Models\CenterPrincipalRepayment;
use App\Models\ExpenseClaim;
use App\Models\ExpenseItem;
use App\Models\ExpensePayment;
use App\Models\User;
use App\Services\Budget\CenterBudgetAccess;
use App\Services\Budget\CenterBudgetCalculator;
use App\Services\Budget\CenterBudgetService;
use App\Services\Expenses\ExpenseFinancialReportService;
use App\Services\OrganizationAccessService;
use App\Support\BudgetPaymentReference;
use App\Support\CenterFinancialPeriod;
use App\Support\ExpensePaymentReference;
use App\Support\Money;
use App\Services\Expenses\ExpenseClaimService;
use Illuminate\Support\Carbon;

class CenterFinancialReportService
{
    public function __construct(
        private readonly OrganizationAccessService $access,
        private readonly CenterBudgetAccess $budgetAccess,
        private readonly CenterBudgetCalculator $calculator,
        private readonly CenterFinancialOverviewService $overview,
        private readonly ExpenseFinancialReportService $expenseReports,
    ) {}

    public function canView(User $user): bool
    {
        return $this->budgetAccess->canView($user);
    }

    /**
     * @return array<string, mixed>
     */
    public function board(User $user, ?int $centerId, ?string $period, ?string $from, ?string $to): array
    {
        abort_unless($this->canView($user), 403);
        $centers = $this->centers($user);
        $ids = array_map(fn (array $row): int => (int) $row['id'], $centers);
        if ($centerId !== null) {
            abort_unless(in_array($centerId, $ids, true), 403);
        } elseif (count($ids) === 1) {
            $centerId = $ids[0];
        }

        $window = CenterFinancialPeriod::resolve($period, $from, $to);
        $today = $this->calculator->businessDate(null);
        $asOf = ($window['to'] !== null && $window['to'] < $today) ? $window['to'] : $today;
        $scopeIds = $centerId !== null ? [$centerId] : $ids;
        $summaries = [];
        foreach ($scopeIds as $id) {
            $summaries[] = $this->centerSnapshot($user, $id, $window, $asOf);
        }

        return [
            'centers' => $centers,
            'selected_center_id' => $centerId,
            'auto_selected' => count($ids) === 1,
            'all_centers' => $centerId === null,
            'period' => $window['period'],
            'from' => $window['from'],
            'to' => $window['to'],
            'as_of' => $asOf,
            'balance_label' => $window['to'] !== null && $window['to'] < $this->calculator->businessDate(null)
                ? 'Historical Closing Balance'
                : 'Current Balance',
            'summary' => $centerId !== null ? $summaries[0] : $this->consolidate($summaries, $asOf),
            'center_summaries' => $summaries,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function paidBreakdown(User $user, ?int $centerId, ?string $period, ?string $from, ?string $to): array
    {
        $board = $this->board($user, $centerId, $period, $from, $to);
        $rows = $this->paidRows($user, $board['selected_center_id'], $board['from'], $board['to'], null);
        $asset = ['amount' => '0.00', 'count' => 0];
        $operating = ['amount' => '0.00', 'count' => 0];
        foreach ($rows as $row) {
            if (Money::isPositive($row['asset_paid'])) {
                $asset['amount'] = Money::add($asset['amount'], $row['asset_paid']);
                $asset['count']++;
            }
            if (Money::isPositive($row['operating_paid'])) {
                $operating['amount'] = Money::add($operating['amount'], $row['operating_paid']);
                $operating['count']++;
            }
        }

        return $board + [
            'asset' => $asset,
            'operating' => $operating,
            'total_paid_expenses' => Money::add($asset['amount'], $operating['amount']),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function ledger(User $user, array $filters): array
    {
        abort_unless($this->canView($user), 403);
        $centerId = isset($filters['center_id']) ? (int) $filters['center_id'] : null;
        $board = $this->board($user, $centerId, $filters['period'] ?? null, $filters['from'] ?? null, $filters['to'] ?? null);
        if (($filters['expense_type'] ?? '') === 'interest') {
            $filters['expense_type'] = 'all';
        }
        $summaryFilters = $filters;
        $summaryFilters['expense_type'] = 'all';
        $summaryRows = $this->ledgerRows($user, $board, $summaryFilters);
        $rows = $this->ledgerRows($user, $board, $filters);
        $page = max(1, (int) ($filters['page'] ?? 1));
        $perPage = min(100, max(10, (int) ($filters['per_page'] ?? 25)));
        $totalRows = count($rows);
        $pages = max(1, (int) ceil($totalRows / $perPage));
        $page = min($page, $pages);
        $paid = '0.00';
        $asset = '0.00';
        $operating = '0.00';
        foreach ($summaryRows as $row) {
            $paid = Money::add($paid, $row['paid_amount']);
            $asset = Money::add($asset, $row['asset_paid'] ?? '0.00');
            $operating = Money::add($operating, $row['operating_paid'] ?? '0.00');
        }
        $centerExpenses = Money::add($asset, $operating);

        return $board + [
            'rows' => array_slice($rows, ($page - 1) * $perPage, $perPage),
            'all_rows' => $rows,
            'page' => $page,
            'pages' => $pages,
            'per_page' => $perPage,
            'total_rows' => $totalRows,
            'breakdown' => [
                'asset_expenses' => $asset,
                'operating_expenses' => $operating,
                'accrued_interest' => '0.00',
                'center_expenses' => $centerExpenses,
                'total_expenses' => $centerExpenses,
                'recognized_expenses' => $centerExpenses,
                'paid_amount' => $paid,
            ],
            'categories' => $this->expenseReports->categoryOptions(),
        ];
    }

    /**
     * Shared Expense Ledger document for Web, PDF and Excel.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function expenseLedgerDocument(User $user, array $filters): array
    {
        $filters['page'] = 1;
        $filters['per_page'] = 10000;
        $ledger = $this->ledger($user, $filters);
        $rows = [];
        $grand = '0.00';
        foreach ($ledger['all_rows'] as $row) {
            $grand = Money::add($grand, $row['paid_amount'] ?? '0.00');
            $rows[] = [
                'payment_reference' => $row['payment_reference'] ?? '—',
                'expense_date' => $this->displayDate($row['expense_date'] ?? null),
                'particulars' => (string) ($row['description'] ?? $row['title'] ?? ''),
                'expense_type' => (string) ($row['expense_type_label'] ?? $row['expense_type'] ?? ''),
                'category' => (string) ($row['category_label'] ?? $row['category'] ?? ''),
                'vendor' => (string) ($row['party'] ?? '—'),
                'amount' => $this->inr((string) ($row['paid_amount'] ?? '0.00')),
                'amount_raw' => (string) ($row['paid_amount'] ?? '0.00'),
                'payment_date' => $this->displayDate($row['payment_date'] ?? null),
                'payment_mode' => (string) ($row['payment_mode_label'] ?? $row['payment_mode'] ?? '—'),
                'payment_status' => (string) ($row['payment_status'] ?? 'Paid'),
                'claim_id' => $row['claim_id'] ?? null,
            ];
        }
        $centerId = $ledger['selected_center_id'] ?? null;
        $center = $centerId ? Center::query()->with('scheme')->find($centerId) : null;
        $organizationCenter = $center;
        if ($organizationCenter === null) {
            $fallbackId = (int) (($ledger['center_summaries'][0]['center_id'] ?? 0));
            $organizationCenter = $fallbackId > 0 ? Center::query()->with('scheme')->find($fallbackId) : null;
        }
        $organization = $organizationCenter?->scheme?->pia_legal_name
            ?: ($organizationCenter?->scheme?->name ?: (string) config('brand.developer', 'SkillNexus ERP'));
        $logoPath = public_path('brand/skillnexus-icon.png');

        return [
            'title' => 'EXPENSE LEDGER REPORT',
            'organization_name' => $organization,
            'center_name' => $center?->name ?: ($ledger['all_centers'] ? 'All Centers' : '—'),
            'financial_year' => $this->financialYearLabel($ledger['from'] ?? null, $ledger['to'] ?? null),
            'period_label' => $this->periodLabel($ledger['from'] ?? null, $ledger['to'] ?? null),
            'generated_at' => now('Asia/Kolkata')->format('d-m-Y H:i'),
            'logo' => is_file($logoPath) ? 'data:image/png;base64,'.base64_encode((string) file_get_contents($logoPath)) : null,
            'summary' => [
                'asset_expenses' => $this->inr((string) ($ledger['breakdown']['asset_expenses'] ?? '0.00')),
                'operating_expenses' => $this->inr((string) ($ledger['breakdown']['operating_expenses'] ?? '0.00')),
                'total_expenses' => $this->inr((string) ($ledger['breakdown']['total_expenses'] ?? '0.00')),
            ],
            'columns' => ['Payment ID', 'Expense Date', 'Particulars', 'Type', 'Category', 'Vendor', 'Amount', 'Payment Date', 'Payment Mode', 'Payment Status'],
            'rows' => $rows,
            'grand_total' => $this->inr($grand),
            'grand_total_raw' => $grand,
            'from' => $ledger['from'] ?? null,
            'to' => $ledger['to'] ?? null,
        ];
    }

    public function displayDate(mixed $value): string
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
     * @return list<array<string, mixed>>
     */
    public function paidTransactions(User $user, ?int $centerId, string $classification, ?string $period, ?string $from, ?string $to): array
    {
        $board = $this->board($user, $centerId, $period, $from, $to);

        return $this->paidRows($user, $board['selected_center_id'], $board['from'], $board['to'], $classification);
    }

    /**
     * @return array<string, mixed>
     */
    public function principalReconciliation(User $user, int $centerId, ?string $asOf = null): array
    {
        abort_unless($this->canView($user), 403);
        abort_unless($this->access->centerQuery($user)->whereKey($centerId)->exists(), 403);
        $asOfDate = $this->calculator->businessDate($asOf);
        $budget = CenterBudget::query()->where('center_id', $centerId)->first();
        $snapshot = $this->calculator->snapshot($centerId, $asOfDate);
        if (! $snapshot['activated']) {
            $snapshot = $this->postedSnapshot($centerId, $asOfDate, $snapshot);
        }
        $credits = CenterFundCredit::query()
            ->where('center_id', $centerId)
            ->whereDate('credited_on', '<=', $asOfDate)
            ->orderBy('credited_on')
            ->get();
        $repayments = CenterPrincipalRepayment::query()
            ->where('center_id', $centerId)
            ->whereDate('repaid_on', '<=', $asOfDate)
            ->orderBy('repaid_on')
            ->get();
        $missing = [];
        if (! $budget instanceof CenterBudget || ! $budget->isActive()) {
            $missing[] = 'Verified opening principal is not activated for this center.';
        }
        if ($credits->whereNull('reversed_at')->isEmpty() && Money::isPositive($this->paidTotal($centerId, null, $asOfDate))) {
            $missing[] = 'No posted company fund credits were found for this center.';
        }

        return [
            'center_id' => $centerId,
            'center_name' => Center::query()->whereKey($centerId)->value('name'),
            'as_of' => $asOfDate,
            'opening_status' => $budget?->opening_status ?? 'unverified',
            'activated' => $budget instanceof CenterBudget && $budget->isActive(),
            'opening_principal' => $snapshot['opening_principal'],
            'company_fund_credits' => $snapshot['total_company_fund_credited'],
            'fund_returned' => $snapshot['total_withdrawal_to_company'],
            'outstanding_company_fund' => $snapshot['outstanding_company_principal'],
            'credits' => $credits->map(fn (CenterFundCredit $row): array => [
                'reference' => $row->reference,
                'credited_on' => $row->credited_on?->toDateString(),
                'amount' => Money::decimal($row->amount),
                'reversed' => $row->reversed_at !== null,
            ])->all(),
            'repayments' => $repayments->map(fn (CenterPrincipalRepayment $row): array => [
                'repaid_on' => $row->repaid_on?->toDateString(),
                'amount' => Money::decimal($row->amount),
            ])->all(),
            'missing_records' => $missing,
            'formula' => 'Verified Opening Principal + Posted Company Fund Credits - Posted Fund Returns +/- Authorized Principal Reversals',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function overviewPdf(User $user, ?int $centerId, ?string $period, ?string $from, ?string $to): array
    {
        $board = $this->board($user, $centerId, $period, $from, $to);
        $summary = $board['summary'];
        $allCenters = ($board['all_centers'] ?? false) === true;
        $rows = [
            ['Total Income', $summary['total_income']],
            ['Asset Expenses', $summary['asset_expenses']],
            ['Operating Expenses', $summary['operating_expenses']],
            ['Total Expenses', $summary['total_expenses']],
        ];
        if ($allCenters) {
            $rows[] = ['Total Interest', $summary['total_interest'] ?? $summary['accrued_interest'] ?? '0.00'];
            $rows[] = ['Net Profit / Loss (Including Interest)', $summary['net_profit_loss']];
        } else {
            $rows[] = ['Net Profit / Loss', $summary['net_profit_loss']];
        }
        $rows = array_merge($rows, [
            ['Available Fund ('.$board['balance_label'].')', $summary['available_budget']],
            ['Outstanding Company Fund ('.$board['balance_label'].')', $summary['outstanding_company_fund']],
            ['Total Debt', $summary['balance_outstanding']],
            ['Monthly Interest', $summary['monthly_interest']],
        ]);

        return [
            'title' => 'Financial Reports Overview',
            'columns' => ['Metric', 'Amount (₹)'],
            'rows' => $rows,
            'totals' => [],
            'summary' => $summary + [
                'from' => $board['from'],
                'to' => $board['to'],
            ],
            'center_name' => $board['selected_center_id']
                ? Center::query()->whereKey($board['selected_center_id'])->value('name')
                : 'All Centers',
            'from' => $board['from'],
            'to' => $board['to'],
        ];
    }

    /**
     * @return list<array{id: int, name: string}>
     */
    public function centers(User $user): array
    {
        return $this->access->centerQuery($user)
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (Center $center): array => ['id' => (int) $center->id, 'name' => (string) $center->name])
            ->all();
    }

    public function inr(string $amount): string
    {
        $formatter = new \NumberFormatter('en_IN', \NumberFormatter::DECIMAL);
        $formatter->setAttribute(\NumberFormatter::MIN_FRACTION_DIGITS, 2);
        $formatter->setAttribute(\NumberFormatter::MAX_FRACTION_DIGITS, 2);

        return '₹'.$formatter->format((float) $amount);
    }

    /**
     * @param  array{period: string, from: ?string, to: ?string, from_date: mixed, to_date: mixed}  $window
     * @return array<string, mixed>
     */
    private function centerSnapshot(User $user, int $centerId, array $window, string $asOf): array
    {
        $overview = $this->overview->overview($user, $centerId, $window['period'], $window['from'], $window['to']);
        $budget = $this->calculator->snapshot($centerId, $asOf);
        if (! $budget['activated']) {
            $budget = $this->postedSnapshot($centerId, $asOf, $budget);
        }
        $today = $this->calculator->businessDate(null);
        $current = $this->calculator->snapshot($centerId, $today);
        if (! $current['activated']) {
            $current = $this->postedSnapshot($centerId, $today, $current);
        }
        $paid = $this->paidTotalsForCenter($centerId, $window['from'], $window['to'] ?: $asOf);
        $income = Money::decimal($overview['total_income']);
        $asset = $paid['asset_expenses'];
        $operating = $paid['operating_expenses'];
        $totalExpenses = $paid['total_expenses'];
        $net = Money::sub($income, $totalExpenses);
        $accrued = $budget['total_accrued_interest'];
        if ($window['from'] !== null) {
            $openingAsOf = Carbon::parse($window['from'])->subDay()->toDateString();
            $openingBudget = $this->calculator->snapshot($centerId, $openingAsOf);
            if (! $openingBudget['activated']) {
                $openingBudget = $this->postedSnapshot($centerId, $openingAsOf, $openingBudget);
            }
            $accrued = Money::sub($budget['total_accrued_interest'], $openingBudget['total_accrued_interest']);
            if (Money::compare($accrued, '0.00') < 0) {
                $accrued = '0.00';
            }
        }
        $record = CenterBudget::query()->where('center_id', $centerId)->first();

        return [
            'center_id' => $centerId,
            'center_name' => Center::query()->whereKey($centerId)->value('name'),
            'total_income' => $income,
            'recognized_expenses' => $totalExpenses,
            'asset_expenses' => $asset,
            'operating_expenses' => $operating,
            'center_expenses' => $totalExpenses,
            'accrued_interest' => $accrued,
            'total_interest' => $accrued,
            'finance_cost' => $accrued,
            'total_expenses' => $totalExpenses,
            'net_profit_loss' => $net,
            'is_profit' => Money::compare($net, '0.00') > 0,
            'is_loss' => Money::compare($net, '0.00') < 0,
            'total_paid_expenses' => $totalExpenses,
            'available_budget' => $current['actual_available_budget'] ?? $current['available_budget'],
            'company_fund_received' => $current['total_company_fund_credited'],
            'income_received' => $current['total_income_received'],
            'paid_expenses' => $totalExpenses,
            'fund_returned' => $current['total_withdrawal_to_company'],
            'outstanding_company_fund' => $current['outstanding_company_principal'],
            'balance_outstanding' => $current['balance_outstanding'] ?? Money::add($current['outstanding_company_principal'], $current['outstanding_accrued_interest']),
            'monthly_interest' => $current['current_monthly_interest'],
            'total_accrued_interest' => $current['total_accrued_interest'],
            'opening_status' => $record?->opening_status ?? 'unverified',
            'activated' => (bool) $current['activated'],
            'as_of' => $today,
            'includes_accrued_interest' => false,
            'expense_basis' => 'actual_paid',
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $summaries
     * @return array<string, mixed>
     */
    private function consolidate(array $summaries, string $asOf): array
    {
        $keys = [
            'total_income', 'recognized_expenses', 'asset_expenses', 'operating_expenses', 'center_expenses', 'accrued_interest',
            'finance_cost', 'total_expenses', 'total_paid_expenses', 'available_budget', 'company_fund_received',
            'income_received', 'paid_expenses', 'fund_returned', 'outstanding_company_fund', 'balance_outstanding', 'monthly_interest',
            'total_accrued_interest',
        ];
        $summary = [
            'center_id' => null,
            'center_name' => 'All Centers',
            'as_of' => $asOf,
            'activated' => false,
            'opening_status' => 'consolidated',
            'includes_accrued_interest' => true,
            'expense_basis' => 'actual_paid',
        ];
        foreach ($keys as $key) {
            $summary[$key] = '0.00';
        }
        foreach ($summaries as $row) {
            foreach ($keys as $key) {
                $summary[$key] = Money::add($summary[$key], $row[$key] ?? '0.00');
            }
            $summary['activated'] = $summary['activated'] || (bool) ($row['activated'] ?? false);
        }
        $summary['total_interest'] = $summary['accrued_interest'];
        $summary['net_profit_loss'] = Money::sub(
            Money::sub($summary['total_income'], $summary['total_expenses']),
            $summary['total_interest'],
        );
        $summary['is_profit'] = Money::compare($summary['net_profit_loss'], '0.00') > 0;
        $summary['is_loss'] = Money::compare($summary['net_profit_loss'], '0.00') < 0;

        return $summary;
    }

    /**
     * @return array{asset_expenses: string, operating_expenses: string, total_expenses: string}
     */
    public function paidTotalsForCenter(int $centerId, ?string $from, ?string $to): array
    {
        $asset = '0.00';
        $operating = '0.00';
        foreach ($this->paidRowsForCenter($centerId, $from, $to, null) as $row) {
            $asset = Money::add($asset, $row['asset_paid']);
            $operating = Money::add($operating, $row['operating_paid']);
        }

        return [
            'asset_expenses' => $asset,
            'operating_expenses' => $operating,
            'total_expenses' => Money::add($asset, $operating),
        ];
    }

    private function paidTotal(int $centerId, ?string $from, ?string $to): string
    {
        return $this->paidTotalsForCenter($centerId, $from, $to)['total_expenses'];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function paidRows(User $user, ?int $centerId, ?string $from, ?string $to, ?string $classification): array
    {
        $ids = $centerId !== null ? [$centerId] : array_map(fn (array $row): int => (int) $row['id'], $this->centers($user));
        $rows = [];
        foreach ($ids as $id) {
            foreach ($this->paidRowsForCenter($id, $from, $to, $classification) as $row) {
                if ($classification === ExpenseClassification::Asset->value) {
                    $row['paid_amount'] = $row['asset_paid'];
                } elseif ($classification === ExpenseClassification::Operating->value) {
                    $row['paid_amount'] = $row['operating_paid'];
                }
                $rows[] = $row;
            }
        }

        return $rows;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function paidRowsForCenter(int $centerId, ?string $from, ?string $to, ?string $classification): array
    {
        $rows = [];
        $paidClaimIds = [];
        $paymentIds = [];
        $payments = ExpensePayment::query()
            ->with(['claim.vendor', 'claim.employee', 'claim.items'])
            ->where('center_id', $centerId)
            ->when($from, fn ($q) => $q->whereDate('paid_on', '>=', $from))
            ->when($to, fn ($q) => $q->whereDate('paid_on', '<=', $to))
            ->when(
                \Illuminate\Support\Facades\Schema::hasColumn('expense_payments', 'reversed_at'),
                fn ($q) => $q->whereNull('reversed_at'),
            )
            ->orderByDesc('paid_on')
            ->get();
        foreach ($payments as $payment) {
            $claim = $payment->claim;
            if (! $this->isCompletedExpensePayment($claim) || isset($paymentIds[$payment->id])) {
                continue;
            }
            $amount = Money::decimal($payment->amount);
            if (! Money::isPositive($amount) || $payment->paid_on === null) {
                continue;
            }
            $row = $this->paidRow($claim, $amount, $payment->paid_on->toDateString(), (string) $payment->payment_mode, $payment->reference_number, (int) $payment->id, $payment);
            if (! $this->matchesClassification($row, $classification)) {
                continue;
            }
            $paymentIds[$payment->id] = true;
            $paidClaimIds[$claim->id] = true;
            $rows[] = $row;
        }

        $walletClaims = ExpenseClaim::query()
            ->with(['vendor', 'employee', 'items', 'payment', 'walletTransaction'])
            ->where('center_id', $centerId)
            ->where('status', ExpenseClaimStatus::Approved)
            ->where('payment_status', ExpensePaymentStatus::SettledViaWallet)
            ->whereDoesntHave('payment')
            ->get();
        foreach ($walletClaims as $claim) {
            if (isset($paidClaimIds[$claim->id]) || ! $this->isCompletedExpensePayment($claim)) {
                continue;
            }
            $paidOn = $claim->actual_paid_date?->toDateString()
                ?? $claim->wallet_settled_at?->toDateString();
            if ($paidOn === null) {
                continue;
            }
            if ($from !== null && $paidOn < $from) {
                continue;
            }
            if ($to !== null && $paidOn > $to) {
                continue;
            }
            $amount = Money::decimal($claim->total_amount);
            if (! Money::isPositive($amount)) {
                continue;
            }
            $row = $this->paidRow($claim, $amount, $paidOn, 'wallet', $claim->walletTransaction?->transaction_number, null, null);
            if (! $this->matchesClassification($row, $classification)) {
                continue;
            }
            $paidClaimIds[$claim->id] = true;
            $rows[] = $row;
        }

        $legacy = ExpenseClaim::query()
            ->with(['vendor', 'employee', 'items', 'payment'])
            ->where('center_id', $centerId)
            ->where('status', ExpenseClaimStatus::Approved)
            ->where('payment_status', ExpensePaymentStatus::Paid)
            ->whereDoesntHave('payment')
            ->whereNotNull('actual_paid_date')
            ->get();
        foreach ($legacy as $claim) {
            if (isset($paidClaimIds[$claim->id]) || ! $this->isCompletedExpensePayment($claim)) {
                continue;
            }
            $paidOn = $claim->actual_paid_date?->toDateString();
            if ($paidOn === null) {
                continue;
            }
            if ($from !== null && $paidOn < $from) {
                continue;
            }
            if ($to !== null && $paidOn > $to) {
                continue;
            }
            $amount = Money::decimal($claim->total_amount);
            if (! Money::isPositive($amount)) {
                continue;
            }
            $row = $this->paidRow($claim, $amount, $paidOn, $claim->payment_type?->value, null, null, null);
            if (! $this->matchesClassification($row, $classification)) {
                continue;
            }
            $paidClaimIds[$claim->id] = true;
            $rows[] = $row;
        }

        return $rows;
    }

    /**
     * @return array<string, mixed>
     */
    private function paidRow(ExpenseClaim $claim, string $amount, ?string $paidOn, ?string $mode, ?string $reference, ?int $paymentId, ?ExpensePayment $payment = null): array
    {
        $item = $claim->items->sortBy(fn (ExpenseItem $row) => $row->expense_date?->toDateString() ?? '9999-12-31')->first()
            ?? $claim->items->first();
        $split = $this->allocatePaidAmount($claim, $amount);
        $classification = Money::isPositive($split['asset']) && ! Money::isPositive($split['operating'])
            ? ExpenseClassification::Asset->value
            : (Money::isPositive($split['operating']) && ! Money::isPositive($split['asset'])
                ? ExpenseClassification::Operating->value
                : $this->classification($claim));
        $description = $claim->items->pluck('description')->filter()->implode("\n");
        $modeValue = $mode ?: '';

        return [
            'claim_id' => $claim->id,
            'payment_id' => $paymentId,
            'payment_reference' => ExpensePaymentReference::forLedger($payment, $claim),
            'claim_number' => $claim->claim_number,
            'title' => (string) ($item?->description ?: $claim->claim_number),
            'description' => $description !== '' ? $description : (string) ($item?->description ?: $claim->claim_number),
            'classification' => $classification,
            'expense_type_label' => $classification === ExpenseClassification::Asset->value ? 'Asset' : 'Operating',
            'category' => (string) ($item?->getRawOriginal('type') ?? ''),
            'category_label' => $item?->typeLabel() ?: 'Expense',
            'party' => $claim->vendor?->name ?: ($claim->employee?->name ?: '—'),
            'original_amount' => Money::decimal($claim->total_amount),
            'expense_date' => ExpensePaymentReference::expenseDate($claim) ?? $item?->expense_date?->toDateString(),
            'paid_on' => $paidOn,
            'paid_amount' => $amount,
            'asset_paid' => $split['asset'],
            'operating_paid' => $split['operating'],
            'payment_mode' => $modeValue !== '' ? $modeValue : '—',
            'payment_mode_label' => $modeValue !== '' ? ExpenseClaimService::paymentModeLabel($modeValue) : '—',
            'payment_status' => $claim->paymentStatusLabel(),
            'reference' => BudgetPaymentReference::display($reference, $modeValue !== '' ? $modeValue : null),
        ];
    }

    private function isCompletedExpensePayment(?ExpenseClaim $claim): bool
    {
        return $claim instanceof ExpenseClaim && $claim->status === ExpenseClaimStatus::Approved;
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function matchesClassification(array $row, ?string $classification): bool
    {
        if ($classification === null || $classification === '') {
            return true;
        }
        if ($classification === ExpenseClassification::Asset->value) {
            return Money::isPositive($row['asset_paid']);
        }
        if ($classification === ExpenseClassification::Operating->value) {
            return Money::isPositive($row['operating_paid']);
        }

        return false;
    }

    /**
     * @return array{asset: string, operating: string}
     */
    private function allocatePaidAmount(ExpenseClaim $claim, string $paidAmount): array
    {
        $assetItems = '0.00';
        $operatingItems = '0.00';
        foreach ($claim->items as $item) {
            $itemAmount = Money::decimal($item->amount);
            if ($this->classification($claim, $item) === ExpenseClassification::Asset->value) {
                $assetItems = Money::add($assetItems, $itemAmount);
            } else {
                $operatingItems = Money::add($operatingItems, $itemAmount);
            }
        }
        $itemTotal = Money::add($assetItems, $operatingItems);
        if (! Money::isPositive($itemTotal)) {
            if ($this->classification($claim) === ExpenseClassification::Asset->value) {
                return ['asset' => $paidAmount, 'operating' => '0.00'];
            }

            return ['asset' => '0.00', 'operating' => $paidAmount];
        }
        if (! Money::isPositive($assetItems)) {
            return ['asset' => '0.00', 'operating' => $paidAmount];
        }
        if (! Money::isPositive($operatingItems)) {
            return ['asset' => $paidAmount, 'operating' => '0.00'];
        }

        $assetPaid = Money::fromMinor(intdiv(Money::minor($paidAmount) * Money::minor($assetItems), Money::minor($itemTotal)));
        $operatingPaid = Money::sub($paidAmount, $assetPaid);

        return ['asset' => $assetPaid, 'operating' => $operatingPaid];
    }

    /**
     * @param  array<string, mixed>  $board
     * @param  array<string, mixed>  $filters
     * @return list<array<string, mixed>>
     */
    private function ledgerRows(User $user, array $board, array $filters): array
    {
        $centerIds = $board['selected_center_id'] !== null
            ? [(int) $board['selected_center_id']]
            : array_map(fn (array $row): int => (int) $row['id'], $this->centers($user));
        $from = $filters['from'] ?? $board['from'];
        $to = $filters['to'] ?? $board['to'];
        $type = (string) ($filters['expense_type'] ?? 'all');
        $category = (string) ($filters['category'] ?? '');
        $search = trim((string) ($filters['search'] ?? ''));
        $expenseId = trim((string) ($filters['expense_id'] ?? ''));
        $reference = trim((string) ($filters['reference'] ?? ''));
        $party = trim((string) ($filters['party'] ?? ''));
        $mode = trim((string) ($filters['payment_mode'] ?? ''));
        $sort = (string) ($filters['sort'] ?? 'latest');

        $rows = [];
        foreach ($centerIds as $centerId) {
            foreach ($this->paidRowsForCenter((int) $centerId, $from, $to, null) as $paid) {
                if ($type === 'asset' && ! Money::isPositive($paid['asset_paid'])) {
                    continue;
                }
                if ($type === 'operating' && ! Money::isPositive($paid['operating_paid'])) {
                    continue;
                }
                if ($category !== '' && strtolower((string) $paid['category']) !== strtolower($category)) {
                    continue;
                }
                if ($search !== '' && ! str_contains(strtolower((string) $paid['title'].' '.$paid['description'].' '.$paid['payment_reference'].' '.$paid['claim_number']), strtolower($search))) {
                    continue;
                }
                if ($expenseId !== '' && ! str_contains(strtolower((string) $paid['claim_number']), strtolower($expenseId)) && (string) $paid['claim_id'] !== $expenseId && ! str_contains(strtolower((string) $paid['payment_reference']), strtolower($expenseId))) {
                    continue;
                }
                if ($reference !== '' && ! str_contains(strtolower((string) $paid['reference']), strtolower($reference))) {
                    continue;
                }
                if ($party !== '' && ! str_contains(strtolower((string) $paid['party']), strtolower($party))) {
                    continue;
                }
                if ($mode !== '' && strtolower((string) $paid['payment_mode']) !== strtolower($mode)) {
                    continue;
                }
                $paidAmount = $type === 'asset'
                    ? $paid['asset_paid']
                    : ($type === 'operating' ? $paid['operating_paid'] : $paid['paid_amount']);
                $rows[] = [
                    'entry_type' => 'expense',
                    'claim_id' => $paid['claim_id'],
                    'payment_id' => $paid['payment_id'],
                    'payment_reference' => $paid['payment_reference'] ?? '—',
                    'expense_id' => $paid['claim_number'],
                    'expense_date' => $paid['expense_date'],
                    'title' => $paid['title'],
                    'description' => $paid['description'] ?? $paid['title'],
                    'expense_type' => $type === 'asset' || $type === 'operating' ? $type : $paid['classification'],
                    'expense_type_label' => ($type === 'asset' || $type === 'operating' ? $type : $paid['classification']) === ExpenseClassification::Asset->value ? 'Asset' : 'Operating',
                    'classification' => $type === 'asset' || $type === 'operating' ? $type : $paid['classification'],
                    'category' => $paid['category'],
                    'category_label' => $paid['category_label'] ?? $paid['category'],
                    'party' => $paid['party'],
                    'original_amount' => $paid['original_amount'] ?? $paidAmount,
                    'paid_amount' => $paidAmount,
                    'amount' => $paidAmount,
                    'asset_paid' => $type === 'operating' ? '0.00' : $paid['asset_paid'],
                    'operating_paid' => $type === 'asset' ? '0.00' : $paid['operating_paid'],
                    'claim_paid_amount' => $paidAmount,
                    'outstanding_amount' => '0.00',
                    'payment_status' => $paid['payment_status'] ?? 'Paid',
                    'payment_date' => $paid['paid_on'],
                    'payment_mode' => $paid['payment_mode'],
                    'payment_mode_label' => $paid['payment_mode_label'] ?? $paid['payment_mode'],
                    'reference' => $paid['reference'],
                    'sort_date' => $paid['paid_on'] ?? '',
                    'sort_amount' => $paidAmount,
                ];
            }
        }

        usort($rows, function (array $a, array $b) use ($sort): int {
            return match ($sort) {
                'oldest' => [$a['sort_date'], $a['payment_reference'] ?? $a['expense_id']] <=> [$b['sort_date'], $b['payment_reference'] ?? $b['expense_id']],
                'highest' => Money::compare($b['sort_amount'], $a['sort_amount']),
                'lowest' => Money::compare($a['sort_amount'], $b['sort_amount']),
                default => [$b['sort_date'], $b['payment_reference'] ?? $b['expense_id']] <=> [$a['sort_date'], $a['payment_reference'] ?? $a['expense_id']],
            };
        });

        return $rows;
    }

    /**
     * Report posted fund movements without activating unverified opening balances.
     *
     * @param  array<string, mixed>  $snapshot
     * @return array<string, mixed>
     */
    private function postedSnapshot(int $centerId, string $asOf, array $snapshot): array
    {
        $credits = '0.00';
        foreach (CenterFundCredit::query()
            ->where('center_id', $centerId)
            ->whereNull('reversed_at')
            ->whereDate('credited_on', '<=', $asOf)
            ->get() as $credit) {
            $credits = Money::add($credits, $credit->amount);
        }
        $returns = '0.00';
        foreach (CenterBudgetWithdrawal::query()
            ->where('center_id', $centerId)
            ->whereNull('reversed_at')
            ->whereDate('withdrawn_on', '<=', $asOf)
            ->get() as $withdrawal) {
            $returns = Money::add($returns, $withdrawal->amount);
        }
        $income = '0.00';
        foreach (CenterIncome::query()
            ->where('center_id', $centerId)
            ->where('status', CenterIncomeStatus::Verified)
            ->whereDate('income_date', '<=', $asOf)
            ->get() as $row) {
            $income = Money::add($income, $row->amount);
        }
        $paid = $this->paidTotal($centerId, null, $asOf);
        $outstanding = Money::sub($credits, $returns);
        if (Money::compare($outstanding, '0.00') < 0) {
            $outstanding = '0.00';
        }
        $available = Money::sub(Money::sub(Money::add($credits, $income), $paid), $returns);
        $interestPaid = '0.00';
        foreach (\App\Models\CenterInterestSettlement::query()
            ->where('center_id', $centerId)
            ->whereDate('settled_on', '<=', $asOf)
            ->get() as $settlement) {
            $interestPaid = Money::add($interestPaid, $settlement->amount);
        }
        $available = Money::sub($available, $interestPaid);
        $accrued = $this->calculator->accruedInterest($centerId, $asOf, '0.00', null);

        return array_merge($snapshot, [
            'available_budget' => $available,
            'total_company_fund_credited' => $credits,
            'total_income_received' => $income,
            'total_paid_expenses' => $paid,
            'total_withdrawal_to_company' => $returns,
            'outstanding_company_principal' => $outstanding,
            'current_monthly_interest' => $this->calculator->monthlyInterest($outstanding),
            'total_accrued_interest' => $accrued,
            'outstanding_accrued_interest' => $accrued,
        ]);
    }

    private function claimPaidAmount(ExpenseClaim $claim): string
    {
        if ($claim->payment instanceof ExpensePayment) {
            return Money::decimal($claim->payment->amount);
        }
        if ($claim->payment_status === ExpensePaymentStatus::SettledViaWallet || $claim->payment_status === ExpensePaymentStatus::Paid) {
            return Money::decimal($claim->total_amount);
        }

        return '0.00';
    }

    private function classification(ExpenseClaim $claim, ?ExpenseItem $item = null): string
    {
        if ($item?->expense_classification instanceof ExpenseClassification) {
            return $item->expense_classification->value;
        }
        if ($claim->expense_classification instanceof ExpenseClassification) {
            return $claim->expense_classification->value;
        }

        return ExpenseClassification::Operating->value;
    }
}
