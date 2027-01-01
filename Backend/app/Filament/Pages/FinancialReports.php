<?php

namespace App\Filament\Pages;

use App\Filament\Support\AdminModuleTabs;
use App\Models\Center;
use App\Models\User;
use App\Services\Budget\CenterBudgetAccess;
use App\Services\Expenses\ExpenseFinancialReportService;
use App\Services\Finance\CenterFinancialReportService;
use App\Support\CenterFinancialPeriod;
use BackedEnum;
use Filament\Navigation\NavigationItem;
use Filament\Support\Icons\Heroicon;

class FinancialReports extends CenterBudgetManagement
{
    protected static ?string $slug = 'financial-reports';

    protected static ?string $title = 'Financial Reports';

    protected static ?string $navigationLabel = 'Financial Reports';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentChartBar;

    protected static ?int $navigationSort = 1;

    protected string $view = 'filament.pages.financial-reports';

    public string $tab = 'overview';

    public string $period = 'financial_year';

    public string $periodFrom = '';

    public string $periodTo = '';

    public string $expenseFrom = '';

    public string $expenseTo = '';

    public string $expenseType = '';

    public string $paymentStatus = '';

    public string $category = '';

    public string $dateBasis = 'expense_date';

    public string $sort = 'latest';

    public string $search = '';

    public string $expenseId = '';

    public string $expenseReference = '';

    public string $party = '';

    public string $expensePaymentMode = '';

    public int $page = 1;

    public int $perPage = 25;

    public string $ledgerFrom = '';

    public string $ledgerTo = '';

    public string $ledgerFundReference = '';

    public string $ledgerFundStatus = '';

    public mixed $fundDetailId = null;

    /** @var array<string, mixed> */
    public array $fundDetail = [];

    public mixed $interestBreakdownId = null;

    /** @var array<string, mixed> */
    public array $interestBreakdown = [];

    public function mount(): void
    {
        parent::mount();

        $requested = (string) request()->query('tab', request()->query('section', 'overview'));
        $this->tab = match ($requested) {
            'ledger', 'budget' => 'ledger',
            'expenses', 'expense', 'interest' => 'expenses',
            default => 'overview',
        };
        if (request()->boolean('ledger') || request()->boolean('paid') || request()->filled('report')) {
            $this->tab = 'expenses';
        }

        $this->period = (string) request()->query('period', $this->period);
        $this->periodFrom = (string) request()->query('from', $this->periodFrom);
        $this->periodTo = (string) request()->query('to', $this->periodTo);
        $this->syncExpensePeriod();
        if (request()->filled('from')) {
            $this->expenseFrom = (string) request()->query('from');
        }
        if (request()->filled('to')) {
            $this->expenseTo = (string) request()->query('to');
        }

        $report = (string) request()->query('report', '');
        $expenseType = (string) request()->query('expense_type', '');
        if ($expenseType !== '') {
            $this->expenseType = $expenseType;
        } elseif ($report === 'asset_expenses') {
            $this->expenseType = 'asset';
        } elseif ($report === 'operating_expenses') {
            $this->expenseType = 'operating';
        } elseif ($report === 'interest') {
            $this->tab = 'ledger';
            $this->expenseType = '';
        }

        $this->applyAssignedCenterScope();
    }

    public static function shouldRegisterNavigation(): bool
    {
        return static::canAccess();
    }

    public static function getNavigationGroup(): ?string
    {
        return 'Finance Management';
    }

    /**
     * @return array<NavigationItem>
     */
    public static function getNavigationItems(): array
    {
        return [
            NavigationItem::make(static::getNavigationLabel())
                ->group(static::getNavigationGroup())
                ->icon(static::getNavigationIcon())
                ->sort(static::getNavigationSort())
                ->isActiveWhen(fn (): bool => AdminModuleTabs::requestMatches([
                    'admin/financial-reports',
                    'admin/center-budget',
                    'admin/expense-financial-reports',
                ]))
                ->url(static::getNavigationUrl()),
        ];
    }

    public function updatedPeriod(): void
    {
        $this->syncExpensePeriod();
    }

    public function updatedPeriodFrom(): void
    {
        if ($this->period === 'custom') {
            $this->syncExpensePeriod();
        }
    }

