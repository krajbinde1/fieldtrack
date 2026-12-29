<?php

namespace App\Services;

use App\Enums\AdmissionStatus;
use App\Enums\CenterExpenseCategory;
use App\Enums\ExpenseClaimStatus;
use App\Enums\ExpensePaymentStatus;
use App\Filament\Pages\AdminTodayActivity;
use App\Filament\Pages\AdminTodayAttendance;
use App\Filament\Pages\AppUpdateSettings;
use App\Filament\Pages\CenterDashboard;
use App\Filament\Pages\CenterWalletOverview;
use App\Filament\Pages\DeviceManagement;
use App\Filament\Pages\ExpenseFinancialReports;
use App\Filament\Pages\PayrollPage;
use App\Filament\Pages\PayrollReports;
use App\Filament\Resources\Admissions\AdmissionResource;
use App\Filament\Resources\Attendances\AttendanceResource;
use App\Filament\Resources\Centers\CenterResource;
use App\Filament\Resources\ExpenseClaims\ExpenseClaimResource;
use App\Filament\Resources\OrgUsers\OrgUserResource;
use App\Filament\Resources\TeamActivities\TeamActivityResource;
use App\Filament\Support\FilamentFilterUrl;
use App\Models\Admission;
use App\Models\Attendance;
use App\Models\AttendanceCorrectionRequest;
use App\Enums\CenterIncomeStatus;
use App\Models\Center;
use App\Models\CenterHoliday;
use App\Models\CenterIncome;
use App\Models\CenterPayrollSetting;
use App\Models\CenterWallet;
use App\Models\Employee;
use App\Models\ExpenseClaim;
use App\Models\ExpenseItem;
use App\Models\FieldActivity;
use App\Models\PayrollEmployeeLine;
use App\Models\PayrollPayment;
use App\Models\PayrollRun;
use App\Models\SalaryAdvanceRequest;
use App\Models\Scheme;
use App\Models\User;
use App\Services\Attendance\AttendanceStatusCalculator;
use App\Services\Expenses\IncomeAdjustmentService;
use App\Support\AttendanceCalendar;
use App\Support\Inr;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

final class AdminDashboardService
{
    public function __construct(
        private readonly OrganizationAccessService $access,
        private readonly AttendanceStatusCalculator $attendance,
    ) {}

    public function assertAdmin(?User $user): User
    {
        abort_unless($user instanceof User && $user->isAdmin(), 403);

        return $user;
    }

    /**
     * @return array{projects: list<array{id: int, name: string}>, centers: list<array{id: int, name: string, scheme_id: int}>, years: list<int>}
     */
    public function filterOptions(User $user, ?int $projectId = null): array
    {
        $this->assertAdmin($user);

        $projects = $this->access->schemeQuery($user)
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (Scheme $scheme): array => ['id' => (int) $scheme->id, 'name' => (string) $scheme->name])
            ->all();

        $centers = $this->centersQuery($user, $projectId, null)
            ->orderBy('name')
            ->get(['id', 'name', 'scheme_id'])
            ->map(fn (Center $center): array => [
                'id' => (int) $center->id,
                'name' => (string) $center->name,
                'scheme_id' => (int) $center->scheme_id,
            ])
            ->all();

        $currentYear = (int) AttendanceCalendar::today()->year;
        $years = range($currentYear - 4, $currentYear + 1);

