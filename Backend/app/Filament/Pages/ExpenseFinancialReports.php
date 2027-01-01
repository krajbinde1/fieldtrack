<?php

namespace App\Filament\Pages;

use App\Models\Center;
use App\Models\User;
use App\Models\Vendor;
use App\Services\Expenses\ExpenseFinancialReportService;
use App\Services\OrganizationAccessService;
use Illuminate\Support\Collection;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

class ExpenseFinancialReports extends Page
{
    protected static ?string $slug = 'expense-financial-reports';

    protected static ?string $navigationLabel = 'Expense Financial Reports';

    protected static ?string $title = 'Expense Financial Reports';

    protected static ?int $navigationSort = 2;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentChartBar;

    protected string $view = 'filament.pages.expense-financial-reports';

    public string $report = 'item_wise';

    public ?int $schemeId = null;

    public ?int $centerId = null;

    public ?int $vendorId = null;

    public string $from = '';

    public string $to = '';

    public string $paymentStatus = '';

    public string $category = '';

    public string $asOf = '';

    public string $interestStatus = '';

    public string $incomeFrom = '';

    public string $incomeTo = '';

    public int $page = 1;

    public int $perPage = 25;

    public bool $paidBreakdown = false;

    public bool $ledgerBreakdown = false;

    public string $expenseType = '';

    public string $sort = 'latest';

    public string $search = '';

    public string $expenseId = '';

    public string $reference = '';

    public string $dateBasis = 'expense_date';

    public string $period = '';

    public string $paymentMode = '';

    public string $party = '';

    public function mount(): void
    {
        $query = request()->query();
        $report = (string) ($query['report'] ?? '');
        $expenseType = match ($report) {
            'asset_expenses' => 'asset',
            'operating_expenses' => 'operating',
            'interest' => 'interest',
            default => (string) ($query['expense_type'] ?? ''),
        };
        $this->redirect(FinancialReports::getUrl(array_filter([
            'tab' => 'expenses',
            'center_id' => $query['center_id'] ?? null,
            'period' => $query['period'] ?? null,
            'from' => $query['from'] ?? null,
            'to' => $query['to'] ?? null,
            'expense_type' => $expenseType !== '' ? $expenseType : null,
        ], fn ($value) => $value !== null && $value !== '')), navigate: false);
    }

    public function applyFilters(): void
    {
        $this->page = 1;
    }

    public function resetFilters(): void
    {
        $this->report = 'item_wise';
        $this->schemeId = null;
        $this->centerId = null;
        $this->vendorId = null;
        $this->from = '';
        $this->to = '';
        $this->paymentStatus = '';
        $this->category = '';
        $this->asOf = '';
        $this->interestStatus = '';
        $this->incomeFrom = '';
        $this->incomeTo = '';
        $this->expenseType = '';
        $this->sort = 'latest';
        $this->search = '';
        $this->expenseId = '';
        $this->reference = '';
        $this->dateBasis = 'expense_date';
        $this->paymentMode = '';
        $this->party = '';
        $this->page = 1;
    }

    public function goToPage(int $page): void
    {
        $this->page = max(1, $page);
    }

