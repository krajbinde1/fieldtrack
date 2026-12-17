<?php

namespace App\Services\Payroll;

use App\Models\Center;
use App\Models\Employee;
use App\Models\FinalSettlement;
use App\Models\PayrollAuditLog;
use App\Models\PayrollEmployeeLine;
use App\Models\PayrollPayment;
use App\Models\SalaryAdvanceLedger;
use App\Models\SalaryAdvanceRequest;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Carbon;

final class PayrollReportService
{
    public const STATUTORY_NOTE = 'Configured amounts only. This report is not an automatic legal compliance calculation.';

    /**
     * @var array<string, string>
     */
    public const TYPES = [
        'salary_register' => 'Monthly Salary Register',
        'attendance_payable' => 'Attendance and Payable Days',
        'salary_deductions' => 'Salary Deductions',
        'salary_payments' => 'Salary Payments',
        'pending_salary_payments' => 'Pending Salary Payments',
        'salary_advances' => 'Salary Advances',
        'advance_recovery' => 'Advance Recovery',
        'outstanding_advances' => 'Outstanding Advances',
        'fnf' => 'Full and Final Settlement',
        'statutory_pf' => 'Configured PF',
        'statutory_esic' => 'Configured ESIC',
        'statutory_pt' => 'Configured Professional Tax',
        'statutory_tds' => 'Configured TDS',
        'approval_history' => 'Payroll Approval History',
        'audit_history' => 'Payroll Audit History',
    ];

    /**
     * @var list<string>
     */
    private const APPROVAL_ACTIONS = [
        'payroll_submitted',
        'payroll_approve',
        'payroll_return',
        'payroll_reject',
        'payroll_reopened',
        'payroll_early_authorized',
        'advance_approve',
        'advance_reject',
        'settlement_approve',
        'settlement_reject',
        'attendance_correction_approved',
        'attendance_correction_rejected',
    ];

    public function __construct(private readonly PayrollAccess $access) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return array{title: string, note: string, columns: list<string>, rows: list<list<string>>, totals: array<string, string>}
     */
    public function build(User $actor, string $type, array $filters): array
    {
        if (! isset(self::TYPES[$type])) {
            throw new PayrollException('Choose a payroll report.');
        }

        if (! $this->canOpen($actor)) {
            throw new PayrollException('You cannot open payroll reports.');
        }
        $centerIds = $this->centerIds($actor, $filters);
        $this->validateEmployeeFilter($actor, $filters, $centerIds);
        $built = match ($type) {
            'salary_register' => $this->salaryRegister($centerIds, $filters),
            'attendance_payable' => $this->attendancePayable($centerIds, $filters),
            'salary_deductions' => $this->deductions($centerIds, $filters),
            'salary_payments' => $this->payments($centerIds, $filters, pending: false),
            'pending_salary_payments' => $this->payments($centerIds, $filters, pending: true),
            'salary_advances' => $this->advances($centerIds, $filters),
            'advance_recovery' => $this->recoveries($centerIds, $filters),
            'outstanding_advances' => $this->outstanding($centerIds, $filters),
            'fnf' => $this->settlements($centerIds, $filters),
            'statutory_pf', 'statutory_esic', 'statutory_pt', 'statutory_tds' => $this->statutory($centerIds, $filters, $type),
            'approval_history' => $this->history($centerIds, $filters, approvalsOnly: true),
            'audit_history' => $this->history($centerIds, $filters, approvalsOnly: false),
            default => throw new PayrollException('Choose a payroll report.'),
        };

        return [
            'title' => self::TYPES[$type],
            'note' => str_starts_with($type, 'statutory_') ? self::STATUTORY_NOTE : '',
            'columns' => $built['columns'],
            'rows' => $built['rows'],
            'totals' => $built['totals'],
        ];
    }

    private function canOpen(User $actor): bool
    {
        return $this->access->canOpen($actor) && ! $actor->isEmployeeUser();
    }