    public function updatedPeriodTo(): void
    {
        if ($this->period === 'custom') {
            $this->syncExpensePeriod();
        }
    }

    public function updatedCenterId(mixed $value): void
    {
        $this->assertAssignedCenter($this->intOrNull($value));
        parent::updatedCenterId($value);
        $this->page = 1;
    }

    /**
     * @return array<string, mixed>
     */
    public function board(): array
    {
        $board = parent::board();
        $user = auth()->user();
        if (! $user instanceof User) {
            $board['report'] = ['summary' => [], 'from' => null, 'to' => null];

            return $board;
        }

        $this->assertAssignedCenter($this->intOrNull($this->centerId));
        if ($user->isCenterCoordinator()) {
            $assignedIds = app(CenterBudgetAccess::class)->centerIds($user);
            $board['dashboard']['centers'] = Center::query()
                ->whereIn('id', $assignedIds === [] ? [-1] : $assignedIds)
                ->orderBy('name')
                ->get(['id', 'name']);
            $board['all_centers_label'] = 'All assigned centers';
            $board['dashboard']['actions'] = $this->readOnlyReportActions($board['dashboard']['actions'] ?? []);
        }

        $window = $this->periodWindow();
        $report = app(CenterFinancialReportService::class)->board(
            $user,
            $this->intOrNull($this->centerId),
            $this->period,
            $window['from'],
            $window['to'],
        );
        $board['report'] = $report;
        $centerId = $this->intOrNull($this->centerId) ?? ($board['dashboard']['selected_center_id'] ?? null);
        if ($centerId) {
            $board['paid_expenses'] = app(\App\Services\Budget\CenterBudgetService::class)->paidExpenseDetail(
                $user,
                (int) $centerId,
                $window['from'],
                $window['to'],
            );
            $board['period_incomes'] = array_values(array_filter(
                $board['incomes'] ?? [],
                function (array $row) use ($window): bool {
                    $date = (string) ($row['income_date'] ?? $row['received_on'] ?? '');
                    if ($date === '') {
                        return true;
                    }
                    if ($window['from'] !== null && $date < $window['from']) {
                        return false;
                    }
                    if ($window['to'] !== null && $date > $window['to']) {
                        return false;
                    }

                    return true;
                },
            ));
        } else {
            $board['period_incomes'] = $board['incomes'] ?? [];
        }

        if ($centerId) {
            $board['ledger'] = app(\App\Services\Budget\CenterBudgetService::class)->unifiedLedger($user, (int) $centerId, [
                'from' => $this->ledgerFrom !== '' ? $this->ledgerFrom : null,
                'to' => $this->ledgerTo !== '' ? $this->ledgerTo : null,
                'transaction_type' => $this->ledgerType !== '' ? $this->ledgerType : null,
                'fund_reference' => $this->ledgerFundReference !== '' ? $this->ledgerFundReference : ($this->ledgerReference !== '' ? $this->ledgerReference : null),
                'fund_status' => $this->ledgerFundStatus !== '' ? $this->ledgerFundStatus : null,
                'review_status' => $this->reviewStatus !== '' ? $this->reviewStatus : null,
            ]);
        }

        return $board;
    }

    public function closePopup(): void
    {
        parent::closePopup();
        $this->fundDetail = [];
        $this->fundDetailId = null;
        $this->interestBreakdown = [];
        $this->interestBreakdownId = null;
    }

    public function openTransactionMenu(): void
    {
        $this->assertFinancialReportsWritable();
        parent::openTransactionMenu();
    }

    public function openTransaction(string $type): void
    {
        $this->assertFinancialReportsWritable();
        parent::openTransaction($type);
    }

    public function openFundRaiseForm(): void
    {
        $this->assertFinancialReportsWritable();
        parent::openFundRaiseForm();
    }

    public function openCreditForm(): void
    {
        $this->assertFinancialReportsWritable();
        parent::openCreditForm();
    }

    public function openIncomeForm(): void
    {
        $this->assertFinancialReportsWritable();
        parent::openIncomeForm();
    }