        return [
            'projects' => $projects,
            'centers' => $centers,
            'years' => $years,
        ];
    }

    /**
     * @param  array{project_id?: int|null, center_id?: int|null, month?: int|null, year?: int|null}  $filters
     * @return array<string, mixed>
     */
    public function overview(User $user, array $filters): array
    {
        $this->assertAdmin($user);

        $scope = $this->normalizeFilters($user, $filters);
        $centers = $this->centersQuery($user, $scope['project_id'], $scope['center_id'])->orderBy('name')->get();
        $centerIds = $centers->pluck('id')->map(fn ($id): int => (int) $id)->all();
        $today = AttendanceCalendar::today();
        $employees = $this->activeEmployees($user, $centerIds);
        $attendance = $this->attendanceSummary($employees, $centers, $today);
        $activityCount = $this->activityCount($centerIds, $today);
        $finance = $this->finance($centerIds, $scope['month'], $scope['year'], $scope['project_id'], $scope['center_id']);
        $pending = $this->pendingActions($user, $centerIds);
        $trend = $this->incomeExpenseTrend($centerIds, $scope['month'], $scope['year']);
        $interest = $this->interestSummary($user, $centerIds, $scope['center_id'], $scope['project_id']);

        return [
            'filters' => $scope,
            'welcome' => [
                'title' => 'Welcome back, Administrator',
                'subtitle' => 'Organization Overview',
                'date' => $today->format('l, d M Y'),
                'user_name' => (string) $user->name,
                'role' => 'Administrator',
            ],
            'kpis' => $this->kpiCards($user, $centers, $employees, $attendance, $activityCount, $scope),
            'finance' => $finance,
            'interest' => $interest,
            'pending' => $pending,
            'attendance' => $attendance,
            'trend' => $trend,
            'quick_actions' => $this->quickActions($user),
            'center_ids' => $centerIds,
            'centers' => $centers,
            'employees' => $employees,
        ];
    }

    /**
     * @param  array{project_id?: int|null, center_id?: int|null, month?: int|null, year?: int|null, search?: string, sort?: string, direction?: string, page?: int, per_page?: int}  $filters
     * @return array{rows: list<array<string, mixed>>, total: int, page: int, per_page: int, last_page: int}
     */
    public function centerPerformance(User $user, array $filters): array
    {
        $overview = $this->overview($user, $filters);
        $rows = $this->centerRows(
            $overview['centers'],
            $overview['employees'],
            $overview['filters']['month'],
            $overview['filters']['year'],
        );

        $search = trim((string) ($filters['search'] ?? ''));
        if ($search !== '') {
            $needle = mb_strtolower($search);
            $rows = array_values(array_filter(
                $rows,
                fn (array $row): bool => str_contains(mb_strtolower((string) $row['name']), $needle),
            ));
        }

        $sort = (string) ($filters['sort'] ?? 'name');
        $direction = strtolower((string) ($filters['direction'] ?? 'asc')) === 'desc' ? 'desc' : 'asc';
        $allowed = ['name', 'employees', 'attendance', 'students', 'activity', 'expenses', 'pending_expenses', 'income', 'accrued_interest', 'net_outstanding'];
        if (! in_array($sort, $allowed, true)) {
            $sort = 'name';
        }

        usort($rows, function (array $left, array $right) use ($sort, $direction): int {
            $a = $left[$sort] ?? $left['name'];
            $b = $right[$sort] ?? $right['name'];
            $cmp = is_numeric($a) && is_numeric($b) ? $a <=> $b : strcasecmp((string) $a, (string) $b);

            return $direction === 'desc' ? -$cmp : $cmp;
        });

        $perPage = max(5, min(50, (int) ($filters['per_page'] ?? 10)));
        $total = count($rows);
        $lastPage = max(1, (int) ceil($total / $perPage));
        $page = max(1, min($lastPage, (int) ($filters['page'] ?? 1)));
        $slice = array_slice($rows, ($page - 1) * $perPage, $perPage);

        return [
            'rows' => $slice,
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'last_page' => $lastPage,
        ];
    }

    /**
     * @param  array{project_id?: int|null, center_id?: int|null}  $filters
     * @return list<array<string, mixed>>
     */
    public function activityByCenter(User $user, array $filters): array
    {
        $this->assertAdmin($user);
        $scope = $this->normalizeFilters($user, $filters);
        $centers = $this->centersQuery($user, $scope['project_id'], $scope['center_id'])->orderBy('name')->get();
        $centerIds = $centers->pluck('id')->map(fn ($id): int => (int) $id)->all();
        $today = AttendanceCalendar::today()->toDateString();

        $counts = $centerIds === []
            ? collect()
            : FieldActivity::query()
                ->selectRaw('center_id, COUNT(*) as total')
                ->whereIn('center_id', $centerIds)
                ->whereDate('activity_at', $today)
                ->groupBy('center_id')
                ->pluck('total', 'center_id');

        return $centers->map(fn (Center $center): array => [
            'id' => (int) $center->id,
            'name' => (string) $center->name,
            'count' => (int) ($counts[$center->id] ?? 0),
            'url' => TeamActivityResource::getUrl(),
        ])->all();
    }

    /**
     * @param  array{project_id?: int|null, center_id?: int|null}  $filters
     * @return list<array<string, mixed>>
     */
    public function attendanceByCenter(User $user, array $filters): array
    {
        $this->assertAdmin($user);
        $scope = $this->normalizeFilters($user, $filters);
        $centers = $this->centersQuery($user, $scope['project_id'], $scope['center_id'])->orderBy('name')->get();
        $centerIds = $centers->pluck('id')->map(fn ($id): int => (int) $id)->all();
        $employees = $this->activeEmployees($user, $centerIds);
        $today = AttendanceCalendar::today();
        $classified = $this->classifyEmployees($employees, $centers, $today);

        return $centers->map(function (Center $center) use ($classified): array {
            $rows = $classified->where('center_id', (int) $center->id);
            $eligible = $rows->where('eligible', true);
            $present = $eligible->where('bucket', 'present')->count();
            $eligibleCount = $eligible->count();

            return [
                'id' => (int) $center->id,
                'name' => (string) $center->name,
                'present' => $present,
                'eligible' => $eligibleCount,
                'absent' => $eligible->where('bucket', 'absent')->count(),
                'half_day' => $eligible->where('bucket', 'half_day')->count(),
                'leave' => $eligible->where('bucket', 'leave')->count(),
                'pending' => $eligible->where('bucket', 'pending')->count(),
                'label' => $present.'/'.$eligibleCount,
            ];
        })->all();
    }

    public function inr(float|int|string|null $amount): string
    {
        return Inr::detailed($amount);
    }

    public function compactInr(float|int|string|null $amount): string
    {
        return Inr::compact($amount);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{project_id: ?int, center_id: ?int, month: int, year: int}
     */
    public function normalizeFilters(User $user, array $filters): array
    {
        $today = AttendanceCalendar::today();
        $projectId = isset($filters['project_id']) && (int) $filters['project_id'] > 0 ? (int) $filters['project_id'] : null;
        $centerId = isset($filters['center_id']) && (int) $filters['center_id'] > 0 ? (int) $filters['center_id'] : null;
        $month = isset($filters['month']) ? (int) $filters['month'] : (int) $today->month;
        $year = isset($filters['year']) ? (int) $filters['year'] : (int) $today->year;

        if ($month < 1 || $month > 12) {
            $month = (int) $today->month;
        }
        if ($year < 2000 || $year > ((int) $today->year + 1)) {
            $year = (int) $today->year;
        }

        if ($projectId !== null && ! $this->access->schemeQuery($user)->whereKey($projectId)->exists()) {
            $projectId = null;
        }

        if ($centerId !== null) {
            $center = $this->access->centerQuery($user)->whereKey($centerId)->first();
            if (! $center instanceof Center) {
                $centerId = null;
            } elseif ($projectId !== null && (int) $center->scheme_id !== $projectId) {
                $centerId = null;
            } elseif ($projectId === null) {
                $projectId = (int) $center->scheme_id;
            }
        }

        return [
            'project_id' => $projectId,
            'center_id' => $centerId,
            'month' => $month,
            'year' => $year,
        ];
    }

    private function centersQuery(User $user, ?int $projectId, ?int $centerId): Builder
    {
        return $this->access->centerQuery($user)
            ->when($projectId, fn (Builder $query) => $query->where('scheme_id', $projectId))
            ->when($centerId, fn (Builder $query) => $query->whereKey($centerId));
    }

    /**
     * @param  list<int>  $centerIds
     * @return Collection<int, Employee>
     */
    private function activeEmployees(User $user, array $centerIds): Collection
    {
        if ($centerIds === []) {
            return collect();
        }

        $today = AttendanceCalendar::today()->toDateString();

        return $this->access->employeeQuery($user)
            ->where('status', true)
            ->whereIn('center_id', $centerIds)
            ->where(function (Builder $query) use ($today): void {
                $query->whereNull('joining_date')->orWhereDate('joining_date', '<=', $today);
            })
            ->where(function (Builder $query) use ($today): void {
                $query->whereNull('last_working_date')->orWhereDate('last_working_date', '>=', $today);
            })
            ->get(['id', 'center_id', 'full_name', 'joining_date', 'last_working_date', 'status']);
    }

    /**
     * @param  Collection<int, Center>  $centers
     * @param  Collection<int, Employee>  $employees
     * @return array<string, mixed>
     */
    private function attendanceSummary(Collection $employees, Collection $centers, Carbon $today): array
    {
        $classified = $this->classifyEmployees($employees, $centers, $today);
        $eligible = $classified->where('eligible', true);
        $present = $eligible->where('bucket', 'present')->count();
        $absent = $eligible->where('bucket', 'absent')->count();
        $halfDay = $eligible->where('bucket', 'half_day')->count();
        $leave = $eligible->where('bucket', 'leave')->count();
        $pending = $eligible->where('bucket', 'pending')->count();
        $eligibleCount = $eligible->count();
        $percent = $eligibleCount > 0 ? (int) round(($present / $eligibleCount) * 100) : 0;

        return [
            'present' => $present,
            'absent' => $absent,
            'half_day' => $halfDay,
            'leave' => $leave,
            'pending' => $pending,
            'eligible' => $eligibleCount,
            'percent' => $percent,
            'label' => $present.'/'.$eligibleCount,
            'detail' => 'Present: '.$present.' | Absent: '.$absent,
            'pending_detail' => $this->attendancePendingDetail($halfDay, $leave, $pending),
            'url' => AdminTodayAttendance::getUrl(),
            'chart' => [
                ['key' => 'present', 'label' => 'Present', 'value' => $present, 'color' => '#15803D'],
                ['key' => 'absent', 'label' => 'Absent', 'value' => $absent, 'color' => '#B91C1C'],
                ['key' => 'half_day', 'label' => 'Half Day', 'value' => $halfDay, 'color' => '#D97706'],
                ['key' => 'leave', 'label' => 'Leave', 'value' => $leave, 'color' => '#2563EB'],
                ['key' => 'pending', 'label' => 'Pending', 'value' => $pending, 'color' => '#64748B'],
            ],
        ];
    }

    private function attendancePendingDetail(int $halfDay, int $leave, int $pending): string
    {
        $parts = [];
        if ($halfDay > 0) {
            $parts[] = 'Half Day: '.$halfDay;
        }
        if ($leave > 0) {
            $parts[] = 'Leave: '.$leave;
        }
        $parts[] = 'Pending: '.$pending;

        return implode(' | ', $parts);
    }

    /**
     * @param  Collection<int, Employee>  $employees
     * @param  Collection<int, Center>  $centers
     * @return Collection<int, array{employee_id: int, center_id: int, eligible: bool, bucket: string}>
     */
    private function classifyEmployees(Collection $employees, Collection $centers, Carbon $today): Collection
    {
        if ($employees->isEmpty()) {
            return collect();
        }

        $centerIds = $centers->pluck('id')->map(fn ($id): int => (int) $id)->all();
        $holidayCenterIds = CenterHoliday::query()
            ->whereIn('center_id', $centerIds === [] ? [-1] : $centerIds)
            ->whereDate('holiday_date', $today->toDateString())
            ->where(function (Builder $query): void {
                $query->whereNull('is_active')->orWhere('is_active', true);
            })
            ->pluck('center_id')
            ->map(fn ($id): int => (int) $id)
            ->all();

        $weeklyOffs = CenterPayrollSetting::query()
            ->whereIn('center_id', $centerIds === [] ? [-1] : $centerIds)
            ->get(['center_id', 'weekly_off_days'])
            ->mapWithKeys(fn (CenterPayrollSetting $setting): array => [
                (int) $setting->center_id => array_map('intval', $setting->weekly_off_days ?? [0]),
            ]);

        $records = Attendance::query()
            ->whereIn('employee_id', $employees->pluck('id'))
            ->whereDate('attendance_date', $today->toDateString())
            ->get()
            ->groupBy(fn (Attendance $attendance): int => (int) $attendance->employee_id);

        $weekday = (int) $today->dayOfWeek;

        return $employees->map(function (Employee $employee) use ($records, $holidayCenterIds, $weeklyOffs, $weekday, $today): array {
            $centerId = (int) $employee->center_id;
            $offs = $weeklyOffs[$centerId] ?? [];
            $offDay = in_array($centerId, $holidayCenterIds, true) || in_array($weekday, $offs, true);
            $best = $records->get((int) $employee->id, collect())
                ->sortByDesc(fn (Attendance $attendance): int => $attendance->workingDurationMinutes() ?? -1)
                ->first();
            $status = $this->attendance->classifyWorkingDay($best, $today);
            $bucket = match ($status) {
                AttendanceStatusCalculator::STATUS_PRESENT => 'present',
                AttendanceStatusCalculator::STATUS_HALF_DAY => 'half_day',
                AttendanceStatusCalculator::STATUS_ABSENT => 'absent',
                AttendanceStatusCalculator::STATUS_LEAVE => 'leave',
                AttendanceStatusCalculator::STATUS_WEEKLY_OFF => 'off',
                default => 'pending',
            };

            if ($offDay && $bucket !== 'leave') {
                return [
                    'employee_id' => (int) $employee->id,
                    'center_id' => $centerId,
                    'eligible' => false,
                    'bucket' => 'off',
                ];
            }

            return [
                'employee_id' => (int) $employee->id,
                'center_id' => $centerId,
                'eligible' => $bucket !== 'off',
                'bucket' => $bucket === 'off' ? 'pending' : $bucket,
            ];
        })->values();
    }

    /**
     * @param  list<int>  $centerIds
     */
    private function activityCount(array $centerIds, Carbon $today): int
    {
        if ($centerIds === []) {
            return 0;
        }

        return FieldActivity::query()
            ->whereIn('center_id', $centerIds)
            ->whereDate('activity_at', $today->toDateString())
            ->count();
    }

    /**
     * @param  Collection<int, Center>  $centers
     * @param  Collection<int, Employee>  $employees
     * @param  array<string, mixed>  $attendance
     * @param  array{project_id: ?int, center_id: ?int, month: int, year: int}  $scope
     * @return list<array<string, mixed>>
     */
    private function kpiCards(User $user, Collection $centers, Collection $employees, array $attendance, int $activityCount, array $scope): array
    {
        $centerIds = $centers->pluck('id')->map(fn ($id): int => (int) $id)->all();
        $students = $centerIds === []
            ? 0
            : $this->access->admissionQuery($user)
                ->whereIn('center_id', $centerIds)
                ->where('status', AdmissionStatus::Confirmed)
                ->count();

        $employeeUrl = OrgUserResource::getUrl();
        if ($scope['center_id'] !== null) {
            $employeeUrl = OrgUserResource::getUrl('index', [
                'employees' => 1,
                'center' => $scope['center_id'],
            ]);
        }

        $studentFilters = ['status' => ['value' => AdmissionStatus::Confirmed->value]];
        if ($scope['center_id'] !== null) {
            $studentFilters['center_id'] = ['value' => $scope['center_id']];
        }

        return [
            [
                'key' => 'centers',
                'label' => 'Total Centers',
                'value' => (string) $centers->count(),
                'hint' => '',
                'url' => CenterResource::getUrl(),
                'tone' => 'navy',
                'icon' => 'centers',
            ],
            [
                'key' => 'employees',
                'label' => 'Total Employees',
                'value' => (string) $employees->count(),
                'hint' => '',
                'url' => $employeeUrl,
                'tone' => 'royal',
                'icon' => 'employees',
                'select_center' => $scope['center_id'],
            ],
            [
                'key' => 'students',
                'label' => 'Active Students',
                'value' => (string) $students,
                'hint' => '',
                'url' => FilamentFilterUrl::for(AdmissionResource::class, $studentFilters),
                'tone' => 'teal',
                'icon' => 'students',
                'select_center' => $scope['center_id'],
            ],
            [
                'key' => 'attendance',
                'label' => "Today's Attendance",
                'value' => $attendance['label'],
                'hint' => $attendance['detail'],
                'hint_extra' => $attendance['pending_detail'],
                'url' => $attendance['url'],
                'tone' => 'mint',
                'icon' => 'attendance',
                'progress' => $attendance['percent'],
            ],
            [
                'key' => 'activity',
                'label' => "Today's Activity",
                'value' => (string) $activityCount,
                'hint' => 'Today',
                'url' => AdminTodayActivity::getUrl(),
                'tone' => 'sky',
                'icon' => 'activity',
            ],
        ];
    }

    /**
     * @param  list<int>  $centerIds
     * @return list<array<string, mixed>>
     */
    private function finance(array $centerIds, int $month, int $year, ?int $projectId = null, ?int $centerId = null): array
    {
        $from = Carbon::create($year, $month, 1, 0, 0, 0, AttendanceCalendar::TIMEZONE)->startOfMonth();
        $to = $from->copy()->endOfMonth();
        $ids = $centerIds === [] ? [-1] : $centerIds;

        $monthlyExpenses = (float) ExpenseItem::query()
            ->whereHas('claim', function (Builder $claim) use ($ids): void {
                $claim->whereIn('center_id', $ids)
                    ->where('status', ExpenseClaimStatus::Approved->value);
            })
            ->whereDate('expense_date', '>=', $from->toDateString())
            ->whereDate('expense_date', '<=', $to->toDateString())
            ->where(function (Builder $query): void {
                $query->whereNull('type')
                    ->orWhere('type', '!=', CenterExpenseCategory::StaffSalary->value);
            })
            ->sum('amount');

        $pendingExpenses = (float) ExpenseClaim::query()
            ->whereIn('center_id', $ids)
            ->where('status', ExpenseClaimStatus::Approved->value)
            ->where('payment_status', ExpensePaymentStatus::Unpaid->value)
            ->sum('total_amount');

        $walletBalance = (float) CenterWallet::query()
            ->whereIn('center_id', $ids)
            ->sum('balance');

        $runIds = PayrollRun::query()
            ->whereIn('center_id', $ids)
            ->where('month', $month)
            ->where('year', $year)
            ->pluck('id');

        $netPayroll = $runIds->isEmpty()
            ? 0.0
            : (float) PayrollEmployeeLine::query()->whereIn('payroll_run_id', $runIds)->sum('net_payable');

        $salaryPaid = (float) PayrollPayment::query()
            ->whereIn('center_id', $ids)
            ->where('kind', 'salary')
            ->whereDate('payment_date', '>=', $from->toDateString())
            ->whereDate('payment_date', '<=', $to->toDateString())
            ->sum('amount');

        $payableRunIds = PayrollRun::query()
            ->whereIn('center_id', $ids)
            ->where('month', $month)
            ->where('year', $year)
            ->whereIn('status', [PayrollRun::APPROVED, PayrollRun::PARTIALLY_PAID, PayrollRun::PAID])
            ->pluck('id');

        $pendingSalary = 0.0;
        if ($payableRunIds->isNotEmpty()) {
            $pendingSalary = (float) PayrollEmployeeLine::query()
                ->whereIn('payroll_run_id', $payableRunIds)
                ->selectRaw('COALESCE(SUM(CASE WHEN net_payable > paid_amount THEN net_payable - paid_amount ELSE 0 END), 0) as pending')
                ->value('pending');
        }

        $monthStart = $from->toDateString();
        $monthEnd = $to->toDateString();
        $asOf = now(AttendanceCalendar::TIMEZONE)->toDateString();
        $monthlyInterest = 0.0;
        $claimIds = ExpenseItem::query()
            ->whereHas('claim', function (Builder $claim) use ($ids): void {
                $claim->whereIn('center_id', $ids)
                    ->where('status', ExpenseClaimStatus::Approved->value);
            })
            ->whereDate('expense_date', '>=', $monthStart)
            ->whereDate('expense_date', '<=', $monthEnd)
            ->where(function (Builder $query): void {
                $query->whereNull('type')
                    ->orWhere('type', '!=', CenterExpenseCategory::StaffSalary->value);
            })
            ->pluck('expense_claim_id')
            ->unique()
            ->all();
        $calculator = app(\App\Services\Expenses\ExpenseInterestCalculator::class);
        foreach (ExpenseClaim::query()->whereIn('id', $claimIds === [] ? [-1] : $claimIds)->get() as $claim) {
            $monthlyInterest += (float) $calculator->statement($claim, $asOf)['accrued_interest'];
        }
        $monthlyIncluding = $monthlyExpenses + $monthlyInterest;

        return [
            [
                'label' => 'Monthly Expenses',
                'value' => $this->compactInr($monthlyIncluding),
                'exact' => $this->inr($monthlyIncluding),
                'raw' => $monthlyIncluding,
                'hint' => 'Selected month · Original '.$this->inr($monthlyExpenses).' · Interest '.$this->inr($monthlyInterest).' · as of '.$asOf,
                'url' => ExpenseFinancialReports::getUrl().'?'.http_build_query(array_filter([
                    'from' => $monthStart,
                    'to' => $monthEnd,
                    'scheme_id' => $projectId,
                    'center_id' => $centerId,
                ])),
                'tone' => 'peach',
                'icon' => 'receipt',
            ],
            [
                'label' => 'Pending Expense Payments',
                'value' => $this->compactInr($pendingExpenses),
                'exact' => $this->inr($pendingExpenses),
                'raw' => $pendingExpenses,
                'hint' => 'Current outstanding',
                'url' => ExpenseClaimResource::getUrl().'?tab=pending',
                'tone' => 'amber',
                'icon' => 'pending-pay',
            ],
            [
                'label' => 'Total Center Wallet Balance',
                'value' => $this->compactInr($walletBalance),
                'exact' => $this->inr($walletBalance),
                'raw' => $walletBalance,
                'hint' => 'Current balance',
                'url' => CenterWalletOverview::getUrl(),
                'tone' => 'teal',
                'icon' => 'wallet',
            ],
            [
                'label' => 'Monthly Net Payroll',
                'value' => $this->compactInr($netPayroll),
                'exact' => $this->inr($netPayroll),
                'raw' => $netPayroll,
                'hint' => 'Selected month',
                'url' => PayrollPage::getUrl().'?section=history&month='.$month.'&year='.$year,
                'tone' => 'purple',
                'icon' => 'payroll',
            ],
            [
                'label' => 'Salary Paid',
                'value' => $this->compactInr($salaryPaid),
                'exact' => $this->inr($salaryPaid),
                'raw' => $salaryPaid,
                'hint' => 'Selected month',
                'url' => PayrollPage::getUrl().'?section=payments&month='.$month.'&year='.$year,
                'tone' => 'mint',
                'icon' => 'paid',
            ],
            [
                'label' => 'Pending Salary Payment',
                'value' => $this->compactInr($pendingSalary),
                'exact' => $this->inr($pendingSalary),
                'raw' => $pendingSalary,
                'hint' => 'Current outstanding',
                'url' => PayrollPage::getUrl().'?section=payments&month='.$month.'&year='.$year,
                'tone' => 'rose',
                'icon' => 'outstanding',
            ],
        ];
    }

    /**
     * @param  list<int>  $centerIds
     * @return list<array<string, mixed>>
     */
    private function pendingActions(User $user, array $centerIds): array
    {
        $ids = $centerIds === [] ? [-1] : $centerIds;

        $expenseApprovals = ExpenseClaim::query()
            ->whereIn('center_id', $ids)
            ->whereIn('status', [
                ExpenseClaimStatus::PendingCenterManager->value,
                ExpenseClaimStatus::PendingCenterCoordinator->value,
                ExpenseClaimStatus::PendingDirector->value,
                ExpenseClaimStatus::PendingFinal->value,
                ExpenseClaimStatus::NeedsResolution->value,
            ])
            ->count();

        $salaryApprovals = PayrollRun::query()
            ->whereIn('center_id', $ids)
            ->whereIn('status', [PayrollRun::PENDING_COORDINATOR, PayrollRun::PENDING_DIRECTOR])
            ->count();

        $corrections = AttendanceCorrectionRequest::query()
            ->whereIn('center_id', $ids)
            ->whereIn('status', ['pending_coordinator', 'pending_director', 'pending_manager'])
            ->count();

        $advances = SalaryAdvanceRequest::query()
            ->whereIn('center_id', $ids)
            ->whereIn('status', [
                SalaryAdvanceRequest::PENDING_MANAGER,
                SalaryAdvanceRequest::PENDING_COORDINATOR,
                SalaryAdvanceRequest::PENDING_DIRECTOR,
            ])
            ->count();

        $admissions = $this->access->admissionQuery($user)
            ->whereIn('center_id', $ids)
            ->where('status', AdmissionStatus::Submitted)
            ->count();

        return [
            [
                'label' => 'Expense Approvals',
                'count' => $expenseApprovals,
                'url' => ExpenseClaimResource::getUrl().'?tab=pending',
                'icon' => 'expense-approval',
                'tone' => 'sky',
            ],
            [
                'label' => 'Salary Approvals',
                'count' => $salaryApprovals,
                'url' => PayrollPage::getUrl().'?section=approvals',
                'icon' => 'salary-approval',
                'tone' => 'royal',
            ],
            [
                'label' => 'Attendance Corrections',
                'count' => $corrections,
                'url' => PayrollPage::getUrl().'?section=corrections',
                'icon' => 'correction',
                'tone' => 'navy',
            ],
            [
                'label' => 'Salary Advance Requests',
                'count' => $advances,
                'url' => PayrollPage::getUrl().'?section=advances',
                'icon' => 'advance',
                'tone' => 'teal',
            ],
            [
                'label' => 'Pending Admissions',
                'count' => $admissions,
                'url' => FilamentFilterUrl::for(AdmissionResource::class, [
                    'status' => ['value' => AdmissionStatus::Submitted->value],
                ]),
                'icon' => 'admission',
                'tone' => 'mint',
            ],
        ];
    }

    /**
     * @param  list<int>  $centerIds
     * @return array<string, mixed>
     */
    private function incomeExpenseTrend(array $centerIds, int $month, int $year): array
    {
        $end = Carbon::create($year, $month, 1, 0, 0, 0, AttendanceCalendar::TIMEZONE)->startOfMonth();
        $ids = $centerIds === [] ? [-1] : $centerIds;
        $labels = [];
        $expenseValues = [];
        $incomeValues = [];
        $expenseFormatted = [];
        $incomeFormatted = [];

        for ($i = 5; $i >= 0; $i--) {
            $cursor = $end->copy()->subMonths($i);
            $from = $cursor->copy()->startOfMonth()->toDateString();
            $to = $cursor->copy()->endOfMonth()->toDateString();
            $expense = (float) ExpenseItem::query()
                ->whereHas('claim', function (Builder $claim) use ($ids): void {
                    $claim->whereIn('center_id', $ids)
                        ->where('status', ExpenseClaimStatus::Approved->value);
                })
                ->whereDate('expense_date', '>=', $from)
                ->whereDate('expense_date', '<=', $to)
                ->where(function (Builder $query): void {
                    $query->whereNull('type')
                        ->orWhere('type', '!=', CenterExpenseCategory::StaffSalary->value);
                })
                ->sum('amount');
            $income = (float) CenterIncome::query()
                ->whereIn('center_id', $ids)
                ->where('status', '!=', CenterIncomeStatus::Cancelled->value)
                ->whereDate('income_date', '>=', $from)
                ->whereDate('income_date', '<=', $to)
                ->sum('amount');
            $labels[] = $cursor->format('M Y');
            $expenseValues[] = $expense;
            $incomeValues[] = $income;
            $expenseFormatted[] = $this->inr($expense);
            $incomeFormatted[] = $this->inr($income);
        }

        return [
            'labels' => $labels,
            'values' => $expenseValues,
            'formatted' => $expenseFormatted,
            'expense_values' => $expenseValues,
            'income_values' => $incomeValues,
            'expense_formatted' => $expenseFormatted,
            'income_formatted' => $incomeFormatted,
            'expense_basis' => 'Approved expense items excluding staff salary',
            'income_basis' => 'Recorded center income excluding cancelled receipts',
            'max' => max(1, ...array_merge($expenseValues, $incomeValues)),
        ];
    }

    /**
     * @param  list<int>  $centerIds
     * @return array<string, mixed>
     */
    private function interestSummary(User $user, array $centerIds, ?int $centerId, ?int $projectId): array
    {
        $service = app(IncomeAdjustmentService::class);
        if ($centerId !== null) {
            $summary = $service->dashboard($user, $centerId);
        } elseif ($projectId !== null && $centerIds !== []) {
            $summary = $this->mergeInterestSummaries($user, $centerIds);
        } elseif (count($centerIds) === 1) {
            $summary = $service->dashboard($user, $centerIds[0]);
        } else {
            $summary = $service->dashboard($user);
        }

        $cards = [
            ['label' => 'Total Paid Expenses', 'value' => $this->compactInr($summary['total_paid_expenses'] ?? 0), 'exact' => $this->inr($summary['total_paid_expenses'] ?? 0)],
            ['label' => 'Total Income Received', 'value' => $this->compactInr($summary['total_income_received'] ?? 0), 'exact' => $this->inr($summary['total_income_received'] ?? 0)],
            ['label' => 'Total Accrued Interest', 'value' => $this->compactInr($summary['total_accrued_interest'] ?? 0), 'exact' => $this->inr($summary['total_accrued_interest'] ?? 0)],
            ['label' => 'Interest Closed Principal', 'value' => $this->compactInr($summary['interest_closed_principal'] ?? 0), 'exact' => $this->inr($summary['interest_closed_principal'] ?? 0)],
            ['label' => 'Interest Active Principal', 'value' => $this->compactInr($summary['interest_active_principal'] ?? 0), 'exact' => $this->inr($summary['interest_active_principal'] ?? 0)],
            ['label' => 'Net Outstanding Including Interest', 'value' => $this->compactInr($summary['net_outstanding_including_interest'] ?? 0), 'exact' => $this->inr($summary['net_outstanding_including_interest'] ?? 0)],
        ];

        return $summary + [
            'cards' => $cards,
            'links' => [
                ['label' => 'Total Expenses Including Interest', 'value' => $this->inr($summary['total_expenses_including_interest'] ?? 0)],
                ['label' => 'Current Monthly Interest', 'value' => $this->inr($summary['current_monthly_interest'] ?? 0)],
                ['label' => 'Unallocated Income', 'value' => $this->inr($summary['total_unadjusted_income'] ?? 0)],
                ['label' => 'Paid Dates Pending Verification', 'value' => (string) ($summary['paid_dates_pending_verification'] ?? 0)],
            ],
            'url' => \App\Filament\Pages\IncomeInterestAdjustment::getUrl(),
            'report_url' => ExpenseFinancialReports::getUrl().'?report=interest',
        ];
    }

    /**
     * @param  list<int>  $centerIds
     * @return array<string, mixed>
     */
    private function mergeInterestSummaries(User $user, array $centerIds): array
    {
        $service = app(IncomeAdjustmentService::class);
        $merged = [
            'as_of' => null,
            'total_paid_expenses' => '0.00',
            'total_income_received' => '0.00',
            'total_adjusted_income' => '0.00',
            'total_unadjusted_income' => '0.00',
            'interest_closed_principal' => '0.00',
            'interest_active_principal' => '0.00',
            'unverified_principal' => '0.00',
            'total_accrued_interest' => '0.00',
            'total_expenses_including_interest' => '0.00',
            'net_outstanding_including_interest' => '0.00',
            'current_monthly_interest' => '0.00',
            'paid_dates_pending_verification' => 0,
            'centers' => [],
        ];

        foreach ($centerIds as $id) {
            $part = $service->dashboard($user, $id);
            $merged['as_of'] = $part['as_of'] ?? $merged['as_of'];
            foreach ([
                'total_paid_expenses',
                'total_income_received',
                'total_adjusted_income',
                'total_unadjusted_income',
                'interest_closed_principal',
                'interest_active_principal',
                'unverified_principal',
                'total_accrued_interest',
                'total_expenses_including_interest',
                'net_outstanding_including_interest',
                'current_monthly_interest',
            ] as $key) {
                $merged[$key] = Money::add($merged[$key], (string) ($part[$key] ?? '0.00'));
            }
            $merged['paid_dates_pending_verification'] += (int) ($part['paid_dates_pending_verification'] ?? 0);
            $merged['centers'] = array_merge($merged['centers'], $part['centers'] ?? []);
        }

        return $merged;
    }

    /**
     * @param  Collection<int, Center>  $centers
     * @param  Collection<int, Employee>  $employees
     * @return list<array<string, mixed>>
     */
    private function centerRows(Collection $centers, Collection $employees, int $month, int $year): array
    {
        $centerIds = $centers->pluck('id')->map(fn ($id): int => (int) $id)->all();
        if ($centerIds === []) {
            return [];
        }

        $today = AttendanceCalendar::today();
        $classified = $this->classifyEmployees($employees, $centers, $today);
        $activity = FieldActivity::query()
            ->selectRaw('center_id, COUNT(*) as total')
            ->whereIn('center_id', $centerIds)
            ->whereDate('activity_at', $today->toDateString())
            ->groupBy('center_id')
            ->pluck('total', 'center_id');
        $students = Admission::query()
            ->selectRaw('center_id, COUNT(*) as total')
            ->whereIn('center_id', $centerIds)
            ->where('status', AdmissionStatus::Confirmed)
            ->groupBy('center_id')
            ->pluck('total', 'center_id');

        $from = Carbon::create($year, $month, 1, 0, 0, 0, AttendanceCalendar::TIMEZONE)->startOfMonth();
        $to = $from->copy()->endOfMonth();
        $expenses = ExpenseItem::query()
            ->selectRaw('expense_claims.center_id as center_id, COALESCE(SUM(expense_items.amount), 0) as total')
            ->join('expense_claims', 'expense_claims.id', '=', 'expense_items.expense_claim_id')
            ->whereIn('expense_claims.center_id', $centerIds)
            ->where('expense_claims.status', ExpenseClaimStatus::Approved->value)
            ->whereDate('expense_items.expense_date', '>=', $from->toDateString())
            ->whereDate('expense_items.expense_date', '<=', $to->toDateString())
            ->where(function (Builder $query): void {
                $query->whereNull('expense_items.type')
                    ->orWhere('expense_items.type', '!=', CenterExpenseCategory::StaffSalary->value);
            })
            ->groupBy('expense_claims.center_id')
            ->pluck('total', 'center_id');
        $pending = ExpenseClaim::query()
            ->selectRaw('center_id, COALESCE(SUM(total_amount), 0) as total')
            ->whereIn('center_id', $centerIds)
            ->where('status', ExpenseClaimStatus::Approved->value)
            ->where('payment_status', ExpensePaymentStatus::Unpaid->value)
            ->groupBy('center_id')
            ->pluck('total', 'center_id');

        $employeeCounts = $employees->groupBy('center_id')->map->count();
        $income = CenterIncome::query()
            ->selectRaw('center_id, COALESCE(SUM(amount), 0) as total')
            ->whereIn('center_id', $centerIds)
            ->where('status', '!=', CenterIncomeStatus::Cancelled->value)
            ->groupBy('center_id')
            ->pluck('total', 'center_id');
        $interestByCenter = [];
        $admin = auth()->user();
        if ($admin instanceof User && $admin->isAdmin()) {
            foreach (app(IncomeAdjustmentService::class)->dashboard($admin)['centers'] ?? [] as $row) {
                $interestByCenter[(int) $row['center_id']] = $row;
            }
        }

        return $centers->map(function (Center $center) use ($classified, $activity, $students, $expenses, $pending, $employeeCounts, $income, $interestByCenter): array {
            $eligible = $classified->where('center_id', (int) $center->id)->where('eligible', true);
            $present = $eligible->where('bucket', 'present')->count();
            $eligibleCount = $eligible->count();
            $expenseTotal = (float) ($expenses[$center->id] ?? 0);
            $pendingTotal = (float) ($pending[$center->id] ?? 0);
            $incomeTotal = (float) ($income[$center->id] ?? 0);
            $interestRow = $interestByCenter[(int) $center->id] ?? [];
            $accrued = (float) ($interestRow['total_accrued_interest'] ?? 0);
            $paid = (string) ($interestRow['total_paid_expenses'] ?? '0.00');
            $active = (string) ($interestRow['interest_active_principal'] ?? '0.00');
            $net = (float) Money::add($active, (string) ($interestRow['total_accrued_interest'] ?? '0.00'));

            return [
                'id' => (int) $center->id,
                'name' => (string) $center->name,
                'employees' => (int) ($employeeCounts[$center->id] ?? 0),
                'attendance' => $present,
                'attendance_label' => $present.'/'.$eligibleCount,
                'students' => (int) ($students[$center->id] ?? 0),
                'activity' => (int) ($activity[$center->id] ?? 0),
                'expenses' => $expenseTotal,
                'expenses_label' => $this->inr($expenseTotal),
                'pending_expenses' => $pendingTotal,
                'pending_expenses_label' => $this->inr($pendingTotal),
                'income' => $incomeTotal,
                'income_label' => $this->inr($incomeTotal),
                'accrued_interest' => $accrued,
                'accrued_interest_label' => $this->inr($accrued),
                'net_outstanding' => $net,
                'net_outstanding_label' => $this->inr($net),
                'paid_expenses' => $paid,
            ];
        })->all();
    }

    /**
     * @return list<array{label: string, url: string, icon: string}>
     */
    private function quickActions(User $user): array
    {
        $actions = [];

        if (CenterResource::canCreate()) {
            $actions[] = ['label' => 'Create Center', 'url' => CenterResource::getUrl('create'), 'icon' => 'create-center'];
        }
        if (OrgUserResource::canCreate()) {
            $actions[] = ['label' => 'Create User', 'url' => OrgUserResource::getUrl('create'), 'icon' => 'create-user'];
        }
        if (DeviceManagement::canAccess()) {
            $actions[] = ['label' => 'Device Management', 'url' => DeviceManagement::getUrl(), 'icon' => 'devices'];
        }
        if (ExpenseFinancialReports::canAccess()) {
            $actions[] = ['label' => 'Financial Reports', 'url' => ExpenseFinancialReports::getUrl(), 'icon' => 'reports'];
        }
        if (PayrollReports::canAccess()) {
            $actions[] = ['label' => 'Payroll Reports', 'url' => PayrollReports::getUrl(), 'icon' => 'payroll'];
        }
        if (AppUpdateSettings::canAccess()) {
            $actions[] = ['label' => 'App Update Settings', 'url' => AppUpdateSettings::getUrl(), 'icon' => 'settings'];
        }

        return $actions;
    }

    public function openCenterUrl(User $user, int $centerId, string $target): string
    {
        $this->assertAdmin($user);
        app(AdminCenterContext::class)->select($user, $centerId);

        return match ($target) {
            'activity' => TeamActivityResource::getUrl(),
            'attendance' => AttendanceResource::getUrl(),
            'admissions' => AdmissionResource::getUrl(),
            default => CenterDashboard::getUrl(),
        };
    }
}
