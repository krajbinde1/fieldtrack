<?php

namespace App\Filament\Pages;

use App\Filament\Pages\Concerns\HasPayrollCenterEmployees;
use App\Models\Center;
use App\Models\User;
use App\Services\Payroll\PayrollAccess;
use App\Services\Payroll\PayrollException;
use App\Services\Payroll\PayrollReportService;
use App\Support\AttendanceCalendar;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;

class PayrollReports extends Page
{
    use HasPayrollCenterEmployees;

    protected static ?string $slug = 'payroll-reports';

    protected static ?string $navigationLabel = 'Payroll Reports';

    protected static ?string $title = 'Payroll Reports';

    protected static ?int $navigationSort = 2;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentChartBar;

    protected string $view = 'filament.pages.payroll-reports';

    public string $report = 'salary_register';

    public $centerId = null;

    public $employeeId = null;

    public $month = null;

    public $year = null;

    public string $dateFrom = '';

    public string $dateTo = '';

    public string $status = '';

    public string $employeeScope = 'all';

    public ?string $error = null;

    public function mount(): void
    {
        $today = AttendanceCalendar::today();
        $this->month = $today->month;
        $this->year = $today->year;
    }

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && app(PayrollAccess::class)->canOpen($user) && ! $user->isEmployeeUser();
    }

    public static function shouldRegisterNavigation(): bool
    {
        return static::canAccess();
    }

    public static function getNavigationGroup(): ?string
    {
        $user = auth()->user();

        return $user instanceof User && $user->isFinanceTeam() ? null : 'Payroll Management';
    }

    /**
     * @return array<string, string>
     */
    public function reportTypes(): array
    {
        return PayrollReportService::TYPES;
    }

    /**
     * @return Collection<int, Center>
     */
    public function centers()
    {
        $user = auth()->user();
        if (! $user instanceof User) {
            return collect();
        }
        $ids = app(PayrollAccess::class)->centerIds($user);

        return Center::query()->when($ids !== null, fn ($query) => $query->whereIn('id', $ids))->orderBy('name')->get();
    }

    /**
     * @return Collection<int, Employee>
     */
    public function employees()
    {
        if ($this->employeeSelectDisabled()) {
            return collect();
        }
        $user = auth()->user();
        if (! $user instanceof User) {
            return collect();
        }

        return app(PayrollAccess::class)->employeesForCenter($user, (int) $this->centerId, 300, $this->employeeScope);
    }

    public function employeeSelectPlaceholder(): string
    {
        if ($this->employeeSelectDisabled()) {
            return 'Select center first';
        }
        if ($this->employees()->isEmpty()) {
            return 'No employees found';
        }

        return 'All employees';
    }

    /**
     * @return array{title: string, note: string, columns: list<string>, rows: list<list<string>>, totals: array<string, string>}
     */
    public function reportData(): array
    {
        $user = auth()->user();
        $empty = ['title' => '', 'note' => '', 'columns' => [], 'rows' => [], 'totals' => []];
        if (! $user instanceof User) {
            return $empty;
        }

        try {
            $this->error = null;

            return app(PayrollReportService::class)->build($user, $this->report, $this->filters());
        } catch (PayrollException $exception) {
            $this->error = $exception->getMessage();

            return $empty;
        }
    }

    public function exportUrl(string $format): string
    {
        return route($format === 'pdf' ? 'admin.payroll.report.pdf' : 'admin.payroll.report.xlsx', $this->filters() + [
            'type' => $this->report,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function filters(): array
    {
        return [
            'center_id' => $this->centerId ?: null,
            'employee_id' => $this->employeeId ?: null,
            'month' => $this->month ?: null,
            'year' => $this->year ?: null,
            'date_from' => $this->dateFrom,
            'date_to' => $this->dateTo,
            'status' => $this->status,
        ];
    }
}
