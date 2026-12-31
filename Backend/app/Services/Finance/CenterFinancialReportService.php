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
use App\Support\Money;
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
            if ($row['classification'] === ExpenseClassification::Asset->value) {
                $asset['amount'] = Money::add($asset['amount'], $row['paid_amount']);
                $asset['count']++;
            } else {
                $operating['amount'] = Money::add($operating['amount'], $row['paid_amount']);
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
        $excludeFundInterest = ! empty($filters['exclude_fund_interest']);
        if ($excludeFundInterest && (($filters['expense_type'] ?? '') === 'interest')) {
            $filters['expense_type'] = 'all';
        }
        $rows = $this->ledgerRows($user, $board, $filters);
        if ($excludeFundInterest) {
            $rows = array_values(array_filter(
                $rows,
                fn (array $row): bool => ($row['entry_type'] ?? '') !== 'interest'
                    && ($row['classification'] ?? '') !== 'interest'
                    && ($row['expense_type'] ?? '') !== 'interest',
            ));
        }
        $page = max(1, (int) ($filters['page'] ?? 1));
        $perPage = min(100, max(10, (int) ($filters['per_page'] ?? 25)));
        $totalRows = count($rows);
        $pages = max(1, (int) ceil($totalRows / $perPage));
        $page = min($page, $pages);
        $recognized = '0.00';
        $paid = '0.00';
        $asset = '0.00';
        $operating = '0.00';
        $paidClaims = [];
        foreach ($rows as $row) {
            if (($row['entry_type'] ?? '') === 'interest') {
                continue;
            }
            $recognized = Money::add($recognized, $row['original_amount']);
            $claimId = (int) ($row['claim_id'] ?? 0);
            if ($claimId > 0 && ! isset($paidClaims[$claimId])) {
                $paid = Money::add($paid, $row['claim_paid_amount'] ?? $row['paid_amount']);
                $paidClaims[$claimId] = true;
            }
            if (($row['classification'] ?? '') === ExpenseClassification::Asset->value) {
                $asset = Money::add($asset, $row['original_amount']);
            } else {
                $operating = Money::add($operating, $row['original_amount']);
            }
        }
        $interest = $excludeFundInterest ? '0.00' : (string) ($board['summary']['accrued_interest'] ?? '0.00');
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
                'accrued_interest' => $interest,
                'center_expenses' => $centerExpenses,
                'total_expenses' => $excludeFundInterest ? $centerExpenses : Money::add($centerExpenses, $interest),
                'recognized_expenses' => $recognized,
                'paid_amount' => $paid,
            ],
            'categories' => $this->expenseReports->categoryOptions(),
        ];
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

        return [
            'title' => 'Financial Reports Overview',
            'columns' => ['Metric', 'Amount (₹)'],
            'rows' => [
                ['Total Income', $summary['total_income']],
                ['Center Expenses', $summary['center_expenses'] ?? $summary['recognized_expenses']],
                ['Finance Cost', $summary['finance_cost'] ?? $summary['accrued_interest']],
                ['Net Profit / Loss', $summary['net_profit_loss']],
                ['Total Paid Expenses', $summary['total_paid_expenses']],
                ['Available Budget ('.$board['balance_label'].')', $summary['available_budget']],
                ['Outstanding Company Fund ('.$board['balance_label'].')', $summary['outstanding_company_fund']],
                ['Balance Outstanding', $summary['balance_outstanding']],
                ['Monthly Interest', $summary['monthly_interest']],
            ],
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
        $paid = $this->paidTotal($centerId, $window['from'], $window['to'] ?: $asOf);
        $income = Money::decimal($overview['total_income']);
        $recognized = Money::decimal($overview['total_expenses']);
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
        $centerExpenses = Money::add(Money::decimal($overview['asset_expenses']), Money::decimal($overview['operating_expenses']));
        $totalExpenses = Money::add($centerExpenses, $accrued);
        $net = Money::sub($income, $totalExpenses);
        $record = CenterBudget::query()->where('center_id', $centerId)->first();

        return [
            'center_id' => $centerId,
            'center_name' => Center::query()->whereKey($centerId)->value('name'),
            'total_income' => $income,
            'recognized_expenses' => $recognized,
            'asset_expenses' => Money::decimal($overview['asset_expenses']),
            'operating_expenses' => Money::decimal($overview['operating_expenses']),
            'center_expenses' => Money::add(Money::decimal($overview['asset_expenses']), Money::decimal($overview['operating_expenses'])),
            'accrued_interest' => $accrued,
            'finance_cost' => $accrued,
            'total_expenses' => $totalExpenses,
            'net_profit_loss' => $net,
            'is_profit' => Money::compare($net, '0.00') > 0,
            'is_loss' => Money::compare($net, '0.00') < 0,
            'total_paid_expenses' => $paid,
            'available_budget' => $current['actual_available_budget'] ?? $current['available_budget'],
            'company_fund_received' => $current['total_company_fund_credited'],
            'income_received' => $current['total_income_received'],
            'paid_expenses' => $paid,
            'fund_returned' => $current['total_withdrawal_to_company'],
            'outstanding_company_fund' => $current['outstanding_company_principal'],
            'balance_outstanding' => $current['balance_outstanding'] ?? Money::add($current['outstanding_company_principal'], $current['outstanding_accrued_interest']),
            'monthly_interest' => $current['current_monthly_interest'],
            'total_accrued_interest' => $current['total_accrued_interest'],
            'opening_status' => $record?->opening_status ?? 'unverified',
            'activated' => (bool) $current['activated'],
            'as_of' => $today,
            'includes_accrued_interest' => true,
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
            'finance_cost', 'total_expenses', 'net_profit_loss', 'total_paid_expenses', 'available_budget', 'company_fund_received',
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
        $summary['is_profit'] = Money::compare($summary['net_profit_loss'], '0.00') > 0;
        $summary['is_loss'] = Money::compare($summary['net_profit_loss'], '0.00') < 0;

        return $summary;
    }

    private function paidTotal(int $centerId, ?string $from, ?string $to): string
    {
        $total = '0.00';
        foreach ($this->paidRowsForCenter($centerId, $from, $to, null) as $row) {
            $total = Money::add($total, $row['paid_amount']);
        }

        return $total;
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
        $payments = ExpensePayment::query()
            ->with(['claim.vendor', 'claim.employee', 'claim.items'])
            ->where('center_id', $centerId)
            ->when($from, fn ($q) => $q->whereDate('paid_on', '>=', $from))
            ->when($to, fn ($q) => $q->whereDate('paid_on', '<=', $to))
            ->orderByDesc('paid_on')
            ->get();
        foreach ($payments as $payment) {
            $claim = $payment->claim;
            if (! $claim instanceof ExpenseClaim || $claim->status !== ExpenseClaimStatus::Approved) {
                continue;
            }
            $class = $this->classification($claim);
            if ($classification !== null && $class !== $classification) {
                continue;
            }
            $paidClaimIds[$claim->id] = true;
            $rows[] = $this->paidRow($claim, Money::decimal($payment->amount), $payment->paid_on?->toDateString(), (string) $payment->payment_mode, $payment->reference_number);
        }

        $walletClaims = ExpenseClaim::query()
            ->with(['vendor', 'employee', 'items', 'payment'])
            ->where('center_id', $centerId)
            ->where('status', ExpenseClaimStatus::Approved)
            ->where('payment_status', ExpensePaymentStatus::SettledViaWallet)
            ->whereDoesntHave('payment')
            ->get();
        foreach ($walletClaims as $claim) {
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
            $class = $this->classification($claim);
            if ($classification !== null && $class !== $classification) {
                continue;
            }
            $paidClaimIds[$claim->id] = true;
            $rows[] = $this->paidRow($claim, Money::decimal($claim->total_amount), $paidOn, 'wallet', null);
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
            if (isset($paidClaimIds[$claim->id])) {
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
            $class = $this->classification($claim);
            if ($classification !== null && $class !== $classification) {
                continue;
            }
            $rows[] = $this->paidRow($claim, Money::decimal($claim->total_amount), $paidOn, null, null);
        }

        return $rows;
    }

    /**
     * @return array<string, mixed>
     */
    private function paidRow(ExpenseClaim $claim, string $amount, ?string $paidOn, ?string $mode, ?string $reference): array
    {
        $item = $claim->items->first();

        return [
            'claim_id' => $claim->id,
            'claim_number' => $claim->claim_number,
            'title' => (string) ($item?->description ?: $claim->claim_number),
            'classification' => $this->classification($claim),
            'category' => (string) ($item?->getRawOriginal('type') ?? ''),
            'party' => $claim->vendor?->name ?: ($claim->employee?->name ?: '—'),
            'paid_on' => $paidOn,
            'paid_amount' => $amount,
            'payment_mode' => $mode ?: '—',
            'reference' => BudgetPaymentReference::display($reference, $mode),
        ];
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
        $dateBasis = ($filters['date_basis'] ?? 'expense_date') === 'payment_date' ? 'payment_date' : 'expense_date';
        $from = $filters['from'] ?? $board['from'];
        $to = $filters['to'] ?? $board['to'];
        $type = (string) ($filters['expense_type'] ?? 'all');
        $status = (string) ($filters['payment_status'] ?? '');
        $category = (string) ($filters['category'] ?? '');
        $search = trim((string) ($filters['search'] ?? ''));
        $expenseId = trim((string) ($filters['expense_id'] ?? ''));
        $reference = trim((string) ($filters['reference'] ?? ''));
        $party = trim((string) ($filters['party'] ?? ''));
        $mode = trim((string) ($filters['payment_mode'] ?? ''));
        $sort = (string) ($filters['sort'] ?? 'latest');

        $rows = [];
        if ($type !== 'interest') {
            $items = ExpenseItem::query()
                ->with(['claim.vendor', 'claim.employee', 'claim.payment'])
                ->whereHas('claim', function ($claim) use ($centerIds, $status): void {
                    $claim->whereIn('center_id', $centerIds === [] ? [-1] : $centerIds)
                        ->where('status', ExpenseClaimStatus::Approved)
                        ->whereNot('status', ExpenseClaimStatus::Rejected);
                    if ($status === 'paid') {
                        $claim->whereIn('payment_status', [ExpensePaymentStatus::Paid, ExpensePaymentStatus::SettledViaWallet]);
                    } elseif ($status === 'unpaid') {
                        $claim->where('payment_status', ExpensePaymentStatus::Unpaid);
                    }
                })
                ->when($category !== '', fn ($q) => $q->where('type', $category))
                ->when($dateBasis === 'expense_date' && $from, fn ($q) => $q->whereDate('expense_date', '>=', $from))
                ->when($dateBasis === 'expense_date' && $to, fn ($q) => $q->whereDate('expense_date', '<=', $to))
                ->get();
            foreach ($items as $item) {
                $claim = $item->claim;
                if (! $claim instanceof ExpenseClaim) {
                    continue;
                }
                $class = $this->classification($claim, $item);
                if ($type === 'asset' && $class !== ExpenseClassification::Asset->value) {
                    continue;
                }
                if ($type === 'operating' && $class !== ExpenseClassification::Operating->value) {
                    continue;
                }
                $paidAmount = $this->claimPaidAmount($claim);
                $original = Money::decimal($item->amount);
                $outstanding = Money::sub(Money::decimal($claim->total_amount), $paidAmount);
                if (Money::compare($outstanding, '0.00') < 0) {
                    $outstanding = '0.00';
                }
                $partial = Money::isPositive($paidAmount) && Money::compare($paidAmount, Money::decimal($claim->total_amount)) < 0;
                if ($status === 'partially_paid' && ! $partial) {
                    continue;
                }
                if ($status === 'paid' && $partial) {
                    continue;
                }
                $paymentDate = $claim->payment?->paid_on?->toDateString()
                    ?? $claim->actual_paid_date?->toDateString()
                    ?? $claim->wallet_settled_at?->toDateString();
                if ($dateBasis === 'payment_date') {
                    if ($paymentDate === null) {
                        continue;
                    }
                    if ($from && $paymentDate < $from) {
                        continue;
                    }
                    if ($to && $paymentDate > $to) {
                        continue;
                    }
                }
                $partyName = $claim->vendor?->name ?: ($claim->employee?->name ?: '—');
                $paymentMode = $claim->payment?->payment_mode ?: ($claim->payment_status === ExpensePaymentStatus::SettledViaWallet ? 'wallet' : null);
                $txn = $claim->payment?->reference_number;
                if ($search !== '' && ! str_contains(strtolower((string) $item->description), strtolower($search))) {
                    continue;
                }
                if ($expenseId !== '' && ! str_contains(strtolower((string) $claim->claim_number), strtolower($expenseId)) && (string) $claim->id !== $expenseId) {
                    continue;
                }
                if ($reference !== '' && ! str_contains(strtolower((string) $txn), strtolower($reference))) {
                    continue;
                }
                if ($party !== '' && ! str_contains(strtolower($partyName), strtolower($party))) {
                    continue;
                }
                if ($mode !== '' && strtolower((string) $paymentMode) !== strtolower($mode)) {
                    continue;
                }
                $unpaid = $claim->payment_status === ExpensePaymentStatus::Unpaid;
                $rows[] = [
                    'entry_type' => 'expense',
                    'claim_id' => $claim->id,
                    'expense_id' => $claim->claim_number,
                    'expense_date' => $item->expense_date?->toDateString(),
                    'title' => (string) $item->description,
                    'expense_type' => $class,
                    'classification' => $class,
                    'category' => (string) $item->getRawOriginal('type'),
                    'party' => $partyName,
                    'original_amount' => $original,
                    'paid_amount' => $unpaid ? '0.00' : $paidAmount,
                    'claim_paid_amount' => $unpaid ? '0.00' : $paidAmount,
                    'outstanding_amount' => $unpaid ? Money::decimal($claim->total_amount) : $outstanding,
                    'payment_status' => $partial ? 'Partially Paid' : ($unpaid ? 'Unpaid' : $claim->paymentStatusLabel()),
                    'payment_date' => $unpaid ? null : $paymentDate,
                    'payment_mode' => $unpaid ? null : $paymentMode,
                    'reference' => $unpaid ? null : BudgetPaymentReference::display($txn, $paymentMode),
                    'sort_date' => $dateBasis === 'payment_date' ? ($paymentDate ?? '') : ($item->expense_date?->toDateString() ?? ''),
                    'sort_amount' => $original,
                ];
            }
        }

        if (! empty($filters['exclude_fund_interest'])) {
            $type = $type === 'interest' ? 'all' : $type;
        }
        if (($type === 'all' || $type === 'interest') && empty($filters['exclude_fund_interest'])) {
            $interest = (string) ($board['summary']['accrued_interest'] ?? '0.00');
            if (Money::isPositive($interest) || $type === 'interest') {
                $rows[] = [
                    'entry_type' => 'interest',
                    'claim_id' => null,
                    'expense_id' => 'INTEREST',
                    'expense_date' => $board['as_of'],
                    'title' => 'Accrued Interest',
                    'expense_type' => 'interest',
                    'classification' => 'interest',
                    'category' => 'interest',
                    'party' => 'Company Fund',
                    'original_amount' => $interest,
                    'paid_amount' => '0.00',
                    'outstanding_amount' => $interest,
                    'payment_date' => null,
                    'payment_mode' => null,
                    'reference' => null,
                    'payment_status' => 'Accrued',
                    'period' => trim(($board['from'] ?? 'start').' to '.($board['to'] ?? $board['as_of'])),
                    'sort_date' => (string) $board['as_of'],
                    'sort_amount' => $interest,
                ];
            }
        }

        usort($rows, function (array $a, array $b) use ($sort): int {
            return match ($sort) {
                'oldest' => [$a['sort_date'], $a['expense_id']] <=> [$b['sort_date'], $b['expense_id']],
                'highest' => Money::compare($b['sort_amount'], $a['sort_amount']),
                'lowest' => Money::compare($a['sort_amount'], $b['sort_amount']),
                default => [$b['sort_date'], $b['expense_id']] <=> [$a['sort_date'], $a['expense_id']],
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
