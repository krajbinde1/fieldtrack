<?php

namespace App\Services\Payroll;

use App\Enums\SalaryType;
use App\Models\Employee;
use App\Models\EmployeeSalaryStructure;
use App\Models\User;
use App\Support\Money;
use Illuminate\Validation\ValidationException;

final class SalaryStructureForm
{
    public function canConfigure(?User $user): bool
    {
        return $user instanceof User && app(PayrollAccess::class)->canConfigure($user);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function extract(array $data): array
    {
        return [
            'salary_type' => $data['salary_type'] ?? null,
            'monthly_gross' => $data['salary_gross'] ?? null,
            'effective_from' => $data['salary_effective_from'] ?? null,
            'revision_reason' => $data['salary_revision_reason'] ?? null,
            'fixed_deductions' => $data['salary_deductions'] ?? [],
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function apply(User $actor, Employee $employee, array $payload, bool $creating): void
    {
        $type = (string) ($payload['salary_type'] ?? '');
        if (! in_array($type, [SalaryType::Salaried->value, SalaryType::NonSalaried->value], true)) {
            throw ValidationException::withMessages([
                'salary_type' => 'Select Salaried or Non-Salaried.',
            ]);
        }

        $employee->forceFill([
            'salary_type' => $type,
            'salary_review_required' => false,
        ])->save();

        if ($type === SalaryType::NonSalaried->value) {
            return;
        }

        if (! $this->canConfigure($actor)) {
            $employee->forceFill(['salary_review_required' => true])->save();

            return;
        }

        $gross = Money::decimal($payload['monthly_gross'] ?? 0);
        if (Money::minor($gross) <= 0) {
            if (! $creating) {
                if (EmployeeSalaryStructure::query()->where('employee_id', $employee->id)->exists()) {
                    return;
                }

                $employee->forceFill(['salary_review_required' => true])->save();

                return;
            }
            throw ValidationException::withMessages([
                'salary_gross' => 'Gross Monthly Salary must be greater than zero.',
            ]);
        }

        $deductions = $this->normalizedDeductions($payload['fixed_deductions'] ?? []);
        $total = '0.00';
        foreach ($deductions as $deduction) {
            $total = Money::add($total, $deduction['amount']);
        }
        if (Money::minor($total) > Money::minor($gross)) {
            throw ValidationException::withMessages([
                'salary_deductions' => 'Total deductions cannot exceed Gross Monthly Salary.',
            ]);
        }

        $effective = (string) ($payload['effective_from'] ?? '');
        if ($effective === '') {
            throw ValidationException::withMessages([
                'salary_effective_from' => 'Salary Effective From is required.',
            ]);
        }

        $reason = trim((string) ($payload['revision_reason'] ?? ''));
        if (! $creating && $reason === '') {
            $reason = 'Salary structure updated from the user form.';
        }

        app(PayrollService::class)->saveSalary($actor, $employee, [
            'center_id' => $employee->center_id,
            'monthly_gross' => $gross,
            'effective_from' => $effective,
            'revision_reason' => $creating ? ($reason !== '' ? $reason : 'Initial salary structure') : $reason,
            'fixed_deductions' => $deductions,
            'components' => [
                'fixed_deductions' => $deductions,
                'total_deductions' => $total,
                'net_monthly' => Money::fromMinor(Money::minor($gross) - Money::minor($total)),
            ],
        ]);

        $employee->forceFill([
            'salary' => $gross,
            'salary_review_required' => false,
        ])->save();
    }

    /**
     * @return array<string, mixed>
     */
    public function fill(Employee $employee): array
    {
        $structure = EmployeeSalaryStructure::query()
            ->where('employee_id', $employee->id)
            ->orderByDesc('effective_from')
            ->first();
        $deductions = $structure?->fixed_deductions
            ?? ($structure?->components['fixed_deductions'] ?? []);

        return [
            'salary_type' => $employee->salary_type,
            'salary_gross' => $structure?->monthly_gross,
            'salary_effective_from' => $structure?->effective_from?->toDateString() ?? now()->toDateString(),
            'salary_revision_reason' => '',
            'salary_deductions' => is_array($deductions) ? $deductions : [],
        ];
    }

    /**
     * @param  mixed  $rows
     * @return list<array{type: string, reason: string, amount: string}>
     */
    public function normalizedDeductions(mixed $rows): array
    {
        if (! is_array($rows)) {
            return [];
        }

        $normalized = [];
        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }
            $amount = Money::decimal($row['amount'] ?? 0);
            if (Money::minor($amount) < 0) {
                throw ValidationException::withMessages([
                    'salary_deductions' => 'Deduction amounts cannot be negative.',
                ]);
            }
            if (Money::minor($amount) === 0 && trim((string) ($row['type'] ?? '')) === '' && trim((string) ($row['reason'] ?? '')) === '') {
                continue;
            }
            $normalized[] = [
                'type' => trim((string) ($row['type'] ?? 'Fixed deduction')) ?: 'Fixed deduction',
                'reason' => trim((string) ($row['reason'] ?? '')),
                'amount' => $amount,
            ];
        }

        return $normalized;
    }

    public function netMonthly(mixed $gross, mixed $deductions): string
    {
        $total = '0.00';
        foreach ($this->normalizedDeductions($deductions) as $deduction) {
            $total = Money::add($total, $deduction['amount']);
        }

        $net = Money::minor(Money::decimal($gross ?? 0)) - Money::minor($total);

        return Money::fromMinor(max(0, $net));
    }
}
