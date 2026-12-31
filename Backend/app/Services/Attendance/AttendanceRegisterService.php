<?php

namespace App\Services\Attendance;

use App\Models\Attendance;
use App\Models\AttendanceCorrectionRequest;
use App\Models\Center;
use App\Models\CenterHoliday;
use App\Models\CenterPayrollSetting;
use App\Models\Employee;
use App\Models\User;
use App\Services\OrganizationAccessService;
use App\Support\AttendanceCalendar;
use App\Support\PublicStorage;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class AttendanceRegisterService
{
    /** @var array<string, true> */
    private array $holidayKeys = [];

    /** @var array<int, list<int>> */
    private array $weeklyOffs = [];

    public function __construct(
        private readonly OrganizationAccessService $access,
        private readonly AttendanceStatusCalculator $calculator,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return array{data: list<array<string, mixed>>, meta: array<string, mixed>}
     */
    public function register(User $user, array $filters): array
    {
        $window = $this->window($filters);
        $centerId = isset($filters['center_id']) ? (int) $filters['center_id'] : null;
        if ($centerId !== null && $centerId < 1) {
            $centerId = null;
        }
        if ($centerId !== null) {
            $this->access->assertCanViewCenter($user, $centerId);
        }

        $employeeId = isset($filters['employee_id']) ? (int) $filters['employee_id'] : null;
        $employees = $this->employees($user, $centerId, $employeeId, $window['from'], $window['to']);
        $this->loadOffDays($employees, $window['from'], $window['to']);
        $focus = $window['focus'];
        $dates = $employeeId !== null
            ? $this->dates($window['from'], $window['to'])
            : [$focus];

        $rows = [];
        foreach ($dates as $date) {
            foreach ($this->dayRows($employees, $date) as $row) {
                $rows[] = $row;
            }
        }

        $status = strtolower(trim((string) ($filters['status'] ?? '')));
        if ($status !== '' && $status !== 'all') {
            $rows = array_values(array_filter($rows, fn (array $row): bool => $this->matchesStatus($row, $status)));
        }

        $summaryRows = array_values(array_filter(
            $this->dayRows($employees, $focus),
            fn (array $row): bool => $status === '' || $status === 'all' || $this->matchesStatus($row, $status),
        ));

        return [
            'data' => $rows,
            'meta' => [
                'filter' => $window['filter'],
                'date' => $focus,
                'date_from' => $window['from'],
                'date_to' => $window['to'],
                'timezone' => AttendanceCalendar::TIMEZONE,
                'centers' => $this->centerOptions($user),
                'employees' => $employees->map(fn (Employee $employee): array => [
                    'id' => (int) $employee->id,
                    'name' => (string) $employee->full_name,
                    'designation' => $this->designation($employee),
                    'center_id' => $employee->center_id !== null ? (int) $employee->center_id : null,
                ])->values()->all(),
                'summary' => $this->summary($summaryRows, count($employees)),
                'employee_view' => $employeeId !== null,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function detail(User $user, Attendance $attendance): array
    {
        $this->access->assertCanViewAttendance($user, $attendance);
        $attendance->load(['employee.center:id,name', 'employee.user']);
        $date = $attendance->attendance_date->toDateString();
        $sessions = Attendance::query()
            ->where('employee_id', $attendance->employee_id)
            ->whereDate('attendance_date', $date)
            ->orderBy('punch_in_time')
            ->orderBy('id')
            ->get();
        $row = $this->rowFor($attendance->employee, $date, $sessions);
        $events = [];
        foreach ($sessions as $session) {
            if (filled($session->punch_in_time)) {
                $events[] = $this->event('Punch In', $session->punchInAt(), $session->punch_in_location, $session->punch_in_photo);
            }
            if (filled($session->punch_out_time)) {
                $events[] = $this->event('Punch Out', $this->punchOutAt($session), $session->punch_out_location, $session->punch_out_photo);
            }
        }

        $corrections = AttendanceCorrectionRequest::query()
            ->where('employee_id', $attendance->employee_id)
            ->whereDate('attendance_date', $date)
            ->orderByDesc('id')
            ->get()
            ->map(fn (AttendanceCorrectionRequest $item): array => [
                'id' => $item->id,
                'status' => $item->status,
                'original_status' => $item->original_status,
                'requested_status' => $item->requested_status,
                'original_punch_in' => $item->original_punch_in,
                'original_punch_out' => $item->original_punch_out,
                'requested_punch_in' => $item->requested_punch_in,
                'requested_punch_out' => $item->requested_punch_out,
                'reason' => $item->reason,
                'rejection_reason' => $item->rejection_reason,
                'decided_at' => $item->decided_at?->timezone(AttendanceCalendar::TIMEZONE)->toIso8601String(),
            ])
            ->values()
            ->all();

        return [
            'employee' => [
                'id' => $attendance->employee?->id,
                'full_name' => $attendance->employee?->full_name,
                'designation' => $this->designation($attendance->employee),
                'center_name' => $attendance->employee?->center?->name,
            ],
            'attendance' => $row,
            'events' => $events,
            'sessions' => $sessions->map(fn (Attendance $session): array => [
                'id' => $session->id,
                'punch_in_time' => $this->iso($session->punchInAt()),
                'punch_out_time' => $this->iso($this->punchOutAt($session)),
                'punch_in_location' => $session->punch_in_location,
                'punch_out_location' => $session->punch_out_location,
                'working_hours' => $this->calculator->formatWorkingHoursLabel($session),
                'remarks' => $session->remarks,
            ])->values()->all(),
            'corrections' => $corrections,
            'remarks' => $sessions->pluck('remarks')->filter()->unique()->values()->all(),
            'approval_status' => $attendance->approval_status,
            'rejection_reason' => $attendance->rejection_reason,
            'source' => $this->source($sessions),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function exportDocument(User $user, array $filters): array
    {
        $payload = $this->register($user, $filters);
        $centerId = ! empty($filters['center_id']) ? (int) $filters['center_id'] : null;
        $center = $centerId ? Center::query()->with('scheme')->find($centerId) : null;
        $centerName = $center?->name ?: 'All Centers';
        $organizationCenter = $center;
        if ($organizationCenter === null) {
            $fallbackId = (int) ($payload['meta']['centers'][0]['id'] ?? 0);
            $organizationCenter = $fallbackId > 0 ? Center::query()->with('scheme')->find($fallbackId) : null;
        }
        $organization = $organizationCenter?->scheme?->pia_legal_name
            ?: ($organizationCenter?->scheme?->name ?: 'SkillNexus ERP');
        $employeeName = 'All Employees';
        if (! empty($filters['employee_id'])) {
            $employeeName = collect($payload['meta']['employees'])->firstWhere('id', (int) $filters['employee_id'])['name'] ?? 'Employee';
        }
        $logoPath = public_path('brand/skillnexus-logo.png');
        $rows = array_map(function (array $row): array {
            $row['punch_in_label'] = $this->timeLabel($row['punch_in_time'] ?? null);
            $row['punch_out_label'] = $this->timeLabel($row['punch_out_time'] ?? null);

            return $row;
        }, $payload['data']);

        return [
            'title' => 'Attendance Register',
            'organization_name' => $organization,
            'center_name' => $centerName,
            'employee_name' => $employeeName,
            'period' => $payload['meta']['date_from'] === $payload['meta']['date_to']
                ? $payload['meta']['date']
                : $payload['meta']['date_from'].' to '.$payload['meta']['date_to'],
            'generated_at' => AttendanceCalendar::now()->format('d M Y, h:i A'),
            'logo' => is_file($logoPath) ? 'data:image/png;base64,'.base64_encode((string) file_get_contents($logoPath)) : null,
            'rows' => $rows,
            'summary' => $payload['meta']['summary'],
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{filter: string, from: string, to: string, focus: string, span: bool}
     */
    public function window(array $filters): array
    {
        $today = AttendanceCalendar::today()->toDateString();
        $yesterday = AttendanceCalendar::today()->subDay()->toDateString();
        $filter = strtolower(trim((string) ($filters['filter'] ?? 'today')));
        $date = $this->dateString($filters['date'] ?? null) ?? $today;
        $from = $this->dateString($filters['date_from'] ?? $filters['from'] ?? null);
        $to = $this->dateString($filters['date_to'] ?? $filters['to'] ?? null);
        $month = filled($filters['month'] ?? null) ? (string) $filters['month'] : AttendanceCalendar::today()->format('Y-m');

        if ($filter === '' || $filter === 'today') {
            $from = $to = $today;
            $filter = 'today';
        } elseif ($filter === 'yesterday') {
            $from = $to = $yesterday;
        } elseif ($filter === 'date') {
            $from = $to = $date;
        } elseif ($filter === 'month') {
            try {
                $start = Carbon::createFromFormat('Y-m', $month, AttendanceCalendar::TIMEZONE)->startOfMonth();
            } catch (\Throwable) {
                $start = AttendanceCalendar::today()->copy()->startOfMonth();
            }
            $from = $start->toDateString();
            $to = $start->copy()->endOfMonth()->toDateString();
            if ($to > $today) {
                $to = $today;
            }
        } else {
            $filter = 'range';
            $from ??= $today;
            $to ??= $today;
            if ($from > $to) {
                [$from, $to] = [$to, $from];
            }
        }

        $focus = $this->dateString($filters['focus_date'] ?? null) ?? ($filter === 'today' ? $today : $to);
        if ($focus < $from) {
            $focus = $from;
        }
        if ($focus > $to) {
            $focus = $to;
        }

        return [
            'filter' => $filter,
            'from' => $from,
            'to' => $to,
            'focus' => $focus,
            'span' => $from !== $to,
        ];
    }

    /**
     * @return Collection<int, Employee>
     */
    private function employees(User $user, ?int $centerId, ?int $employeeId, string $from, string $to): Collection
    {
        $active = $this->access->fieldEmployeeQuery($user)->with(['center:id,name', 'user']);
        $this->scopeCenter($active, $centerId);
        if ($employeeId !== null && $employeeId > 0) {
            $active->whereKey($employeeId);
        }
        $employees = $active->orderBy('full_name')->get()->keyBy('id');

        $recordedIds = Attendance::query()
            ->whereDate('attendance_date', '>=', $from)
            ->whereDate('attendance_date', '<=', $to)
            ->whereIn('employee_id', $this->access->employeeQuery($user)->select('id'))
            ->when($employeeId !== null && $employeeId > 0, fn ($query) => $query->where('employee_id', $employeeId))
            ->pluck('employee_id')
            ->map(fn ($id): int => (int) $id)
            ->unique()
            ->all();
        $missing = array_values(array_diff($recordedIds, $employees->keys()->all()));
        if ($missing !== []) {
            $extra = $this->access->employeeQuery($user)
                ->with(['center:id,name', 'user'])
                ->whereIn('id', $missing);
            $this->scopeCenter($extra, $centerId);
            foreach ($extra->get() as $employee) {
                $employees->put($employee->id, $employee);
            }
        }

        return $employees->sortBy(fn (Employee $employee): string => (string) $employee->full_name)->values();
    }

    private function scopeCenter($query, ?int $centerId): void
    {
        if ($centerId !== null) {
            $query->where('center_id', $centerId);
        }
    }

    /**
     * @param  Collection<int, Employee>  $employees
     */
    private function loadOffDays(Collection $employees, string $from, string $to): void
    {
        $centerIds = $employees->pluck('center_id')->filter()->map(fn ($id): int => (int) $id)->unique()->values()->all();
        $this->holidayKeys = [];
        $this->weeklyOffs = [];
        if ($centerIds === []) {
            return;
        }

        CenterHoliday::query()
            ->whereIn('center_id', $centerIds)
            ->whereDate('holiday_date', '>=', $from)
            ->whereDate('holiday_date', '<=', $to)
            ->where(function ($query): void {
                $query->whereNull('is_active')->orWhere('is_active', true);
            })
            ->get(['center_id', 'holiday_date'])
            ->each(function (CenterHoliday $holiday): void {
                $this->holidayKeys[(int) $holiday->center_id.'|'.$holiday->holiday_date->toDateString()] = true;
            });

        $this->weeklyOffs = CenterPayrollSetting::query()
            ->whereIn('center_id', $centerIds)
            ->get(['center_id', 'weekly_off_days'])
            ->mapWithKeys(fn (CenterPayrollSetting $setting): array => [
                (int) $setting->center_id => array_map('intval', $setting->weekly_off_days ?? [0]),
            ])
            ->all();
    }

    /**
     * @param  Collection<int, Employee>  $employees
     * @return list<array<string, mixed>>
     */
    private function dayRows(Collection $employees, string $date): array
    {
        if ($employees->isEmpty()) {
            return [];
        }

        $ids = $employees->pluck('id')->all();
        $records = Attendance::query()
            ->whereIn('employee_id', $ids)
            ->whereDate('attendance_date', $date)
            ->orderBy('id')
            ->get()
            ->groupBy(fn (Attendance $attendance): int => (int) $attendance->employee_id);

        $rows = [];
        foreach ($employees as $employee) {
            $rows[] = $this->rowFor($employee, $date, $records->get((int) $employee->id, collect()));
        }

        return $rows;
    }

    /**
     * @param  Collection<int, Attendance>  $sessions
     * @return array<string, mixed>
     */
    private function rowFor(?Employee $employee, string $date, Collection $sessions): array
    {
        $day = Carbon::parse($date, AttendanceCalendar::TIMEZONE)->startOfDay();
        $best = $sessions->sortByDesc(fn (Attendance $attendance): int => $attendance->workingDurationMinutes() ?? -1)->first();
        $status = $this->calculator->classifyWorkingDay($best, $day);
        $open = $sessions->contains(fn (Attendance $attendance): bool => filled($attendance->punch_in_time) && blank($attendance->punch_out_time));
        $pairedMinutes = $sessions->sum(fn (Attendance $attendance): int => $attendance->workingDurationMinutes() ?? 0);
        $hasPair = $sessions->contains(fn (Attendance $attendance): bool => $attendance->workingDurationMinutes() !== null);
        if ($open) {
            $status = AttendanceStatusCalculator::STATUS_PUNCHED_IN;
        } elseif ($hasPair && ! in_array($status, AttendanceStatusCalculator::PRESERVED_STATUSES, true)) {
            $status = $this->calculator->calculateFromMinutes($pairedMinutes, true, true);
        }
        if ($sessions->contains(fn (Attendance $attendance): bool => $attendance->attendance_status === AttendanceStatusCalculator::STATUS_LEAVE)) {
            $status = AttendanceStatusCalculator::STATUS_LEAVE;
        } elseif ($sessions->isEmpty() || $sessions->every(fn (Attendance $attendance): bool => blank($attendance->punch_in_time))) {
            $off = $this->offDay($employee, $day);
            if ($off !== null && $status !== AttendanceStatusCalculator::STATUS_LEAVE) {
                $status = $off;
            }
        }

        $firstIn = null;
        $lastOut = null;
        $minutes = 0;
        $hasPair = false;
        foreach ($sessions as $session) {
            $in = $session->punchInAt();
            $out = $this->punchOutAt($session);
            if ($in !== null && ($firstIn === null || $in->lt($firstIn))) {
                $firstIn = $in;
            }
            if ($out !== null && ($lastOut === null || $out->gt($lastOut))) {
                $lastOut = $out;
            }
            $duration = $session->workingDurationMinutes();
            if ($duration !== null) {
                $minutes += $duration;
                $hasPair = true;
            }
        }

        $primary = $sessions->first();

        return [
            'id' => $primary?->id,
            'employee_id' => $employee?->id,
            'employee_name' => $employee?->full_name,
            'designation' => $this->designation($employee),
            'center_id' => $employee?->center_id,
            'center_name' => $employee?->center?->name,
            'attendance_date' => $date,
            'day_name' => $day->format('l'),
            'punch_in_time' => $this->iso($firstIn),
            'punch_out_time' => $this->iso($lastOut),
            'working_hours' => $open ? 'Running' : ($hasPair ? $this->calculator->formatMinutes($minutes) : null),
            'total_working_minutes' => $hasPair ? $minutes : null,
            'attendance_status' => $status,
            'status_label' => $this->statusLabel($status),
            'not_punched_out' => $open,
            'session_count' => $sessions->count(),
            'has_attendance' => $sessions->isNotEmpty(),
        ];
    }

    private function offDay(?Employee $employee, Carbon $date): ?string
    {
        $centerId = (int) ($employee?->center_id ?? 0);
        if ($centerId < 1) {
            return null;
        }

        if (isset($this->holidayKeys[$centerId.'|'.$date->toDateString()])) {
            return 'Holiday';
        }

        $days = $this->weeklyOffs[$centerId] ?? [0];
        if (in_array((int) $date->dayOfWeek, $days, true)) {
            return AttendanceStatusCalculator::STATUS_WEEKLY_OFF;
        }

        return null;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array{total_employees: int, present: int, absent: int, not_punched_out: int}
     */
    private function summary(array $rows, int $employeeCount): array
    {
        $present = 0;
        $absent = 0;
        $open = 0;
        foreach ($rows as $row) {
            $status = (string) ($row['attendance_status'] ?? '');
            if (in_array($status, [AttendanceStatusCalculator::STATUS_PRESENT, AttendanceStatusCalculator::STATUS_HALF_DAY], true)) {
                $present++;
            }
            if ($status === AttendanceStatusCalculator::STATUS_ABSENT) {
                $absent++;
            }
            if (! empty($row['not_punched_out'])) {
                $open++;
            }
        }

        return [
            'total_employees' => $employeeCount,
            'present' => $present,
            'absent' => $absent,
            'not_punched_out' => $open,
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function matchesStatus(array $row, string $status): bool
    {
        $value = strtolower((string) ($row['attendance_status'] ?? ''));
        $label = strtolower((string) ($row['status_label'] ?? ''));

        return match ($status) {
            'present' => in_array($row['attendance_status'], [AttendanceStatusCalculator::STATUS_PRESENT, AttendanceStatusCalculator::STATUS_HALF_DAY], true),
            'absent' => $row['attendance_status'] === AttendanceStatusCalculator::STATUS_ABSENT,
            'not_punched_out', 'punched_in' => ! empty($row['not_punched_out']),
            'leave' => $row['attendance_status'] === AttendanceStatusCalculator::STATUS_LEAVE,
            'weekly_off' => in_array($row['attendance_status'], [AttendanceStatusCalculator::STATUS_WEEKLY_OFF, 'Holiday'], true),
            default => $value === $status || $label === $status,
        };
    }

    private function statusLabel(string $status): string
    {
        return match ($status) {
            AttendanceStatusCalculator::STATUS_LEAVE => 'On Leave',
            AttendanceStatusCalculator::STATUS_PUNCHED_IN => 'Not Punched Out',
            AttendanceStatusCalculator::STATUS_NOT_MARKED => 'Not Marked',
            'Holiday' => 'Holiday',
            default => $status,
        };
    }

    /**
     * @return list<string>
     */
    private function dates(string $from, string $to): array
    {
        $dates = [];
        $cursor = Carbon::parse($from, AttendanceCalendar::TIMEZONE)->startOfDay();
        $end = Carbon::parse($to, AttendanceCalendar::TIMEZONE)->startOfDay();
        $guard = 0;
        while ($cursor->lte($end) && $guard < 62) {
            $dates[] = $cursor->toDateString();
            $cursor->addDay();
            $guard++;
        }

        return $dates;
    }

    /**
     * @return list<array{id: int, name: string}>
     */
    private function centerOptions(User $user): array
    {
        return $this->access->centerQuery($user)
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn ($center): array => ['id' => (int) $center->id, 'name' => (string) $center->name])
            ->all();
    }

    private function designation(?Employee $employee): string
    {
        $designation = trim((string) ($employee?->designation ?? ''));

        return $designation !== '' ? $designation : 'Employee';
    }

    private function punchOutAt(Attendance $attendance): ?Carbon
    {
        $out = $attendance->punchOutAt();
        $in = $attendance->punchInAt();
        if ($out !== null && $in !== null && $out->lessThan($in)) {
            return $out->copy()->addDay();
        }

        return $out;
    }

    /**
     * @return array<string, mixed>
     */
    private function event(string $type, ?Carbon $time, mixed $location, mixed $photo): array
    {
        return [
            'type' => $type,
            'time' => $this->iso($time),
            'location' => filled($location) ? (string) $location : null,
            'photo_url' => PublicStorage::url(is_string($photo) ? $photo : null),
        ];
    }

    /**
     * @param  Collection<int, Attendance>  $sessions
     */
    private function source(Collection $sessions): ?string
    {
        if ($sessions->isEmpty()) {
            return null;
        }
        $mobile = $sessions->contains(fn (Attendance $attendance): bool => filled($attendance->punch_in_photo) || filled($attendance->punch_in_location));

        return $mobile ? 'Mobile' : 'Recorded attendance';
    }

    private function dateString(mixed $value): ?string
    {
        if (! filled($value)) {
            return null;
        }
        try {
            return Carbon::parse((string) $value, AttendanceCalendar::TIMEZONE)->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }

    private function iso(?Carbon $value): ?string
    {
        return $value?->timezone(AttendanceCalendar::TIMEZONE)->toIso8601String();
    }

    private function timeLabel(mixed $value): string
    {
        if (! filled($value)) {
            return '—';
        }
        try {
            return Carbon::parse((string) $value)->timezone(AttendanceCalendar::TIMEZONE)->format('h:i A');
        } catch (\Throwable) {
            return '—';
        }
    }
}
