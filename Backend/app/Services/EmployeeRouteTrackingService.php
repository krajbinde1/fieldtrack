<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Models\Attendance;
use App\Models\Employee;
use App\Models\EmployeeRoutePoint;
use App\Models\User;
use App\Support\AttendanceCalendar;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Authoritative route-session listing for Web counts and Mobile/API views.
 * A route session is an attendance row with a punch-in. Completed sessions stay
 * visible after punch-out. Open sessions that started yesterday remain active
 * after midnight, matching live tracking.
 */
class EmployeeRouteTrackingService
{
    public const FILTER_ACTIVE = 'active';

    public const FILTER_TODAY = 'today';

    public const FILTER_COMPLETED_TODAY = 'completed_today';

    public const FILTER_YESTERDAY = 'yesterday';

    public const FILTER_DATE = 'date';

    public const FILTER_RANGE = 'range';

    public function __construct(
        private readonly OrganizationAccessService $access,
        private readonly EmployeeRouteAnalysisService $analysis,
        private readonly LiveRouteTrackingService $live,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return array{data: list<array<string, mixed>>, meta: array<string, mixed>}
     */
    public function list(User $user, array $filters = []): array
    {
        $status = $this->listStatus($filters);
        $window = $this->resolveWindow($this->periodFilters($filters));
        $centerId = isset($filters['center_id']) ? (int) $filters['center_id'] : null;
        if ($centerId !== null && $centerId < 1) {
            $centerId = null;
        }
        if ($centerId !== null) {
            $this->access->assertCanViewCenter($user, $centerId);
        }

        $optionEmployees = $this->visibleEmployees($user, $centerId);
        $employees = $this->visibleEmployees($user, $centerId, $filters['search'] ?? null, $filters['employee_id'] ?? null);
        $employeeIds = $employees->pluck('id')->map(fn ($id): int => (int) $id)->all();
        $sessions = $this->sessionQuery($employeeIds, $window)
            ->with(['employee.user', 'employee.center:id,name'])
            ->orderByDesc('attendance_date')
            ->orderByDesc('punch_in_time')
            ->orderByDesc('id')
            ->get();

        $activeRoutes = $sessions->filter(fn (Attendance $attendance): bool => $this->isGenuinelyActive($attendance))->count();
        $completedRoutes = $sessions->filter(fn (Attendance $attendance): bool => filled($attendance->punch_out_time))->count();
        $totalRoutes = $sessions->count();

        if ($status === 'active') {
            $sessions = $sessions->filter(fn (Attendance $attendance): bool => $this->isGenuinelyActive($attendance))->values();
        } elseif ($status === 'completed') {
            $sessions = $sessions->filter(fn (Attendance $attendance): bool => filled($attendance->punch_out_time))->values();
        }

        $latestPoints = $this->latestPoints($sessions->pluck('id')->map(fn ($id): int => (int) $id)->all());
        $rows = $sessions->map(function (Attendance $attendance) use ($latestPoints): array {
            return $this->listItem($attendance, $latestPoints[$attendance->id] ?? null);
        })->values()->all();

        return [
            'data' => $rows,
            'meta' => [
                'filter' => $window['filter'],
                'status' => $status,
                'date' => $window['date'],
                'date_from' => $window['from'],
                'date_to' => $window['to'],
                'timezone' => AttendanceCalendar::TIMEZONE,
                'total_routes' => $totalRoutes,
                'active_routes' => $activeRoutes,
                'completed_routes' => $completedRoutes,
                'today_routes' => $totalRoutes,
                'completed_today' => $completedRoutes,
                'centers' => $this->centerOptions($user),
                'employees' => $optionEmployees->map(fn (Employee $employee): array => [
                    'id' => (int) $employee->id,
                    'name' => (string) $employee->full_name,
                    'designation' => $this->designation($employee),
                    'center_id' => $employee->center_id !== null ? (int) $employee->center_id : null,
                ])->values()->all(),
            ],
        ];
    }

    /**
     * @return array{active_routes: int, today_routes: int, completed_today: int}
     */
    public function summary(User $user, ?int $centerId = null): array
    {
        $employeeIds = $this->visibleEmployees($user, $centerId)->pluck('id')->map(fn ($id): int => (int) $id)->all();
        $today = AttendanceCalendar::today()->toDateString();

        return [
            'active_routes' => $this->sessionQuery($employeeIds, $this->resolveWindow(['filter' => self::FILTER_ACTIVE]))->count(),
            'today_routes' => $this->sessionQuery($employeeIds, $this->resolveWindow(['filter' => self::FILTER_TODAY, 'date' => $today]))->count(),
            'completed_today' => $this->sessionQuery($employeeIds, $this->resolveWindow(['filter' => self::FILTER_COMPLETED_TODAY]))->count(),
        ];
    }

    public function activeCount(User $user, ?int $centerId = null): int
    {
        return $this->summary($user, $centerId)['active_routes'];
    }

    /**
     * @return array<string, mixed>
     */
    public function detail(User $user, Attendance $attendance): array
    {
        $this->assertCanViewSession($user, $attendance);
        $attendance->load(['employee.user', 'employee.center:id,name']);
        $analysis = $this->analysis->analyze($attendance);
        $playback = $this->analysis->playbackMap($analysis);
        $routePoints = $this->analysis->formatRoutePointsForResponse($attendance);
        $latest = $this->latestPoints([(int) $attendance->id])[$attendance->id] ?? null;
        $live = $this->live->describe($attendance, $latest, null);
        $active = $attendance->isRouteTrackingActive();
        $fresh = $active && ($live['status'] ?? '') !== LiveRouteTrackingService::STATUS_SIGNAL_LOST
            && ($live['status'] ?? '') !== LiveRouteTrackingService::STATUS_OFFLINE
            && $latest !== null;
        $hasRoute = count($routePoints) > 0
            || ($attendance->punch_in_latitude !== null && $attendance->punch_in_longitude !== null);
        $employee = $attendance->employee;
        $role = (string) ($employee?->user?->role ?? UserRole::Employee->value);
        $durationMinutes = $this->durationMinutes($attendance);

        return [
            'employee' => [
                'id' => $employee?->id,
                'employee_code' => $employee?->employee_code,
                'full_name' => $employee?->full_name,
                'mobile' => $employee?->mobile,
                'designation' => $this->designation($employee),
                'role' => $role,
                'role_label' => UserRole::tryFromMixed($role)->label(),
                'center_id' => $employee?->center_id,
                'center_name' => $employee?->center?->name,
            ],
            'attendance' => [
                'id' => $attendance->id,
                'attendance_date' => $attendance->attendance_date->toDateString(),
                'attendance_status' => $attendance->attendance_status,
                'display_status' => $active ? 'Active' : ($attendance->punchOutAt() ? 'Completed' : 'Not Punched In'),
                'approval_status' => $attendance->approval_status,
                'working_hours' => $attendance->working_hours,
                'total_working_minutes' => $durationMinutes,
                'duration_label' => $this->durationLabel($durationMinutes),
                'total_route_distance_km' => $attendance->total_route_distance_km !== null
                    ? (float) $attendance->total_route_distance_km
                    : ($analysis['summary']['total_distance_km'] ?? null),
                'punch_in' => [
                    'time' => $this->iso($attendance->punchInAt()),
                    'location' => $attendance->punch_in_location,
                    'latitude' => $attendance->punch_in_latitude !== null ? (float) $attendance->punch_in_latitude : null,
                    'longitude' => $attendance->punch_in_longitude !== null ? (float) $attendance->punch_in_longitude : null,
                ],
                'punch_out' => [
                    'time' => $this->iso($attendance->punchOutAt()),
                    'location' => $attendance->punch_out_location,
                    'latitude' => $attendance->punch_out_latitude !== null ? (float) $attendance->punch_out_latitude : null,
                    'longitude' => $attendance->punch_out_longitude !== null ? (float) $attendance->punch_out_longitude : null,
                ],
            ],
            'summary' => $analysis['summary'] + [
                'duration_minutes' => $durationMinutes,
                'duration_label' => $this->durationLabel($durationMinutes),
            ],
            'has_route' => $hasRoute,
            'route_points' => $routePoints,
            'map_points' => $playback['map_points'],
            'stops' => $playback['stops'],
            'diagnostics' => $analysis['diagnostics'] ?? [],
            'timeline' => $analysis['timeline'] ?? [],
            'live' => [
                'tracking_active' => $active,
                'is_live' => $fresh,
                'is_stale' => $active && ! $fresh,
                'status' => $live['status'],
                'status_label' => $active
                    ? ($fresh ? ($live['label'] ?? 'Live') : (($live['status'] ?? '') === LiveRouteTrackingService::STATUS_SIGNAL_LOST ? 'GPS Signal Lost' : 'Last known location'))
                    : 'Completed',
                'last_gps_at' => $live['last_gps_at'],
                'latitude' => $live['latitude'] ?? ($latest?->latitude !== null ? (float) $latest->latitude : ($attendance->punch_in_latitude !== null ? (float) $attendance->punch_in_latitude : null)),
                'longitude' => $live['longitude'] ?? ($latest?->longitude !== null ? (float) $latest->longitude : ($attendance->punch_in_longitude !== null ? (float) $attendance->punch_in_longitude : null)),
                'fresh_seconds' => LiveRouteTrackingService::FRESH_SECONDS,
                'server_time' => $this->iso(AttendanceCalendar::now()),
            ],
        ];
    }

    public function assertCanViewSession(User $user, Attendance $attendance): void
    {
        $this->access->assertCanViewAttendance($user, $attendance);
        $attendance->loadMissing('employee.user');
        $visibleIds = $this->visibleEmployees($user)->pluck('id')->map(fn ($id): int => (int) $id)->all();
        abort_unless(in_array((int) $attendance->employee_id, $visibleIds, true), 403, 'You are not authorized to view this record.');
        abort_unless(filled($attendance->punch_in_time), 404, 'Route session not found.');

        if ($user->isCenterManager()) {
            return;
        }

        $role = (string) ($attendance->employee?->user?->role ?? UserRole::Employee->value);
        if ($role === UserRole::CenterManager->value) {
            abort_unless(
                $user->isDirector() || $user->isCenterCoordinator(),
                403,
                'Route tracking is limited to Employee login roles.',
            );

            return;
        }

        abort_unless(
            $role === UserRole::Employee->value || $attendance->employee?->user === null,
            403,
            'Route tracking is limited to Employee login roles.',
        );
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function listStatus(array $filters): string
    {
        $status = strtolower(trim((string) ($filters['status'] ?? '')));
        if (in_array($status, ['active', 'completed', 'all'], true)) {
            return $status === 'all' ? 'all' : $status;
        }

        $filter = strtolower(trim((string) ($filters['filter'] ?? '')));
        if ($filter === self::FILTER_ACTIVE || ! empty($filters['active_only'])) {
            return 'active';
        }
        if (in_array($filter, [self::FILTER_COMPLETED_TODAY, 'completed'], true)) {
            return 'completed';
        }

        return 'all';
    }

    /**
     * Period filters stay independent of the Active / Completed card selection.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    private function periodFilters(array $filters): array
    {
        $filter = strtolower(trim((string) ($filters['filter'] ?? '')));
        if (in_array($filter, [self::FILTER_ACTIVE, self::FILTER_COMPLETED_TODAY, 'completed'], true)) {
            $filters['filter'] = filled($filters['date'] ?? null)
                ? self::FILTER_DATE
                : (filled($filters['date_from'] ?? $filters['from'] ?? null) ? self::FILTER_RANGE : self::FILTER_TODAY);
            $filters['active_only'] = false;
        }

        return $filters;
    }

    private function isGenuinelyActive(Attendance $attendance): bool
    {
        if (! $attendance->isRouteTrackingActive()) {
            return false;
        }

        $date = $attendance->attendance_date?->toDateString();
        $today = AttendanceCalendar::today()->toDateString();
        $yesterday = AttendanceCalendar::today()->subDay()->toDateString();

        return $date === $today || $date === $yesterday;
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{filter: string, date: ?string, from: ?string, to: ?string, active_only: bool, completed_only: bool}
     */
    public function resolveWindow(array $filters): array
    {
        $today = AttendanceCalendar::today()->toDateString();
        $yesterday = AttendanceCalendar::today()->subDay()->toDateString();
        $filter = strtolower(trim((string) ($filters['filter'] ?? '')));
        $date = $this->dateString($filters['date'] ?? null);
        $from = $this->dateString($filters['date_from'] ?? $filters['from'] ?? null);
        $to = $this->dateString($filters['date_to'] ?? $filters['to'] ?? null);

        if ($filter === '' && ! empty($filters['active_only'])) {
            $filter = self::FILTER_ACTIVE;
        }
        if ($filter === '' && $from !== null && $to !== null) {
            $filter = self::FILTER_RANGE;
        }
        if ($filter === '' && $date !== null && $date !== $today) {
            $filter = self::FILTER_DATE;
        }
        if ($filter === '') {
            $filter = self::FILTER_TODAY;
        }

        return match ($filter) {
            self::FILTER_ACTIVE => [
                'filter' => self::FILTER_ACTIVE,
                'date' => $today,
                'from' => $yesterday,
                'to' => $today,
                'active_only' => true,
                'completed_only' => false,
            ],
            self::FILTER_COMPLETED_TODAY => [
                'filter' => self::FILTER_COMPLETED_TODAY,
                'date' => $today,
                'from' => $today,
                'to' => $today,
                'active_only' => false,
                'completed_only' => true,
            ],
            self::FILTER_YESTERDAY => [
                'filter' => self::FILTER_YESTERDAY,
                'date' => $yesterday,
                'from' => $yesterday,
                'to' => $yesterday,
                'active_only' => false,
                'completed_only' => false,
            ],
            self::FILTER_RANGE => [
                'filter' => self::FILTER_RANGE,
                'date' => $from,
                'from' => $from ?? $today,
                'to' => $to ?? $today,
                'active_only' => false,
                'completed_only' => false,
            ],
            self::FILTER_DATE => [
                'filter' => self::FILTER_DATE,
                'date' => $date ?? $today,
                'from' => $date ?? $today,
                'to' => $date ?? $today,
                'active_only' => false,
                'completed_only' => false,
            ],
            default => [
                'filter' => self::FILTER_TODAY,
                'date' => $today,
                'from' => $today,
                'to' => $today,
                'active_only' => false,
                'completed_only' => false,
            ],
        };
    }

    /**
     * @return Collection<int, Employee>
     */
    public function visibleEmployees(User $user, ?int $centerId = null, mixed $search = null, mixed $employeeId = null): Collection
    {
        $managerIds = $this->access->centerManagerEmployeeIds($user, $centerId);
        $query = $this->access->employeeQuery($user)
            ->with(['user', 'center:id,name'])
            ->where('status', true)
            ->where(function (Builder $inner) use ($managerIds): void {
                $inner->whereHas('user', fn (Builder $account) => $account->where('role', UserRole::Employee->value))
                    ->orWhereDoesntHave('user');
                if ($managerIds !== []) {
                    $inner->orWhereIn('id', $managerIds);
                }
            });

        if ($centerId !== null) {
            $query->where(function (Builder $inner) use ($centerId): void {
                $inner->where('center_id', $centerId)
                    ->orWhereHas('assignedCenters', fn (Builder $centers) => $centers->where('centers.id', $centerId));
            });
        }

        if (filled($search)) {
            $term = '%'.trim((string) $search).'%';
            $query->where(function (Builder $inner) use ($term): void {
                $inner->where('full_name', 'like', $term)
                    ->orWhere('employee_code', 'like', $term)
                    ->orWhere('designation', 'like', $term);
            });
        }

        if (filled($employeeId) && (int) $employeeId > 0) {
            $query->whereKey((int) $employeeId);
        }

        return $query->orderBy('full_name')->get(['id', 'full_name', 'employee_code', 'center_id', 'staff_role', 'designation']);
    }

    /**
     * @param  list<int>  $employeeIds
     * @param  array{filter: string, date: ?string, from: ?string, to: ?string, active_only: bool, completed_only: bool}  $window
     */
    private function sessionQuery(array $employeeIds, array $window): Builder
    {
        $query = Attendance::query()
            ->whereIn('employee_id', $employeeIds === [] ? [-1] : $employeeIds)
            ->whereNotNull('punch_in_time');

        if ($window['active_only']) {
            return $query
                ->whereNull('punch_out_time')
                ->whereDate('attendance_date', '>=', $window['from'])
                ->whereDate('attendance_date', '<=', $window['to']);
        }

        if ($window['completed_only']) {
            $today = (string) $window['from'];
            $yesterday = AttendanceCalendar::today()->subDay()->toDateString();

            return $query
                ->whereNotNull('punch_out_time')
                ->where(function (Builder $inner) use ($today, $yesterday): void {
                    $inner->whereDate('attendance_date', $today)
                        ->orWhere(function (Builder $overnight) use ($yesterday): void {
                            $overnight->whereDate('attendance_date', $yesterday)
                                ->whereColumn('punch_out_time', '<', 'punch_in_time');
                        });
                });
        }

        $today = AttendanceCalendar::today()->toDateString();
        if (($window['filter'] ?? '') === self::FILTER_TODAY
            || (($window['from'] ?? null) === $today && ($window['to'] ?? null) === $today)) {
            $yesterday = AttendanceCalendar::today()->subDay()->toDateString();

            return $query->where(function (Builder $inner) use ($window, $yesterday): void {
                $inner->whereDate('attendance_date', $window['from'])
                    ->orWhere(function (Builder $overnight) use ($yesterday): void {
                        $overnight->whereDate('attendance_date', $yesterday)
                            ->where(function (Builder $carry) : void {
                                $carry->whereNull('punch_out_time')
                                    ->orWhereColumn('punch_out_time', '<', 'punch_in_time');
                            });
                    });
            });
        }

        return $query
            ->whereDate('attendance_date', '>=', $window['from'])
            ->whereDate('attendance_date', '<=', $window['to']);
    }

    /**
     * @return array<string, mixed>
     */
    private function listItem(Attendance $attendance, ?EmployeeRoutePoint $latest): array
    {
        $employee = $attendance->employee;
        $role = (string) ($employee?->user?->role ?? UserRole::Employee->value);
        $active = $attendance->isRouteTrackingActive();
        $durationMinutes = $this->durationMinutes($attendance);
        $live = $this->live->describe($attendance, $latest, null);
        $distance = $attendance->total_route_distance_km !== null
            ? (float) $attendance->total_route_distance_km
            : null;

        return [
            'id' => $attendance->id,
            'employee_id' => $attendance->employee_id,
            'employee_name' => $employee?->full_name,
            'employee_code' => $employee?->employee_code,
            'designation' => $this->designation($employee),
            'role' => $role,
            'role_label' => $employee?->staff_role ? $employee->staffRoleEnum()->label() : UserRole::tryFromMixed($role)->label(),
            'center_id' => $employee?->center_id,
            'center_name' => $employee?->center?->name,
            'attendance_date' => $attendance->attendance_date->toDateString(),
            'attendance_status' => $attendance->attendance_status,
            'display_status' => $active ? 'Active' : 'Completed',
            'route_status' => $active ? 'Active' : 'Completed',
            'punch_in_time' => $this->iso($attendance->punchInAt()),
            'punch_out_time' => $this->iso($attendance->punchOutAt()),
            'route_start_time' => $this->iso($attendance->punchInAt()),
            'route_end_time' => $this->iso($attendance->punchOutAt()),
            'working_hours' => $attendance->working_hours,
            'total_working_minutes' => $durationMinutes,
            'duration_label' => $this->durationLabel($durationMinutes),
            'total_route_distance_km' => $distance,
            'last_location_update' => $live['last_gps_at'] ?? $this->iso($latest?->recorded_at),
            'gps_status' => $live['status'],
            'gps_status_label' => $active
                ? (($live['status'] ?? '') === LiveRouteTrackingService::STATUS_SIGNAL_LOST || ($live['status'] ?? '') === LiveRouteTrackingService::STATUS_OFFLINE
                    ? 'Last known / GPS unavailable'
                    : ($live['label'] ?? 'Live'))
                : 'Completed',
            'has_attendance' => true,
            'has_route' => $distance !== null
                || $latest !== null
                || ($attendance->punch_in_latitude !== null && $attendance->punch_in_longitude !== null),
            'tracking_active' => $active,
        ];
    }

    /**
     * @param  list<int>  $attendanceIds
     * @return array<int, EmployeeRoutePoint>
     */
    private function latestPoints(array $attendanceIds): array
    {
        if ($attendanceIds === []) {
            return [];
        }

        $latestIds = EmployeeRoutePoint::query()
            ->selectRaw('MAX(id) as id')
            ->whereIn('attendance_id', $attendanceIds)
            ->groupBy('attendance_id')
            ->pluck('id')
            ->all();

        if ($latestIds === []) {
            return [];
        }

        return EmployeeRoutePoint::query()
            ->whereIn('id', $latestIds)
            ->get()
            ->keyBy('attendance_id')
            ->all();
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
        if ($employee === null) {
            return 'Employee';
        }

        $designation = trim((string) ($employee->designation ?? ''));
        if ($designation !== '') {
            return $designation;
        }

        if (filled($employee->staff_role)) {
            return $employee->staffRoleEnum()->label();
        }

        $role = (string) ($employee->user?->role ?? UserRole::Employee->value);

        return UserRole::tryFromMixed($role)->label();
    }

    private function durationMinutes(Attendance $attendance): ?int
    {
        $start = $attendance->punchInAt();
        if ($start === null) {
            return null;
        }

        $end = $attendance->punchOutAt() ?? AttendanceCalendar::now();
        if ($attendance->punchOutAt() !== null && $end->lessThan($start)) {
            $end = $end->copy()->addDay();
        }

        return max(0, $start->diffInMinutes($end));
    }

    private function durationLabel(?int $minutes): ?string
    {
        if ($minutes === null) {
            return null;
        }

        return intdiv($minutes, 60).'h '.($minutes % 60).'m';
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
}
