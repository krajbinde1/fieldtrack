<?php

namespace App\Services\Payroll;

use App\Filament\Support\SalaryFormFields;
use App\Models\Center;
use App\Models\Employee;
use App\Models\PayrollEmployeeLine;
use App\Models\PayrollPayment;
use App\Models\PayrollRun;
use App\Models\SalaryAdvanceLedger;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Collection;

final class PayrollMonitorService
{
    public function __construct(private readonly PayrollAccess $access) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function kpis(User $actor, array $filters): array
    {
        $centerIds = $this->centerIds($actor, $filters);
        $year = (int) ($filters['year'] ?? 0);
        $month = (int) ($filters['month'] ?? 0);
        $employeeId = (int) ($filters['employee_id'] ?? 0);
        $status = (string) ($filters['status'] ?? '');

        $salaried = Employee::query()
            ->whereIn('center_id', $centerIds)
            ->where('status', true)
            ->where(function ($query): void {
                $query->whereNull('salary_type')->orWhere('salary_type', '!=', 'non_salaried');
            })
            ->when($employeeId > 0, fn ($query) => $query->whereKey($employeeId))
            ->count();

        $lines = $this->lineQuery($centerIds, $filters)->get();
        $net = $this->sum($lines, 'net_payable');
        $paid = $this->sum($lines, 'paid_amount');
        $pending = Money::sub($net, $paid);
        $paidEmployees = $lines->where('payment_status', 'paid')->count();
        $totalInPayroll = $lines->count();

        $advancePaid = SalaryAdvanceLedger::query()->whereIn('center_id', $centerIds)
            ->when($employeeId > 0, fn ($query) => $query->where('employee_id', $employeeId))
            ->sum('advance_paid');
        $advanceRecovered = SalaryAdvanceLedger::query()->whereIn('center_id', $centerIds)
            ->when($employeeId > 0, fn ($query) => $query->where('employee_id', $employeeId))
            ->sum('recovery_amount');

        return [
            'total_salaried_employees' => $salaried,
            'total_net_salary' => $net,
            'total_salary_paid' => $paid,
            'pending_salary_amount' => $pending,
            'employees_paid' => $paidEmployees,
            'employees_in_payroll' => $totalInPayroll,
            'employees_paid_label' => $paidEmployees.' / '.$totalInPayroll,
            'outstanding_salary_advances' => Money::sub($advancePaid, $advanceRecovered),
            'total_net_salary_inr' => SalaryFormFields::inr($net),
            'total_salary_paid_inr' => SalaryFormFields::inr($paid),
            'pending_salary_amount_inr' => SalaryFormFields::inr($pending),
            'outstanding_salary_advances_inr' => SalaryFormFields::inr(Money::sub($advancePaid, $advanceRecovered)),
            'month' => $month,
            'year' => $year,
            'status' => $status,
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Collection<int, array<string, mixed>>
     */
    public function history(User $actor, array $filters): Collection
    {
        $centerIds = $this->centerIds($actor, $filters);
        $paymentStatus = (string) ($filters['payment_status'] ?? 'paid');

        return $this->lineQuery($centerIds, $filters)
            ->with(['run.center', 'payments' => fn ($query) => $query->where('kind', 'salary')->latest('id')])
            ->when($paymentStatus !== '' && $paymentStatus !== 'all', fn ($query) => $query->where('payment_status', $paymentStatus))
            ->orderByDesc('id')
            ->limit(300)
            ->get()
            ->map(fn (PayrollEmployeeLine $line): array => $this->historyRow($line));
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Collection<int, array<string, mixed>>
     */
    public function slips(User $actor, array $filters): Collection
    {
        $centerIds = $this->centerIds($actor, $filters);

        return $this->lineQuery($centerIds, $filters)
            ->with(['run.center', 'payments' => fn ($query) => $query->where('kind', 'salary')->latest('id')])
            ->whereHas('run', fn ($query) => $query->whereIn('status', [PayrollRun::APPROVED, PayrollRun::PARTIALLY_PAID, PayrollRun::PAID]))
            ->orderByDesc('id')
            ->limit(300)
            ->get()
            ->map(function (PayrollEmployeeLine $line): array {
                $row = $this->historyRow($line);
                $row['finalized'] = true;

                return $row;
            });
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{employee: ?Employee, opening: string, closing: string, rows: list<array<string, mixed>>}
     */
    public function ledger(User $actor, array $filters): array
    {
        $employeeId = (int) ($filters['employee_id'] ?? 0);
        $empty = ['employee' => null, 'opening' => '0.00', 'closing' => '0.00', 'rows' => []];
        if ($employeeId < 1) {
            return $empty;
        }

        $employee = Employee::query()->find($employeeId);
        if (! $employee instanceof Employee) {
            return $empty;
        }
        $this->access->assertCenter($actor, (int) $employee->center_id);
        $this->access->assertOwnEmployee($actor, $employee);

        $lines = PayrollEmployeeLine::query()
            ->with(['run', 'payments' => fn ($query) => $query->where('kind', 'salary')->orderBy('id')])
            ->where('employee_id', $employeeId)
            ->whereHas('run', fn ($query) => $query->whereIn('status', [PayrollRun::APPROVED, PayrollRun::PARTIALLY_PAID, PayrollRun::PAID]))
            ->get()
            ->sortBy(fn (PayrollEmployeeLine $line): string => sprintf('%04d-%02d-%08d', $line->run->year, $line->run->month, $line->id))
            ->values();

        $range = $this->ledgerRange($filters);
        $openingMinor = 0;
        foreach ($lines as $line) {
            if ($this->periodKey($line) < $range['from']) {
                $openingMinor += Money::minor($line->net_payable) - Money::minor($line->paid_amount);
            }
        }

        $running = $openingMinor;
        $rows = [];
        foreach ($lines as $line) {
            $key = $this->periodKey($line);
            if ($key < $range['from'] || $key > $range['to']) {
                continue;
            }
            $payment = $line->payments->last();
            $fixed = $this->fixedDeductions($line);
            $outstanding = Money::fromMinor(Money::minor($line->net_payable) - Money::minor($line->paid_amount));
            $running += Money::minor($line->net_payable) - Money::minor($line->paid_amount);
            $rows[] = [
                'opening_balance' => Money::fromMinor($running - (Money::minor($line->net_payable) - Money::minor($line->paid_amount))),
                'salary_month' => sprintf('%02d/%04d', $line->run->month, $line->run->year),
                'gross_salary' => (string) $line->monthly_gross,
                'attendance_deductions' => (string) $line->attendance_deduction,
                'fixed_deductions' => $fixed,
                'advance_recovery' => (string) $line->advance_recovery,
                'net_salary' => (string) $line->net_payable,
                'paid_amount' => (string) $line->paid_amount,
                'outstanding_balance' => $outstanding,
                'payment_date' => $payment?->payment_date?->toDateString() ?? '—',
                'utr' => $payment?->reference_number ?: '—',
                'closing_balance' => Money::fromMinor($running),
                'line_id' => $line->id,
            ];
        }

        return [
            'employee' => $employee,
            'opening' => Money::fromMinor($openingMinor),
            'closing' => Money::fromMinor($running),
            'rows' => $rows,
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{title: string, columns: list<string>, rows: list<list<string>>, totals: array<string, string>}
     */
    public function ledgerExport(User $actor, array $filters): array
    {
        $ledger = $this->ledger($actor, $filters);
        $employee = $ledger['employee'];
        $rows = [];
        foreach ($ledger['rows'] as $row) {
            $rows[] = [
                $row['opening_balance'],
                $row['salary_month'],
                $row['gross_salary'],
                $row['attendance_deductions'],
                $row['fixed_deductions'],
                $row['advance_recovery'],
                $row['net_salary'],
                $row['paid_amount'],
                $row['outstanding_balance'],
                $row['payment_date'],
                $row['utr'],
                $row['closing_balance'],
            ];
        }

        return [
            'title' => 'Employee Salary Ledger'.($employee ? ' · '.$employee->full_name : ''),
            'columns' => [
                'Opening Balance', 'Salary Month', 'Gross Salary', 'Attendance Deductions', 'Fixed Deductions',
                'Salary Advance Recovery', 'Net Salary', 'Paid Amount', 'Outstanding Balance', 'Payment Date',
                'UTR / Transaction Reference', 'Closing Balance',
            ],
            'rows' => $rows,
            'totals' => [
                'Opening Balance' => $ledger['opening'],
                'Closing Balance' => $ledger['closing'],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function historyRow(PayrollEmployeeLine $line): array
    {
        $line->loadMissing('run.center', 'payments');
        $payment = $line->payments->firstWhere('kind', 'salary') ?? $line->payments->sortByDesc('id')->first();
        $deductions = Money::add(
            Money::add((string) $line->attendance_deduction, (string) $line->statutory_deduction),
            Money::add((string) $line->advance_recovery, (string) $line->other_deductions),
        );
        $pending = Money::sub((string) $line->net_payable, (string) $line->paid_amount);

        return [
            'id' => $line->id,
            'employee_name' => $line->employee_name,
            'center' => $line->run?->center?->name ?? '—',
            'salary_month' => sprintf('%02d/%04d', $line->run?->month, $line->run?->year),
            'gross_salary' => (string) $line->monthly_gross,
            'gross_salary_inr' => SalaryFormFields::inr($line->monthly_gross),
            'total_deductions' => $deductions,
            'total_deductions_inr' => SalaryFormFields::inr($deductions),
            'net_salary' => (string) $line->net_payable,
            'net_salary_inr' => SalaryFormFields::inr($line->net_payable),
            'paid_amount' => (string) $line->paid_amount,
            'paid_amount_inr' => SalaryFormFields::inr($line->paid_amount),
            'pending_balance' => $pending,
            'pending_balance_inr' => SalaryFormFields::inr($pending),
            'payment_status' => $line->payment_status,
            'payment_status_label' => $this->paymentStatusLabel((string) $line->payment_status),
            'payment_date' => $payment instanceof PayrollPayment ? $payment->payment_date?->toDateString() : '—',
            'utr' => $payment instanceof PayrollPayment ? ($payment->reference_number ?: '—') : '—',
            'run_status' => $line->run?->statusLabel() ?? '',
        ];
    }

    public function paymentStatusLabel(string $status): string
    {
        return match ($status) {
            'paid' => 'Paid',
            'partial' => 'Partially Paid',
            'unpaid' => 'Unpaid',
            default => str_replace('_', ' ', $status),
        };
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return list<int>
     */
    public function centerIds(User $actor, array $filters): array
    {
        $visible = $this->access->centerIds($actor) ?? Center::query()->pluck('id')->map(fn ($id): int => (int) $id)->all();
        $projectId = (int) ($filters['project_id'] ?? 0);
        $centerId = (int) ($filters['center_id'] ?? 0);
        $query = Center::query()->whereIn('id', $visible);
        if ($projectId > 0) {
            $query->where('scheme_id', $projectId);
        }
        $ids = $query->pluck('id')->map(fn ($id): int => (int) $id)->all();
        if ($centerId > 0) {
            $this->access->assertCenter($actor, $centerId);
            if (! in_array($centerId, $ids, true)) {
                throw new PayrollException('You cannot access payroll for this center.');
            }

            return [$centerId];
        }

        return $ids;
    }

    /**
     * @param  list<int>  $centerIds
     * @param  array<string, mixed>  $filters
     */
    private function lineQuery(array $centerIds, array $filters)
    {
        $year = (int) ($filters['year'] ?? 0);
        $month = (int) ($filters['month'] ?? 0);
        $employeeId = (int) ($filters['employee_id'] ?? 0);
        $status = (string) ($filters['status'] ?? '');

        return PayrollEmployeeLine::query()
            ->whereHas('run', function ($query) use ($centerIds, $year, $month, $status): void {
                $query->whereIn('center_id', $centerIds)
                    ->when($year > 0, fn ($inner) => $inner->where('year', $year))
                    ->when($month > 0, fn ($inner) => $inner->where('month', $month))
                    ->when($status !== '', fn ($inner) => $inner->where('status', $status));
            })
            ->when($employeeId > 0, fn ($query) => $query->where('employee_id', $employeeId));
    }

    /**
     * @param  Collection<int, PayrollEmployeeLine>  $lines
     */
    private function sum(Collection $lines, string $field): string
    {
        $total = 0;
        foreach ($lines as $line) {
            $total += Money::minor($line->{$field});
        }

        return Money::fromMinor($total);
    }

    private function periodKey(PayrollEmployeeLine $line): int
    {
        return ((int) $line->run->year * 100) + (int) $line->run->month;
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{from: int, to: int}
     */
    private function ledgerRange(array $filters): array
    {
        $fy = (int) ($filters['financial_year'] ?? 0);
        $month = (int) ($filters['month'] ?? 0);
        $year = (int) ($filters['year'] ?? 0);
        if ($fy > 0) {
            $from = ($fy * 100) + 4;
            $to = (($fy + 1) * 100) + 3;
            if ($month > 0) {
                $periodYear = $month >= 4 ? $fy : $fy + 1;
                $key = ($periodYear * 100) + $month;

                return ['from' => $key, 'to' => $key];
            }

            return ['from' => $from, 'to' => $to];
        }
        if ($year > 0 && $month > 0) {
            $key = ($year * 100) + $month;

            return ['from' => $key, 'to' => $key];
        }
        if ($year > 0) {
            return ['from' => ($year * 100) + 1, 'to' => ($year * 100) + 12];
        }

        return ['from' => 0, 'to' => 999999];
    }

    private function fixedDeductions(PayrollEmployeeLine $line): string
    {
        $snapshot = is_array($line->snapshot) ? $line->snapshot : [];
        if (isset($snapshot['fixed_deductions_total'])) {
            return Money::decimal($snapshot['fixed_deductions_total']);
        }
        $other = Money::decimal($line->other_deductions);
        $statutory = Money::decimal($line->statutory_deduction);

        return Money::add($other, $statutory);
    }
}