    public function agreeCredit(): void
    {
        $this->assertFinancialReportsWritable();
        parent::agreeCredit();
    }

    public function disagreeCredit(): void
    {
        $this->assertFinancialReportsWritable();
        parent::disagreeCredit();
    }

    public function agreeReturn(): void
    {
        $this->assertFinancialReportsWritable();
        parent::agreeReturn();
    }

    public function disagreeReturn(): void
    {
        $this->assertFinancialReportsWritable();
        parent::disagreeReturn();
    }

    public function creditFund(): void
    {
        $this->assertFinancialReportsWritable();
        parent::creditFund();
    }

    public function addIncome(): void
    {
        $this->assertFinancialReportsWritable();
        parent::addIncome();
    }

    public function requestWithdrawal(): void
    {
        $this->assertFinancialReportsWritable();
        parent::requestWithdrawal();
    }

    public function executeWithdrawal(): void
    {
        $this->assertFinancialReportsWritable();
        parent::executeWithdrawal();
    }

    public function approveWithdrawal(): void
    {
        $this->assertFinancialReportsWritable();
        parent::approveWithdrawal();
    }

    public function rejectWithdrawal(): void
    {
        $this->assertFinancialReportsWritable();
        parent::rejectWithdrawal();
    }

    public function requestFund(): void
    {
        $this->assertFinancialReportsWritable();
        parent::requestFund();
    }

    public function coordinatorSubmit(): void
    {
        $this->assertFinancialReportsWritable();
        parent::coordinatorSubmit();
    }

    public function coordinatorReturn(): void
    {
        $this->assertFinancialReportsWritable();
        parent::coordinatorReturn();
    }

    public function coordinatorReject(): void
    {
        $this->assertFinancialReportsWritable();
        parent::coordinatorReject();
    }

    public function directorApprove(): void
    {
        $this->assertFinancialReportsWritable();
        parent::directorApprove();
    }

    public function directorReject(): void
    {
        $this->assertFinancialReportsWritable();
        parent::directorReject();
    }

    public function authorizeDirectFund(): void
    {
        $this->assertFinancialReportsWritable();
        parent::authorizeDirectFund();
    }

    public function openFundDetails(string $fundId): void
    {
        $centerId = $this->intOrNull($this->centerId);
        if ($centerId === null) {
            return;
        }
        $this->assertAssignedCenter($centerId);
        $this->closeModals();
        $this->fundDetailId = $fundId;
        $this->popup = 'fund';
        try {
            $this->fundDetail = app(\App\Services\Budget\CenterBudgetService::class)->fundLedgerDetail($this->actor(), $centerId, $fundId);
        } catch (\Illuminate\Validation\ValidationException $exception) {
            $this->fundDetail = ['error' => collect($exception->errors())->flatten()->first()];
        }
    }

