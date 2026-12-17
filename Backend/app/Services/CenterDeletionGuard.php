<?php

namespace App\Services;

use App\Models\Center;
use App\Models\User;
use App\Support\Money;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;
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
        'center_finance_assignments.center_id' => 'Finance Team Assignments',
        'expense_payments.center_id' => 'Expense Payments',
        'project_head_center_assignments.center_id' => 'Project Head Assignments',
        'employee_center_assignments.center_id' => 'Employee Assignments',
        'employees.center_id' => 'Employees',
        'admissions.center_id' => 'Admissions',
        'expense_claims.center_id' => 'Expenses',
        'center_wallet_transactions.center_id' => 'Center Wallet Transactions',
        'center_wallet_fund_transfers.center_id' => 'Center Wallet Fund Transfers',
        'center_wallet_fund_returns.center_id' => 'Center Wallet Fund Returns',
        'center_wallet_reversals.center_id' => 'Center Wallet Adjustments',
        'admission_targets.center_id' => 'Targets',
        'leave_requests.center_id' => 'Leave Requests',
        'field_activities.center_id' => 'Field Activities',
        'tasks.center_id' => 'Tasks',
        'center_payroll_settings.center_id' => 'Payroll Settings',
        'center_holidays.center_id' => 'Holiday Calendar',
        'attendance_correction_requests.center_id' => 'Attendance Corrections',
        'payroll_runs.center_id' => 'Payroll',
        'payroll_payment_batches.center_id' => 'Salary Payments',
        'payroll_payments.center_id' => 'Salary Payments',
        'salary_advance_requests.center_id' => 'Salary Advances',
        'salary_advance_ledgers.center_id' => 'Salary Advance Ledger',
        'final_settlements.center_id' => 'Full and Final Settlements',
        'payroll_audit_logs.center_id' => 'Payroll Audit',
    ];

    /**
     * Foreign keys that reference centers, taken from the migrations.
     * Deletion checks this catalog for one center after Delete is clicked.
     * It does not inspect the database schema.
     *
     * @var list<array{table: string, column: string}>
     */
    private const FOREIGN_KEYS = [
        ['table' => 'center_coordinator_assignments', 'column' => 'center_id'],
        ['table' => 'center_manager_assignments', 'column' => 'center_id'],
        ['table' => 'center_director_assignments', 'column' => 'center_id'],
        ['table' => 'center_finance_assignments', 'column' => 'center_id'],
        ['table' => 'expense_payments', 'column' => 'center_id'],
        ['table' => 'project_head_center_assignments', 'column' => 'center_id'],
        ['table' => 'employee_center_assignments', 'column' => 'center_id'],
        ['table' => 'employees', 'column' => 'center_id'],
        ['table' => 'admissions', 'column' => 'center_id'],
        ['table' => 'expense_claims', 'column' => 'center_id'],
        ['table' => 'center_wallet_transactions', 'column' => 'center_id'],
        ['table' => 'center_wallet_fund_transfers', 'column' => 'center_id'],
        ['table' => 'center_wallet_fund_returns', 'column' => 'center_id'],
        ['table' => 'center_wallet_reversals', 'column' => 'center_id'],
        ['table' => 'admission_targets', 'column' => 'center_id'],
        ['table' => 'leave_requests', 'column' => 'center_id'],
        ['table' => 'field_activities', 'column' => 'center_id'],
        ['table' => 'tasks', 'column' => 'center_id'],
        ['table' => 'center_payroll_settings', 'column' => 'center_id'],
        ['table' => 'center_holidays', 'column' => 'center_id'],
        ['table' => 'attendance_correction_requests', 'column' => 'center_id'],
        ['table' => 'payroll_runs', 'column' => 'center_id'],
        ['table' => 'payroll_payment_batches', 'column' => 'center_id'],
        ['table' => 'payroll_payments', 'column' => 'center_id'],
        ['table' => 'salary_advance_requests', 'column' => 'center_id'],
        ['table' => 'salary_advance_ledgers', 'column' => 'center_id'],
        ['table' => 'final_settlements', 'column' => 'center_id'],
        ['table' => 'payroll_audit_logs', 'column' => 'center_id'],
    ];

    /**
     * Center ids already checked for the current request. Not used for deletion.
     *
     * @var array<int, bool>
     */
    private array $primed = [];

    /**
     * @return array<string, int>
     */
    public function blockers(Center $center): array
    {
        $centerId = (int) $center->getKey();
        $counts = $this->foreignKeyCounts($centerId);

        if (Schema::hasTable('center_wallets')) {
            $balance = DB::table('center_wallets')->where('center_id', $centerId)->value('balance');
            if ($balance !== null && Money::compare((string) $balance, '0') !== 0) {
                $counts['Center Wallet Balance'] = ($counts['Center Wallet Balance'] ?? 0) + 1;
            }
        }

        foreach ($this->employeeHistoryCounts($centerId) as $label => $count) {
            $counts[$label] = ($counts[$label] ?? 0) + $count;
        }

        ksort($counts);

        return $counts;
    }

    /**
     * One existence check per relationship for the centers on the current page.
     * A later delete still calls blockers() inside its transaction.
     *
     * @param  list<int|string>  $centerIds
     */
    public function prime(array $centerIds): void
    {
        $missing = [];

        foreach ($centerIds as $centerId) {
            $id = (int) $centerId;

            if ($id < 1 || array_key_exists($id, $this->primed)) {
                continue;
            }

            $missing[] = $id;
            $this->primed[$id] = false;
        }

        if ($missing === []) {
            return;
        }

        try {
            foreach ($this->foreignKeys() as $foreignKey) {
                if (! Schema::hasTable($foreignKey['table'])) {
                    continue;
                }

                $found = DB::table($foreignKey['table'])
                    ->whereIn($foreignKey['column'], $missing)
                    ->distinct()
                    ->pluck($foreignKey['column']);

                foreach ($found as $centerId) {
                    $id = (int) $centerId;

                    if (array_key_exists($id, $this->primed)) {
                        $this->primed[$id] = true;
                    }
                }
            }

            $this->primeEmployeeHistory($missing);
        } catch (Throwable) {
            $this->blockAll($missing);
        }
    }

    public function isBlocked(Center $center): bool
    {
        $id = (int) $center->getKey();

        if (! array_key_exists($id, $this->primed)) {
            $this->prime([$id]);
        }

        return $this->primed[$id] ?? true;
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
     * @param  list<int>  $centerIds
     */
    private function blockAll(array $centerIds): void
    {
        foreach ($centerIds as $centerId) {
            $this->primed[$centerId] = true;
        }
    }

    /**
     * History follows the employee, including soft-deleted employees.
     * Only center ids are returned.
     *
     * @param  list<int>  $centerIds
     */
    private function primeEmployeeHistory(array $centerIds): void
    {
        $pending = array_values(array_filter(
            $centerIds,
            fn (int $centerId): bool => ($this->primed[$centerId] ?? true) === false,
        ));

        if ($pending === []) {
            return;
        }

        $links = [
            ['employees', 'id', 'center_id'],
            ['employee_center_assignments', 'employee_id', 'center_id'],
        ];

        foreach (array_keys(self::EMPLOYEE_HISTORY) as $table) {
            foreach ($links as [$linkTable, $employeeColumn, $centerColumn]) {
                try {
                    $found = DB::table($linkTable)
                        ->whereIn($centerColumn, $pending)
                        ->whereExists(function ($query) use ($table, $linkTable, $employeeColumn): void {
                            $query->selectRaw('1')
                                ->from($table)
                                ->whereColumn($table.'.employee_id', $linkTable.'.'.$employeeColumn);
                        })
                        ->distinct()
                        ->pluck($centerColumn);
                } catch (Throwable) {
                    $this->blockAll($pending);

                    return;
                }

                foreach ($found as $centerId) {
                    $id = (int) $centerId;

                    if (array_key_exists($id, $this->primed)) {
                        $this->primed[$id] = true;
                    }
                }
            }
        }
    }

    /**
     * @return array<string, int>
     */
    private function foreignKeyCounts(int $centerId): array
    {
        $counts = [];

        foreach ($this->foreignKeys() as $foreignKey) {
            if ($foreignKey['table'] === 'center_wallets' || ! Schema::hasTable($foreignKey['table'])) {
                continue;
            }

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
        $keys = self::FOREIGN_KEYS;
        $extras = Cache::get($this->catalogCacheKey());

        if (! is_array($extras)) {
            return $keys;
        }

        foreach ($extras as $extra) {
            if (! is_array($extra) || ! isset($extra['table'], $extra['column'])) {
                continue;
            }

            $table = $extra['table'];
            $column = $extra['column'];

            if (! is_string($table) || ! is_string($column) || ! $this->isIdentifier($table) || ! $this->isIdentifier($column)) {
                continue;
            }

            $keys[] = ['table' => $table, 'column' => $column];
        }

        return $keys;
    }

    /**
     * Schema inspection runs only when an admin actually deletes a center,
     * and the result is reused until the newest migration changes.
     */
    private function rememberExtraForeignKeys(): void
    {
        $key = $this->catalogCacheKey();

        if (Cache::has($key)) {
            return;
        }

        try {
            $known = [];

            foreach (self::FOREIGN_KEYS as $foreignKey) {
                $known[$foreignKey['table'].'.'.$foreignKey['column']] = true;
            }

            $extras = [];

            foreach ($this->discoverForeignKeys() as $foreignKey) {
                $identity = $foreignKey['table'].'.'.$foreignKey['column'];

                if (! isset($known[$identity])) {
                    $extras[] = $foreignKey;
                }
            }

            Cache::put($key, $extras, now()->addHours(12));
        } catch (Throwable) {
            Cache::put($key, [], now()->addMinutes(10));
        }
    }

    /**
     * @return list<array{table: string, column: string}>
     */
    private function discoverForeignKeys(): array
    {
        $tables = Schema::getTableListing(schemaQualified: false);
        $keys = [];

        foreach ($tables as $table) {
            if (! is_string($table) || $table === '' || $table === 'centers' || ! $this->isIdentifier($table)) {
                continue;
            }

            foreach (Schema::getForeignKeys($table) as $foreignKey) {
                $definition = $this->foreignKeyDefinition($foreignKey);

                if (! is_array($definition) || ($definition['foreign_table'] ?? null) !== 'centers') {
                    continue;
                }

                $columns = $definition['columns'] ?? null;

                if (! is_array($columns)) {
                    continue;
                }

                foreach ($columns as $column) {
                    if (! is_string($column) || ! $this->isIdentifier($column)) {
                        continue;
                    }

                    $keys[] = ['table' => $table, 'column' => $column];
                }
            }
        }

        return $keys;
    }

    private function catalogCacheKey(): string
    {
        $latest = '';

        foreach (glob(database_path('migrations/*.php')) ?: [] as $file) {
            $name = basename($file);

            if ($name > $latest) {
                $latest = $name;
            }
        }

        return 'center-deletion-extra-fks:'.($latest !== '' ? $latest : 'none');
    }

    private function isIdentifier(string $name): bool
    {
        return preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $name) === 1;
    }

    /**
     * Attendance, routes, and location rows for employees still linked to the center.
     * The displayed employee count ignores soft-deleted people, so this does not.
     *
     * @return array<string, int>
     */
    private function employeeHistoryCounts(int $centerId): array
    {
        $counts = [];

        foreach (self::EMPLOYEE_HISTORY as $table => $label) {
            try {
                $count = (int) DB::table($table)
                    ->where(function ($query) use ($centerId): void {
                        $query->whereIn('employee_id', function ($employees) use ($centerId): void {
                            $employees->select('id')->from('employees')->where('center_id', $centerId);
                        })->orWhereIn('employee_id', function ($assignments) use ($centerId): void {
                            $assignments->select('employee_id')->from('employee_center_assignments')->where('center_id', $centerId);
                        });
                    })
                    ->count();
            } catch (Throwable) {
                $counts[$label] = ($counts[$label] ?? 0) + 1;

                continue;
            }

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
