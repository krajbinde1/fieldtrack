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

    public function mount(): void
    {
        $report = (string) request()->query('report', '');
        if (in_array($report, ['item_wise', 'asset_expenses', 'operating_expenses', 'interest'], true)) {
            $this->report = $report;
        }
        $this->schemeId = request()->integer('scheme_id') ?: null;
        $this->centerId = request()->integer('center_id') ?: $this->centerId;
        $this->from = (string) request()->query('from', $this->from);
        $this->to = (string) request()->query('to', $this->to);
        $this->asOf = (string) request()->query('as_of', $this->asOf);
        $user = auth()->user();
        if ($user instanceof User && $this->centerId !== null) {
            abort_unless(
                app(OrganizationAccessService::class)->centerQuery($user)->whereKey($this->centerId)->exists(),
                403,
            );
        }
        if ($user instanceof User && $this->centerId === null) {
            $ids = app(OrganizationAccessService::class)->visibleCenterIds($user);
            if (is_array($ids) && count($ids) === 1) {
                $this->centerId = (int) $ids[0];
            }
        }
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
        $this->page = 1;
    }

    public function goToPage(int $page): void
    {
        $this->page = max(1, $page);
    }

    public function exportUrl(string $format): string
    {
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
            && ($user->isAdmin() || $user->isDirector() || $user->isFinanceTeam() || $user->isCenterCoordinator());
    }

    public static function shouldRegisterNavigation(): bool
    {
        $user = auth()->user();

        return $user instanceof User
            && ! $user->isCenterCoordinator()
            && \App\Filament\Support\AdminNavigation::registerMergedItem(static::canAccess());
    }

    public static function getNavigationGroup(): ?string
    {
        return 'Finance & Expenses';
    }
}