    public function openInterestBreakdown(int $returnId): void
    {
        $this->closeModals();
        $this->interestBreakdownId = $returnId;
        $this->popup = 'interest_breakdown';
        try {
            $this->interestBreakdown = app(\App\Services\Budget\CenterBudgetService::class)->interestReturnBreakdown($this->actor(), $returnId);
        } catch (\Illuminate\Validation\ValidationException $exception) {
            $this->interestBreakdown = ['error' => collect($exception->errors())->flatten()->first()];
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException) {
            $this->interestBreakdown = ['error' => 'The selected interest return could not be found.'];
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function ledgerExportQuery(): array
    {
        return array_filter([
            'center_id' => $this->intOrNull($this->centerId),
            'from' => $this->ledgerFrom !== '' ? $this->ledgerFrom : null,
            'to' => $this->ledgerTo !== '' ? $this->ledgerTo : null,
            'transaction_type' => $this->ledgerType !== '' ? $this->ledgerType : null,
            'fund_reference' => $this->ledgerFundReference !== '' ? $this->ledgerFundReference : null,
            'fund_status' => $this->ledgerFundStatus !== '' ? $this->ledgerFundStatus : null,
            'review_status' => $this->reviewStatus !== '' ? $this->reviewStatus : null,
            'unified' => 1,
        ], fn ($value) => $value !== null && $value !== '');
    }

    public function openExpenseLedger(string $expenseType = ''): void
    {
        $this->closePopup();
        $this->tab = 'expenses';
        $this->expenseType = $expenseType;
        $this->page = 1;
        $this->syncExpensePeriod();
    }

    public function applyFilters(): void
    {
        $this->page = 1;
    }

    public function resetFilters(): void
    {
        $this->expenseType = '';
        $this->paymentStatus = '';
        $this->category = '';
        $this->dateBasis = 'expense_date';
        $this->sort = 'latest';
        $this->search = '';
        $this->expenseId = '';
        $this->expenseReference = '';
        $this->party = '';
        $this->expensePaymentMode = '';
        $this->page = 1;
        $this->syncExpensePeriod();
    }

    public function goToPage(int $page): void
    {
        $this->page = max(1, $page);
    }

    /**
     * @return array<string, string>
     */
    public function categoryOptions(): array
    {
        $options = app(ExpenseFinancialReportService::class)->categoryOptions();

        return array_filter(
            $options,
            fn (string $label, string $code): bool => ! str_contains(strtolower($code.' '.$label), 'interest'),
            ARRAY_FILTER_USE_BOTH,
        );
    }

    public function exportUrl(string $format = 'pdf'): string
    {
        $window = $this->periodWindow();
        $report = $this->expenseType === 'asset' ? 'asset' : ($this->expenseType === 'operating' ? 'operating' : 'ledger');

        $route = $format === 'xlsx' ? 'admin.financial-reports.xlsx' : 'admin.financial-reports.pdf';

        return route($route, array_filter([
            'report' => $report,
            'exclude_fund_interest' => 1,
            'center_id' => $this->intOrNull($this->centerId),
            'period' => $this->period,
            'from' => $this->expenseFrom !== '' ? $this->expenseFrom : $window['from'],
            'to' => $this->expenseTo !== '' ? $this->expenseTo : $window['to'],
            'payment_status' => $this->paymentStatus !== '' ? $this->paymentStatus : null,
            'category' => $this->category !== '' ? $this->category : null,
            'search' => $this->search !== '' ? $this->search : null,
            'expense_id' => $this->expenseId !== '' ? $this->expenseId : null,
            'reference' => $this->expenseReference !== '' ? $this->expenseReference : null,
            'party' => $this->party !== '' ? $this->party : null,
            'payment_mode' => $this->expensePaymentMode !== '' ? $this->expensePaymentMode : null,
            'sort' => $this->sort,
            'date_basis' => $this->dateBasis,
        ], fn ($value) => $value !== null && $value !== ''));
    }

    /**
     * @return array<string, mixed>
     */
    public function ledgerBreakdownData(): array
    {
        $user = auth()->user();
        if (! $user instanceof User) {
            return ['rows' => [], 'breakdown' => [], 'page' => 1, 'pages' => 1, 'total_rows' => 0];
        }
        $window = $this->periodWindow();

        return app(CenterFinancialReportService::class)->ledger($user, [
            'center_id' => $this->intOrNull($this->centerId),
            'period' => $this->period,
            'from' => $this->expenseFrom !== '' ? $this->expenseFrom : $window['from'],
            'to' => $this->expenseTo !== '' ? $this->expenseTo : $window['to'],
            'expense_type' => in_array($this->expenseType, ['asset', 'operating'], true) ? $this->expenseType : 'all',
            'exclude_fund_interest' => true,
            'payment_status' => $this->paymentStatus,
            'category' => $this->category,
            'search' => $this->search,
            'expense_id' => $this->expenseId,
            'reference' => $this->expenseReference,
            'party' => $this->party,
            'payment_mode' => $this->expensePaymentMode,
            'sort' => $this->sort,
            'date_basis' => $this->dateBasis,
            'page' => $this->page,
            'per_page' => $this->perPage,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function reportData(): array
    {
        $ledger = $this->ledgerBreakdownData();
        $inr = app(CenterFinancialReportService::class);
        $rows = [];
        $claimIds = [];
        $grand = '0.00';
        foreach ($ledger['all_rows'] ?? $ledger['rows'] ?? [] as $row) {
            $grand = \App\Support\Money::add($grand, $row['paid_amount'] ?? '0.00');
        }
        foreach ($ledger['rows'] ?? [] as $row) {
            $rows[] = [
                $row['payment_reference'] ?? '—',
                $inr->displayDate($row['expense_date'] ?? null),
                $row['description'] ?? $row['title'] ?? '',
                $row['expense_type_label'] ?? $row['expense_type'] ?? '',
                $row['category_label'] ?? $row['category'] ?? '',
                $row['party'] ?? '',
                $inr->inr($row['paid_amount'] ?? '0.00'),
                $inr->displayDate($row['payment_date'] ?? null),
                $row['payment_mode_label'] ?? $row['payment_mode'] ?? '—',
                $row['payment_status'] ?? 'Paid',
            ];
            $claimIds[] = ! empty($row['claim_id']) ? (string) $row['claim_id'] : '';
        }

        return [
            'title' => 'Expense Ledger',
            'columns' => ['Payment ID', 'Expense Date', 'Particulars', 'Type', 'Category', 'Vendor', 'Amount', 'Payment Date', 'Payment Mode', 'Payment Status'],
            'rows' => $rows,
            'claim_ids' => $claimIds,
            'totals' => ['', '', '', '', '', 'Grand Total', $inr->inr($grand), '', '', ''],
            'summary' => [
                'total_expenses' => $ledger['breakdown']['total_expenses'] ?? '0.00',
                'paid_amount' => $ledger['breakdown']['paid_amount'] ?? '0.00',
                'pending_payment' => '0.00',
                'item_count' => $ledger['total_rows'] ?? 0,
            ],
            'page' => $ledger['page'] ?? 1,
            'pages' => $ledger['pages'] ?? 1,
            'total_rows' => $ledger['total_rows'] ?? 0,
            'from' => $ledger['from'] ?? $this->expenseFrom,
            'to' => $ledger['to'] ?? $this->expenseTo,
        ];
    }

    /**
     * @return array{period: string, from: ?string, to: ?string}
     */
    public function periodWindow(): array
    {
        $window = CenterFinancialPeriod::resolve(
            $this->period,
            $this->periodFrom !== '' ? $this->periodFrom : null,
            $this->periodTo !== '' ? $this->periodTo : null,
        );

        return [
            'period' => $window['period'],
            'from' => $window['from'],
            'to' => $window['to'],
        ];
    }

    private function syncExpensePeriod(): void
    {
        $window = $this->periodWindow();
        $this->expenseFrom = (string) ($window['from'] ?? '');
        $this->expenseTo = (string) ($window['to'] ?? '');
        $this->page = 1;
    }

    private function applyAssignedCenterScope(): void
    {
        $user = auth()->user();
        if (! $user instanceof User) {
            return;
        }

        $centers = app(CenterBudgetAccess::class)->centerIds($user);
        $queryCenter = request()->integer('center_id');
        if ($queryCenter > 0) {
            abort_unless(in_array($queryCenter, $centers, true), 403);
            $this->centerId = $queryCenter;

            return;
        }

        if (! $user->isCenterCoordinator()) {
            return;
        }

        $this->centerId = count($centers) === 1 ? $centers[0] : null;
    }

    private function assertAssignedCenter(?int $centerId): void
    {
        if ($centerId === null) {
            return;
        }

        $user = auth()->user();
        abort_unless(
            $user instanceof User && in_array($centerId, app(CenterBudgetAccess::class)->centerIds($user), true),
            403,
        );
    }

    private function assertFinancialReportsWritable(): void
    {
        abort_if(auth()->user()?->isCenterCoordinator() === true, 403);
    }

    /**
     * @param  array<string, mixed>  $actions
     * @return array<string, mixed>
     */
    private function readOnlyReportActions(array $actions): array
    {
        foreach ([
            'request_fund',
            'initiate_fund_raise_request',
            'review_fund_request',
            'approve_fund_request',
            'credit_approved_fund',
            'authorize_direct_fund',
            'acknowledge_fund_credit',
            'acknowledge_fund_return',
            'add_income',
            'withdraw_budget',
            'execute_withdrawal',
        ] as $action) {
            $actions[$action] = false;
        }

        return $actions;
    }
}
