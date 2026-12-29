<?php

namespace App\Services\Payroll;

use App\Enums\SalaryType;
use App\Models\Employee;
use App\Models\EmployeeBankDetail;
use App\Models\User;
use Illuminate\Validation\ValidationException;

final class BankAccountForm
{
    public function canManage(?User $user): bool
    {
        return $user instanceof User && app(PayrollAccess::class)->canManageBank($user);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function extract(array $data): array
    {
        return [
            'account_holder_name' => $data['bank_account_holder'] ?? null,
            'bank_name' => $data['bank_name'] ?? null,
            'account_number' => $data['bank_account_number'] ?? null,
            'confirm_account_number' => $data['bank_confirm_account_number'] ?? null,
            'ifsc_code' => $data['bank_ifsc'] ?? null,
            'branch_name' => $data['bank_branch'] ?? null,
            'account_type' => $data['bank_account_type'] ?? null,
            'proof_path' => $data['bank_proof'] ?? null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function fill(Employee $employee): array
    {
        $bank = EmployeeBankDetail::query()->where('employee_id', $employee->id)->where('is_current', true)->first();
        if (! $bank instanceof EmployeeBankDetail) {
            return [
                'bank_account_holder' => $employee->full_name,
                'bank_name' => null,
                'bank_account_number' => null,
                'bank_confirm_account_number' => null,
                'bank_ifsc' => null,
                'bank_branch' => null,
                'bank_account_type' => 'savings',
                'bank_proof' => null,
            ];
        }

        return [
            'bank_account_holder' => $bank->account_holder_name,
            'bank_name' => $bank->bank_name,
            'bank_account_number' => $bank->account_number,
            'bank_confirm_account_number' => $bank->account_number,
            'bank_ifsc' => $bank->ifsc_code,
            'bank_branch' => $bank->branch_name,
            'bank_account_type' => $bank->account_type ?: 'savings',
            'bank_proof' => $bank->proof_path,
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function apply(User $actor, Employee $employee, array $payload, ?string $salaryType = null): void
    {
        $type = $salaryType ?? (string) $employee->salary_type;
        if ($type !== SalaryType::Salaried->value) {
            return;
        }
        if (! $this->canManage($actor)) {
            return;
        }

        $holder = trim((string) ($payload['account_holder_name'] ?? ''));
        $bankName = trim((string) ($payload['bank_name'] ?? ''));
        $account = preg_replace('/\s+/', '', (string) ($payload['account_number'] ?? '')) ?? '';
        $confirm = preg_replace('/\s+/', '', (string) ($payload['confirm_account_number'] ?? '')) ?? '';
        $ifsc = strtoupper(trim((string) ($payload['ifsc_code'] ?? '')));
        $branch = trim((string) ($payload['branch_name'] ?? ''));
        $accountType = strtolower(trim((string) ($payload['account_type'] ?? '')));
        $proof = $payload['proof_path'] ?? null;
        // fill() prefills the holder with the employee name even when no bank
        // row exists. Holder-only data is not a bank save, so unrelated profile
        // edits stay allowed while bank details are still missing.
        $hasBankIdentity = $bankName !== '' || $account !== '' || $confirm !== '' || $ifsc !== '' || $branch !== '' || filled($proof);

        if (! $hasBankIdentity) {
            return;
        }

        try {
            app(PayrollService::class)->saveBank($actor, $employee, [
                'center_id' => $employee->center_id,
                'account_holder_name' => $holder,
                'bank_name' => $bankName,
                'account_number' => $account,
                'confirm_account_number' => $confirm !== '' ? $confirm : $account,
                'ifsc_code' => $ifsc,
                'branch_name' => $branch,
                'account_type' => $accountType !== '' ? $accountType : 'savings',
                'proof_path' => $proof,
            ]);
        } catch (PayrollException $exception) {
            throw ValidationException::withMessages([
                'bank_account_number' => $exception->getMessage(),
            ]);
        }
    }
}
