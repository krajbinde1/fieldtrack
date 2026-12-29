<?php

namespace App\Filament\Pages;

use App\Exports\PayrollArrayExport;
use App\Models\User;
use App\Services\StudentBatch\StudentBatchAccessService;
use App\Services\StudentBatch\StudentBatchService;
use BackedEnum;
use Barryvdh\DomPDF\Facade\Pdf;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Maatwebsite\Excel\Facades\Excel;

class StudentReportsPage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static string|\UnitEnum|null $navigationGroup = 'Student & Batch Management';

    protected static ?int $navigationSort = 8;

    protected static ?string $navigationLabel = 'Student Reports';

    protected static ?string $title = 'Student Reports';

    protected static ?string $slug = 'student-batches/reports';

    protected string $view = 'filament.pages.student-batches-reports';

    public string $report = 'centre';

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && app(StudentBatchAccessService::class)->canViewModule($user) && ! $user->isFinanceTeam();
    }
    public static function shouldRegisterNavigation(): bool
    {
        return \App\Filament\Support\AdminNavigation::registerMergedItem(static::canAccess());
    }

    public function exportExcel()
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);
        $rows = app(StudentBatchService::class)->reportRows($user, $this->report);

        return Excel::download(new PayrollArrayExport($rows, 'Students'), 'student-report.xlsx');
    }

    public function exportPdf()
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);
        $service = app(StudentBatchService::class);
        $title = $service->reportCatalog()[$this->report] ?? 'Student Report';

        return Pdf::loadView('student-batch.report', [
            'rows' => $service->reportRows($user, $this->report),
            'title' => $title,
        ])->setPaper('a4')->download('student-report.pdf');
    }

    /** @return array<string, mixed> */
    public function payload(): array
    {
        $user = auth()->user();
        if (! $user instanceof User) {
            return [];
        }

        $service = app(StudentBatchService::class);

        return [
            'metrics' => $service->dashboard($user)['metrics'] ?? [],
            'reports' => $service->reportCatalog(),
            'rows' => $service->reportRows($user, $this->report),
        ];
    }
}
