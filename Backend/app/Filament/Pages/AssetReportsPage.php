<?php

namespace App\Filament\Pages;

use App\Exports\PayrollArrayExport;
use App\Models\User;
use App\Services\Assets\AssetAccessService;
use App\Services\Assets\AssetService;
use BackedEnum;
use Barryvdh\DomPDF\Facade\Pdf;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Maatwebsite\Excel\Facades\Excel;

class AssetReportsPage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static string|\UnitEnum|null $navigationGroup = 'Asset & Equipment Management';

    protected static ?int $navigationSort = 7;

    protected static ?string $navigationLabel = 'Asset Reports';

    protected static ?string $title = 'Asset Reports';

    protected static ?string $slug = 'assets/reports';

    protected string $view = 'filament.pages.assets-reports';

    public string $report = 'register';

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && app(AssetAccessService::class)->canViewModule($user);
    }
    public static function shouldRegisterNavigation(): bool
    {
        return \App\Filament\Support\AdminNavigation::registerMergedItem(static::canAccess());
    }

    public function exportExcel()
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);

        return Excel::download(new PayrollArrayExport(app(AssetService::class)->reportRows($user, $this->report), 'Assets'), 'asset-report.xlsx');
    }

    public function exportPdf()
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);

        return Pdf::loadView('assets.report', [
            'rows' => app(AssetService::class)->reportRows($user, $this->report),
            'title' => 'Asset Report',
        ])->setPaper('a4')->download('asset-report.pdf');
    }

    /** @return array<string, mixed> */
    public function payload(): array
    {
        $user = auth()->user();
        if (! $user instanceof User) {
            return [];
        }

        $service = app(AssetService::class);

        return [
            'metrics' => $service->dashboard($user)['metrics'] ?? [],
            'rows' => $service->reportRows($user, $this->report),
            'reports' => [
                'register' => 'General Asset Register',
                'domain_lab' => 'Domain Lab Equipment Report',
                'shortage' => 'Equipment Shortage Report',
                'non_working' => 'Non-Working Equipment Report',
                'repair' => 'Repair & Maintenance Report',
                'verification' => 'Stock Verification Report',
            ],
        ];
    }
}
