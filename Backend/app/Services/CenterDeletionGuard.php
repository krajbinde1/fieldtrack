<?php

namespace App\Services;

use App\Models\Center;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

/**
 * Blocks permanent center deletion while any dependent row still exists.
 * Assignment rows are included even when the database would cascade them.
 * The center row is the only row this service deletes.
 */
class CenterDeletionGuard
{
    public const BLOCKED_MESSAGE = 'Cannot delete this center because related records exist.';

    /**
     * History stored against an employee rather than the center id.
     * Soft-deleted attendance is included because the query does not use Eloquent.
     *
     * @var array<string, string>
     */
    private const EMPLOYEE_HISTORY = [
        'attendances' => 'Attendance Records',
        'employee_route_points' => 'Route Tracking',
        'attendance_presence' => 'Location History',
        'employee_presence_events' => 'Location History',
    ];

    /**
     * @var array<string, string>
     */
    private const LABELS = [
        'center_coordinator_assignments.center_id' => 'Center Coordinator Assignments',
        'center_manager_assignments.center_id' => 'Center Manager Assignments',
        'center_director_assignments.center_id' => 'Director Assignments',
        'project_head_center_assignments.center_id' => 'Project Head Assignments',
        'employee_center_assignments.center_id' => 'Employee Assignments',
        'employees.center_id' => 'Employees',
        'admissions.center_id' => 'Admissions',
        'expense_claims.center_id' => 'Expenses',
        'admission_targets.center_id' => 'Targets',
        'leave_requests.center_id' => 'Leave Requests',
        'field_activities.center_id' => 'Field Activities',
    ];

    /**
     * @var list<array{table: string, column: string}>|null
     */
    private static ?array $foreignKeys = null;

    /**
     * @return array<string, int>
     */
    public function blockers(Center $center): array
    {
        $centerId = (int) $center->getKey();
        $counts = $this->foreignKeyCounts($centerId);

        foreach ($this->employeeHistoryCounts($centerId) as $label => $count) {
            $counts[$label] = ($counts[$label] ?? 0) + $count;
        }

        ksort($counts);

        return $counts;
    }

    public function deleteIfUnused(Center $center): bool
    {
        $actor = auth()->user();

        if (! $actor instanceof User || ! $actor->isAdmin()) {
            return false;
        }

        try {
            return DB::transaction(function () use ($center): bool {
                $locked = Center::query()->whereKey($center->getKey())->lockForUpdate()->first();

                if (! $locked instanceof Center) {
                    return true;
                }

                if ($this->blockers($locked) !== []) {
                    return false;
                }

                return $locked->delete() === true;
            });
        } catch (QueryException) {
            return false;
        }
    }

    /**
     * @return array<string, int>
     */
    private function foreignKeyCounts(int $centerId): array
    {
        $counts = [];

        foreach ($this->foreignKeys() as $foreignKey) {
            $count = (int) DB::table($foreignKey['table'])->where($foreignKey['column'], $centerId)->count();

            if ($count < 1) {
                continue;
            }

            $label = self::LABELS[$foreignKey['table'].'.'.$foreignKey['column']]
                ?? Str::headline(str_replace('_', ' ', $foreignKey['table']));
            $counts[$label] = ($counts[$label] ?? 0) + $count;
        }

        return $counts;
    }

    /**
     * @return list<array{table: string, column: string}>
     */
    private function foreignKeys(): array
    {
        if (self::$foreignKeys !== null) {
            return self::$foreignKeys;
        }

        try {
            $tables = Schema::getTableListing(schemaQualified: false);
        } catch (Throwable) {
            return self::$foreignKeys = [['table' => 'centers', 'column' => 'id']];
        }

        $keys = [];

        foreach ($tables as $table) {
            if (! is_string($table) || $table === '' || $table === 'centers') {
                continue;
            }

            try {
                $foreignKeys = Schema::getForeignKeys($table);
            } catch (Throwable) {
                return self::$foreignKeys = [['table' => 'centers', 'column' => 'id']];
            }

            foreach ($foreignKeys as $foreignKey) {
                $definition = $this->foreignKeyDefinition($foreignKey);

                if ($definition === null || ($definition['foreign_table'] ?? null) !== 'centers') {
                    if ($definition === null) {
                        return self::$foreignKeys = [['table' => 'centers', 'column' => 'id']];
                    }

                    continue;
                }

                $columns = $definition['columns'] ?? null;

                if (! is_array($columns)) {
                    return self::$foreignKeys = [['table' => 'centers', 'column' => 'id']];
                }

                foreach ($columns as $column) {
                    if (! is_string($column) || $column === '') {
                        return self::$foreignKeys = [['table' => 'centers', 'column' => 'id']];
                    }

                    $keys[] = ['table' => $table, 'column' => $column];
                }
            }
        }

        return self::$foreignKeys = $keys;
    }

    /**
     * Attendance, routes, and location rows for employees still linked to the center.
     * The displayed employee count ignores soft-deleted people, so this does not.
     *
     * @return array<string, int>
     */
    private function employeeHistoryCounts(int $centerId): array
    {
        $employeeIds = DB::table('employees')->where('center_id', $centerId)->pluck('id');

        if (Schema::hasTable('employee_center_assignments')) {
            $employeeIds = $employeeIds->merge(
                DB::table('employee_center_assignments')->where('center_id', $centerId)->pluck('employee_id'),
            );
        }

        $employeeIds = $employeeIds->unique()->filter()->values();

        if ($employeeIds->isEmpty()) {
            return [];
        }

        $counts = [];

        foreach (self::EMPLOYEE_HISTORY as $table => $label) {
            if (! Schema::hasTable($table)) {
                continue;
            }

            $count = (int) DB::table($table)->whereIn('employee_id', $employeeIds)->count();

            if ($count > 0) {
                $counts[$label] = ($counts[$label] ?? 0) + $count;
            }
        }

        return $counts;
    }

    /**
     * A failed schema lookup must not look like an empty center.
     * Pointing at the center's own id makes the count at least one.
     *
     * @return array<string, mixed>|null
     */
    private function foreignKeyDefinition(mixed $foreignKey): ?array
    {
        if (is_array($foreignKey)) {
            return $foreignKey;
        }

        if (is_object($foreignKey) && method_exists($foreignKey, 'toArray')) {
            $definition = $foreignKey->toArray();

            return is_array($definition) ? $definition : null;
        }

        return null;
    }
}
