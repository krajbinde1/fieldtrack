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

    protected static ?int $navigationSort = 5;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentChartBar;

    protected string $view = 'filament.pages.expense-financial-reports';

    public string $report = 'item_wise';

    public ?int $centerId = null;

    public ?int $vendorId = null;

    public string $from = '';

    public string $to = '';

    public string $paymentStatus = '';

    public string $classification = '';

    public string $category = '';

    public function exportUrl(string $format): string
    {
        return route('admin.expense-financial.report.'.$format, array_filter([
            'report' => $this->report,
            'center_id' => $this->centerId,
            'vendor_id' => $this->vendorId,
            'from' => $this->from !== '' ? $this->from : null,
            'to' => $this->to !== '' ? $this->to : null,
            'payment_status' => $this->paymentStatus !== '' ? $this->paymentStatus : null,
            'classification' => $this->classification !== '' ? $this->classification : null,
            'category' => $this->category !== '' ? $this->category : null,
        ]));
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
     * @return array{title: string, columns: list<string>, rows: list<list<string>>, totals: list<string>}
     */
    public function reportData(): array
    {
        $user = auth()->user();
        if (! $user instanceof User) {
            return ['title' => '', 'columns' => [], 'rows' => [], 'totals' => []];
        }

        return app(ExpenseFinancialReportService::class)->build($user, $this->report, [
            'center_id' => $this->centerId,
            'vendor_id' => $this->vendorId,
            'from' => $this->from !== '' ? $this->from : null,
            'to' => $this->to !== '' ? $this->to : null,
            'payment_status' => $this->paymentStatus !== '' ? $this->paymentStatus : null,
            'classification' => $this->classification !== '' ? $this->classification : null,
            'category' => $this->category !== '' ? $this->category : null,
        ]);
    }

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User
            && ($user->isAdmin() || $user->isDirector() || $user->isFinanceTeam());
    }

    public static function shouldRegisterNavigation(): bool
    {
        return static::canAccess();
    }

    public static function getNavigationGroup(): ?string
    {
        return 'Finance';
    }
}