    public function exportUrl(string $format): string
    {
        if (in_array($format, ['pdf', 'xlsx'], true) && ($this->paidBreakdown || $this->ledgerBreakdown)) {
            $report = $this->paidBreakdown
                ? ($this->report === 'asset_expenses' ? 'paid_asset' : ($this->report === 'operating_expenses' ? 'paid_operating' : 'paid'))
                : ($this->expenseType === 'asset' ? 'asset' : ($this->expenseType === 'operating' ? 'operating' : ($this->expenseType === 'interest' ? 'interest_ledger' : 'ledger')));
            if ($format === 'xlsx' && $this->ledgerBreakdown) {
                return route('admin.financial-reports.xlsx', array_filter([
                    'report' => $report,
                    'center_id' => $this->centerId,
                    'period' => $this->period !== '' ? $this->period : null,
                    'from' => $this->from !== '' ? $this->from : null,
                    'to' => $this->to !== '' ? $this->to : null,
                    'payment_status' => $this->paymentStatus !== '' ? $this->paymentStatus : null,
                    'category' => $this->category !== '' ? $this->category : null,
                    'search' => $this->search !== '' ? $this->search : null,
                    'expense_id' => $this->expenseId !== '' ? $this->expenseId : null,
                    'reference' => $this->reference !== '' ? $this->reference : null,
                    'party' => $this->party !== '' ? $this->party : null,
                    'payment_mode' => $this->paymentMode !== '' ? $this->paymentMode : null,
                    'sort' => $this->sort,
                    'date_basis' => $this->dateBasis,
                ], fn ($value) => $value !== null && $value !== ''));
            }
            if ($format === 'xlsx') {
                return route('admin.expense-financial.report.xlsx', array_filter([
                    'report' => $this->report,
                    'scheme_id' => $this->schemeId,
                    'center_id' => $this->centerId,
                    'vendor_id' => $this->vendorId,
                    'from' => $this->from !== '' ? $this->from : null,
                    'to' => $this->to !== '' ? $this->to : null,
                    'payment_status' => $this->paymentStatus !== '' ? $this->paymentStatus : null,
                    'category' => $this->category !== '' ? $this->category : null,
                ], fn ($value) => $value !== null && $value !== ''));
            }

            return route('admin.financial-reports.pdf', array_filter([
                'report' => $report,
                'center_id' => $this->centerId,
                'period' => $this->period !== '' ? $this->period : null,
                'from' => $this->from !== '' ? $this->from : null,
                'to' => $this->to !== '' ? $this->to : null,
                'payment_status' => $this->paymentStatus !== '' ? $this->paymentStatus : null,
                'category' => $this->category !== '' ? $this->category : null,
                'search' => $this->search !== '' ? $this->search : null,
                'expense_id' => $this->expenseId !== '' ? $this->expenseId : null,
                'reference' => $this->reference !== '' ? $this->reference : null,
                'party' => $this->party !== '' ? $this->party : null,
                'payment_mode' => $this->paymentMode !== '' ? $this->paymentMode : null,
                'sort' => $this->sort,
                'date_basis' => $this->dateBasis,
            ], fn ($value) => $value !== null && $value !== ''));
        }

        return route('admin.expense-financial.report.'.$format, array_filter([
            'report' => $this->report,
            'scheme_id' => $this->schemeId,
            'center_id' => $this->centerId,
            'vendor_id' => $this->vendorId,
            'from' => $this->from !== '' ? $this->from : null,
            'to' => $this->to !== '' ? $this->to : null,
            'payment_status' => $this->paymentStatus !== '' ? $this->paymentStatus : null,
            'category' => $this->category !== '' ? $this->category : null,
            'as_of' => $this->asOf !== '' ? $this->asOf : null,
            'interest_status' => $this->interestStatus !== '' ? $this->interestStatus : null,
            'income_from' => $this->incomeFrom !== '' ? $this->incomeFrom : null,
            'income_to' => $this->incomeTo !== '' ? $this->incomeTo : null,
        ]));
    }

    /**
     * @return Collection<int, Center>
     */
    /**
     * @return Collection<int, \App\Models\Scheme>
     */
    public function projectOptions(): Collection
    {
        $user = auth()->user();
        $ids = $user instanceof User
            ? app(OrganizationAccessService::class)->visibleCenterIds($user)
            : [];

        return \App\Models\Scheme::query()
            ->orderBy('name')
            ->when(is_array($ids), fn ($q) => $q->whereHas('centers', fn ($centers) => $centers->whereIn('centers.id', $ids === [] ? [-1] : $ids)))
            ->get(['id', 'name']);
    }

    /**
     * @return Collection<int, Center>
     */
    public function centerOptions(): Collection
    {
        $user = auth()->user();
        $ids = $user instanceof User
            ? app(OrganizationAccessService::class)->visibleCenterIds($user)
            : [];

        return Center::query()
            ->orderBy('name')
            ->when(is_array($ids), fn ($q) => $q->whereIn('id', $ids === [] ? [-1] : $ids))
            ->get(['id', 'name']);
    }

    /**
     * @return Collection<int, Vendor>
     */
    public function vendorOptions(): Collection
    {
        $user = auth()->user();
        if (! $user instanceof User) {
            return collect();
        }
        $centerIds = app(OrganizationAccessService::class)->visibleCenterIds($user);

        return Vendor::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->when(is_array($centerIds), function ($query) use ($centerIds): void {
                $query->whereHas('centers', fn ($q) => $q->whereIn('centers.id', $centerIds === [] ? [-1] : $centerIds));
            })
            ->limit(500)
            ->get(['id', 'name']);
    }

