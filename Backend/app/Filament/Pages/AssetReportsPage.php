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

    protected static ?int $navigationSort = 6;

    protected static ?string $navigationLabel = 'Asset Reports';

    protected static ?string $title = 'Asset Reports';

    protected static ?string $slug = 'assets/reports';

    protected string $view = 'filament.pages.assets-reports';

    public string $report = 'register';

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && app(AssetAccessService::class)->canViewModule($user) && ! $user->isFinanceTeam();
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
                'register' => 'Centre-wise Asset Register',
                'working' => 'Working/Non-Working Assets',
                'repair_assets' => 'Under Repair Assets',
                'allocation' => 'Asset Allocation Report',
                'tablet' => 'Student Tablet Allocation Report',
                'employee' => 'Employee Asset Allocation Report',
                'transfer' => 'Asset Transfer History',
                'repair' => 'Repair & Maintenance History',
                'verification' => 'Stock Verification Report',
                'warranty' => 'Warranty Expiry Report',
                'disposal' => 'Disposal/Scrap History',
            ],
        ];
    }
}
