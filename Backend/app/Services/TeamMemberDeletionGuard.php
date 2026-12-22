<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

/**
 * Counts foreign-key references that must block permanent deletion.
 * Authentication rows and an employee's own center membership are not history.
 * Cascade keys on attendance, routes, and expenses still count, so those rows are never removed.
 */
class TeamMemberDeletionGuard
{
    public const EMPLOYEE_BLOCKED_MESSAGE = 'Cannot delete this employee because related records exist.';

    public const MANAGER_BLOCKED_MESSAGE = 'Cannot delete this center manager because related records exist.';

    /**
     * Inbox and login rows. They are removed with the account and are not operational history.
     *
     * @var list<string>
     */
    private const REVOKABLE_TABLES = [
        'personal_access_tokens',
        'sessions',
        'password_reset_tokens',
        'device_tokens',
        'revoked_mobile_tokens',
        'app_notifications',
    ];

    /**
     * The employee's own center membership. It is not attendance, admissions, or other history.
     *
     * @var list<string>
     */
    private const MEMBERSHIP_TABLES = [
        'employee_center_assignments',
    ];

    /**
     * @var array<string, string>
     */
    private const LABELS = [
        'attendances.employee_id' => 'Attendance Records',
        'attendances.approved_by' => 'Attendance Approvals',
        'attendances.rejected_by' => 'Attendance Rejections',
        'employee_route_points.employee_id' => 'Route Tracking',
        'attendance_presence.employee_id' => 'Location History',
        'employee_presence_events.employee_id' => 'Location History',
        'admissions.employee_id' => 'Admissions',
        'admissions.created_by_user_id' => 'Admission Records',
        'admissions.reviewed_by_user_id' => 'Admission Reviews',
        'expense_claims.employee_id' => 'Expenses',
        'expense_claims.created_by_user_id' => 'Expense Records',
        'expense_claims.designated_approver_id' => 'Expense Approvals',
        'expense_approvals.user_id' => 'Expense Approvals',
        'expense_payments.paid_by_user_id' => 'Expense Payments',
        'expense_self_travel_days.user_id' => 'Expenses',
        'expense_receipt_uploads.user_id' => 'Expense Receipts',
        'admission_targets.employee_id' => 'Targets',
        'admission_targets.assigned_by_user_id' => 'Target Assignments',
        'field_activities.employee_id' => 'Field Activities',
        'field_activities.user_id' => 'Activity History',
        'leave_requests.employee_id' => 'Leave Requests',
        'leave_requests.created_by_user_id' => 'Leave Records',
        'leave_requests.reviewed_by_user_id' => 'Leave Approvals',
        'employees.reporting_manager_id' => 'Reporting Assignments',
        'employees.created_by_user_id' => 'Employee Records',
        'center_manager_assignments.user_id' => 'Center Manager Assignments',
        'center_coordinator_assignments.user_id' => 'Coordinator Assignments',
        'center_director_assignments.user_id' => 'Director Assignments',
        'center_finance_assignments.user_id' => 'Finance Team Assignments',
        'director_project_assignments.user_id' => 'Director Assignments',
        'project_head_center_assignments.user_id' => 'Project Head Assignments',
        'centers.primary_center_manager_id' => 'Center Manager Assignments',
        'centers.login_user_id' => 'Center Login Accounts',
        'tasks.assignee_user_id' => 'Tasks',
        'tasks.assigned_by_user_id' => 'Tasks',
        'tasks.assignee_employee_id' => 'Tasks',
        'employee_salary_structures.employee_id' => 'Salary Configuration',
        'employee_bank_details.employee_id' => 'Bank Details',
        'attendance_correction_requests.employee_id' => 'Attendance Corrections',
        'payroll_employee_lines.employee_id' => 'Payroll',
        'salary_advance_requests.employee_id' => 'Salary Advances',
        'salary_advance_ledgers.employee_id' => 'Salary Advance Ledger',
        'final_settlements.employee_id' => 'Full and Final Settlements',
        'mobile_app_settings.updated_by' => 'App Settings',
    ];

    /**
     * @return array<string, int>
     */
    public function blockersForEmployee(int $employeeId, ?int $accountId): array
    {
        $counts = $this->referenceCounts('employees', $employeeId, $employeeId);

        if ($accountId !== null) {
            foreach ($this->referenceCounts('users', $accountId, $employeeId) as $label => $count) {
                $counts[$label] = ($counts[$label] ?? 0) + $count;
            }
        }

        $sharedAccounts = DB::table('users')
            ->where('employee_id', $employeeId)
            ->when($accountId !== null, fn ($query) => $query->where('id', '!=', $accountId))
            ->count();

        if ($sharedAccounts > 0) {
            $counts['Login Accounts'] = ($counts['Login Accounts'] ?? 0) + $sharedAccounts;
        }

        ksort($counts);

        return $counts;
    }

    /**
     * @return array<string, int>
     */
    public function blockersForUser(User $user): array
    {
        $counts = $this->referenceCounts('users', (int) $user->getKey(), 0);

        if ($user->employee_id !== null) {
            $counts['Linked Employee Profile'] = ($counts['Linked Employee Profile'] ?? 0) + 1;
        }

        ksort($counts);

        return $counts;
    }

    /**
     * @param  array<string, int>  $blockers
     */
    public function blockedMessage(string $intro, array $blockers): string
    {
        $lines = [$intro];

        foreach ($blockers as $label => $count) {
            $lines[] = $label.': '.$count;
        }

        return implode("\n", $lines);
    }

