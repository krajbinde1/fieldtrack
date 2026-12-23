<?php

namespace App\Services\Payroll;

use App\Enums\LeaveStatus;
use App\Enums\LeaveType;
use App\Enums\UserRole;
use App\Models\Attendance;
use App\Models\AttendanceCorrectionRequest;
use App\Models\Center;
use App\Models\CenterHoliday;
use App\Models\CenterPayrollSetting;
use App\Models\Employee;
use App\Models\EmployeeBankDetail;
use App\Models\EmployeeSalaryStructure;
use App\Models\FinalSettlement;
use App\Models\LeaveRequest;
use App\Models\PayrollAuditLog;
use App\Models\PayrollEmployeeLine;
use App\Models\PayrollPayment;
use App\Models\PayrollPaymentBatch;
use App\Models\PayrollRun;
use App\Models\SalaryAdvanceLedger;
use App\Models\SalaryAdvanceRequest;
use App\Models\User;
use App\Services\Attendance\AttendanceStatusCalculator;
use App\Support\AttendanceCalendar;
use App\Support\Money;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class PayrollService
{
    public const BANK_MODES = ['bank_transfer', 'neft', 'rtgs', 'imps'];

    public function __construct(
        private readonly PayrollCalculator $calculator,
        private readonly PayrollAccess $access,
        private readonly PayrollNotifier $notifier,
        private readonly AttendanceStatusCalculator $attendance,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function saveSettings(User $actor, array $data): CenterPayrollSetting
    {
        $this->assert($this->access->canConfigure($actor), 'Only an admin or director can change payroll settings.');
        $centerId = (int) $data['center_id'];
        $this->access->assertCenter($actor, $centerId);
        $effective = Carbon::parse($data['effective_from'])->startOfMonth()->toDateString();
        $employer = trim((string) $data['employer_name']);
        $blocked = array_map('strtolower', config('brand.rejected_employer_names', []));
        if ($employer === '' || in_array(strtolower($employer), $blocked, true)) {
            throw new PayrollException('Enter the legal employer name for this center. '.config('brand.product_name').' is the software, not the employer.');
        }

        $method = $this->structureMethod($data['structure_method'] ?? '');
        $weekly = array_values(array_unique(array_map('intval', $data['weekly_off_days'] ?? [0])));
        foreach ($weekly as $day) {
            if ($day < 0 || $day > 6) {
                throw new PayrollException('Weekly off days must be between Sunday and Saturday.');
            }
        }

        return DB::transaction(function () use ($actor, $centerId, $effective, $employer, $method, $weekly, $data): CenterPayrollSetting {
            $existing = CenterPayrollSetting::query()
                ->where('center_id', $centerId)
                ->whereDate('effective_from', $effective)
                ->first();
            $previous = $existing?->only(['structure_method', 'weekly_off_days', 'employer_name', 'employer_address', 'employer_contact', 'employer_registration', 'logo_path', 'statutory_lines']);
            $payload = [
                'structure_method' => $method,
                'calculation_method' => 'actual_calendar_days',
                'weekly_off_days' => $weekly === [] ? [0] : $weekly,
                'employer_name' => $employer,
                'employer_address' => array_key_exists('employer_address', $data) ? $this->optionalText($data['employer_address'], 500) : $existing?->employer_address,
                'employer_contact' => array_key_exists('employer_contact', $data) ? $this->optionalText($data['employer_contact'], 120) : $existing?->employer_contact,
                'employer_registration' => array_key_exists('employer_registration', $data) ? $this->optionalText($data['employer_registration'], 500) : $existing?->employer_registration,
                'logo_path' => array_key_exists('logo', $data) || array_key_exists('logo_path', $data)
                    ? $this->storedLogo($data['logo'] ?? ($data['logo_path'] ?? null), $existing?->logo_path)
                    : $existing?->logo_path,
                'statutory_lines' => $this->statutoryLines($data['statutory_lines'] ?? []),
                'notes' => $data['notes'] ?? null,
                'created_by' => $actor->id,
            ];
            if ($existing instanceof CenterPayrollSetting) {
                $existing->fill($payload)->save();
                $setting = $existing;
            } else {
                $setting = CenterPayrollSetting::query()->create($payload + [
                    'center_id' => $centerId,
                    'effective_from' => $effective,
                ]);
            }
            $this->audit($actor, 'payroll_settings_saved', $centerId, 'Setting changes do not alter approved payroll.', $setting, $previous, [
                'structure_method' => $method,
                'effective_from' => $effective,
                'employer_name' => $employer,
            ]);

            return $setting;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function saveSalary(User $actor, Employee $employee, array $data): EmployeeSalaryStructure
    {
        $this->assert($this->access->canConfigure($actor), 'Only an admin or director can change salary.');
        $centerId = $this->access->resolveCenterId($data, $employee);
        $this->access->assertEmployeeAtCenter($actor, $employee, $centerId);
        $effective = Carbon::parse($data['effective_from'])->startOfDay();
        $setting = $this->settingFor($centerId, $effective);
        $method = $setting->structure_method ?? 'simple';
        $gross = Money::decimal($data['monthly_gross'] ?? 0);
        if (Money::minor($gross) <= 0) {
            throw new PayrollException('Monthly gross salary must be greater than zero.');
        }

        $components = null;
        if ($method === 'professional') {
            $components = $this->professionalComponents($data['components'] ?? [], $gross);
        }

        $reason = trim((string) ($data['revision_reason'] ?? ''));
        if (EmployeeSalaryStructure::query()->where('employee_id', $employee->id)->exists() && $reason === '') {
            throw new PayrollException('A salary revision needs a reason.');
        }

        return DB::transaction(function () use ($actor, $employee, $centerId, $effective, $method, $gross, $components, $data, $reason, $setting): EmployeeSalaryStructure {
            $locked = PayrollEmployeeLine::query()
                ->where('employee_id', $employee->id)
                ->whereHas('run', fn ($query) => $query->whereIn('status', [PayrollRun::APPROVED, PayrollRun::PARTIALLY_PAID, PayrollRun::PAID]))
                ->whereHas('run', function ($query) use ($effective): void {
                    $query->where('year', $effective->year)->where('month', $effective->month);
                })
                ->exists();
            if ($locked && EmployeeSalaryStructure::query()->where('employee_id', $employee->id)->whereDate('effective_from', $effective)->exists()) {
                throw new PayrollException('This salary date is already used by an approved payroll. Add a later effective date.');
            }

            $previous = EmployeeSalaryStructure::query()
                ->where('employee_id', $employee->id)
                ->whereDate('effective_from', '<', $effective)
                ->orderByDesc('effective_from')
                ->value('monthly_gross');
            $deductions = is_array($data['fixed_deductions'] ?? null)
                ? $data['fixed_deductions']
                : (is_array($data['components']['fixed_deductions'] ?? null) ? $data['components']['fixed_deductions'] : []);
            $deductionTotal = '0.00';
            foreach ($deductions as $deduction) {
                $deductionTotal = Money::add($deductionTotal, $deduction['amount'] ?? 0);
            }
            $components = is_array($components) ? $components : [];
            $components['fixed_deductions'] = $deductions;
            $components['total_deductions'] = $deductionTotal;
            $components['net_monthly'] = Money::sub($gross, $deductionTotal);
            $row = EmployeeSalaryStructure::query()->updateOrCreate(
                ['employee_id' => $employee->id, 'effective_from' => $effective->toDateString()],
                [
                    'center_id' => $centerId,
                    'structure_method' => $method,
                    'monthly_gross' => $gross,
                    'net_monthly' => $components['net_monthly'],
                    'components' => $components,
                    'fixed_deductions' => $deductions,
                    'statutory_lines' => $this->statutoryLines($data['statutory_lines'] ?? $setting?->statutory_lines ?? []),
                    'revision_reason' => $reason !== '' ? $reason : null,
                    'created_by' => $actor->id,
                ],
            );
            $this->audit($actor, 'salary_saved', $centerId, $reason, $row, ['previous_salary' => $previous], [
                'monthly_gross' => $gross,
                'effective_from' => $effective->toDateString(),
                'structure_method' => $method,
            ]);

            return $row;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function saveBank(User $actor, Employee $employee, array $data): EmployeeBankDetail
    {
        $this->assert($this->access->canManageBank($actor), 'You cannot change bank details.');
        $centerId = $this->access->resolveCenterId($data, $employee);
        $this->access->assertEmployeeAtCenter($actor, $employee, $centerId);
        $holder = trim((string) ($data['account_holder_name'] ?? ''));
        $bankName = trim((string) ($data['bank_name'] ?? ''));
        $branch = trim((string) ($data['branch_name'] ?? ''));
        if ($holder === '' || $bankName === '' || $branch === '') {
            throw new PayrollException('Enter the account holder name, bank name, and branch.');
        }
        $account = preg_replace('/\s+/', '', (string) ($data['account_number'] ?? '')) ?? '';
        $confirm = preg_replace('/\s+/', '', (string) ($data['confirm_account_number'] ?? '')) ?? '';
        if ($account === '' || $account !== $confirm) {
            throw new PayrollException('Account number and confirmation must match.');
        }
        if (! preg_match('/^[A-Za-z0-9]{6,18}$/', $account)) {
            throw new PayrollException('Enter a valid account number.');
        }
        $ifsc = strtoupper(trim((string) ($data['ifsc_code'] ?? '')));
        if (! preg_match('/^[A-Z]{4}0[A-Z0-9]{6}$/', $ifsc)) {
            throw new PayrollException('Enter a valid IFSC code.');
        }
        $accountType = strtolower(trim((string) ($data['account_type'] ?? 'savings')));
        if (! in_array($accountType, ['savings', 'current'], true)) {
            throw new PayrollException('Choose Savings or Current account type.');
        }
        $proof = $data['proof_path'] ?? ($data['bank_proof'] ?? null);
        if ($proof instanceof \Illuminate\Http\UploadedFile) {
            $proof = $this->storePrivateFile($proof, 'payroll/bank-proofs');
        }
        $proof = is_string($proof) && $proof !== '' ? $proof : null;

        return DB::transaction(function () use ($actor, $employee, $centerId, $holder, $bankName, $branch, $account, $ifsc, $accountType, $proof): EmployeeBankDetail {
            $previous = EmployeeBankDetail::query()->where('employee_id', $employee->id)->where('is_current', true)->first();
            if ($previous instanceof EmployeeBankDetail
                && $previous->account_holder_name === $holder
                && $previous->bank_name === $bankName
                && $previous->account_number === $account
                && $previous->ifsc_code === $ifsc
                && $previous->branch_name === $branch
                && (string) ($previous->account_type ?: 'savings') === $accountType
                && ($proof === null || $proof === $previous->proof_path)
            ) {
                return $previous;
            }
            EmployeeBankDetail::query()->where('employee_id', $employee->id)->update(['is_current' => false]);
            $row = EmployeeBankDetail::query()->create([
                'employee_id' => $employee->id,
                'account_holder_name' => $holder,
                'bank_name' => $bankName,
                'account_number' => $account,
                'ifsc_code' => $ifsc,
                'branch_name' => $branch,
                'account_type' => $accountType,
                'proof_path' => $proof ?? $previous?->proof_path,
                'is_current' => true,
                'created_by' => $actor->id,
            ]);
            $this->audit($actor, 'bank_details_saved', $centerId, null, $row, [
                'account' => $previous?->maskedAccount(),
            ], ['account' => $row->maskedAccount(), 'ifsc_code' => $ifsc]);

            return $row;
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function bankPayload(User $actor, Employee $employee): array
    {
        $this->access->assertCenter($actor, (int) $employee->center_id);
        $this->access->assertOwnEmployee($actor, $employee);
        $bank = EmployeeBankDetail::query()->where('employee_id', $employee->id)->where('is_current', true)->first();
        if ($bank === null) {
            return ['configured' => false];
        }

        $full = $this->access->canSeeFullBank($actor);

        return [
            'configured' => true,
            'account_holder_name' => $bank->account_holder_name,
            'bank_name' => $bank->bank_name,
            'account_number' => $full ? $bank->account_number : $bank->maskedAccount(),
            'masked_account_number' => $bank->maskedAccount(),
            'ifsc_code' => $bank->ifsc_code,
            'branch_name' => $bank->branch_name,
            'account_type' => $bank->account_type ?: 'savings',
            'has_proof' => filled($bank->proof_path),
            'complete' => $bank->isComplete(),
        ];
    }

    public function currentBank(Employee $employee): ?EmployeeBankDetail
    {
        return EmployeeBankDetail::query()->where('employee_id', $employee->id)->where('is_current', true)->first();
    }

    public function assertPayableBank(PayrollEmployeeLine $line, string $mode): void
    {
        if (! in_array($mode, self::BANK_MODES, true)) {
            return;
        }
        $employee = Employee::query()->find($line->employee_id);
        $bank = $employee ? $this->currentBank($employee) : null;
        if (! $bank instanceof EmployeeBankDetail || ! $bank->isComplete()) {
            throw new PayrollException('Complete and valid bank details are required before this salary can be paid by bank transfer.');
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function saveHoliday(User $actor, array $data): CenterHoliday
    {
        $this->assert($this->access->canConfigure($actor), 'Only an admin or director can change the holiday calendar.');
        $centerId = (int) $data['center_id'];
        $this->access->assertCenter($actor, $centerId);
        $date = Carbon::parse($data['holiday_date'])->toDateString();
        $existing = CenterHoliday::query()->where('center_id', $centerId)->whereDate('holiday_date', $date)->first();
        if ($existing !== null && $existing->is_active) {
            throw new PayrollException('This center already has a holiday on that date.');
        }

        $holiday = CenterHoliday::query()->updateOrCreate(
            ['center_id' => $centerId, 'holiday_date' => $date],
            [
                'name' => trim((string) $data['name']),
                'is_paid' => (bool) ($data['is_paid'] ?? true),
                'is_active' => true,
                'created_by' => $actor->id,
            ],
        );
        $this->audit($actor, 'holiday_saved', $centerId, null, $holiday, null, ['name' => $holiday->name, 'date' => $date]);

        return $holiday;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function submitCorrection(User $actor, array $data): AttendanceCorrectionRequest
    {
        $employee = Employee::query()->findOrFail((int) $data['employee_id']);
        $centerId = $this->access->resolveCenterId($data, $employee);
        $this->access->assertEmployeeAtCenter($actor, $employee, $centerId);
        $employeeUser = $this->employeeUser($employee);
        $isManagerRecord = $employeeUser?->isCenterManager() === true;
        if ($isManagerRecord) {
            $this->assert($this->access->isCenterApprover($actor), 'A center manager\'s attendance correction must be started by the center coordinator or project manager.');
        } else {
            $this->assert($actor->isCenterManager(), 'A center manager submits attendance corrections for the center.');
        }
        if ((int) $actor->employee_id === (int) $employee->id) {
            throw new PayrollException('You cannot submit your own attendance correction.');
        }

        $center = Center::query()->findOrFail($centerId);
        $this->access->assertCenterApproverAssigned($centerId);

        $date = Carbon::parse($data['attendance_date'])->startOfDay();
        if ($date->gte(AttendanceCalendar::today())) {
            throw new PayrollException('Corrections can be requested only for a completed attendance day.');
        }

        $reason = trim((string) ($data['reason'] ?? ''));
        if ($reason === '') {
            throw new PayrollException('A correction reason is required.');
        }

        $requested = (string) $data['requested_status'];
        $this->assertAttendanceStatus($requested, $data['requested_punch_in'] ?? null, $data['requested_punch_out'] ?? null);
        $duplicate = AttendanceCorrectionRequest::query()
            ->where('employee_id', $employee->id)
            ->whereDate('attendance_date', $date)
            ->whereIn('status', ['pending_coordinator', 'pending_director', 'approved'])
            ->exists();
        if ($duplicate) {
            throw new PayrollException('An active correction already exists for this employee and date.');
        }

        $attendance = Attendance::query()->where('employee_id', $employee->id)->whereDate('attendance_date', $date)->first();
        $status = $isManagerRecord ? 'pending_director' : 'pending_coordinator';
        $request = AttendanceCorrectionRequest::query()->create([
            'employee_id' => $employee->id,
            'center_id' => $centerId,
            'attendance_date' => $date->toDateString(),
            'original_status' => $attendance?->attendance_status,
            'original_punch_in' => $attendance?->punch_in_time,
            'original_punch_out' => $attendance?->punch_out_time,
            'requested_status' => $requested,
            'requested_punch_in' => $data['requested_punch_in'] ?? null,
            'requested_punch_out' => $data['requested_punch_out'] ?? null,
            'reason' => $reason,
            'evidence_path' => $data['evidence_path'] ?? null,
            'status' => $status,
            'requested_by' => $actor->id,
        ]);
        $this->audit($actor, 'attendance_correction_submitted', $centerId, $reason, $request, [
            'status' => $attendance?->attendance_status,
        ], ['requested_status' => $requested]);
        $this->notifyRole($center, $status === 'pending_director' ? 'director' : 'center_approver', 'attendance_correction_submitted', 'Attendance correction submitted', 'An attendance correction is waiting for your approval.', '/payroll/corrections', '/admin/payroll?section=corrections', 'correction:'.$request->id);

        return $request;
    }

    public function decideCorrection(User $actor, AttendanceCorrectionRequest $request, string $decision, ?string $reason = null): AttendanceCorrectionRequest
    {
        $this->access->assertCenter($actor, (int) $request->center_id);
        $employee = Employee::query()->findOrFail($request->employee_id);
        if ((int) $actor->id === (int) $request->requested_by || (int) $actor->employee_id === (int) $employee->id) {
            throw new PayrollException('You cannot approve your own attendance correction.');
        }

        return DB::transaction(function () use ($actor, $request, $decision, $reason): AttendanceCorrectionRequest {
            $locked = AttendanceCorrectionRequest::query()->whereKey($request->id)->lockForUpdate()->firstOrFail();
            $approve = $decision === 'approve';
            if ($locked->status === 'pending_coordinator') {
                $this->assert($this->access->isCenterApprover($actor), 'The center coordinator or project manager must approve this correction before the director.');
                $locked->status = $approve ? 'pending_director' : 'rejected_coordinator';
            } elseif ($locked->status === 'pending_director') {
                $this->assertDirectorStage($actor, 'The director gives the final attendance correction decision.');
                $locked->status = $approve ? 'approved' : 'rejected_director';
            } else {
                throw new PayrollException('This correction is no longer waiting for a decision.');
            }

            if (! $approve && trim((string) $reason) === '') {
                throw new PayrollException('A rejection reason is required.');
            }

            $locked->decided_by = $actor->id;
            $locked->decided_at = now();
            $locked->rejection_reason = $approve ? null : trim((string) $reason);
            $locked->save();
            $this->audit($actor, $approve ? 'attendance_correction_approved' : 'attendance_correction_rejected', (int) $locked->center_id, $locked->rejection_reason, $locked, null, ['status' => $locked->status]);
            $center = Center::query()->findOrFail($locked->center_id);
            if ($locked->status === 'pending_director') {
                $this->notifyRole($center, 'director', 'attendance_correction_pending_director', 'Attendance correction pending', 'An attendance correction is waiting for final approval.', '/payroll/corrections', '/admin/payroll?section=corrections', 'correction-director:'.$locked->id);
                $requester = User::query()->find($locked->requested_by);
                if ($requester !== null) {
                    $this->notifier->send($requester, 'attendance_correction_center_approved', 'Attendance correction forwarded', 'The attendance correction was approved at center level and sent to the director.', '/payroll/tracking', '/admin/payroll?section=corrections', 'correction-center-approved:'.$locked->id.':'.$requester->id);
                }
            } else {
                $requester = User::query()->find($locked->requested_by);
                if ($requester !== null) {
                    $this->notifier->send($requester, 'attendance_correction_decided', $approve ? 'Attendance correction approved' : 'Attendance correction rejected', $approve ? 'The attendance correction was approved.' : 'The attendance correction was rejected.', '/payroll/corrections', '/admin/payroll?section=corrections', 'correction-decided:'.$locked->id.':'.$requester->id);
                }
            }

            return $locked;
        });
    }

    public function generate(User $actor, int $centerId, int $year, int $month): PayrollRun
    {
        $run = $this->preparePeriod($actor, $centerId, $year, $month);
        if (in_array($run->status, [PayrollRun::ATTENDANCE_PENDING, PayrollRun::DRAFT, PayrollRun::RETURNED, PayrollRun::REJECTED], true)) {
            $run = $this->verifyAttendance($actor, $run, 'Attendance verified before salary calculation.');
        }
        if (in_array($run->status, [PayrollRun::ATTENDANCE_VERIFIED, PayrollRun::SALARY_CALCULATED, PayrollRun::DRAFT], true)) {
            $run = $this->calculateSalaries($actor, $run);
        }

        return $run->fresh('lines');
    }

    public function preparePeriod(User $actor, int $centerId, int $year, int $month): PayrollRun
    {
        $this->assert($actor->isCenterManager() || $actor->isAdmin(), 'Only a center manager can prepare monthly payroll.');
        $this->access->assertCenter($actor, $centerId);
        $start = Carbon::create($year, $month, 1)->startOfDay();
        if ($start->gt(AttendanceCalendar::today())) {
            throw new PayrollException('Payroll cannot be generated for a future month.');
        }
        return DB::transaction(function () use ($actor, $centerId, $year, $month, $start): PayrollRun {
            $run = PayrollRun::query()->where('center_id', $centerId)->where('year', $year)->where('month', $month)->lockForUpdate()->first();
            if ($run !== null) {
                if ($run->locked()) {
                    throw new PayrollException('Approved payroll for this center and month is locked.');
                }

                return $run;
            }

            $employees = $this->periodEmployees($centerId, $start);
            $setting = $this->settingFor($centerId, $start);
            $run = new PayrollRun([
                'center_id' => $centerId,
                'year' => $year,
                'month' => $month,
                'status' => PayrollRun::ATTENDANCE_PENDING,
                'structure_method' => $setting->structure_method ?? 'simple',
                'calendar_days' => $start->daysInMonth,
                'settings_snapshot' => $setting ? $this->settingsSnapshot($setting) : $this->defaultSettingsSnapshot(),
                'totals' => ['eligible_employees' => $employees->count()],
            ]);
            $run->save();
            $this->audit($actor, 'payroll_prepared', $centerId, null, $run, null, ['eligible_employees' => $employees->count()]);

            return $run;
        });
    }

    public function verifyAttendance(User $actor, PayrollRun $run, ?string $remarks = null): PayrollRun
    {
        $this->assert($actor->isCenterManager() || $actor->isAdmin(), 'Only a center manager can verify attendance for payroll.');
        $this->access->assertCenter($actor, (int) $run->center_id);

        return DB::transaction(function () use ($actor, $run, $remarks): PayrollRun {
            $locked = PayrollRun::query()->whereKey($run->id)->lockForUpdate()->firstOrFail();
            if (! in_array($locked->status, [PayrollRun::ATTENDANCE_PENDING, PayrollRun::DRAFT, PayrollRun::RETURNED], true)) {
                throw new PayrollException('Attendance can be verified only before salary is sent for approval.');
            }
            $this->assertNoPendingCorrections($locked);
            $locked->status = PayrollRun::ATTENDANCE_VERIFIED;
            $locked->save();
            $this->audit($actor, 'attendance_verified', (int) $locked->center_id, $remarks, $locked, null, ['status' => $locked->status]);

            return $locked;
        });
    }

    public function calculateSalaries(User $actor, PayrollRun $run): PayrollRun
    {
        $this->assert($actor->isCenterManager() || $actor->isAdmin(), 'Only a center manager can calculate monthly payroll.');
        $this->access->assertCenter($actor, (int) $run->center_id);
        $start = Carbon::create($run->year, $run->month, 1)->startOfDay();
        $setting = $this->settingFor((int) $run->center_id, $start);

        return DB::transaction(function () use ($actor, $run, $start, $setting): PayrollRun {
            $locked = PayrollRun::query()->whereKey($run->id)->lockForUpdate()->firstOrFail();
            if ($locked->locked() || in_array($locked->status, [PayrollRun::PENDING_COORDINATOR, PayrollRun::PENDING_DIRECTOR], true)) {
                throw new PayrollException('This payroll is already in an approval workflow.');
            }
            if (! in_array($locked->status, [PayrollRun::ATTENDANCE_VERIFIED, PayrollRun::SALARY_CALCULATED, PayrollRun::DRAFT], true)) {
                throw new PayrollException('Verify attendance before calculating salary.');
            }

            $previous = $locked->lines()->get()->keyBy('employee_id');
            $locked->fill([
                'status' => PayrollRun::SALARY_CALCULATED,
                'structure_method' => $setting->structure_method ?? 'simple',
                'calendar_days' => $start->daysInMonth,
                'settings_snapshot' => $setting ? $this->settingsSnapshot($setting) : $this->defaultSettingsSnapshot(),
            ]);
            $locked->save();
            $locked->lines()->delete();

            foreach ($this->periodEmployees((int) $locked->center_id, $start) as $employee) {
                if ($this->alreadyPaidElsewhere($employee, $locked)) {
                    continue;
                }
                $old = $previous->get($employee->id);
                $this->writeLine($locked, $employee, $setting, [
                    'incentive' => $old->incentive ?? 0,
                    'bonus' => $old->bonus ?? 0,
                    'additional' => $old->additional_earnings ?? 0,
                    'other_deduction' => $old->other_deductions ?? 0,
                    'reason' => $old->adjustment_reason ?? null,
                ]);
            }

            $this->refreshTotals($locked);
            $this->audit($actor, 'payroll_generated', (int) $locked->center_id, null, $locked, null, ['month' => $locked->month, 'year' => $locked->year]);

            return $locked->fresh('lines');
        });
    }

    public function attendancePreview(User $actor, int $centerId, int $year, int $month): array
    {
        $this->access->assertCenter($actor, $centerId);
        $start = Carbon::create($year, $month, 1)->startOfDay();
        $end = $start->copy()->endOfMonth();
        $setting = $this->settingFor($centerId, $start);
        $rows = [];
        foreach ($this->periodEmployees($centerId, $start) as $employee) {
            $corrections = AttendanceCorrectionRequest::query()
                ->where('employee_id', $employee->id)
                ->where('center_id', $centerId)
                ->whereDate('attendance_date', '>=', $start->toDateString())
                ->whereDate('attendance_date', '<=', $end->toDateString())
                ->count();
            $snapshot = $this->calculator->calculate([
                'year' => $year,
                'month' => $month,
                'today' => AttendanceCalendar::today()->toDateString(),
                'joining_date' => $employee->joining_date?->toDateString(),
                'last_working_date' => $employee->last_working_date?->toDateString(),
                'weekly_off_days' => $setting?->weekly_off_days ?? [0],
                'holidays' => $this->holidayMap($centerId, $start, $end),
                'structures' => [],
                'days' => $this->dayMap($employee, $start, $end),
            ]);
            $rows[] = [
                'employee_id' => $employee->id,
                'name' => $employee->full_name,
                'working' => $snapshot['eligible_days'] ?? 0,
                'present' => $snapshot['present_days'] ?? 0,
                'absent' => $snapshot['absent_days'] ?? 0,
                'half' => $snapshot['half_days'] ?? 0,
                'leave' => ($snapshot['paid_leave_days'] ?? 0) + ($snapshot['unpaid_leave_days'] ?? 0),
                'weekly' => $snapshot['weekly_offs'] ?? 0,
                'holidays' => $snapshot['paid_holidays'] ?? 0,
                'corrections' => $corrections,
            ];
        }

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateAdjustment(User $actor, PayrollEmployeeLine $line, array $data): PayrollEmployeeLine
    {
        $this->assert($actor->isCenterManager(), 'Only a center manager can propose payroll adjustments.');
        $line->load('run');
        $this->access->assertCenter($actor, (int) $line->run->center_id);
        if (! in_array($line->run->status, [PayrollRun::DRAFT, PayrollRun::SALARY_CALCULATED, PayrollRun::RETURNED, PayrollRun::REJECTED], true)) {
            throw new PayrollException('Adjustments can be changed only before the payroll is submitted.');
        }
        $reason = trim((string) ($data['reason'] ?? ''));
        $amounts = [$data['incentive'] ?? 0, $data['bonus'] ?? 0, $data['additional'] ?? 0, $data['other_deduction'] ?? 0];
        if ($reason === '' && collect($amounts)->contains(fn ($amount): bool => Money::minor($amount) > 0)) {
            throw new PayrollException('An adjustment reason is required.');
        }

        $this->writeLine($line->run, $line->employee, $this->settingFor((int) $line->run->center_id, Carbon::create($line->run->year, $line->run->month, 1)), [
            'incentive' => $data['incentive'] ?? 0,
            'bonus' => $data['bonus'] ?? 0,
            'additional' => $data['additional'] ?? 0,
            'other_deduction' => $data['other_deduction'] ?? 0,
            'reason' => $reason,
        ], $line);
        $this->refreshTotals($line->run);
        $this->audit($actor, 'payroll_adjusted', (int) $line->run->center_id, $reason, $line, null, ['employee_id' => $line->employee_id]);

        return $line->fresh();
    }

    public function submitRun(User $actor, PayrollRun $run): PayrollRun
    {
        $this->assert($actor->isCenterManager(), 'Only a center manager can submit payroll.');
        $this->access->assertCenter($actor, (int) $run->center_id);
        $center = Center::query()->findOrFail($run->center_id);
        $this->access->assertCenterApproverAssigned((int) $run->center_id);

        return DB::transaction(function () use ($actor, $run, $center): PayrollRun {
            $locked = PayrollRun::query()->whereKey($run->id)->lockForUpdate()->firstOrFail();
            if (! in_array($locked->status, [PayrollRun::SALARY_CALCULATED, PayrollRun::DRAFT], true)) {
                throw new PayrollException('Calculate the salary and finish attendance verification before sending payroll to the coordinator.');
            }
            $end = Carbon::create($locked->year, $locked->month, 1)->endOfMonth()->startOfDay();
            if (AttendanceCalendar::today()->lte($end) && blank($locked->early_exception_reason)) {
                throw new PayrollException('Final payroll can be submitted only after the month is complete, unless a director has recorded an early-submission reason.');
            }
            if ($locked->lines()->where('snapshot->missing_salary', true)->exists()) {
                throw new PayrollException('One or more employees do not have a valid salary configuration for this center\'s salary structure.');
            }
            $pending = AttendanceCorrectionRequest::query()
                ->where('center_id', $locked->center_id)
                ->whereIn('status', ['pending_coordinator', 'pending_director'])
                ->whereDate('attendance_date', '>=', $end->copy()->startOfMonth()->toDateString())
                ->whereDate('attendance_date', '<=', $end->toDateString())
                ->exists();
            if ($pending) {
                throw new PayrollException('Pending attendance corrections for this payroll month must be decided before submission.');
            }

            $locked->status = PayrollRun::PENDING_COORDINATOR;
            $locked->submitted_by = $actor->id;
            $locked->submitted_at = now();
            $locked->save();
            $this->audit($actor, 'payroll_submitted', (int) $locked->center_id, null, $locked, null, ['status' => $locked->status]);
            $this->notifyRole($center, 'center_approver', 'payroll_submitted', 'Payroll submitted', 'A salary sheet is waiting for center-level approval.', '/payroll/approvals', '/admin/payroll?section=approvals', 'payroll-submit:'.$locked->id);

            return $locked;
        });
    }

    public function authorizeEarly(User $actor, PayrollRun $run, string $reason): PayrollRun
    {
        $this->assert($actor->isDirector(), 'Only a director can authorize early payroll submission.');
        $this->access->assertCenter($actor, (int) $run->center_id);
        if (trim($reason) === '') {
            throw new PayrollException('An early-submission reason is required.');
        }
        if ($run->locked()) {
            throw new PayrollException('Approved payroll cannot be reopened this way.');
        }
        $run->early_exception_reason = trim($reason);
        $run->save();
        $this->audit($actor, 'payroll_early_authorized', (int) $run->center_id, $run->early_exception_reason, $run, null, null);

        return $run;
    }

    public function decideRun(User $actor, PayrollRun $run, string $decision, ?string $reason = null): PayrollRun
    {
        $this->access->assertCenter($actor, (int) $run->center_id);

        return DB::transaction(function () use ($actor, $run, $decision, $reason): PayrollRun {
            $locked = PayrollRun::query()->whereKey($run->id)->lockForUpdate()->firstOrFail();
            $approve = $decision === 'approve';
            if (! $approve && trim((string) $reason) === '') {
                throw new PayrollException('A reason is required.');
            }
            if ((int) $locked->submitted_by === (int) $actor->id) {
                throw new PayrollException('You cannot approve payroll you submitted.');
            }

            if ($locked->status === PayrollRun::PENDING_COORDINATOR) {
                $this->assert($this->access->isCenterApprover($actor), 'The center coordinator or project manager verifies the salary sheet before the director.');
                $locked->status = $approve ? PayrollRun::PENDING_DIRECTOR : ($decision === 'return' ? PayrollRun::RETURNED : PayrollRun::REJECTED);
            } elseif ($locked->status === PayrollRun::PENDING_DIRECTOR) {
                $this->assertDirectorStage($actor, 'The director gives final payroll approval.');
                $locked->status = $approve ? PayrollRun::APPROVED : ($decision === 'return' ? PayrollRun::RETURNED : PayrollRun::REJECTED);
            } else {
                throw new PayrollException('This payroll is not waiting for that decision.');
            }

            $locked->save();
            if ($locked->status === PayrollRun::APPROVED) {
                $this->reserveAdvances($locked);
                $this->markZeroLines($locked);
                $this->refreshPaymentStatus($locked);
            }
            if (in_array($locked->status, [PayrollRun::RETURNED, PayrollRun::REJECTED], true)) {
                $this->releaseReservations($locked);
            }
            $this->audit($actor, 'payroll_'.$decision, (int) $locked->center_id, $reason, $locked, null, ['status' => $locked->status]);
            $center = Center::query()->findOrFail($locked->center_id);
            if ($locked->status === PayrollRun::PENDING_DIRECTOR) {
                $this->notifyRole($center, 'director', 'payroll_pending_director', 'Payroll pending approval', 'A salary sheet is waiting for director approval.', '/payroll/approvals', '/admin/payroll?section=approvals', 'payroll-director:'.$locked->id);
                $submitter = User::query()->find($locked->submitted_by);
                if ($submitter !== null) {
                    $this->notifier->send($submitter, 'payroll_center_approved', 'Salary sheet forwarded', 'The salary sheet was approved at center level and sent to the director.', '/payroll/tracking', '/admin/payroll?section=approvals', 'payroll-center-approved:'.$locked->id.':'.$submitter->id);
                }
            } elseif ($locked->status === PayrollRun::APPROVED) {
                $this->notifyRole($center, 'finance', 'salary_payment_pending', 'Salary payment pending', 'An approved salary sheet is waiting for payment.', '/payroll', '/admin/payroll?section=payments', 'payroll-pay:'.$locked->id);
                $submitter = User::query()->find($locked->submitted_by);
                if ($submitter !== null) {
                    $this->notifier->send($submitter, 'payroll_approved', 'Payroll approved', 'The salary sheet was approved.', '/payroll/approvals', '/admin/payroll?section=approvals', 'payroll-approved:'.$locked->id);
                }
            } elseif ($locked->status === PayrollRun::RETURNED) {
                $submitter = User::query()->find($locked->submitted_by);
                if ($submitter !== null) {
                    $this->notifier->send($submitter, 'payroll_returned', 'Payroll returned', 'The salary sheet was returned for correction.', '/payroll/generate', '/admin/payroll?section=generate', 'payroll-returned:'.$locked->id);
                }
            } elseif ($locked->status === PayrollRun::REJECTED) {
                $submitter = User::query()->find($locked->submitted_by);
                if ($submitter !== null) {
                    $this->notifier->send($submitter, 'payroll_rejected', 'Payroll rejected', 'The salary sheet was rejected.', '/payroll/generate', '/admin/payroll?section=generate', 'payroll-rejected:'.$locked->id);
                }
            }

            return $locked->fresh('lines');
        });
    }

    public function reopen(User $actor, PayrollRun $run, string $reason): PayrollRun
    {
        $this->assert($actor->isDirector(), 'Only a director can reopen approved payroll.');
        $this->access->assertCenter($actor, (int) $run->center_id);
        if (trim($reason) === '') {
            throw new PayrollException('A reopen reason is required.');
        }

        return DB::transaction(function () use ($actor, $run, $reason): PayrollRun {
            $locked = PayrollRun::query()->whereKey($run->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== PayrollRun::APPROVED) {
                throw new PayrollException('Only approved payroll that has not been paid can be reopened.');
            }
            if ($locked->lines()->where('paid_amount', '>', 0)->exists()) {
                throw new PayrollException('Paid payroll cannot be reopened. Use an authorized reversal.');
            }
            $this->releaseReservations($locked);
            $previous = [
                'status' => $locked->status,
                'totals' => $locked->totals,
                'settings_snapshot' => $locked->settings_snapshot,
                'lines' => $locked->lines()->get()->map(fn (PayrollEmployeeLine $line): array => [
                    'employee_id' => $line->employee_id,
                    'employee_name' => $line->employee_name,
                    'net_payable' => (string) $line->net_payable,
                    'paid_amount' => (string) $line->paid_amount,
                    'payment_status' => $line->payment_status,
                    'snapshot' => $line->snapshot,
                ])->all(),
            ];
            $locked->status = PayrollRun::DRAFT;
            $locked->reopen_reason = trim($reason);
            $locked->save();
            $this->audit($actor, 'payroll_reopened', (int) $locked->center_id, $locked->reopen_reason, $locked, $previous, ['status' => PayrollRun::DRAFT]);

            return $locked;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function payLine(User $actor, PayrollEmployeeLine $line, array $data): PayrollPayment
    {
        $this->assert($actor->isFinanceTeam(), 'Only the finance team can record salary payments.');
        $line->load('run');
        $this->access->assertCenter($actor, (int) $line->run->center_id);

        return DB::transaction(function () use ($actor, $line, $data): PayrollPayment {
            $locked = PayrollEmployeeLine::query()->whereKey($line->id)->lockForUpdate()->firstOrFail();
            $run = PayrollRun::query()->whereKey($locked->payroll_run_id)->lockForUpdate()->firstOrFail();
            if (! in_array($run->status, [PayrollRun::APPROVED, PayrollRun::PARTIALLY_PAID], true)) {
                throw new PayrollException('Salary can be paid only after director approval.');
            }
            $this->assertNoOpenSettlement($locked);
            $amount = Money::decimal($data['amount'] ?? $this->outstanding($locked));
            $outstanding = $this->outstanding($locked);
            if (Money::compare($amount, '0') <= 0 || Money::compare($amount, $outstanding) > 0) {
                throw new PayrollException('The payment amount must be within the outstanding payable salary.');
            }
            $mode = $this->paymentMode($data['payment_mode'] ?? '');
            $this->assertPayableBank($locked, $mode);
            $reference = $this->paymentReference($mode, $data['reference_number'] ?? null);
            $key = (string) ($data['idempotency_key'] ?? ('salary:'.$locked->id.':'.$reference.':'.$amount));
            $payment = $this->storePayment($actor, [
                'payroll_employee_line_id' => $locked->id,
                'center_id' => $run->center_id,
                'kind' => 'salary',
                'amount' => $amount,
                'payment_date' => $data['payment_date'] ?? AttendanceCalendar::today()->toDateString(),
                'payment_mode' => $mode,
                'reference_number' => $reference,
                'proof_path' => $data['proof_path'] ?? null,
                'remarks' => $data['remarks'] ?? null,
                'idempotency_key' => $key,
                'batch_id' => $data['batch_id'] ?? null,
            ]);
            $locked->paid_amount = Money::add($locked->paid_amount, $amount);
            $locked->payment_status = Money::compare($locked->paid_amount, $locked->net_payable) === 0 ? 'paid' : 'partial';
            $locked->save();
            if ($locked->payment_status === 'paid') {
                $this->postRecovery($actor, $locked, $reference);
                $employeeUser = $this->employeeUser(Employee::query()->findOrFail($locked->employee_id));
                if ($employeeUser !== null) {
                    $this->notifier->send($employeeUser, 'salary_payment_completed', 'Salary payment recorded', 'Your salary payment was recorded.', '/payroll/slips', '/admin/payroll?section=history', 'salary-paid:'.$locked->id);
                }
                $this->notifyEmployeeSlip($locked);
            }
            $this->refreshPaymentStatus($run);
            $this->audit($actor, 'salary_paid', (int) $run->center_id, null, $payment, null, [
                'employee_id' => $locked->employee_id,
                'reference' => $this->maskReference($reference),
            ]);

            return $payment;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function payBulk(User $actor, PayrollRun $run, array $data): PayrollPaymentBatch
    {
        $this->assert($actor->isFinanceTeam(), 'Only the finance team can record salary payments.');
        $this->access->assertCenter($actor, (int) $run->center_id);
        $ids = array_map('intval', $data['line_ids'] ?? []);
        if ($ids === []) {
            throw new PayrollException('Select at least one employee.');
        }

        return DB::transaction(function () use ($actor, $run, $data, $ids): PayrollPaymentBatch {
            $batch = PayrollPaymentBatch::query()->create([
                'payroll_run_id' => $run->id,
                'center_id' => $run->center_id,
                'payment_date' => $data['payment_date'] ?? AttendanceCalendar::today()->toDateString(),
                'payment_mode' => $this->paymentMode($data['payment_mode'] ?? ''),
                'batch_reference' => trim((string) ($data['batch_reference'] ?? '')),
                'proof_path' => $data['proof_path'] ?? null,
                'recorded_by' => $actor->id,
                'remarks' => $data['remarks'] ?? null,
            ]);
            if ($batch->batch_reference === '') {
                throw new PayrollException('A batch reference is required.');
            }
            $references = $data['references'] ?? [];
            $paidAny = false;
            foreach ($ids as $id) {
                $line = PayrollEmployeeLine::query()->where('payroll_run_id', $run->id)->findOrFail($id);
                if (in_array($line->payment_status, ['paid', 'zero', 'settled'], true)) {
                    continue;
                }
                $reference = trim((string) ($references[$id] ?? $references[(string) $id] ?? ''));
                if (in_array($batch->payment_mode, self::BANK_MODES, true)) {
                    if ($reference === '') {
                        throw new PayrollException('Enter a UTR for every selected employee.');
                    }
                } elseif ($reference === '') {
                    $reference = $batch->batch_reference;
                }
                $paidAny = true;
                $this->payLine($actor, $line, [
                    'amount' => $this->outstanding($line->fresh()),
                    'payment_date' => $batch->payment_date->toDateString(),
                    'payment_mode' => $batch->payment_mode,
                    'reference_number' => $reference,
                    'proof_path' => $batch->proof_path,
                    'remarks' => $batch->remarks,
                    'batch_id' => $batch->id,
                    'idempotency_key' => 'bulk:'.$batch->id.':'.$line->id,
                ]);
            }
            if (! $paidAny) {
                throw new PayrollException('None of the selected employees have an unpaid salary.');
            }
            $this->audit($actor, 'salary_bulk_paid', (int) $run->center_id, null, $batch, null, ['batch_reference' => $batch->batch_reference]);
            $this->notifyRole(Center::query()->findOrFail($run->center_id), 'manager', 'salary_bulk_paid', 'Salary payments recorded', 'A salary payment batch was recorded.', '/payroll/approvals', '/admin/payroll?section=payments', 'payroll-bulk:'.$batch->id);

            return $batch;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function requestAdvance(User $actor, array $data): SalaryAdvanceRequest
    {
        $employee = $actor->isEmployeeUser()
            ? Employee::query()->findOrFail($actor->employee_id)
            : Employee::query()->findOrFail((int) $data['employee_id']);
        $centerId = $this->access->resolveCenterId($data, $employee);
        if (! $actor->isEmployeeUser()) {
            $this->access->assertEmployeeAtCenter($actor, $employee, $centerId);
        } else {
            $this->access->assertCenter($actor, $centerId);
        }
        if ($actor->isEmployeeUser() && (int) $actor->employee_id !== (int) $employee->id) {
            throw new PayrollException('You can request an advance only for yourself.');
        }
        if (! $actor->isEmployeeUser() && ! $actor->isCenterManager()) {
            throw new PayrollException('The employee submits the salary advance request.');
        }

        $amount = Money::decimal($data['amount'] ?? 0);
        $reason = trim((string) ($data['reason'] ?? ''));
        if ($reason === '') {
            throw new PayrollException('A reason is required.');
        }
        if (Money::minor($amount) <= 0) {
            throw new PayrollException('Enter an advance amount.');
        }
        $method = ($data['recovery_method'] ?? '') === 'installment' ? 'installment' : 'full';
        $installments = $method === 'installment' ? max(1, (int) ($data['installments'] ?? 1)) : 1;
        $monthly = $method === 'full' ? $amount : Money::decimal($data['monthly_recovery'] ?? Money::fromMinor((int) ceil(Money::minor($amount) / $installments)));
        $employeeUser = $this->employeeUser($employee);
        $submittedByManager = $actor->isCenterManager();
        $status = ($submittedByManager || $employeeUser?->isCenterManager())
            ? SalaryAdvanceRequest::PENDING_COORDINATOR
            : SalaryAdvanceRequest::PENDING_MANAGER;
        if ($status === SalaryAdvanceRequest::PENDING_COORDINATOR) {
            $this->assertAssignedCoordinator($centerId);
        }
        $duplicate = SalaryAdvanceRequest::query()
            ->where('employee_id', $employee->id)
            ->whereIn('status', [SalaryAdvanceRequest::PENDING_MANAGER, SalaryAdvanceRequest::PENDING_COORDINATOR, SalaryAdvanceRequest::PENDING_DIRECTOR])
            ->exists();
        if ($duplicate) {
            throw new PayrollException('This employee already has a salary advance request waiting for approval.');
        }
        $documentPath = $data['document_path'] ?? null;
        if (($data['document'] ?? null) instanceof UploadedFile) {
            $documentPath = $this->storePrivateFile($data['document'], 'payroll/advances');
        }

        $request = SalaryAdvanceRequest::query()->create([
            'employee_id' => $employee->id,
            'center_id' => $centerId,
            'requested_amount' => $amount,
            'reason' => $reason,
            'recovery_method' => $method,
            'recovery_start' => Carbon::parse($data['recovery_start'])->startOfMonth()->toDateString(),
            'installments' => $installments,
            'monthly_recovery' => $monthly,
            'status' => $status,
            'requested_by' => $actor->id,
            'document_path' => $documentPath,
            'outstanding_at_request' => $this->advanceOutstanding((int) $employee->id),
        ]);
        $this->audit($actor, 'advance_requested', $centerId, $request->reason, $request, null, ['status' => $status]);
        $center = Center::query()->findOrFail($centerId);
        $this->notifyRole($center, $status === SalaryAdvanceRequest::PENDING_COORDINATOR ? 'center_approver' : 'manager', 'advance_submitted', 'Salary advance submitted', 'A salary advance request is waiting for approval.', '/payroll/advances', '/admin/payroll?section=advances', 'advance:'.$request->id);

        return $request;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function decideAdvance(User $actor, SalaryAdvanceRequest $request, string $decision, array $data = []): SalaryAdvanceRequest
    {
        $this->access->assertCenter($actor, (int) $request->center_id);
        $employee = Employee::query()->findOrFail($request->employee_id);
        if ((int) $actor->employee_id === (int) $employee->id || (int) $actor->id === (int) $request->requested_by) {
            throw new PayrollException('You cannot approve your own salary advance.');
        }

        return DB::transaction(function () use ($actor, $request, $decision, $data): SalaryAdvanceRequest {
            $locked = SalaryAdvanceRequest::query()->whereKey($request->id)->lockForUpdate()->firstOrFail();
            $approve = $decision === 'approve';
            if (! $approve && trim((string) ($data['reason'] ?? '')) === '') {
                throw new PayrollException('A rejection reason is required.');
            }
            if ($locked->status === SalaryAdvanceRequest::PENDING_MANAGER) {
                $this->assert($actor->isCenterManager(), 'The center manager approves this advance first.');
                $locked->status = $approve ? SalaryAdvanceRequest::PENDING_COORDINATOR : SalaryAdvanceRequest::REJECTED;
                if ($approve) {
                    $this->assertAssignedCoordinator((int) $locked->center_id);
                }
            } elseif ($locked->status === SalaryAdvanceRequest::PENDING_COORDINATOR) {
                $this->assert($this->access->isCenterApprover($actor), 'The center coordinator or project manager approves this advance before the director.');
                $locked->status = $approve ? SalaryAdvanceRequest::PENDING_DIRECTOR : SalaryAdvanceRequest::REJECTED;
            } elseif ($locked->status === SalaryAdvanceRequest::PENDING_DIRECTOR) {
                $this->assertDirectorStage($actor, 'The director gives final advance approval.');
                if ($approve) {
                    $approved = Money::decimal($data['approved_amount'] ?? $locked->requested_amount);
                    if (Money::minor($approved) <= 0) {
                        throw new PayrollException('Approved advance amount must be greater than zero.');
                    }
                    $method = ($data['recovery_method'] ?? $locked->recovery_method) === 'installment' ? 'installment' : 'full';
                    $installments = $method === 'installment' ? max(1, (int) ($data['installments'] ?? $locked->installments ?? 1)) : 1;
                    $locked->fill([
                        'status' => SalaryAdvanceRequest::APPROVED,
                        'approved_amount' => $approved,
                        'approved_recovery_method' => $method,
                        'approved_recovery_start' => Carbon::parse($data['recovery_start'] ?? $locked->recovery_start)->startOfMonth()->toDateString(),
                        'approved_installments' => $installments,
                        'approved_monthly_recovery' => $method === 'full' ? $approved : Money::decimal($data['monthly_recovery'] ?? Money::fromMinor((int) ceil(Money::minor($approved) / $installments))),
                    ]);
                } else {
                    $locked->status = SalaryAdvanceRequest::REJECTED;
                }
            } else {
                throw new PayrollException('This advance is not waiting for that decision.');
            }
            $locked->save();
            $this->audit($actor, 'advance_'.$decision, (int) $locked->center_id, $data['reason'] ?? null, $locked, null, ['status' => $locked->status]);
            $center = Center::query()->findOrFail($locked->center_id);
            $next = match ($locked->status) {
                SalaryAdvanceRequest::PENDING_COORDINATOR => 'coordinator',
                SalaryAdvanceRequest::PENDING_DIRECTOR => 'director',
                SalaryAdvanceRequest::APPROVED => 'finance',
                default => null,
            };
            if ($next !== null) {
                $this->notifyRole($center, $next, 'advance_pending', $locked->status === SalaryAdvanceRequest::APPROVED ? 'Salary advance approved' : 'Salary advance pending', $locked->status === SalaryAdvanceRequest::APPROVED ? 'An approved salary advance is waiting for payment.' : 'A salary advance request is waiting for approval.', '/payroll/advances', '/admin/payroll?section=advances', 'advance-next:'.$locked->id.':'.$locked->status);
            }
            $requester = User::query()->find($locked->requested_by);
            if ($requester !== null && $locked->status === SalaryAdvanceRequest::REJECTED) {
                $this->notifier->send($requester, 'advance_rejected', 'Salary advance rejected', 'Your salary advance request was rejected.', '/payroll/advances', '/admin/payroll?section=advances', 'advance-rejected:'.$locked->id);
            } elseif ($requester !== null && in_array($locked->status, [SalaryAdvanceRequest::PENDING_DIRECTOR, SalaryAdvanceRequest::APPROVED], true)) {
                $approvedFinal = $locked->status === SalaryAdvanceRequest::APPROVED;
                $this->notifier->send(
                    $requester,
                    $approvedFinal ? 'advance_director_approved' : 'advance_center_approved',
                    $approvedFinal ? 'Salary advance approved' : 'Salary advance forwarded',
                    $approvedFinal ? 'The director approved the salary advance. It is now pending payment by finance.' : 'The salary advance was approved at center level and sent to the director.',
                    '/payroll/tracking',
                    '/admin/payroll?section=advances',
                    'advance-progress:'.$locked->id.':'.$locked->status.':'.$requester->id,
                );
            }

            return $locked;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function payAdvance(User $actor, SalaryAdvanceRequest $request, array $data): PayrollPayment
    {
        $this->assert($actor->isFinanceTeam(), 'Only the finance team can pay a salary advance.');
        $this->access->assertCenter($actor, (int) $request->center_id);

        return DB::transaction(function () use ($actor, $request, $data): PayrollPayment {
            $locked = SalaryAdvanceRequest::query()->whereKey($request->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== SalaryAdvanceRequest::APPROVED) {
                throw new PayrollException('The advance must be director-approved before payment.');
            }
            $amount = Money::decimal($locked->approved_amount);
            $mode = $this->paymentMode($data['payment_mode'] ?? '');
            $reference = $this->paymentReference($mode, $data['reference_number'] ?? null);
            $payment = $this->storePayment($actor, [
                'salary_advance_request_id' => $locked->id,
                'center_id' => $locked->center_id,
                'kind' => 'advance',
                'amount' => $amount,
                'payment_date' => $data['payment_date'] ?? AttendanceCalendar::today()->toDateString(),
                'payment_mode' => $mode,
                'reference_number' => $reference,
                'proof_path' => $data['proof_path'] ?? null,
                'remarks' => $data['remarks'] ?? null,
                'idempotency_key' => $data['idempotency_key'] ?? ('advance:'.$locked->id),
            ]);
            SalaryAdvanceLedger::query()->create([
                'employee_id' => $locked->employee_id,
                'center_id' => $locked->center_id,
                'salary_advance_request_id' => $locked->id,
                'type' => 'payment',
                'advance_paid' => $amount,
                'recovery_amount' => 0,
                'payment_reference' => $reference,
                'remarks' => 'Advance paid',
                'recorded_by' => $actor->id,
            ]);
            $start = Carbon::parse($locked->approved_recovery_start);
            $locked->status = $start->lte(AttendanceCalendar::today()->startOfMonth()) ? SalaryAdvanceRequest::RECOVERING : SalaryAdvanceRequest::PAID;
            $locked->save();
            $this->audit($actor, 'advance_paid', (int) $locked->center_id, null, $payment, null, ['reference' => $this->maskReference($reference)]);
            $user = $this->employeeUser(Employee::query()->findOrFail($locked->employee_id));
            if ($user !== null) {
                $this->notifier->send($user, 'advance_paid', 'Salary advance paid', 'Your salary advance has been paid. Recovery will start as approved.', '/payroll/advances', '/admin/payroll?section=advances', 'advance-paid-notice:'.$locked->id);
            }

            return $payment;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function startSettlement(User $actor, array $data): FinalSettlement
    {
        $employee = Employee::query()->findOrFail((int) $data['employee_id']);
        $centerId = $this->access->resolveCenterId($data, $employee);
        $this->access->assertEmployeeAtCenter($actor, $employee, $centerId);
        $employeeUser = $this->employeeUser($employee);
        if ($employeeUser?->isCenterManager() === true) {
            $this->assert($actor->isCenterCoordinator(), 'The center coordinator starts the center manager\'s full and final settlement.');
        } else {
            $this->assert($actor->isCenterManager() || $actor->isCenterCoordinator(), 'A center manager starts full and final settlement.');
        }
        if ((int) $actor->employee_id === (int) $employee->id) {
            throw new PayrollException('You cannot start your own settlement.');
        }
        $exitReason = trim((string) ($data['exit_reason'] ?? ''));
        if ($exitReason === '') {
            throw new PayrollException('An exit reason is required.');
        }
        if (FinalSettlement::query()->where('employee_id', $employee->id)->where('status', '!=', FinalSettlement::REJECTED)->exists()) {
            throw new PayrollException('This employee already has a settlement in progress or completed.');
        }
        $openPayroll = PayrollEmployeeLine::query()
            ->where('employee_id', $employee->id)
            ->whereHas('run', fn ($query) => $query->whereIn('status', [PayrollRun::DRAFT, PayrollRun::PENDING_COORDINATOR, PayrollRun::PENDING_DIRECTOR, PayrollRun::RETURNED]))
            ->exists();
        if ($openPayroll) {
            throw new PayrollException('Finish or reject the open monthly payroll before starting settlement.');
        }

        $pendingLines = $this->unpaidLines($employee);
        $pending = '0.00';
        foreach ($pendingLines as $line) {
            $pending = Money::add($pending, $this->outstanding($line));
        }
        $earnings = Money::add($pending, Money::add($data['incentive'] ?? 0, Money::add($data['bonus'] ?? 0, Money::add($data['leave_encashment'] ?? 0, Money::add($data['gratuity'] ?? 0, $data['other_dues'] ?? 0)))));
        $advanceOutstanding = $this->advanceOutstanding((int) $employee->id);
        $notice = Money::decimal($data['notice_recovery'] ?? 0);
        $other = Money::decimal($data['other_recovery'] ?? 0);
        $fixedRecovery = Money::add($notice, $other);
        if (Money::compare($fixedRecovery, $earnings) > 0) {
            throw new PayrollException('Notice and other recoveries cannot exceed the settlement earnings. Leave any balance that cannot be deducted as outstanding.');
        }
        $room = Money::sub($earnings, $fixedRecovery);
        $advanceApplied = Money::compare($advanceOutstanding, $room) > 0 ? $room : $advanceOutstanding;
        $net = Money::sub($room, $advanceApplied);
        $status = $employeeUser?->isCenterManager() ? FinalSettlement::PENDING_DIRECTOR : FinalSettlement::PENDING_COORDINATOR;
        $settlement = FinalSettlement::query()->create([
            'employee_id' => $employee->id,
            'center_id' => $centerId,
            'resignation_date' => $data['resignation_date'] ?? null,
            'last_working_date' => Carbon::parse($data['last_working_date'])->toDateString(),
            'exit_reason' => $exitReason,
            'pending_salary' => $pending,
            'incentive' => Money::decimal($data['incentive'] ?? 0),
            'bonus' => Money::decimal($data['bonus'] ?? 0),
            'leave_encashment' => Money::decimal($data['leave_encashment'] ?? 0),
            'gratuity' => Money::decimal($data['gratuity'] ?? 0),
            'outstanding_advance' => $advanceOutstanding,
            'advance_recovered' => $advanceApplied,
            'notice_recovery' => $notice,
            'other_recovery' => $other,
            'other_dues' => Money::decimal($data['other_dues'] ?? 0),
            'net_payable' => $net,
            'snapshot' => [
                'line_ids' => $pendingLines->pluck('id')->all(),
                'note' => 'Gratuity, leave encashment, and notice recovery are authorized inputs. They are not calculated automatically.',
                'advance_remaining' => Money::sub($advanceOutstanding, $advanceApplied),
            ],
            'status' => $status,
            'requested_by' => $actor->id,
        ]);
        $employee->last_working_date = $settlement->last_working_date;
        $employee->save();
        $this->audit($actor, 'settlement_started', $centerId, $settlement->exit_reason, $settlement, null, ['status' => $status]);
        $this->notifyRole(Center::query()->findOrFail($centerId), $status === FinalSettlement::PENDING_DIRECTOR ? 'director' : 'coordinator', 'settlement_submitted', 'Full and final settlement submitted', 'A full and final settlement is waiting for verification.', '/payroll/settlements', '/admin/payroll?section=settlements', 'settlement:'.$settlement->id);

        return $settlement;
    }

    public function decideSettlement(User $actor, FinalSettlement $settlement, string $decision, ?string $reason = null): FinalSettlement
    {
        $this->access->assertCenter($actor, (int) $settlement->center_id);
        if ((int) $actor->id === (int) $settlement->requested_by || (int) $actor->employee_id === (int) $settlement->employee_id) {
            throw new PayrollException('You cannot approve your own settlement.');
        }

        return DB::transaction(function () use ($actor, $settlement, $decision, $reason): FinalSettlement {
            $locked = FinalSettlement::query()->whereKey($settlement->id)->lockForUpdate()->firstOrFail();
            $approve = $decision === 'approve';
            if (! $approve && trim((string) $reason) === '') {
                throw new PayrollException('A rejection reason is required.');
            }
            if ($locked->status === FinalSettlement::PENDING_COORDINATOR) {
                $this->assert($actor->isCenterCoordinator(), 'The center coordinator verifies settlement before the director.');
                $locked->status = $approve ? FinalSettlement::PENDING_DIRECTOR : FinalSettlement::REJECTED;
            } elseif ($locked->status === FinalSettlement::PENDING_DIRECTOR) {
                $this->assert($actor->isDirector(), 'The director gives final settlement approval.');
                $locked->status = $approve ? FinalSettlement::APPROVED : FinalSettlement::REJECTED;
            } else {
                throw new PayrollException('This settlement is not waiting for that decision.');
            }
            $locked->save();
            $this->audit($actor, 'settlement_'.$decision, (int) $locked->center_id, $reason, $locked, null, ['status' => $locked->status]);
            if ($locked->status === FinalSettlement::PENDING_DIRECTOR) {
                $this->notifyRole(Center::query()->findOrFail($locked->center_id), 'director', 'settlement_pending', 'Settlement pending approval', 'A full and final settlement is waiting for final approval.', '/payroll/settlements', '/admin/payroll?section=settlements', 'settlement-director:'.$locked->id);
            } elseif ($locked->status === FinalSettlement::APPROVED) {
                $this->notifyRole(Center::query()->findOrFail($locked->center_id), 'finance', 'settlement_payment_pending', 'Settlement payment pending', 'An approved full and final settlement is waiting for payment.', '/payroll/settlements', '/admin/payroll?section=settlements', 'settlement-pay:'.$locked->id);
            }

            return $locked;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function paySettlement(User $actor, FinalSettlement $settlement, array $data): ?PayrollPayment
    {
        $this->assert($actor->isFinanceTeam(), 'Only the finance team can pay a settlement.');
        $this->access->assertCenter($actor, (int) $settlement->center_id);

        return DB::transaction(function () use ($actor, $settlement, $data): ?PayrollPayment {
            $locked = FinalSettlement::query()->whereKey($settlement->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== FinalSettlement::APPROVED) {
                throw new PayrollException('Settlement payment requires director approval.');
            }
            $payment = null;
            if (Money::minor($locked->net_payable) > 0) {
                $mode = $this->paymentMode($data['payment_mode'] ?? '');
                $reference = $this->paymentReference($mode, $data['reference_number'] ?? null);
                $payment = $this->storePayment($actor, [
                    'final_settlement_id' => $locked->id,
                    'center_id' => $locked->center_id,
                    'kind' => 'settlement',
                    'amount' => $locked->net_payable,
                    'payment_date' => $data['payment_date'] ?? AttendanceCalendar::today()->toDateString(),
                    'payment_mode' => $mode,
                    'reference_number' => $reference,
                    'proof_path' => $data['proof_path'] ?? null,
                    'remarks' => $data['remarks'] ?? null,
                    'idempotency_key' => $data['idempotency_key'] ?? ('settlement:'.$locked->id),
                ]);
            }
            foreach (PayrollEmployeeLine::query()->whereIn('id', $locked->snapshot['line_ids'] ?? [])->lockForUpdate()->get() as $line) {
                $line->payment_status = 'settled';
                $line->paid_amount = $line->net_payable;
                $line->save();
                $line->run?->refresh();
                if ($line->run !== null) {
                    $this->refreshPaymentStatus($line->run);
                }
            }
            if (Money::minor($locked->advance_recovered) > 0) {
                SalaryAdvanceLedger::query()->create([
                    'employee_id' => $locked->employee_id,
                    'center_id' => $locked->center_id,
                    'final_settlement_id' => $locked->id,
                    'type' => 'final_recovery',
                    'advance_paid' => 0,
                    'recovery_amount' => $locked->advance_recovered,
                    'payment_reference' => $payment?->reference_number,
                    'remarks' => 'Full and final recovery',
                    'recorded_by' => $actor->id,
                ]);
                $this->reduceAdvanceBalances((int) $locked->employee_id, (string) $locked->advance_recovered);
            }
            $locked->status = FinalSettlement::PAID;
            $locked->save();
            $employee = Employee::query()->findOrFail($locked->employee_id);
            $employee->status = false;
            $employee->last_working_date = $locked->last_working_date;
            $employee->save();
            $user = $this->employeeUser($employee);
            if ($user !== null) {
                $this->notifier->send($user, 'settlement_paid', 'Full and final settlement paid', 'Your full and final settlement has been recorded.', '/payroll/settlements', '/admin/payroll?section=settlements', 'settlement-paid:'.$locked->id);
                $user->is_active = false;
                $user->save();
                $userId = $user->id;
                DB::afterCommit(function () use ($userId): void {
                    \App\Models\DeviceToken::query()->where('user_id', $userId)->delete();
                });
            }
            $this->audit($actor, 'settlement_paid', (int) $locked->center_id, null, $locked, null, ['reference' => $this->maskReference($payment?->reference_number)]);

            return $payment;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function requestReversal(User $actor, array $data): PayrollAuditLog
    {
        $this->assert($actor->isFinanceTeam(), 'The finance team requests a financial reversal.');
        $payment = PayrollPayment::query()->with('line')->findOrFail((int) ($data['payment_id'] ?? 0));
        if (! in_array($payment->kind, ['salary', 'advance'], true)) {
            throw new PayrollException('Only a recorded salary or advance payment can be reversed here.');
        }
        $this->access->assertCenter($actor, (int) $payment->center_id);
        $employeeId = (int) ($payment->line?->employee_id
            ?? SalaryAdvanceRequest::query()->find($payment->salary_advance_request_id)?->employee_id);
        if ($employeeId === 0) {
            throw new PayrollException('The original payment has no employee.');
        }
        $reason = trim((string) ($data['reason'] ?? ''));
        if ($reason === '') {
            throw new PayrollException('A reversal reason is required.');
        }
        $this->assertNoReversal($payment->id);

        return $this->audit($actor, 'reversal_requested', (int) $payment->center_id, $reason, $payment, [
            'payment_id' => $payment->id,
            'kind' => $payment->kind,
            'amount' => (string) $payment->amount,
            'reference' => $this->maskReference($payment->reference_number),
            'payment_date' => $payment->payment_date?->toDateString(),
            'employee_id' => $employeeId,
            'employee_name' => $payment->line?->employee_name,
        ], [
            'payment_id' => $payment->id,
            'kind' => $payment->kind,
            'amount' => (string) $payment->amount,
            'employee_id' => $employeeId,
            'evidence_path' => $data['evidence_path'] ?? null,
            'executed' => false,
            'authorized' => false,
        ]);
    }

    public function authorizeReversal(User $actor, array $data): PayrollAuditLog
    {
        $this->assert($actor->isDirector(), 'A director must authorize a financial reversal.');
        if (isset($data['request_id'])) {
            $request = PayrollAuditLog::query()->findOrFail((int) $data['request_id']);
            $this->access->assertCenter($actor, (int) $request->center_id);
            if ($request->action !== 'reversal_requested' || ($request->new_value['authorized'] ?? false) === true) {
                throw new PayrollException('This reversal request cannot be authorized.');
            }
            if ((int) $request->actor_id === (int) $actor->id) {
                throw new PayrollException('You cannot authorize your own reversal request.');
            }
            $request->new_value = array_merge($request->new_value ?? [], ['authorized' => true]);
            $request->save();

            return $this->audit($actor, 'reversal_authorized', (int) $request->center_id, (string) $request->reason, $request, $request->previous_value, [
                'request_id' => $request->id,
                'payment_id' => (int) ($request->new_value['payment_id'] ?? 0),
                'kind' => $request->new_value['kind'] ?? null,
                'amount' => $request->new_value['amount'] ?? '0.00',
                'employee_id' => (int) ($request->new_value['employee_id'] ?? 0),
                'evidence_path' => $request->new_value['evidence_path'] ?? null,
                'executed' => false,
            ]);
        }

        $centerId = (int) $data['center_id'];
        $this->access->assertCenter($actor, $centerId);
        $reason = trim((string) ($data['reason'] ?? ''));
        if ($reason === '') {
            throw new PayrollException('A reversal reason is required.');
        }
        $log = $this->audit($actor, 'reversal_authorized', $centerId, $reason, null, null, [
            'employee_id' => (int) $data['employee_id'],
            'amount' => Money::decimal($data['amount'] ?? 0),
            'direction' => ($data['direction'] ?? '') === 'recovery' ? 'recovery' : 'advance',
            'executed' => false,
        ]);

        return $log;
    }

    public function executeReversal(User $actor, PayrollAuditLog $authorization): SalaryAdvanceLedger
    {
        $this->assert($actor->isFinanceTeam(), 'The finance team records the authorized reversal.');
        if ($authorization->action !== 'reversal_authorized' || ($authorization->new_value['executed'] ?? false) === true) {
            throw new PayrollException('This reversal authorization cannot be used.');
        }
        $this->access->assertCenter($actor, (int) $authorization->center_id);

        return DB::transaction(function () use ($actor, $authorization): SalaryAdvanceLedger {
            $lockedAuth = PayrollAuditLog::query()->whereKey($authorization->id)->lockForUpdate()->firstOrFail();
            if (($lockedAuth->new_value['executed'] ?? false) === true) {
                throw new PayrollException('This reversal authorization cannot be used.');
            }
            $paymentId = (int) ($lockedAuth->new_value['payment_id'] ?? 0);
            if ($paymentId > 0) {
                $this->assertReversalNotExecuted($paymentId);
                $entry = $this->reverseRecordedPayment($actor, $lockedAuth, $paymentId);
            } else {
                $amount = Money::decimal($lockedAuth->new_value['amount'] ?? 0);
                if (Money::minor($amount) <= 0) {
                    throw new PayrollException('The reversal amount is invalid.');
                }
                $direction = $lockedAuth->new_value['direction'] ?? 'advance';
                $entry = SalaryAdvanceLedger::query()->create([
                    'employee_id' => $lockedAuth->new_value['employee_id'],
                    'center_id' => $lockedAuth->center_id,
                    'type' => 'reversal',
                    'advance_paid' => $direction === 'advance' ? $amount : 0,
                    'recovery_amount' => $direction === 'recovery' ? $amount : 0,
                    'remarks' => 'Authorized reversal '.$lockedAuth->id,
                    'recorded_by' => $actor->id,
                ]);
            }
            $lockedAuth->new_value = array_merge($lockedAuth->new_value ?? [], ['executed' => true, 'ledger_id' => $entry->id]);
            $lockedAuth->save();
            $this->audit($actor, 'reversal_executed', (int) $lockedAuth->center_id, $lockedAuth->reason, $entry, null, [
                'authorization_id' => $lockedAuth->id,
                'payment_id' => $paymentId,
            ]);

            return $entry;
        });
    }

    public function attendanceDay(User $actor, int $employeeId, string $date): array
    {
        $employee = Employee::query()->findOrFail($employeeId);
        $this->access->assertCenter($actor, (int) $employee->center_id);
        $day = Carbon::parse($date)->startOfDay();
        $attendance = Attendance::query()->where('employee_id', $employee->id)->whereDate('attendance_date', $day)->first();

        return [
            'employee_id' => $employee->id,
            'employee_name' => $employee->full_name,
            'attendance_date' => $day->toDateString(),
            'original_status' => $attendance?->attendance_status,
            'original_punch_in' => $attendance?->punch_in_time,
            'original_punch_out' => $attendance?->punch_out_time,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function dashboard(User $actor, int $year, int $month, ?int $centerId = null): array
    {
        if ($actor->isEmployeeUser()) {
            return [
                'scope' => 'self',
                'month' => $month,
                'year' => $year,
                'slips' => $this->ownSlips($actor),
                'outstanding_advance' => $actor->employee_id ? $this->advanceOutstanding((int) $actor->employee_id) : '0.00',
            ];
        }

        $allCenterIds = $this->access->centerIds($actor) ?? Center::query()->pluck('id')->map(fn ($id): int => (int) $id)->all();
        $centerIds = $allCenterIds;
        if ($centerId !== null && $centerId > 0) {
            $this->access->assertCenter($actor, $centerId);
            $centerIds = [$centerId];
        }
        $runs = PayrollRun::query()->whereIn('center_id', $centerIds)->where('year', $year)->where('month', $month)->with('lines')->get();
        $lines = $runs->flatMap->lines;
        $employees = Employee::query()->whereIn('center_id', $centerIds)->where('status', true)->count();
        $configured = EmployeeSalaryStructure::query()->whereIn('center_id', $centerIds)->distinct('employee_id')->count('employee_id');

        return [
            'scope' => 'centers',
            'month' => $month,
            'year' => $year,
            'total_employees' => $employees,
            'configured_salary_employees' => $configured,
            'missing_salary_configuration' => $lines->filter(fn (PayrollEmployeeLine $line): bool => (bool) ($line->snapshot['missing_salary'] ?? false))->count(),
            'total_gross_salary' => $this->sumLines($lines, 'monthly_gross'),
            'total_attendance_deductions' => $this->sumLines($lines, 'attendance_deduction'),
            'total_advance_recovery' => $this->sumLines($lines, 'advance_recovery'),
            'total_other_deductions' => $this->sumLines($lines, 'other_deductions'),
            'total_net_payable' => $this->sumLines($lines, 'net_payable'),
            'pending_attendance_corrections' => AttendanceCorrectionRequest::query()->whereIn('center_id', $centerIds)->whereIn('status', ['pending_coordinator', 'pending_director'])->count(),
            'pending_payroll_approvals' => $runs->whereIn('status', [PayrollRun::PENDING_COORDINATOR, PayrollRun::PENDING_DIRECTOR])->count(),
            'approved_payroll' => $runs->whereIn('status', [PayrollRun::APPROVED, PayrollRun::PARTIALLY_PAID, PayrollRun::PAID])->count(),
            'paid_salary' => $this->sumLines($lines->where('payment_status', 'paid'), 'paid_amount'),
            'pending_salary_payments' => $lines->whereIn('payment_status', ['unpaid', 'partial'])->count(),
            'outstanding_salary_advances' => $this->outstandingForCenters($centerIds),
            'center_id' => count($centerIds) === 1 && $centerId !== null ? $centerId : null,
            'centers' => Center::query()->whereIn('id', $allCenterIds)->orderBy('name')->get(['id', 'name'])->map(fn (Center $center): array => [
                'id' => $center->id,
                'name' => $center->name,
            ])->all(),
            'employees' => Employee::query()->whereIn('center_id', $centerIds)->orderBy('full_name')->limit(200)->get(['id', 'full_name', 'center_id'])->map(fn (Employee $employee): array => [
                'id' => $employee->id,
                'name' => $employee->full_name,
                'center_id' => $employee->center_id,
            ])->all(),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function ownSlips(User $actor): array
    {
        if ($actor->employee_id === null) {
            return [];
        }

        return PayrollEmployeeLine::query()
            ->where('employee_id', $actor->employee_id)
            ->where('payment_status', 'paid')
            ->with('run')
            ->latest('id')
            ->get()
            ->map(fn (PayrollEmployeeLine $line): array => $this->slipSummary($line))
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    public function slipSummary(PayrollEmployeeLine $line): array
    {
        $line->loadMissing('run.center');
        $payment = $line->payments()->where('kind', 'salary')->latest('id')->first();

        return [
            'id' => $line->id,
            'slip_number' => $line->slip_number,
            'month' => $line->run->month,
            'year' => $line->run->year,
            'center_name' => $line->run->center?->name,
            'employer_name' => $line->run->settings_snapshot['employer_name'] ?? '',
            'net_payable' => (string) $line->net_payable,
            'payment_status' => $line->payment_status,
            'payment_date' => $payment?->payment_date?->toDateString(),
            'reference' => $payment ? $this->maskReference($payment->reference_number) : null,
            'status' => $line->run->status,
        ];
    }

    public function advanceOutstanding(int $employeeId): string
    {
        $paid = SalaryAdvanceLedger::query()->where('employee_id', $employeeId)->sum('advance_paid');
        $recovered = SalaryAdvanceLedger::query()->where('employee_id', $employeeId)->sum('recovery_amount');

        return Money::sub($paid, $recovered);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function ledgerRows(int $employeeId): array
    {
        $balance = 0;
        $rows = [];
        foreach (SalaryAdvanceLedger::query()->where('employee_id', $employeeId)->orderBy('id')->get() as $entry) {
            $balance += Money::minor($entry->advance_paid) - Money::minor($entry->recovery_amount);
            $rows[] = [
                'date' => $entry->created_at?->toDateString(),
                'type' => $entry->type,
                'advance_paid' => (string) $entry->advance_paid,
                'recovery_amount' => (string) $entry->recovery_amount,
                'outstanding' => Money::fromMinor($balance),
                'payroll_month' => $entry->payroll_month,
                'reference' => $this->maskReference($entry->payment_reference),
                'remarks' => $entry->remarks,
            ];
        }

        return $rows;
    }

    /**
     * @return \Illuminate\Support\Collection<int, Employee>
     */
    private function periodEmployees(int $centerId, Carbon $start): \Illuminate\Support\Collection
    {
        $end = $start->copy()->endOfMonth()->startOfDay();

        return Employee::query()
            ->where('center_id', $centerId)
            ->where(function ($query): void {
                $query->whereNull('salary_type')
                    ->orWhere('salary_type', '!=', 'non_salaried');
            })
            ->where(function ($query) use ($end): void {
                $query->whereNull('joining_date')->orWhereDate('joining_date', '<=', $end);
            })
            ->where(function ($query) use ($start): void {
                $query->whereNull('last_working_date')->orWhereDate('last_working_date', '>=', $start);
            })
            ->where(function ($query) use ($start, $end): void {
                $query->where('status', true)
                    ->orWhereBetween('last_working_date', [$start->toDateString(), $end->toDateString()]);
            })
            ->orderBy('full_name')
            ->get();
    }

    private function alreadyPaidElsewhere(Employee $employee, PayrollRun $run): bool
    {
        return PayrollEmployeeLine::query()
            ->where('employee_id', $employee->id)
            ->whereHas('run', function ($query) use ($run): void {
                $query->where('year', $run->year)
                    ->where('month', $run->month)
                    ->whereKeyNot($run->id);
            })
            ->exists();
    }

    private function assertNoPendingCorrections(PayrollRun $run): void
    {
        $start = Carbon::create($run->year, $run->month, 1);
        $pending = AttendanceCorrectionRequest::query()
            ->where('center_id', $run->center_id)
            ->whereIn('status', ['pending_coordinator', 'pending_director'])
            ->whereDate('attendance_date', '>=', $start->toDateString())
            ->whereDate('attendance_date', '<=', $start->copy()->endOfMonth()->toDateString())
            ->exists();
        if ($pending) {
            throw new PayrollException('Pending attendance corrections for this payroll month must be decided before verification.');
        }
    }

    private function writeLine(PayrollRun $run, Employee $employee, ?CenterPayrollSetting $setting, array $adjustment, ?PayrollEmployeeLine $existing = null): PayrollEmployeeLine
    {
        $start = Carbon::create($run->year, $run->month, 1)->startOfDay();
        $end = $start->copy()->endOfMonth();
        $structures = EmployeeSalaryStructure::query()
            ->where('employee_id', $employee->id)
            ->whereDate('effective_from', '<=', $end)
            ->orderBy('effective_from')
            ->get()
            ->filter(fn (EmployeeSalaryStructure $row): bool => $setting === null || $row->structure_method === $setting->structure_method)
            ->map(fn (EmployeeSalaryStructure $row): array => [
                'id' => $row->id,
                'effective_from' => $row->effective_from->toDateString(),
                'monthly_gross' => (string) $row->monthly_gross,
                'components' => $row->components ?? [],
                'fixed_deductions' => $row->fixed_deductions ?: ($row->components['fixed_deductions'] ?? []),
                'statutory_lines' => $row->statutory_lines ?: ($setting?->statutory_lines ?? []),
                'structure_method' => $row->structure_method,
            ])
            ->values()
            ->all();
        $advances = $this->scheduledAdvance((int) $employee->id, $start);
        $snapshot = $this->calculator->calculate([
            'year' => $run->year,
            'month' => $run->month,
            'today' => AttendanceCalendar::today()->toDateString(),
            'joining_date' => $employee->joining_date?->toDateString(),
            'last_working_date' => $employee->last_working_date?->toDateString(),
            'weekly_off_days' => $setting?->weekly_off_days ?? [0],
            'holidays' => $this->holidayMap((int) $run->center_id, $start, $end),
            'structures' => $structures,
            'days' => $this->dayMap($employee, $start, $end),
            'incentive' => $adjustment['incentive'] ?? 0,
            'bonus' => $adjustment['bonus'] ?? 0,
            'additional' => $adjustment['additional'] ?? 0,
            'other_deduction' => $adjustment['other_deduction'] ?? 0,
            'advance_available' => $advances['available'],
            'advance_scheduled' => $advances['scheduled'],
        ]);
        $snapshot['advance_plan'] = $this->scalePlan($advances['plan'], (string) $snapshot['advance_recovery']);
        $snapshot['employer_name'] = $setting?->employer_name ?? '';
        $snapshot['employer_address'] = $setting?->employer_address ?? '';
        $snapshot['employer_contact'] = $setting?->employer_contact ?? '';
        $snapshot['employer_registration'] = $setting?->employer_registration ?? '';
        $snapshot['logo_path'] = $setting?->logo_path;
        $snapshot['salary_type'] = $employee->salary_type;
        $snapshot['salary_review_required'] = (bool) $employee->salary_review_required || (bool) ($snapshot['missing_salary'] ?? false);
        $snapshot['profile_photo_url'] = app(\App\Services\ProfilePhotoService::class)->employeeUrl($employee);
        $net = $snapshot['net_payable'];
        $line = $existing ?? new PayrollEmployeeLine(['payroll_run_id' => $run->id, 'employee_id' => $employee->id]);
        $line->fill([
            'employee_code' => $employee->employee_code,
            'employee_name' => $employee->full_name,
            'designation' => $employee->designation,
            'snapshot' => $snapshot,
            'monthly_gross' => $snapshot['monthly_gross'],
            'earned_salary' => $snapshot['earned_salary'],
            'attendance_deduction' => $snapshot['attendance_deduction'],
            'additional_earnings' => Money::add($snapshot['additional_earnings'], Money::add($snapshot['incentive'], $snapshot['bonus'])),
            'statutory_deduction' => $snapshot['statutory_deduction'],
            'employer_contribution' => $snapshot['employer_contribution'],
            'advance_recovery' => $snapshot['advance_recovery'],
            'other_deductions' => $snapshot['other_deductions'],
            'net_payable' => $net,
            'payment_status' => Money::minor($net) === 0 ? 'zero' : 'unpaid',
            'paid_amount' => 0,
            'incentive' => $snapshot['incentive'],
            'bonus' => $snapshot['bonus'],
            'adjustment_reason' => $adjustment['reason'] ?? null,
        ]);
        $line->save();
        $line->slip_number = sprintf('SLIP-%d-%04d%02d-%d', $run->center_id, $run->year, $run->month, $line->id);
        $line->save();

        return $line;
    }

    /**
     * @return array<string, string|null>
     */
    private function dayMap(Employee $employee, Carbon $start, Carbon $end): array
    {
        $days = [];
        $attendances = Attendance::query()->where('employee_id', $employee->id)->whereDate('attendance_date', '>=', $start->toDateString())->whereDate('attendance_date', '<=', $end->toDateString())->get();
        foreach ($attendances as $attendance) {
            $days[$attendance->attendance_date->toDateString()]['attendance'] = $attendance->attendance_status;
        }
        $corrections = AttendanceCorrectionRequest::query()
            ->where('employee_id', $employee->id)
            ->where('status', 'approved')
            ->whereDate('attendance_date', '>=', $start->toDateString())
            ->whereDate('attendance_date', '<=', $end->toDateString())
            ->get();
        foreach ($corrections as $correction) {
            $days[$correction->attendance_date->toDateString()]['correction'] = $correction->requested_status;
        }
        $leaves = LeaveRequest::query()
            ->where('employee_id', $employee->id)
            ->where('status', LeaveStatus::Approved)
            ->whereDate('from_date', '<=', $end)
            ->whereDate('to_date', '>=', $start)
            ->get();
        foreach ($leaves as $leave) {
            $paid = $leave->leave_type !== LeaveType::Unpaid ? 'paid' : 'unpaid';
            $cursor = Carbon::parse($leave->from_date)->max($start);
            $leaveEnd = Carbon::parse($leave->to_date)->min($end);
            for ($date = $cursor->copy(); $date->lte($leaveEnd); $date->addDay()) {
                $days[$date->toDateString()]['leave'] = $paid;
            }
        }

        return $days;
    }

    /**
     * @return array<string, bool>
     */
    private function holidayMap(int $centerId, Carbon $start, Carbon $end): array
    {
        $center = \App\Models\Center::query()->find($centerId);
        $map = CenterHoliday::query()
            ->where('center_id', $centerId)
            ->where('is_active', true)
            ->whereDate('holiday_date', '>=', $start->toDateString())
            ->whereDate('holiday_date', '<=', $end->toDateString())
            ->get()
            ->mapWithKeys(fn (CenterHoliday $holiday): array => [$holiday->holiday_date->toDateString() => (bool) $holiday->is_paid])
            ->all();

        $masters = \App\Models\HolidayMaster::query()
            ->where('is_active', true)
            ->whereDate('holiday_date', '>=', $start->toDateString())
            ->whereDate('holiday_date', '<=', $end->toDateString())
            ->get();
        foreach ($masters as $holiday) {
            $applies = $holiday->scope === 'organization'
                || $holiday->scope === 'state'
                || ((int) $holiday->center_id === $centerId)
                || ($center !== null && (int) $holiday->scheme_id === (int) $center->scheme_id && $holiday->scope === 'project');
            if (! $applies) {
                continue;
            }
            $key = $holiday->holiday_date->toDateString();
            $map[$key] = array_key_exists($key, $map) ? ($map[$key] || (bool) $holiday->is_paid) : (bool) $holiday->is_paid;
        }

        return $map;
    }

    /**
     * @return array{available: string, scheduled: string, plan: list<array{advance_id: int, amount: string}>}
     */
    private function scheduledAdvance(int $employeeId, Carbon $month): array
    {
        $availableMinor = Money::minor($this->advanceOutstanding($employeeId));
        $reservedMinor = Money::minor(SalaryAdvanceRequest::query()->where('employee_id', $employeeId)->sum('reserved_amount'));
        $availableMinor = max(0, $availableMinor - $reservedMinor);
        $scheduled = 0;
        $plan = [];
        $requests = SalaryAdvanceRequest::query()
            ->where('employee_id', $employeeId)
            ->whereIn('status', [SalaryAdvanceRequest::PAID, SalaryAdvanceRequest::RECOVERING])
            ->orderBy('id')
            ->get();
        $remaining = $availableMinor;
        foreach ($requests as $request) {
            if ($remaining <= 0) {
                break;
            }
            $start = Carbon::parse($request->approved_recovery_start ?? $request->recovery_start);
            if ($start->gt($month->copy()->endOfMonth())) {
                continue;
            }
            $open = min($remaining, $this->requestOutstanding($request));
            $want = $request->approved_recovery_method === 'installment'
                ? min($open, Money::minor($request->approved_monthly_recovery))
                : $open;
            if ($want <= 0) {
                continue;
            }
            $scheduled += $want;
            $remaining -= $want;
            $plan[] = ['advance_id' => $request->id, 'amount' => Money::fromMinor($want)];
        }

        return [
            'available' => Money::fromMinor($availableMinor),
            'scheduled' => Money::fromMinor($scheduled),
            'plan' => $plan,
        ];
    }

    private function requestOutstanding(SalaryAdvanceRequest $request): int
    {
        $paid = Money::minor(SalaryAdvanceLedger::query()->where('salary_advance_request_id', $request->id)->sum('advance_paid'));
        $recovered = Money::minor(SalaryAdvanceLedger::query()->where('salary_advance_request_id', $request->id)->sum('recovery_amount'));
        $reserved = Money::minor($request->reserved_amount);

        return max(0, $paid - $recovered - $reserved);
    }

    private function reserveAdvances(PayrollRun $run): void
    {
        foreach ($run->lines()->get() as $line) {
            foreach ($line->snapshot['advance_plan'] ?? [] as $item) {
                $amount = Money::decimal($item['amount'] ?? 0);
                if (Money::compare($amount, $line->advance_recovery) > 0) {
                    $amount = (string) $line->advance_recovery;
                }
                $advance = SalaryAdvanceRequest::query()->whereKey($item['advance_id'])->lockForUpdate()->first();
                if ($advance === null) {
                    continue;
                }
                $advance->reserved_amount = Money::add($advance->reserved_amount, $amount);
                $advance->save();
            }
        }
    }

    private function releaseReservations(PayrollRun $run): void
    {
        foreach ($run->lines()->get() as $line) {
            foreach ($line->snapshot['advance_plan'] ?? [] as $item) {
                $advance = SalaryAdvanceRequest::query()->whereKey($item['advance_id'])->lockForUpdate()->first();
                if ($advance === null) {
                    continue;
                }
                $next = Money::sub($advance->reserved_amount, $item['amount'] ?? 0);
                $advance->reserved_amount = Money::compare($next, '0') < 0 ? '0.00' : $next;
                $advance->save();
            }
        }
    }

    private function postRecovery(User $actor, PayrollEmployeeLine $line, ?string $reference): void
    {
        $left = (string) $line->advance_recovery;
        foreach ($line->snapshot['advance_plan'] ?? [] as $item) {
            if (Money::minor($left) <= 0) {
                break;
            }
            $amount = Money::compare($item['amount'], $left) > 0 ? $left : $item['amount'];
            $advance = SalaryAdvanceRequest::query()->whereKey($item['advance_id'])->lockForUpdate()->first();
            if ($advance === null) {
                continue;
            }
            SalaryAdvanceLedger::query()->create([
                'employee_id' => $line->employee_id,
                'center_id' => $line->run->center_id,
                'salary_advance_request_id' => $advance->id,
                'payroll_employee_line_id' => $line->id,
                'type' => 'recovery',
                'advance_paid' => 0,
                'recovery_amount' => $amount,
                'payroll_month' => sprintf('%04d-%02d', $line->run->year, $line->run->month),
                'payment_reference' => $reference,
                'remarks' => 'Salary recovery',
                'recorded_by' => $actor->id,
            ]);
            $advance->reserved_amount = Money::compare(Money::sub($advance->reserved_amount, $amount), '0') < 0
                ? '0.00'
                : Money::sub($advance->reserved_amount, $amount);
            $advance->status = $this->requestOutstanding($advance) === 0 && Money::minor($advance->reserved_amount) === 0
                ? SalaryAdvanceRequest::RECOVERED
                : SalaryAdvanceRequest::RECOVERING;
            $advance->save();
            $left = Money::sub($left, $amount);
        }
    }

    private function reduceAdvanceBalances(int $employeeId, string $amount): void
    {
        $left = $amount;
        $requests = SalaryAdvanceRequest::query()
            ->where('employee_id', $employeeId)
            ->whereIn('status', [SalaryAdvanceRequest::PAID, SalaryAdvanceRequest::RECOVERING])
            ->orderBy('id')
            ->lockForUpdate()
            ->get();
        foreach ($requests as $request) {
            if (Money::minor($left) <= 0) {
                break;
            }
            $open = Money::fromMinor($this->requestOutstanding($request) + Money::minor($request->reserved_amount));
            $take = Money::compare($open, $left) > 0 ? $left : $open;
            $request->status = Money::compare($take, $open) === 0 ? SalaryAdvanceRequest::RECOVERED : SalaryAdvanceRequest::RECOVERING;
            $request->save();
            $left = Money::sub($left, $take);
        }
    }

    private function markZeroLines(PayrollRun $run): void
    {
        foreach ($run->lines()->get() as $line) {
            if (Money::minor($line->net_payable) === 0 && $line->payment_status === 'unpaid') {
                $line->payment_status = 'zero';
                $line->save();
            }
        }
    }

    private function refreshTotals(PayrollRun $run): void
    {
        $lines = $run->lines()->get();
        $run->totals = [
            'employees' => $lines->count(),
            'gross' => $this->sumLines($lines, 'monthly_gross'),
            'attendance_deduction' => $this->sumLines($lines, 'attendance_deduction'),
            'advance_recovery' => $this->sumLines($lines, 'advance_recovery'),
            'other_deductions' => $this->sumLines($lines, 'other_deductions'),
            'statutory_deduction' => $this->sumLines($lines, 'statutory_deduction'),
            'net_payable' => $this->sumLines($lines, 'net_payable'),
        ];
        $run->save();
    }

    private function refreshPaymentStatus(PayrollRun $run): void
    {
        $lines = $run->lines()->get();
        $payable = $lines->reject(fn (PayrollEmployeeLine $line): bool => $line->payment_status === 'zero');
        $done = $payable->every(fn (PayrollEmployeeLine $line): bool => in_array($line->payment_status, ['paid', 'settled'], true));
        $started = $payable->contains(fn (PayrollEmployeeLine $line): bool => in_array($line->payment_status, ['paid', 'partial', 'settled'], true) || Money::minor($line->paid_amount) > 0);
        if ($run->status === PayrollRun::DRAFT || $run->status === PayrollRun::PENDING_COORDINATOR || $run->status === PayrollRun::PENDING_DIRECTOR) {
            return;
        }
        if ($payable->isEmpty() || $done) {
            $run->status = PayrollRun::PAID;
        } elseif ($started) {
            $run->status = PayrollRun::PARTIALLY_PAID;
        } else {
            $run->status = PayrollRun::APPROVED;
        }
        $run->save();
    }

    private function outstanding(PayrollEmployeeLine $line): string
    {
        return Money::sub($line->net_payable, $line->paid_amount);
    }

    private function assertNoOpenSettlement(PayrollEmployeeLine $line): void
    {
        $blocked = FinalSettlement::query()
            ->where('employee_id', $line->employee_id)
            ->whereIn('status', [FinalSettlement::APPROVED, FinalSettlement::PAID])
            ->get()
            ->contains(fn (FinalSettlement $settlement): bool => in_array($line->id, $settlement->snapshot['line_ids'] ?? [], true));
        if ($blocked) {
            throw new PayrollException('This salary is included in a full and final settlement.');
        }
    }

    /**
     * @return Collection<int, PayrollEmployeeLine>
     */
    private function unpaidLines(Employee $employee)
    {
        return PayrollEmployeeLine::query()
            ->where('employee_id', $employee->id)
            ->whereIn('payment_status', ['unpaid', 'partial'])
            ->whereHas('run', fn ($query) => $query->whereIn('status', [PayrollRun::APPROVED, PayrollRun::PARTIALLY_PAID]))
            ->get();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function storePayment(User $actor, array $data): PayrollPayment
    {
        $key = (string) $data['idempotency_key'];
        $existing = PayrollPayment::query()->where('idempotency_key', $key)->lockForUpdate()->first();
        if ($existing !== null) {
            if (! $this->paymentWasReversed((int) $existing->id)) {
                throw new PayrollException('This payment was already recorded.');
            }

            $existing->idempotency_key = $key.':reversed:'.$existing->id;
            $existing->save();
        }

        return PayrollPayment::query()->create($data + ['recorded_by' => $actor->id]);
    }

    private function paymentMode(string $mode): string
    {
        $mode = strtolower(trim($mode));
        if (! in_array($mode, [...self::BANK_MODES, 'cash', 'other'], true)) {
            throw new PayrollException('Choose a valid payment mode.');
        }

        return $mode;
    }

    private function paymentReference(string $mode, mixed $reference): string
    {
        $reference = trim((string) $reference);
        if ($reference === '') {
            throw new PayrollException(in_array($mode, self::BANK_MODES, true)
                ? 'A transaction reference is required for a bank payment.'
                : 'A receipt or payment reference is required.');
        }

        return $reference;
    }

    private function settingFor(int $centerId, Carbon $date): ?CenterPayrollSetting
    {
        return CenterPayrollSetting::query()
            ->where('center_id', $centerId)
            ->whereDate('effective_from', '<=', $date->copy()->startOfMonth())
            ->orderByDesc('effective_from')
            ->first();
    }

    private function structureMethod(string $method): string
    {
        if (! in_array($method, ['simple', 'professional'], true)) {
            throw new PayrollException('Choose a simple or professional salary structure.');
        }

        return $method;
    }

    /**
     * @param  array<string, mixed>  $components
     * @return array<string, string>
     */
    private function professionalComponents(array $components, string $gross): array
    {
        $keys = ['basic', 'hra', 'special_allowance', 'conveyance', 'other_allowances'];
        $normalized = [];
        $sum = 0;
        foreach ($keys as $key) {
            $normalized[$key] = Money::decimal($components[$key] ?? 0);
            $sum += Money::minor($normalized[$key]);
        }
        if ($sum !== Money::minor($gross)) {
            throw new PayrollException('Professional salary components must add up to the monthly gross salary.');
        }

        return $normalized;
    }

    /**
     * @return list<array{name: string, employee_monthly: string, employer_monthly: string}>
     */
    private function statutoryLines(mixed $lines): array
    {
        if (! is_array($lines)) {
            return [];
        }
        $clean = [];
        foreach ($lines as $line) {
            if (! is_array($line) || trim((string) ($line['name'] ?? '')) === '') {
                continue;
            }
            $clean[] = [
                'name' => trim((string) $line['name']),
                'employee_monthly' => Money::decimal($line['employee_monthly'] ?? 0),
                'employer_monthly' => Money::decimal($line['employer_monthly'] ?? 0),
            ];
        }

        return $clean;
    }

    private function employeeUser(Employee $employee): ?User
    {
        return User::query()->where('employee_id', $employee->id)->first();
    }

    private function assertDirectorStage(User $actor, string $message): void
    {
        if (! $actor->isDirector() && $this->access->isCenterApprover($actor)) {
            throw new PayrollException('This request was already approved at center level and is not waiting for your decision. It is now with the director.');
        }
        $this->assert($actor->isDirector(), $message);
    }

    private function assertAssignedCoordinator(int $centerId): void
    {
        $this->access->assertCenterApproverAssigned($centerId);
    }

    private function assertAttendanceStatus(string $status, mixed $punchIn, mixed $punchOut): void
    {
        $allowed = [
            AttendanceStatusCalculator::STATUS_PRESENT,
            AttendanceStatusCalculator::STATUS_HALF_DAY,
            AttendanceStatusCalculator::STATUS_ABSENT,
            AttendanceStatusCalculator::STATUS_LEAVE,
            AttendanceStatusCalculator::STATUS_WEEKLY_OFF,
        ];
        if (! in_array($status, $allowed, true)) {
            throw new PayrollException('Choose a valid attendance status.');
        }
        if (in_array($status, [AttendanceStatusCalculator::STATUS_LEAVE, AttendanceStatusCalculator::STATUS_WEEKLY_OFF], true)) {
            return;
        }
        if (blank($punchIn) || blank($punchOut)) {
            if ($status !== AttendanceStatusCalculator::STATUS_ABSENT) {
                throw new PayrollException('Present and half-day corrections need punch in and punch out times.');
            }

            return;
        }
        $in = Carbon::parse('2000-01-01 '.$punchIn);
        $out = Carbon::parse('2000-01-01 '.$punchOut);
        if ($out->lessThan($in)) {
            $out->addDay();
        }
        $calculated = $this->attendance->calculateFromMinutes($in->diffInMinutes($out), true, true);
        if ($calculated !== $status) {
            throw new PayrollException('The requested status does not match the attendance duration rules.');
        }
    }

    private function notifyEmployeeSlip(PayrollEmployeeLine $line): void
    {
        $user = $this->employeeUser(Employee::query()->findOrFail($line->employee_id));
        if ($user === null) {
            return;
        }
        $this->notifier->send($user, 'salary_slip_available', 'Salary slip available', 'Your salary slip is available.', '/payroll/slips', '/admin/payroll?section=history', 'slip:'.$line->id);
    }

    private function notifyRole(Center $center, string $role, string $type, string $title, string $body, string $mobile, string $web, string $dedupe): void
    {
        $users = match ($role) {
            'coordinator', 'center_approver' => $this->access->centerApprovers($center),
            'director' => $center->directors()->where('users.is_active', true)->get(),
            'manager' => $center->centerManagers()->where('users.is_active', true)->get(),
            'finance' => $center->financeUsers()->where('users.is_active', true)->get(),
            default => collect(),
        };
        if ($center->is_play_review) {
            $users = $users->filter(fn (User $user): bool => (bool) $user->is_play_review)->values();
            if ($users->isEmpty()) {
                return;
            }
        } elseif ($role === 'finance' && $users->isEmpty()) {
            $users = User::query()->where('role', UserRole::Admin->value)->where('is_active', true)->get();
            $body = 'An approved payroll item is waiting, and this center has no finance user assigned.';
        }
        $this->notifier->sendMany($users, $type, $title, $body, $mobile, $web, $dedupe);
    }

    /**
     * @param  Collection<int, PayrollEmployeeLine>  $lines
     */
    private function sumLines($lines, string $field): string
    {
        $total = 0;
        foreach ($lines as $line) {
            $total += Money::minor($line->{$field});
        }

        return Money::fromMinor($total);
    }

    /**
     * @param  list<int>  $centerIds
     */
    private function outstandingForCenters(array $centerIds): string
    {
        $paid = SalaryAdvanceLedger::query()->whereIn('center_id', $centerIds)->sum('advance_paid');
        $recovered = SalaryAdvanceLedger::query()->whereIn('center_id', $centerIds)->sum('recovery_amount');

        return Money::sub($paid, $recovered);
    }

    /**
     * @param  list<array{advance_id: int, amount: string}>  $plan
     * @return list<array{advance_id: int, amount: string}>
     */
    private function scalePlan(array $plan, string $appliedAmount): array
    {
        $left = Money::minor($appliedAmount);
        $scaled = [];
        foreach ($plan as $item) {
            if ($left <= 0) {
                break;
            }
            $part = min(Money::minor($item['amount']), $left);
            $scaled[] = ['advance_id' => $item['advance_id'], 'amount' => Money::fromMinor($part)];
            $left -= $part;
        }

        return $scaled;
    }

    private function maskReference(?string $reference): ?string
    {
        if ($reference === null || $reference === '') {
            return null;
        }
        if (strlen($reference) <= 4) {
            return '****';
        }

        return str_repeat('*', strlen($reference) - 4).substr($reference, -4);
    }

    private function assert(bool $condition, string $message): void
    {
        if (! $condition) {
            throw new PayrollException($message);
        }
    }

    private function assertNoReversal(int $paymentId): void
    {
        $exists = PayrollAuditLog::query()
            ->whereIn('action', ['reversal_requested', 'reversal_authorized', 'reversal_executed'])
            ->get()
            ->contains(fn (PayrollAuditLog $log): bool => (int) ($log->new_value['payment_id'] ?? 0) === $paymentId);
        if ($exists) {
            throw new PayrollException('This payment already has a reversal request.');
        }
    }

    private function assertReversalNotExecuted(int $paymentId): void
    {
        $exists = PayrollAuditLog::query()
            ->where('action', 'reversal_executed')
            ->get()
            ->contains(fn (PayrollAuditLog $log): bool => (int) ($log->new_value['payment_id'] ?? 0) === $paymentId);
        if ($exists) {
            throw new PayrollException('This payment has already been reversed.');
        }
    }

    private function reverseRecordedPayment(User $actor, PayrollAuditLog $authorization, int $paymentId): SalaryAdvanceLedger
    {
        $payment = PayrollPayment::query()->whereKey($paymentId)->lockForUpdate()->firstOrFail();
        $amount = Money::decimal($payment->amount);
        $entry = SalaryAdvanceLedger::query()->create([
            'employee_id' => (int) ($authorization->new_value['employee_id'] ?? $payment->line?->employee_id),
            'center_id' => $payment->center_id,
            'salary_advance_request_id' => $payment->salary_advance_request_id,
            'payroll_employee_line_id' => $payment->payroll_employee_line_id,
            'final_settlement_id' => $payment->final_settlement_id,
            'type' => 'reversal',
            'advance_paid' => $payment->kind === 'advance' ? Money::fromMinor(-Money::minor($amount)) : 0,
            'recovery_amount' => 0,
            'payment_reference' => 'REV-'.$payment->id,
            'remarks' => 'Reversal of payment '.$payment->id.'. The original payment is unchanged.',
            'recorded_by' => $actor->id,
        ]);
        if ($payment->kind === 'salary' && $payment->payroll_employee_line_id !== null) {
            $line = PayrollEmployeeLine::query()->whereKey($payment->payroll_employee_line_id)->lockForUpdate()->firstOrFail();
            if (Money::compare($line->paid_amount, $amount) < 0) {
                throw new PayrollException('The salary payment cannot be reversed for more than the amount paid.');
            }
            $wasPaid = $line->payment_status === 'paid';
            $line->paid_amount = Money::sub($line->paid_amount, $amount);
            $line->payment_status = Money::minor($line->paid_amount) === 0 ? 'unpaid' : 'partial';
            $line->save();
            if ($wasPaid) {
                $this->reverseRecoveries($actor, $line);
            }
            $run = PayrollRun::query()->whereKey($line->payroll_run_id)->lockForUpdate()->firstOrFail();
            $this->refreshPaymentStatus($run);
        }
        if ($payment->kind === 'advance' && $payment->salary_advance_request_id !== null) {
            $advance = SalaryAdvanceRequest::query()->whereKey($payment->salary_advance_request_id)->lockForUpdate()->first();
            if ($advance !== null && $advance->status !== SalaryAdvanceRequest::REJECTED && $advance->status !== SalaryAdvanceRequest::CANCELLED) {
                $advance->status = SalaryAdvanceRequest::APPROVED;
                $advance->save();
            }
        }
        PayrollPayment::query()->create([
            'payroll_employee_line_id' => $payment->payroll_employee_line_id,
            'salary_advance_request_id' => $payment->salary_advance_request_id,
            'final_settlement_id' => $payment->final_settlement_id,
            'center_id' => $payment->center_id,
            'kind' => $payment->kind.'_reversal',
            'amount' => $amount,
            'payment_date' => AttendanceCalendar::today()->toDateString(),
            'payment_mode' => $payment->payment_mode,
            'reference_number' => 'REV-'.$payment->id,
            'remarks' => 'Reversal of payment '.$payment->id,
            'idempotency_key' => 'reversal-payment:'.$authorization->id,
            'recorded_by' => $actor->id,
        ]);

        return $entry;
    }

    private function reverseRecoveries(User $actor, PayrollEmployeeLine $line): void
    {
        $entries = SalaryAdvanceLedger::query()
            ->where('payroll_employee_line_id', $line->id)
            ->where('type', 'recovery')
            ->get();
        foreach ($entries as $entry) {
            SalaryAdvanceLedger::query()->create([
                'employee_id' => $entry->employee_id,
                'center_id' => $entry->center_id,
                'salary_advance_request_id' => $entry->salary_advance_request_id,
                'payroll_employee_line_id' => $line->id,
                'type' => 'reversal',
                'advance_paid' => 0,
                'recovery_amount' => Money::fromMinor(-Money::minor($entry->recovery_amount)),
                'payroll_month' => $entry->payroll_month,
                'payment_reference' => 'REV-'.$entry->id,
                'remarks' => 'Reversal of recovery '.$entry->id.'. The original recovery remains.',
                'recorded_by' => $actor->id,
            ]);
            $advance = SalaryAdvanceRequest::query()->whereKey($entry->salary_advance_request_id)->lockForUpdate()->first();
            if ($advance === null) {
                continue;
            }
            $advance->status = $this->requestOutstanding($advance) > 0 ? SalaryAdvanceRequest::RECOVERING : SalaryAdvanceRequest::RECOVERED;
            $advance->save();
        }
    }

    /**
     * @param  array<string, mixed>|null  $previous
     * @param  array<string, mixed>|null  $new
     */
    private function audit(User $actor, string $action, ?int $centerId, ?string $reason, ?object $subject, ?array $previous, ?array $new): PayrollAuditLog
    {
        return PayrollAuditLog::query()->create([
            'action' => $action,
            'center_id' => $centerId,
            'actor_id' => $actor->id,
            'actor_role' => $actor->role,
            'reason' => $reason,
            'subject_type' => $subject === null ? 'payroll' : class_basename($subject),
            'subject_id' => $subject?->getKey(),
            'previous_value' => $previous,
            'new_value' => $new,
        ]);
    }

    public function recordBankExport(User $actor, PayrollRun $run): void
    {
        $this->assert($actor->isFinanceTeam(), 'Only the finance team can export bank payment details.');
        $this->access->assertCenter($actor, (int) $run->center_id);
        $this->audit($actor, 'bank_export', (int) $run->center_id, null, $run, null, [
            'month' => $run->month,
            'year' => $run->year,
        ]);
    }

    public function storePrivateFile(mixed $file, string $directory): ?string
    {
        if ($file === null) {
            return null;
        }

        return $file->store($directory, 'local');
    }

    public function readPrivate(string $path): ?string
    {
        return Storage::disk('local')->exists($path) ? Storage::disk('local')->path($path) : null;
    }

    /**
     * @return array<string, mixed>
     */
    public function settingsSnapshot(CenterPayrollSetting $setting): array
    {
        return [
            'employer_name' => $setting->employer_name,
            'employer_address' => $setting->employer_address,
            'employer_contact' => $setting->employer_contact,
            'employer_registration' => $setting->employer_registration,
            'logo_path' => $setting->logo_path,
            'weekly_off_days' => $setting->weekly_off_days,
            'structure_method' => $setting->structure_method,
            'calculation_method' => 'actual_calendar_days',
            'statutory_note' => PayrollCalculator::STATUTORY_NOTE,
            'setting_id' => $setting->id,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function saveHolidayMaster(User $actor, array $data): \App\Models\HolidayMaster
    {
        $this->assert($actor->isAdmin(), 'Only an admin can maintain the central holiday master.');
        $date = Carbon::parse($data['holiday_date'])->toDateString();
        $scope = (string) ($data['scope'] ?? 'organization');
        if (! in_array($scope, ['organization', 'state', 'project', 'center'], true)) {
            throw new PayrollException('Select a valid holiday scope.');
        }

        $holiday = \App\Models\HolidayMaster::query()->updateOrCreate(
            [
                'holiday_date' => $date,
                'scope' => $scope,
                'center_id' => $scope === 'center' ? (int) ($data['center_id'] ?? 0) ?: null : null,
                'scheme_id' => $scope === 'project' ? (int) ($data['scheme_id'] ?? 0) ?: null : null,
            ],
            [
                'name' => trim((string) $data['name']),
                'is_paid' => (bool) ($data['is_paid'] ?? true),
                'is_active' => (bool) ($data['is_active'] ?? true),
                'state' => $scope === 'state' ? trim((string) ($data['state'] ?? '')) ?: null : null,
                'created_by' => $actor->id,
            ],
        );
        $this->audit($actor, 'holiday_master_saved', $holiday->center_id ? (int) $holiday->center_id : null, null, $holiday, null, [
            'name' => $holiday->name,
            'date' => $date,
            'scope' => $scope,
        ]);

        return $holiday;
    }

    /**
     * @return array<string, mixed>
     */
    public function defaultSettingsSnapshot(): array
    {
        return [
            'employer_name' => '',
            'employer_address' => '',
            'employer_contact' => '',
            'employer_registration' => '',
            'logo_path' => null,
            'weekly_off_days' => [0],
            'structure_method' => 'simple',
            'calculation_method' => 'actual_calendar_days',
            'statutory_note' => PayrollCalculator::STATUTORY_NOTE,
            'setting_id' => null,
        ];
    }

    public function logoDataUri(?string $path): ?string
    {
        if ($path === null || $path === '' || ! Storage::disk('local')->exists($path)) {
            return null;
        }

        $absolute = Storage::disk('local')->path($path);
        $mime = (string) (Storage::disk('local')->mimeType($path) ?: '');
        if (! in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            return null;
        }

        $bytes = Storage::disk('local')->get($path);
        if ($bytes === null) {
            return null;
        }

        if ($mime === 'image/webp' && function_exists('imagecreatefromwebp')) {
            $image = @imagecreatefromwebp($absolute);
            if ($image !== false) {
                ob_start();
                imagepng($image);
                $encoded = ob_get_clean();
                imagedestroy($image);
                if (is_string($encoded) && $encoded !== '') {
                    $bytes = $encoded;
                    $mime = 'image/png';
                }
            }
        }

        return 'data:'.$mime.';base64,'.base64_encode($bytes);
    }

    private function paymentWasReversed(int $paymentId): bool
    {
        return PayrollAuditLog::query()
            ->where('action', 'reversal_executed')
            ->get(['new_value'])
            ->contains(fn (PayrollAuditLog $log): bool => (int) ($log->new_value['payment_id'] ?? 0) === $paymentId);
    }

    private function optionalText(mixed $value, int $max): ?string
    {
        $text = trim((string) $value);
        if ($text === '') {
            return null;
        }
        if (mb_strlen($text) > $max) {
            throw new PayrollException('Employer details are too long.');
        }

        return $text;
    }

    private function storedLogo(mixed $file, ?string $existing): ?string
    {
        if ($file === null || $file === '') {
            return $existing;
        }

        if (is_string($file)) {
            return $file;
        }

        if (! $file instanceof UploadedFile) {
            throw new PayrollException('Employer logo must be a JPG, PNG, or WEBP image.');
        }

        if ($file->getSize() > 2 * 1024 * 1024) {
            throw new PayrollException('Employer logo must be 2 MB or smaller.');
        }

        $mime = (string) $file->getMimeType();
        $extensions = [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
        ];
        $realPath = $file->getRealPath();
        if (! isset($extensions[$mime]) || $realPath === false || @getimagesize($realPath) === false) {
            throw new PayrollException('Employer logo must be a JPG, PNG, or WEBP image.');
        }

        $stored = $file->storeAs('payroll-logos', (string) Str::uuid().'.'.$extensions[$mime], 'local');
        if ($stored === false) {
            throw new PayrollException('The employer logo could not be stored.');
        }

        return $stored;
    }
}