    /**
     * @return array<string, string>
     */
    public function categoryOptions(): array
    {
        return app(ExpenseFinancialReportService::class)->categoryOptions();
    }

    /**
     * @return array<string, mixed>
     */
    public function paidBreakdownData(): array
    {
        $user = auth()->user();
        if (! $user instanceof User) {
            return [];
        }

        return app(\App\Services\Finance\CenterFinancialReportService::class)->paidBreakdown(
            $user,
            $this->centerId,
            $this->period !== '' ? $this->period : null,
            $this->from !== '' ? $this->from : null,
            $this->to !== '' ? $this->to : null,
        );
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function paidTransactionsData(): array
    {
        $user = auth()->user();
        if (! $user instanceof User) {
            return [];
        }
        $classification = $this->report === 'asset_expenses' ? 'asset' : 'operating';

        return app(\App\Services\Finance\CenterFinancialReportService::class)->paidTransactions(
            $user,
            $this->centerId,
            $classification,
            $this->period !== '' ? $this->period : null,
            $this->from !== '' ? $this->from : null,
            $this->to !== '' ? $this->to : null,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function ledgerBreakdownData(): array
    {
        $user = auth()->user();
        if (! $user instanceof User) {
            return [];
        }

        return app(\App\Services\Finance\CenterFinancialReportService::class)->ledger($user, [
            'center_id' => $this->centerId,
            'period' => $this->period !== '' ? $this->period : null,
            'from' => $this->from !== '' ? $this->from : null,
            'to' => $this->to !== '' ? $this->to : null,
            'expense_type' => $this->expenseType !== '' ? $this->expenseType : 'all',
            'payment_status' => $this->paymentStatus,
            'category' => $this->category,
            'search' => $this->search,
            'expense_id' => $this->expenseId,
            'reference' => $this->reference,
            'party' => $this->party,
            'payment_mode' => $this->paymentMode,
            'sort' => $this->sort,
            'date_basis' => $this->dateBasis,
            'page' => $this->page,
            'per_page' => $this->perPage,
        ]);
    }

    /**
     * @return array{title: string, columns: list<string>, rows: list<list<string>>, totals: list<string>, summary: array{total_expenses: string, paid_amount: string, pending_payment: string, item_count: int}, page: int, pages: int, total_rows: int}
     */
    public function reportData(): array
    {
        $user = auth()->user();
        $emptySummary = [
            'total_expenses' => '₹0.00',
            'paid_amount' => '₹0.00',
            'pending_payment' => '₹0.00',
            'item_count' => 0,
        ];
        if (! $user instanceof User) {
            return ['title' => '', 'columns' => [], 'rows' => [], 'totals' => [], 'summary' => $emptySummary, 'page' => 1, 'pages' => 1, 'total_rows' => 0];
        }

        if ($this->paidBreakdown && in_array($this->report, ['asset_expenses', 'operating_expenses'], true)) {
            return $this->paidTableData();
        }
        if ($this->ledgerBreakdown) {
            return $this->ledgerTableData();
        }

        $filters = $this->filters();
        $service = app(ExpenseFinancialReportService::class);
        $built = $service->build($user, $this->report, $filters);
        $totalRows = count($built['rows']);
        $pages = max(1, (int) ceil($totalRows / $this->perPage));
        $this->page = min(max(1, $this->page), $pages);
        $offset = ($this->page - 1) * $this->perPage;

        return [
            'title' => $built['title'],
            'columns' => $built['columns'],
            'rows' => array_slice($built['rows'], $offset, $this->perPage),
            'totals' => $built['totals'],
            'summary' => $service->summary($user, $this->report, $filters),
            'page' => $this->page,
            'pages' => $pages,
            'total_rows' => $totalRows,
            'from' => $this->from,
            'to' => $this->to,
            'as_of' => $built['as_of'] ?? ($this->asOf !== '' ? $this->asOf : now('Asia/Kolkata')->toDateString()),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function paidTableData(): array
    {
        $rows = [];
        $total = '0.00';
        foreach ($this->paidTransactionsData() as $row) {
            $total = \App\Support\Money::add($total, $row['paid_amount']);
            $rows[] = [
                $row['title'],
                $row['claim_number'],
                $row['classification'],
                $row['party'],
                $row['paid_on'] ?? '—',
                app(\App\Services\Finance\CenterFinancialReportService::class)->inr($row['paid_amount']),
                $row['payment_mode'],
                $row['reference'],
                (string) $row['claim_id'],
            ];
        }

        return [
            'title' => $this->report === 'asset_expenses' ? 'Paid Asset Expenses' : 'Paid Operating Expenses',
            'columns' => ['Expense Title', 'Expense ID', 'Expense Category', 'Vendor / Employee', 'Payment Date', 'Actual Paid Amount', 'Payment Mode', 'Transaction Reference', 'View Expense'],
            'rows' => $rows,
            'totals' => ['', '', '', '', 'Total', app(\App\Services\Finance\CenterFinancialReportService::class)->inr($total), '', '', ''],
            'summary' => ['total_expenses' => $total, 'paid_amount' => $total, 'pending_payment' => '0.00', 'item_count' => count($rows)],
            'page' => 1,
            'pages' => 1,
            'total_rows' => count($rows),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function ledgerTableData(): array
    {
        $ledger = $this->ledgerBreakdownData();
        $inr = app(\App\Services\Finance\CenterFinancialReportService::class);
        $rows = [];
        $claimIds = [];
        $grand = '0.00';
        foreach ($ledger['all_rows'] ?? $ledger['rows'] as $row) {
            $grand = \App\Support\Money::add($grand, $row['paid_amount'] ?? '0.00');
        }
        foreach ($ledger['rows'] as $row) {
            $rows[] = [
                $row['payment_reference'] ?? '—',
                $inr->displayDate($row['expense_date'] ?? null),
                $row['description'] ?? $row['title'],
                $row['expense_type_label'] ?? $row['expense_type'],
                $row['category_label'] ?? $row['category'],
                $row['party'],
                $inr->inr($row['paid_amount']),
                $inr->displayDate($row['payment_date'] ?? null),
                $row['payment_mode_label'] ?? $row['payment_mode'] ?? '—',
                $row['payment_status'],
            ];
            $claimIds[] = $row['claim_id'] ? (string) $row['claim_id'] : '';
        }

        return [
            'title' => 'Expense Ledger',
            'columns' => ['Payment ID', 'Expense Date', 'Particulars', 'Type', 'Category', 'Vendor', 'Amount', 'Payment Date', 'Payment Mode', 'Payment Status'],
            'rows' => $rows,
            'claim_ids' => $claimIds,
            'totals' => ['', '', '', '', '', 'Grand Total', $inr->inr($grand), '', '', ''],
            'summary' => ['total_expenses' => $ledger['breakdown']['total_expenses'], 'paid_amount' => $ledger['breakdown']['paid_amount'], 'pending_payment' => '0.00', 'item_count' => $ledger['total_rows']],
            'page' => $ledger['page'],
            'pages' => $ledger['pages'],
            'total_rows' => $ledger['total_rows'],
            'from' => $ledger['from'] ?? $this->from,
            'to' => $ledger['to'] ?? $this->to,
            'as_of' => $ledger['as_of'] ?? now('Asia/Kolkata')->toDateString(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function filters(): array
    {
        return [
            'scheme_id' => $this->schemeId,
            'center_id' => $this->centerId,
            'vendor_id' => $this->vendorId,
            'from' => $this->from !== '' ? $this->from : null,
            'to' => $this->to !== '' ? $this->to : null,
            'payment_status' => $this->paymentStatus !== '' ? $this->paymentStatus : null,
            'category' => $this->category !== '' ? $this->category : null,
            'as_of' => $this->asOf !== '' ? $this->asOf : null,
            'interest_status' => $this->interestStatus !== '' ? $this->interestStatus : null,
            'income_from' => $this->incomeFrom !== '' ? $this->incomeFrom : null,
            'income_to' => $this->incomeTo !== '' ? $this->incomeTo : null,
        ];
    }

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User
            && ($user->isAdmin() || $user->isDirector() || $user->isFinanceTeam() || $user->isCenterCoordinator() || $user->isCenterManager());
    }

    public static function shouldRegisterNavigation(): bool
    {
        return false;
    }

    public static function getNavigationGroup(): ?string
    {
        return 'Finance Management';
    }
}