    /**
     * @param  array<string, mixed>  $filters
     * @param  list<int>  $centerIds
     */
    private function validateEmployeeFilter(User $actor, array $filters, array $centerIds): void
    {
        $employeeId = (int) ($filters['employee_id'] ?? 0);
        if ($employeeId <= 0) {
            return;
        }

        $employee = Employee::query()->find($employeeId);
        if ($employee === null) {
            throw new PayrollException('Employee not found.');
        }

        $requestedCenter = (int) ($filters['center_id'] ?? 0);
        if ($requestedCenter > 0) {
            $this->access->assertEmployeeAtCenter($actor, $employee, $requestedCenter);

            return;
        }

        $overlap = array_intersect($employee->assignedCenterIds(), $centerIds);
        if ($overlap === []) {
            throw new PayrollException('You cannot access payroll for this employee.');
        }
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return list<int>
     */
    private function centerIds(User $actor, array $filters): array
    {
        $allowed = $this->access->centerIds($actor);
        $requested = (int) ($filters['center_id'] ?? 0);
        if ($requested > 0) {
            $this->access->assertCenter($actor, $requested);

            return [$requested];
        }

        if ($allowed === null) {
            return Center::query()->orderBy('name')->pluck('id')->map(fn ($id): int => (int) $id)->all();
        }

        return $allowed;
    }

    /**
     * @param  list<int>  $centerIds
     * @param  array<string, mixed>  $filters
     * @return array{columns: list<string>, rows: list<list<string>>, totals: array<string, string>}
     */
    private function salaryRegister(array $centerIds, array $filters): array
    {
        $columns = ['Center', 'Employee', 'Code', 'Month', 'Gross', 'Earned', 'Deductions', 'Net', 'Status'];
        $rows = [];
        $gross = '0.00';
        $earned = '0.00';
        $deducted = '0.00';
        $net = '0.00';
        foreach ($this->lines($centerIds, $filters) as $line) {
            $deduction = Money::add(
                Money::add((string) $line->attendance_deduction, (string) $line->statutory_deduction),
                Money::add((string) $line->advance_recovery, (string) $line->other_deductions),
            );
            $rows[] = [
                (string) $line->run?->center?->name,
                $line->employee_name,
                (string) $line->employee_code,
                $line->run?->month.'/'.$line->run?->year,
                (string) $line->monthly_gross,
                (string) $line->earned_salary,
                $deduction,
                (string) $line->net_payable,
                (string) $line->payment_status,
            ];
            $gross = Money::add($gross, (string) $line->monthly_gross);
            $earned = Money::add($earned, (string) $line->earned_salary);
            $deducted = Money::add($deducted, $deduction);
            $net = Money::add($net, (string) $line->net_payable);
        }

        return ['columns' => $columns, 'rows' => $rows, 'totals' => ['Gross' => $gross, 'Earned' => $earned, 'Deductions' => $deducted, 'Net' => $net]];
    }

    /**
     * @param  list<int>  $centerIds
     * @param  array<string, mixed>  $filters
     * @return array{columns: list<string>, rows: list<list<string>>, totals: array<string, string>}
     */
    private function attendancePayable(array $centerIds, array $filters): array
    {
        $columns = ['Center', 'Employee', 'Month', 'Calendar days', 'Payable days', 'Present', 'Absent', 'Leave', 'Status'];
        $rows = [];
        $payable = 0.0;
        foreach ($this->lines($centerIds, $filters) as $line) {
            $snapshot = $line->snapshot ?? [];
            $rows[] = [
                (string) $line->run?->center?->name,
                $line->employee_name,
                $line->run?->month.'/'.$line->run?->year,
                (string) ($snapshot['calendar_days'] ?? $line->run?->calendar_days),
                (string) ($snapshot['payable_days'] ?? ''),
                (string) ($snapshot['present_days'] ?? ''),
                (string) ($snapshot['absent_days'] ?? ''),
                (string) (($snapshot['paid_leave_days'] ?? 0) + ($snapshot['unpaid_leave_days'] ?? 0)),
                (string) $line->run?->status,
            ];
            $payable += (float) ($snapshot['payable_days'] ?? 0);
        }

        return ['columns' => $columns, 'rows' => $rows, 'totals' => ['Payable days' => number_format($payable, 2, '.', '')]];
    }

    /**
     * @param  list<int>  $centerIds
     * @param  array<string, mixed>  $filters
     * @return array{columns: list<string>, rows: list<list<string>>, totals: array<string, string>}
     */
    private function deductions(array $centerIds, array $filters): array
    {
        $columns = ['Center', 'Employee', 'Month', 'Attendance', 'Configured statutory', 'Advance recovery', 'Other', 'Total'];
        $rows = [];
        $attendance = '0.00';
        $statutory = '0.00';
        $advance = '0.00';
        $other = '0.00';
        $total = '0.00';
        foreach ($this->lines($centerIds, $filters) as $line) {
            $lineTotal = Money::add(
                Money::add((string) $line->attendance_deduction, (string) $line->statutory_deduction),
                Money::add((string) $line->advance_recovery, (string) $line->other_deductions),
            );
            $rows[] = [
                (string) $line->run?->center?->name,
                $line->employee_name,
                $line->run?->month.'/'.$line->run?->year,
                (string) $line->attendance_deduction,
                (string) $line->statutory_deduction,
                (string) $line->advance_recovery,
                (string) $line->other_deductions,
                $lineTotal,
            ];
            $attendance = Money::add($attendance, (string) $line->attendance_deduction);
            $statutory = Money::add($statutory, (string) $line->statutory_deduction);
            $advance = Money::add($advance, (string) $line->advance_recovery);
            $other = Money::add($other, (string) $line->other_deductions);
            $total = Money::add($total, $lineTotal);
        }

        return ['columns' => $columns, 'rows' => $rows, 'totals' => [
            'Attendance' => $attendance,
            'Configured statutory' => $statutory,
            'Advance recovery' => $advance,
            'Other' => $other,
            'Total' => $total,
        ]];
    }

    /**
     * @param  list<int>  $centerIds
     * @param  array<string, mixed>  $filters
     * @return array{columns: list<string>, rows: list<list<string>>, totals: array<string, string>}
     */
    private function payments(array $centerIds, array $filters, bool $pending): array
    {
        if ($pending) {
            $columns = ['Center', 'Employee', 'Month', 'Net payable', 'Paid', 'Outstanding', 'Status'];
            $rows = [];
            $outstanding = '0.00';
            $filters['status'] = $filters['status'] ?? '';
            foreach ($this->lines($centerIds, $filters) as $line) {
                if (! in_array($line->payment_status, ['unpaid', 'partial'], true)) {
                    continue;
                }
                if (! in_array($line->run?->status, ['approved_pending_payment', 'partially_paid'], true)) {
                    continue;
                }
                $due = Money::sub((string) $line->net_payable, (string) $line->paid_amount);
                $rows[] = [
                    (string) $line->run?->center?->name,
                    $line->employee_name,
                    $line->run?->month.'/'.$line->run?->year,
                    (string) $line->net_payable,
                    (string) $line->paid_amount,
                    $due,
                    (string) $line->payment_status,
                ];
                $outstanding = Money::add($outstanding, $due);
            }

            return ['columns' => $columns, 'rows' => $rows, 'totals' => ['Outstanding' => $outstanding]];
        }

        $columns = ['Date', 'Center', 'Employee', 'Mode', 'Reference', 'Amount', 'Kind'];
        $rows = [];
        $amount = '0.00';
        $query = PayrollPayment::query()
            ->with(['line.run.center'])
            ->whereIn('center_id', $centerIds === [] ? [-1] : $centerIds)
            ->where('kind', 'salary')
            ->orderBy('payment_date');
        $this->applyPaymentDates($query, $filters);
        if (($filters['employee_id'] ?? null) !== null && (int) $filters['employee_id'] > 0) {
            $employeeId = (int) $filters['employee_id'];
            $query->whereHas('line', fn ($line) => $line->where('employee_id', $employeeId));
        }
        if (filled($filters['status'] ?? null)) {
            $query->where('payment_mode', (string) $filters['status']);
        }
        foreach ($query->get() as $payment) {
            $rows[] = [
                $payment->payment_date?->toDateString() ?? '',
                (string) $payment->line?->run?->center?->name,
                (string) $payment->line?->employee_name,
                (string) $payment->payment_mode,
                (string) $payment->reference_number,
                (string) $payment->amount,
                (string) $payment->kind,
            ];
            $amount = Money::add($amount, (string) $payment->amount);
        }

        return ['columns' => $columns, 'rows' => $rows, 'totals' => ['Amount' => $amount]];
    }

    /**
     * @param  list<int>  $centerIds
     * @param  array<string, mixed>  $filters
     * @return array{columns: list<string>, rows: list<list<string>>, totals: array<string, string>}
     */
    private function advances(array $centerIds, array $filters): array
    {
        $columns = ['Center', 'Employee', 'Requested', 'Approved', 'Status', 'Recovery', 'Requested on'];
        $rows = [];
        $requested = '0.00';
        $approved = '0.00';
        $query = SalaryAdvanceRequest::query()
            ->with(['employee.center'])
            ->whereIn('center_id', $centerIds === [] ? [-1] : $centerIds)
            ->orderByDesc('id');
        $this->applyEmployee($query, $filters);
        $this->applyCreatedRange($query, $filters);
        if (filled($filters['status'] ?? null)) {
            $query->where('status', (string) $filters['status']);
        }
        foreach ($query->get() as $advance) {
            $rows[] = [
                (string) $advance->employee?->center?->name,
                (string) $advance->employee?->full_name,
                (string) $advance->requested_amount,
                (string) ($advance->approved_amount ?? '0.00'),
                (string) $advance->status,
                (string) ($advance->approved_recovery_method ?? $advance->recovery_method),
                $advance->created_at?->toDateString() ?? '',
            ];
            $requested = Money::add($requested, (string) $advance->requested_amount);
            $approved = Money::add($approved, (string) ($advance->approved_amount ?? 0));
        }

        return ['columns' => $columns, 'rows' => $rows, 'totals' => ['Requested' => $requested, 'Approved' => $approved]];
    }

    /**
     * @param  list<int>  $centerIds
     * @param  array<string, mixed>  $filters
     * @return array{columns: list<string>, rows: list<list<string>>, totals: array<string, string>}
     */
    private function recoveries(array $centerIds, array $filters): array
    {
        $columns = ['Date', 'Center', 'Employee', 'Month', 'Recovery', 'Reference'];
        $rows = [];
        $total = '0.00';
        $query = SalaryAdvanceLedger::query()
            ->with('employee.center')
            ->where('type', 'recovery')
            ->whereIn('center_id', $centerIds === [] ? [-1] : $centerIds)
            ->orderBy('id');
        $this->applyEmployee($query, $filters);
        $this->applyCreatedRange($query, $filters);
        foreach ($query->get() as $entry) {
            $rows[] = [
                $entry->created_at?->toDateString() ?? '',
                (string) $entry->employee?->center?->name,
                (string) $entry->employee?->full_name,
                (string) $entry->payroll_month,
                (string) $entry->recovery_amount,
                (string) $entry->payment_reference,
            ];
            $total = Money::add($total, (string) $entry->recovery_amount);
        }

        return ['columns' => $columns, 'rows' => $rows, 'totals' => ['Recovery' => $total]];
    }

    /**
     * @param  list<int>  $centerIds
     * @param  array<string, mixed>  $filters
     * @return array{columns: list<string>, rows: list<list<string>>, totals: array<string, string>}
     */
    private function outstanding(array $centerIds, array $filters): array
    {
        $columns = ['Center', 'Employee', 'Status', 'Paid', 'Recovered', 'Outstanding'];
        $rows = [];
        $total = '0.00';
        $query = SalaryAdvanceRequest::query()
            ->with('employee.center')
            ->whereIn('center_id', $centerIds === [] ? [-1] : $centerIds);
        $this->applyEmployee($query, $filters);
        if (filled($filters['status'] ?? null)) {
            $query->where('status', (string) $filters['status']);
        }
        $advances = $query->get();
        $sums = SalaryAdvanceLedger::query()
            ->whereIn('salary_advance_request_id', $advances->pluck('id')->all() ?: [-1])
            ->selectRaw('salary_advance_request_id, SUM(advance_paid) as paid, SUM(recovery_amount) as recovered')
            ->groupBy('salary_advance_request_id')
            ->get()
            ->keyBy('salary_advance_request_id');
        foreach ($advances as $advance) {
            $sum = $sums->get($advance->id);
            $paid = Money::decimal($sum->paid ?? 0);
            $recovered = Money::decimal($sum->recovered ?? 0);
            $due = Money::sub($paid, $recovered);
            if (Money::minor($due) <= 0) {
                continue;
            }
            $rows[] = [
                (string) $advance->employee?->center?->name,
                (string) $advance->employee?->full_name,
                (string) $advance->status,
                $paid,
                $recovered,
                $due,
            ];
            $total = Money::add($total, $due);
        }

        return ['columns' => $columns, 'rows' => $rows, 'totals' => ['Outstanding' => $total]];
    }

    /**
     * @param  list<int>  $centerIds
     * @param  array<string, mixed>  $filters
     * @return array{columns: list<string>, rows: list<list<string>>, totals: array<string, string>}
     */
    private function settlements(array $centerIds, array $filters): array
    {
        $columns = ['Center', 'Employee', 'Last working day', 'Exit reason', 'Net payable', 'Status'];
        $rows = [];
        $total = '0.00';
        $query = FinalSettlement::query()
            ->with('employee.center')
            ->whereIn('center_id', $centerIds === [] ? [-1] : $centerIds)
            ->orderByDesc('id');
        $this->applyEmployee($query, $filters);
        if (filled($filters['date_from'] ?? null)) {
            $query->whereDate('last_working_date', '>=', (string) $filters['date_from']);
        }
        if (filled($filters['date_to'] ?? null)) {
            $query->whereDate('last_working_date', '<=', (string) $filters['date_to']);
        }
        if (filled($filters['status'] ?? null)) {
            $query->where('status', (string) $filters['status']);
        }
        foreach ($query->get() as $settlement) {
            $rows[] = [
                (string) $settlement->employee?->center?->name,
                (string) $settlement->employee?->full_name,
                $settlement->last_working_date?->toDateString() ?? '',
                (string) $settlement->exit_reason,
                (string) $settlement->net_payable,
                (string) $settlement->status,
            ];
            $total = Money::add($total, (string) $settlement->net_payable);
        }

        return ['columns' => $columns, 'rows' => $rows, 'totals' => ['Net payable' => $total]];
    }

    /**
     * @param  list<int>  $centerIds
     * @param  array<string, mixed>  $filters
     * @return array{columns: list<string>, rows: list<list<string>>, totals: array<string, string>}
     */
    private function statutory(array $centerIds, array $filters, string $type): array
    {
        $columns = ['Center', 'Employee', 'Month', 'Configured name', 'Employee amount', 'Employer amount'];
        $rows = [];
        $employeeTotal = '0.00';
        $employerTotal = '0.00';
        foreach ($this->lines($centerIds, $filters) as $line) {
            foreach ($line->snapshot['statutory_lines'] ?? [] as $statutory) {
                $name = (string) ($statutory['name'] ?? '');
                if (! $this->matchesStatutory($name, $type)) {
                    continue;
                }
                $rows[] = [
                    (string) $line->run?->center?->name,
                    $line->employee_name,
                    $line->run?->month.'/'.$line->run?->year,
                    $name,
                    (string) ($statutory['employee'] ?? '0.00'),
                    (string) ($statutory['employer'] ?? '0.00'),
                ];
                $employeeTotal = Money::add($employeeTotal, (string) ($statutory['employee'] ?? 0));
                $employerTotal = Money::add($employerTotal, (string) ($statutory['employer'] ?? 0));
            }
        }

        return ['columns' => $columns, 'rows' => $rows, 'totals' => [
            'Configured employee amount' => $employeeTotal,
            'Configured employer amount' => $employerTotal,
        ]];
    }

    /**
     * @param  list<int>  $centerIds
     * @param  array<string, mixed>  $filters
     * @return array{columns: list<string>, rows: list<list<string>>, totals: array<string, string>}
     */
    private function history(array $centerIds, array $filters, bool $approvalsOnly): array
    {
        $columns = ['When', 'Action', 'Role', 'Reason', 'Subject'];
        $rows = [];
        $query = PayrollAuditLog::query()
            ->where(function ($inner) use ($centerIds): void {
                $inner->whereIn('center_id', $centerIds === [] ? [-1] : $centerIds);
            })
            ->orderByDesc('id');
        if ($approvalsOnly) {
            $query->whereIn('action', self::APPROVAL_ACTIONS);
        }
        if (filled($filters['status'] ?? null)) {
            $query->where('action', (string) $filters['status']);
        }
        $this->applyCreatedRange($query, $filters);
        $employeeId = (int) ($filters['employee_id'] ?? 0);
        foreach ($query->limit(500)->get() as $log) {
            $loggedEmployee = (int) ($log->new_value['employee_id'] ?? $log->previous_value['employee_id'] ?? 0);
            if ($employeeId > 0 && $loggedEmployee !== $employeeId) {
                continue;
            }
            $rows[] = [
                $log->created_at?->toDateTimeString() ?? '',
                (string) $log->action,
                (string) $log->actor_role,
                (string) $log->reason,
                trim((string) $log->subject_type.' '.$log->subject_id),
            ];
        }

        return ['columns' => $columns, 'rows' => $rows, 'totals' => ['Rows' => (string) count($rows)]];
    }

    /**
     * @param  list<int>  $centerIds
     * @param  array<string, mixed>  $filters
     * @return \Illuminate\Support\Collection<int, PayrollEmployeeLine>
     */
    private function lines(array $centerIds, array $filters)
    {
        $query = PayrollEmployeeLine::query()
            ->with('run.center')
            ->whereHas('run', function ($run) use ($centerIds, $filters): void {
                $run->whereIn('center_id', $centerIds === [] ? [-1] : $centerIds);
                if ((int) ($filters['month'] ?? 0) > 0) {
                    $run->where('month', (int) $filters['month']);
                }
                if ((int) ($filters['year'] ?? 0) > 0) {
                    $run->where('year', (int) $filters['year']);
                }
            });
        if ((int) ($filters['employee_id'] ?? 0) > 0) {
            $query->where('employee_id', (int) $filters['employee_id']);
        }
        $status = (string) ($filters['status'] ?? '');
        if (in_array($status, ['unpaid', 'partial', 'paid', 'zero', 'settled'], true)) {
            $query->where('payment_status', $status);
        } elseif ($status !== '') {
            $query->whereHas('run', fn ($run) => $run->where('status', $status));
        }

        return $query->orderBy('id')->get()->filter(function (PayrollEmployeeLine $line) use ($filters): bool {
            $year = (int) $line->run?->year;
            $month = (int) $line->run?->month;
            if ($year === 0 || $month === 0) {
                return false;
            }
            $start = Carbon::create($year, $month, 1)->startOfDay();
            $end = $start->copy()->endOfMonth();
            if (filled($filters['date_from'] ?? null) && $end->lt(Carbon::parse((string) $filters['date_from'])->startOfDay())) {
                return false;
            }
            if (filled($filters['date_to'] ?? null) && $start->gt(Carbon::parse((string) $filters['date_to'])->endOfDay())) {
                return false;
            }

            return true;
        })->values();
    }

    /**
     * @param  \Illuminate\Database\Eloquent\Builder<\Illuminate\Database\Eloquent\Model>  $query
     * @param  array<string, mixed>  $filters
     */
    private function applyEmployee($query, array $filters): void
    {
        if ((int) ($filters['employee_id'] ?? 0) > 0) {
            $query->where('employee_id', (int) $filters['employee_id']);
        }
    }

    /**
     * @param  \Illuminate\Database\Eloquent\Builder<\Illuminate\Database\Eloquent\Model>  $query
     * @param  array<string, mixed>  $filters
     */
    private function applyCreatedRange($query, array $filters): void
    {
        if (filled($filters['date_from'] ?? null)) {
            $query->whereDate('created_at', '>=', (string) $filters['date_from']);
        }
        if (filled($filters['date_to'] ?? null)) {
            $query->whereDate('created_at', '<=', (string) $filters['date_to']);
        }
    }

    /**
     * @param  \Illuminate\Database\Eloquent\Builder<PayrollPayment>  $query
     * @param  array<string, mixed>  $filters
     */
    private function applyPaymentDates($query, array $filters): void
    {
        if ((int) ($filters['month'] ?? 0) > 0) {
            $query->whereMonth('payment_date', (int) $filters['month']);
        }
        if ((int) ($filters['year'] ?? 0) > 0) {
            $query->whereYear('payment_date', (int) $filters['year']);
        }
        if (filled($filters['date_from'] ?? null)) {
            $query->whereDate('payment_date', '>=', (string) $filters['date_from']);
        }
        if (filled($filters['date_to'] ?? null)) {
            $query->whereDate('payment_date', '<=', (string) $filters['date_to']);
        }
    }

    private function matchesStatutory(string $name, string $type): bool
    {
        $name = strtolower($name);

        return match ($type) {
            'statutory_pf' => str_contains($name, 'provident') || preg_match('/\bpf\b/', $name) === 1,
            'statutory_esic' => str_contains($name, 'esic') || preg_match('/\besi\b/', $name) === 1,
            'statutory_pt' => str_contains($name, 'professional tax') || preg_match('/\bpt\b/', $name) === 1,
            'statutory_tds' => str_contains($name, 'tds') || str_contains($name, 'tax deducted'),
            default => false,
        };
    }
}
