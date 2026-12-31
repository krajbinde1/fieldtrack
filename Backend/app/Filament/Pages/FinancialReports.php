<?php

namespace App\Filament\Pages;

use App\Filament\Support\AdminModuleTabs;
use App\Models\User;
use App\Services\Finance\CenterFinancialReportService;
use BackedEnum;
use Filament\Navigation\NavigationItem;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

class FinancialReports extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentChartBar;

    protected static string|\UnitEnum|null $navigationGroup = 'Finance & Expenses';

    protected static ?int $navigationSort = 3;

    protected static ?string $navigationLabel = 'Financial Reports';

    protected static ?string $title = 'Financial Reports';

    protected static ?string $slug = 'financial-reports';

    protected string $view = 'filament.pages.financial-reports';

    public string $tab = 'overview';

    public mixed $centerId = null;

    public string $period = 'financial_year';

    public string $from = '';

    public string $to = '';

    public bool $principal = false;

    public function mount(): void
    {
        $tab = (string) request()->query('tab', 'overview');
        if (in_array($tab, ['overview', 'budget', 'interest'], true)) {
            $this->tab = $tab;
        }
        $this->principal = request()->boolean('principal');
        $this->centerId = request()->integer('center_id') ?: $this->centerId;
        $this->period = (string) request()->query('period', $this->period);
        $this->from = (string) request()->query('from', $this->from);
        $this->to = (string) request()->query('to', $this->to);
        $board = $this->board();
        if ($this->intOrNull($this->centerId) === null && ! empty($board['selected_center_id'])) {
            $this->centerId = $board['selected_center_id'];
        }
    }

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && app(CenterFinancialReportService::class)->canView($user);
    }

    public static function shouldRegisterNavigation(): bool
    {
        return static::canAccess();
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
                    'admin/expense-financial-reports',
                ]))
                ->url(static::getNavigationUrl()),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function board(): array
    {
        $user = auth()->user();
        if (! $user instanceof User) {
            return ['summary' => [], 'centers' => []];
        }

        return app(CenterFinancialReportService::class)->board(
            $user,
            $this->intOrNull($this->centerId),
            $this->period,
            $this->from !== '' ? $this->from : null,
            $this->to !== '' ? $this->to : null,
        );
    }

    public function inr(mixed $amount): string
    {
        return app(CenterFinancialReportService::class)->inr((string) ($amount ?? '0.00'));
    }

    public function reportQuery(array $extra = []): array
    {
        $board = $this->board();

        return array_filter([
            'center_id' => $this->intOrNull($this->centerId) ?: ($board['selected_center_id'] ?? null),
            'period' => $this->period,
            'from' => $this->from !== '' ? $this->from : ($board['from'] ?? null),
            'to' => $this->to !== '' ? $this->to : ($board['to'] ?? null),
        ] + $extra, fn ($value) => $value !== null && $value !== '');
    }

    /**
     * @return array<string, mixed>
     */
    public function principalData(): array
    {
        $user = auth()->user();
        $centerId = $this->intOrNull($this->centerId);
        if (! $user instanceof User || $centerId === null) {
            return [];
        }

        return app(CenterFinancialReportService::class)->principalReconciliation($user, $centerId, $this->to !== '' ? $this->to : null);
    }

    private function intOrNull(mixed $value): ?int
    {
        if ($value === null || $value === '' || $value === false) {
            return null;
        }
        $id = (int) $value;

        return $id > 0 ? $id : null;
    }
}