    public function revokeAccess(User $account): void
    {
        $account->tokens()->delete();

        if (Schema::hasTable('sessions') && Schema::hasColumn('sessions', 'user_id')) {
            DB::table('sessions')->where('user_id', $account->id)->delete();
        }

        foreach (['device_tokens', 'revoked_mobile_tokens', 'app_notifications'] as $table) {
            if (Schema::hasTable($table) && Schema::hasColumn($table, 'user_id')) {
                DB::table($table)->where('user_id', $account->id)->delete();
            }
        }

        if (Schema::hasTable('password_reset_tokens') && filled($account->email)) {
            DB::table('password_reset_tokens')->where('email', $account->email)->delete();
        }

        $account->forceFill([
            'remember_token' => null,
            'active_mobile_session_id' => null,
            'active_mobile_device_id' => null,
            'active_mobile_token_id' => null,
            'active_mobile_login_at' => null,
        ])->save();
    }

    public function deleteUserIfUnused(User $user): bool
    {
        if ($this->accountIsProtected($user)) {
            return false;
        }

        try {
            return DB::transaction(function () use ($user): bool {
                $locked = User::query()->whereKey($user->getKey())->lockForUpdate()->first();

                if (! $locked instanceof User) {
                    return true;
                }

                if ($this->accountIsProtected($locked) || $this->blockersForUser($locked) !== []) {
                    return false;
                }

                $this->revokeAccess($locked);

                return $locked->delete() === true;
            });
        } catch (QueryException) {
            return false;
        }
    }

    public function deactivateEmployee(Employee $employee): void
    {
        DB::transaction(function () use ($employee): void {
            $locked = Employee::query()->whereKey($employee->getKey())->lockForUpdate()->first();

            if (! $locked instanceof Employee) {
                return;
            }

            $locked->update(['status' => false]);
            $account = $locked->user()->lockForUpdate()->first();

            if ($account instanceof User) {
                $account->update(['is_active' => false]);
                $this->revokeAccess($account);
            }
        });
    }

    public function deactivateUser(User $user): void
    {
        DB::transaction(function () use ($user): void {
            $locked = User::query()->whereKey($user->getKey())->lockForUpdate()->first();

            if (! $locked instanceof User || $this->accountIsProtected($locked)) {
                return;
            }

            $locked->update(['is_active' => false]);
            $this->revokeAccess($locked);
        });
    }

    public function accountIsProtected(User $account): bool
    {
        return $account->isAdmin() || (auth()->id() !== null && $account->is(auth()->user()));
    }

    /**
     * @return array<string, int>
     */
    private function referenceCounts(string $foreignTable, int $referencedId, int $employeeId): array
    {
        try {
            $tables = Schema::getTableListing(schemaQualified: false);
        } catch (Throwable) {
            return ['Related Records' => 1];
        }

        $counts = [];
        $seenReferences = [];

        foreach ($tables as $table) {
            if (! is_string($table) || $this->tableIsSkippable($table)) {
                continue;
            }

            try {
                $foreignKeys = Schema::getForeignKeys($table);
            } catch (Throwable) {
                return ['Related Records' => 1];
            }

            foreach ($foreignKeys as $foreignKey) {
                $definition = $this->foreignKeyDefinition($foreignKey);
                if ($definition === null) {
                    return ['Related Records' => 1];
                }

                if (($definition['foreign_table'] ?? null) !== $foreignTable) {
                    continue;
                }

                $columns = $definition['columns'] ?? null;
                if (! is_array($columns)) {
                    return ['Related Records' => 1];
                }

                foreach ($columns as $column) {
                    if (! is_string($column) || $column === '') {
                        return ['Related Records' => 1];
                    }

                    if ($table === 'users' && $foreignTable === 'users') {
                        continue;
                    }

                    if ($table === 'employees' && $column === 'id') {
                        continue;
                    }

                    if ($table === 'users' && $column === 'employee_id') {
                        continue;
                    }

                    $referenceKey = $table.'.'.$column;
                    if (isset($seenReferences[$referenceKey])) {
                        continue;
                    }
                    $seenReferences[$referenceKey] = true;

                    $count = $this->countRows($table, $column, $referencedId, $employeeId, $foreignTable);
                    if ($count < 1) {
                        continue;
                    }

                    $label = $this->label($table, $column);
                    $counts[$label] = ($counts[$label] ?? 0) + $count;
                }
            }
        }

        return $counts;
    }

    private function tableIsSkippable(string $table): bool
    {
        return in_array($table, self::REVOKABLE_TABLES, true)
            || in_array($table, self::MEMBERSHIP_TABLES, true);
    }

    private function countRows(string $table, string $column, int $referencedId, int $employeeId, string $foreignTable): int
    {
        $query = DB::table($table)->where($column, $referencedId);

        if ($table === 'employees' && $employeeId > 0) {
            $query->where('id', '!=', $employeeId);
        }

        // Rows already attributed via employees.* FK (expense_claims.employee_id, etc.) must not be
        // counted again when the same row also references the linked login user.
        if ($foreignTable === 'users' && $employeeId > 0 && Schema::hasColumn($table, 'employee_id')) {
            $query->where(function ($inner) use ($employeeId): void {
                $inner->whereNull('employee_id')->orWhere('employee_id', '!=', $employeeId);
            });
        }

        return (int) $query->count();
    }

    private function label(string $table, string $column): string
    {
        return self::LABELS[$table.'.'.$column]
            ?? Str::headline(str_replace('_', ' ', $table));
    }

    /**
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
