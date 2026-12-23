<?php

namespace App\Services\PlayReview;

use App\Enums\AdmissionDocumentType;
use App\Enums\AdmissionStatus;
use App\Enums\AdmissionTargetType;
use App\Enums\CenterStaffRole;
use App\Enums\ExpenseClaimStatus;
use App\Enums\ExpensePaymentStatus;
use App\Enums\ExpensePaymentType;
use App\Enums\ExpenseType;
use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Enums\UserRole;
use App\Models\Admission;
use App\Models\AdmissionDocument;
use App\Models\AdmissionTarget;
use App\Models\AppNotification;
use App\Models\Attendance;
use App\Models\Center;
use App\Models\CenterHoliday;
use App\Models\CenterPayrollSetting;
use App\Models\Employee;
use App\Models\EmployeeBankDetail;
use App\Models\EmployeeSalaryStructure;
use App\Models\ExpenseApproval;
use App\Models\ExpenseClaim;
use App\Models\ExpenseItem;
use App\Models\ExpenseItemAttachment;
use App\Models\ExpensePayment;
use App\Models\PayrollEmployeeLine;
use App\Models\PayrollPayment;
use App\Models\PayrollRun;
use App\Models\Scheme;
use App\Models\Task;
use App\Models\User;
use App\Services\Attendance\AttendanceStatusCalculator;
use App\Support\AttendanceCalendar;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Creates the Google Play review center and its fictional records.
 * Passwords are returned to the command for the operator's terminal only.
 */
final class PlayReviewDemoProvisioner
{
    public const CENTER_CODE = 'PLAYREVIEW';

    public const CENTER_NAME = 'SkillNexus Demo Training Center';

    public const SCHEME_CODE = 'PLAYREVIEW';

    /**
     * @var array<string, array{name: string, login_id: string, email: string, role: UserRole, mobile: bool, env: string}>
     */
    private const ACCOUNTS = [
        'manager' => [
            'name' => 'SkillNexus Demo Center Manager',
            'login_id' => 'playreview.manager',
            'email' => 'playreview.manager@example.com',
            'role' => UserRole::CenterManager,
            'mobile' => true,
            'env' => 'SKILLNEXUS_REVIEW_MANAGER_PASSWORD',
        ],
        'coordinator' => [
            'name' => 'SkillNexus Demo Coordinator',
            'login_id' => 'playreview.coordinator',
            'email' => 'playreview.coordinator@example.com',
            'role' => UserRole::CenterCoordinator,
            'mobile' => true,
            'env' => 'SKILLNEXUS_REVIEW_COORDINATOR_PASSWORD',
        ],
        'director' => [
            'name' => 'SkillNexus Demo Director',
            'login_id' => 'playreview.director',
            'email' => 'playreview.director@example.com',
            'role' => UserRole::Director,
            'mobile' => true,
            'env' => 'SKILLNEXUS_REVIEW_DIRECTOR_PASSWORD',
        ],
        'employee' => [
            'name' => 'SkillNexus Demo Employee',
            'login_id' => 'playreview.employee',
            'email' => 'playreview.employee@example.com',
            'role' => UserRole::Employee,
            'mobile' => true,
            'env' => 'SKILLNEXUS_REVIEW_EMPLOYEE_PASSWORD',
        ],
        'finance' => [
            'name' => 'SkillNexus Demo Finance',
            'login_id' => 'playreview.finance',
            'email' => 'playreview.finance@example.com',
            'role' => UserRole::FinanceTeam,
            'mobile' => true,
            'env' => 'SKILLNEXUS_REVIEW_FINANCE_PASSWORD',
        ],
    ];

    /**
     * @return array{center_id: int, accounts: list<array{key: string, name: string, login_id: string, role: string, mobile: bool, password: ?string, password_status: string}>}
     */
    public function provision(bool $resetPasswords): array
    {
        return DB::transaction(function () use ($resetPasswords): array {
            $scheme = Scheme::query()->updateOrCreate(
                ['code' => self::SCHEME_CODE],
                [
                    'name' => 'SkillNexus Play Review Scheme',
                    'description' => 'Fictional scheme used only for Google Play review.',
                    'is_active' => true,
                ],
            );

            $center = $this->center($scheme);
            $users = [];
            $report = [];

            foreach (self::ACCOUNTS as $key => $account) {
                [$user, $password, $status] = $this->user($account, $resetPasswords);
                $users[$key] = $user;
                $report[] = [
                    'key' => $key,
                    'name' => $account['name'],
                    'login_id' => $account['login_id'],
                    'role' => $account['role']->value,
                    'mobile' => $account['mobile'],
                    'password' => $password,
                    'password_status' => $status,
                ];
            }

            $managerEmployee = $this->employee(
                $center,
                'PLAY-MGR-01',
                '9800000101',
                'SkillNexus Demo Center Manager',
                CenterStaffRole::Mis,
                true,
                '18000.00',
            );
            $mobilizer = $this->employee(
                $center,
                'PLAY-EMP-01',
                '9800000104',
                'SkillNexus Demo Employee',
                CenterStaffRole::Mobilizer,
                true,
                '16000.00',
            );
            $trainer = $this->employee(
                $center,
                'PLAY-EMP-02',
                '9800000106',
                'Rohan Patil',
                CenterStaffRole::Trainer,
                true,
                '22000.00',
            );
            $former = $this->employee(
                $center,
                'PLAY-EMP-03',
                '9800000107',
                'Sana Qureshi',
                CenterStaffRole::Counsellor,
                false,
                '15000.00',
            );

            $this->place($managerEmployee, $center, $users['manager']);
            $this->place($mobilizer, $center, $users['employee']);
            $this->place($trainer, $center, null);
            $this->place($former, $center, null);
            $former->update(['last_working_date' => '2026-11-30']);

            $users['manager']->managedCenters()->sync([$center->id]);
            $users['coordinator']->coordinatedCenters()->sync([$center->id]);
            $users['director']->directedCenters()->sync([$center->id]);
            $users['finance']->financeCenters()->sync([$center->id]);
            $center->update(['primary_center_manager_id' => $users['manager']->id]);

            $this->assertIsolated($center);
            $this->samples($center, $scheme, $users, $mobilizer, $trainer, $former);

            return [
                'center_id' => (int) $center->id,
                'accounts' => $report,
            ];
        });
    }

    /**
     * @param  array{name: string, login_id: string, email: string, role: UserRole, mobile: bool, env: string}  $account
     * @return array{0: User, 1: ?string, 2: string}
     */
    private function user(array $account, bool $resetPasswords): array
    {
        $existing = User::query()->where('login_id', $account['login_id'])->first();
        if ($existing instanceof User && ! $existing->is_play_review) {
            throw new RuntimeException('Login '.$account['login_id'].' belongs to an existing account. The review setup will not change it.');
        }

        $supplied = $this->suppliedPassword($account['env']);
        $password = null;
        $status = 'unchanged';
        if ($supplied !== null) {
            $password = $supplied;
            $status = 'set';
        } elseif (! $existing instanceof User || $resetPasswords) {
            $password = 'Aa1!'.Str::lower(Str::random(8)).Str::upper(Str::random(4)).random_int(10, 99);
            $status = 'generated';
        }

        $attributes = [
            'name' => $account['name'],
            'email' => $account['email'],
            'role' => $account['role']->value,
            'is_active' => true,
            'is_play_review' => true,
            'device_registration_enabled' => false,
            'must_change_password' => false,
            'is_center_login' => false,
        ];
        if ($password !== null) {
            $attributes['password'] = $password;
        }

        $user = User::query()->updateOrCreate(
            ['login_id' => $account['login_id']],
            $attributes,
        );

        return [$user, $password, $status];
    }

    private function suppliedPassword(string $key): ?string
    {
        $value = getenv($key);
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        $value = trim($value);
        if (strlen($value) < 12) {
            throw new RuntimeException($key.' must be at least 12 characters.');
        }

        return $value;
    }

    private function center(Scheme $scheme): Center
    {
        $byCode = Center::query()->where('code', self::CENTER_CODE)->first();
        $byName = Center::query()->where('name', self::CENTER_NAME)->where('code', '!=', self::CENTER_CODE)->first();

        if ($byCode instanceof Center && ! $byCode->is_play_review) {
            throw new RuntimeException('Center code '.self::CENTER_CODE.' is already used. The review setup will not change it.');
        }
        if ($byName instanceof Center && ! $byName->is_play_review) {
            throw new RuntimeException('A center is already named '.self::CENTER_NAME.'. The review setup will not change it.');
        }

        $center = $byCode ?? $byName ?? new Center;
        $center->fill([
            'scheme_id' => $scheme->id,
            'name' => self::CENTER_NAME,
            'code' => $center->exists ? $center->code : self::CENTER_CODE,
            'address' => 'Demo Hall, Fictional Training Campus, Chhatrapati Sambhajinagar',
            'is_active' => true,
            'is_play_review' => true,
        ]);
        $center->save();

        return $center;
    }

    private function employee(
        Center $center,
        string $code,
        string $mobile,
        string $name,
        CenterStaffRole $role,
        bool $active,
        string $salary,
    ): Employee {
        $existing = Employee::query()->where('mobile', $mobile)->first();
        if ($existing instanceof Employee && ! $this->employeeIsReview($existing)) {
            throw new RuntimeException('Mobile '.$mobile.' belongs to an existing employee. The review setup will not change it.');
        }

        $employee = $existing ?? new Employee(['mobile' => $mobile]);
        $employee->fill([
            'center_id' => $center->id,
            'full_name' => $name,
            'email' => Str::lower($code).'@example.com',
            'department' => 'Training',
            'designation' => $role->label(),
            'staff_role' => $role->value,
            'joining_date' => '2026-01-06',
            'salary' => $salary,
            'base_location' => 'SkillNexus Demo Training Center',
            'status' => $active,
            'bank_name' => 'Demo Cooperative Bank',
            'account_number' => '0000'.$mobile,
            'ifsc_code' => 'DEMO0000001',
        ]);
        if (! $employee->exists) {
            $employee->employee_code = $code;
        }
        $employee->save();

        return $employee;
    }

    private function employeeIsReview(Employee $employee): bool
    {
        if (in_array($employee->employee_code, ['PLAY-MGR-01', 'PLAY-EMP-01', 'PLAY-EMP-02', 'PLAY-EMP-03'], true)) {
            return true;
        }

        return $employee->user()->where('is_play_review', true)->exists();
    }

    private function place(Employee $employee, Center $center, ?User $user): void
    {
        if ((int) $employee->center_id !== (int) $center->id) {
            $employee->center_id = $center->id;
            $employee->save();
        }
        $employee->assignedCenters()->sync([$center->id]);

        if ($user instanceof User) {
            $user->employee_id = $employee->id;
            $user->save();
        }
    }

    private function assertIsolated(Center $center): void
    {
        $realEmployee = Employee::query()
            ->where('center_id', $center->id)
            ->whereHas('user', fn ($query) => $query->where('is_play_review', false))
            ->exists();
        if ($realEmployee) {
            throw new RuntimeException('The demo center already has an employee login that is not a play review account. Move that person before running this command.');
        }
    }

    /**
     * @param  array<string, User>  $users
     */
    private function samples(
        Center $center,
        Scheme $scheme,
        array $users,
        Employee $mobilizer,
        Employee $trainer,
        Employee $former,
    ): void {
        $today = AttendanceCalendar::today()->toDateString();
        $this->attendance($mobilizer, $today, AttendanceStatusCalculator::STATUS_PUNCHED_IN, '09:05:00', null, 'Pending');
        $this->attendance($trainer, '2026-12-02', AttendanceStatusCalculator::STATUS_PRESENT, '09:00:00', '17:30:00', 'Approved');
        $this->attendance($mobilizer, '2026-12-01', AttendanceStatusCalculator::STATUS_PRESENT, '09:10:00', '17:40:00', 'Approved');

        $draft = $this->admission($center, $scheme, $mobilizer, $users['employee'], 'Anil Kale', AdmissionStatus::Draft, 1, null);
        $this->admission($center, $scheme, $mobilizer, $users['employee'], 'Nisha Pawar', AdmissionStatus::Submitted, 5, '2026-12-10 10:00:00');
        $confirmed = $this->admission($center, $scheme, $trainer, $users['manager'], 'Imran Shaikh', AdmissionStatus::Confirmed, 5, '2026-11-20 10:00:00');
        $confirmed->update(['confirmed_at' => '2026-11-21 11:00:00']);
        $this->document($draft);

        $this->task($center, $users['employee'], $mobilizer, $users['manager'], 'Call the fictional demo batch guardians', TaskStatus::Pending, TaskPriority::High, null);
        $this->task($center, $users['employee'], $mobilizer, $users['manager'], 'File the fictional demo attendance sheet', TaskStatus::Completed, TaskPriority::Normal, '2026-12-03 16:00:00');

        $target = AdmissionTarget::query()
            ->where('employee_id', $mobilizer->id)
            ->where('center_id', $center->id)
            ->where('target_type', AdmissionTargetType::Monthly->value)
            ->whereDate('period_start', '2026-12-01')
            ->first() ?? new AdmissionTarget([
                'employee_id' => $mobilizer->id,
                'center_id' => $center->id,
                'target_type' => AdmissionTargetType::Monthly->value,
                'period_start' => '2026-12-01',
            ]);
        $target->fill([
            'scheme_id' => $scheme->id,
            'assigned_by_user_id' => $users['manager']->id,
            'period_end' => '2026-12-31',
            'target_count' => 12,
        ]);
        $target->save();

        $this->expense($center, $scheme, $mobilizer, $users['employee'], 'PLAY-REVIEW-DRAFT', ExpenseClaimStatus::Draft, ExpensePaymentStatus::Unpaid, '120.00', false);
        $this->expense($center, $scheme, $mobilizer, $users['employee'], 'PLAY-REVIEW-MANAGER', ExpenseClaimStatus::PendingCenterManager, ExpensePaymentStatus::Unpaid, '340.00', true);
        $this->expense($center, $scheme, $trainer, $users['manager'], 'PLAY-REVIEW-COORDINATOR', ExpenseClaimStatus::PendingCenterCoordinator, ExpensePaymentStatus::Unpaid, '560.00', true);
        $directorClaim = $this->expense($center, $scheme, $trainer, $users['manager'], 'PLAY-REVIEW-DIRECTOR', ExpenseClaimStatus::PendingDirector, ExpensePaymentStatus::Unpaid, '890.00', true);
        $this->approval($directorClaim, 2, $users['coordinator'], 'Fictional coordinator approval.');
        $this->payableExpenses($center, $scheme, $users, $mobilizer, $trainer);
        $paid = $this->expense($center, $scheme, $mobilizer, $users['employee'], 'PLAY-REVIEW-PAID', ExpenseClaimStatus::Approved, ExpensePaymentStatus::Paid, '500.00', true);
        $this->approval($paid, 1, $users['manager'], 'Fictional manager approval.');
        $this->approval($paid, 2, $users['coordinator'], 'Fictional coordinator approval.');
        $this->approval($paid, 3, $users['director'], 'Fictional director approval.');
        ExpensePayment::query()->updateOrCreate(
            ['expense_claim_id' => $paid->id],
            [
                'center_id' => $center->id,
                'amount' => '500.00',
                'payment_mode' => 'demo_reference',
                'reference_number' => 'DEMO-UTR-0001',
                'paid_on' => '2026-11-28',
                'paid_at' => '2026-11-28 15:00:00',
                'remarks' => 'Fictional payment record. No bank was contacted.',
                'paid_by_user_id' => $users['finance']->id,
                'paid_by_name' => $users['finance']->name,
            ],
        );

        $this->payroll($center, $users, $mobilizer, $trainer, $former);

        AppNotification::query()->updateOrCreate(
            ['dedupe_key' => 'play-review:welcome:employee'],
            [
                'user_id' => $users['employee']->id,
                'type' => 'play_review',
                'title' => 'Demo center ready',
                'body' => 'This sample notification belongs to the SkillNexus Demo Training Center.',
                'data' => ['type' => 'play_review', 'route' => '/notifications'],
            ],
        );
    }

    private function attendance(
        Employee $employee,
        string $date,
        string $status,
        ?string $in,
        ?string $out,
        string $approval,
    ): void {
        $attendance = Attendance::query()
            ->where('employee_id', $employee->id)
            ->whereDate('attendance_date', $date)
            ->first() ?? new Attendance([
                'employee_id' => $employee->id,
                'attendance_date' => $date,
            ]);
        $attendance->fill([
            'punch_in_time' => $in,
            'punch_out_time' => $out,
            'attendance_status' => $status,
            'working_hours' => $out === null ? null : '08:30',
            'punch_in_location' => 'SkillNexus Demo Training Hall',
            'punch_out_location' => $out === null ? null : 'SkillNexus Demo Training Hall',
            'punch_in_latitude' => 19.8762000,
            'punch_in_longitude' => 75.3433000,
            'approval_status' => $approval,
            'total_working_minutes' => $out === null ? null : 510,
        ]);
        $attendance->save();
    }

    private function admission(
        Center $center,
        Scheme $scheme,
        Employee $employee,
        User $creator,
        string $name,
        AdmissionStatus $status,
        int $step,
        ?string $submittedAt,
    ): Admission {
        return Admission::query()->updateOrCreate(
            ['center_id' => $center->id, 'full_name' => $name],
            [
                'scheme_id' => $scheme->id,
                'employee_id' => $employee->id,
                'created_by_user_id' => $creator->id,
                'first_name' => explode(' ', $name)[0],
                'last_name' => explode(' ', $name)[1] ?? 'Demo',
                'gender' => 'Other',
                'state' => 'Maharashtra',
                'village' => 'Demo Village',
                'status' => $status->value,
                'current_step' => $step,
                'submitted_at' => $submittedAt,
            ],
        );
    }

    private function document(Admission $admission): void
    {
        $path = 'play-review/demo-supporting-note.txt';
        Storage::disk('local')->put($path, 'Fictional supporting note for the SkillNexus Play review admission. No real document was copied.');

        $document = AdmissionDocument::query()->firstOrNew([
            'admission_id' => $admission->id,
            'document_type' => AdmissionDocumentType::Other->value,
        ]);
        if (! $document->exists) {
            $document->storage_key = (string) Str::uuid();
        }
        $document->fill([
            'disk' => 'local',
            'path' => $path,
            'original_name' => 'demo-supporting-note.txt',
            'mime_type' => 'text/plain',
            'size' => strlen((string) Storage::disk('local')->get($path)),
        ]);
        $document->save();
    }

    private function task(
        Center $center,
        User $assignee,
        Employee $employee,
        User $assigner,
        string $title,
        TaskStatus $status,
        TaskPriority $priority,
        ?string $completedAt,
    ): void {
        Task::query()->updateOrCreate(
            ['center_id' => $center->id, 'title' => $title],
            [
                'assignee_user_id' => $assignee->id,
                'assignee_employee_id' => $employee->id,
                'assigned_by_user_id' => $assigner->id,
                'description' => 'Fictional task for the Google Play review center.',
                'assigned_date' => '2026-12-01',
                'due_date' => '2026-12-20',
                'priority' => $priority->value,
                'status' => $status->value,
                'completed_at' => $completedAt,
            ],
        );
    }

    /**
     * @param  array<string, User>  $users
     */
    private function payableExpenses(Center $center, Scheme $scheme, array $users, Employee $mobilizer, Employee $trainer): void
    {
        $samples = [
            ['PLAY-REVIEW-FINANCE-1', $mobilizer, $users['employee'], '180.00', ExpenseType::Food, 'Fictional tea and snacks for a demo training batch.', [1, 2, 3]],
            ['PLAY-REVIEW-FINANCE-2', $mobilizer, $users['employee'], '275.00', ExpenseType::Travelling, 'Fictional bus fare for a demo field visit.', [1, 2, 3]],
            ['PLAY-REVIEW-FINANCE-3', $trainer, $users['manager'], '430.00', ExpenseType::Hotel, 'Fictional one-night stay during a demo camp.', [2, 3]],
        ];
        $approvers = [
            1 => [$users['manager'], 'Fictional center manager approval.'],
            2 => [$users['coordinator'], 'Fictional coordinator approval.'],
            3 => [$users['director'], 'Fictional director approval.'],
        ];

        foreach ($samples as [$number, $employee, $creator, $amount, $type, $description, $levels]) {
            $claim = $this->expense(
                $center,
                $scheme,
                $employee,
                $creator,
                $number,
                ExpenseClaimStatus::Approved,
                ExpensePaymentStatus::Unpaid,
                $amount,
                true,
                $type,
                $description,
                3,
            );
            foreach ($levels as $level) {
                [$approver, $remarks] = $approvers[$level];
                $this->approval($claim, $level, $approver, $remarks);
            }
            ExpensePayment::query()
                ->where('expense_claim_id', $claim->id)
                ->where('center_id', $center->id)
                ->delete();
        }
    }

    private function approval(ExpenseClaim $claim, int $level, User $user, string $remarks): void
    {
        ExpenseApproval::query()->updateOrCreate(
            ['expense_claim_id' => $claim->id, 'level' => $level],
            [
                'action' => 'approved',
                'user_id' => $user->id,
                'approver_name' => $user->name,
                'role' => $user->role,
                'remarks' => $remarks,
            ],
        );
    }

    private function expense(
        Center $center,
        Scheme $scheme,
        Employee $employee,
        User $creator,
        string $number,
        ExpenseClaimStatus $status,
        ExpensePaymentStatus $payment,
        string $amount,
        bool $withFile,
        ExpenseType $type = ExpenseType::Food,
        string $description = 'Fictional meal during a demo field visit.',
        ?int $currentLevel = null,
    ): ExpenseClaim {
        $existing = ExpenseClaim::query()->where('claim_number', $number)->first();
        if ($existing instanceof ExpenseClaim && (int) $existing->center_id !== (int) $center->id) {
            throw new RuntimeException('Expense '.$number.' belongs to another center. The review setup will not change it.');
        }

        $claim = ExpenseClaim::query()->updateOrCreate(
            ['claim_number' => $number],
            [
                'employee_id' => $employee->id,
                'center_id' => $center->id,
                'scheme_id' => $scheme->id,
                'created_by_user_id' => $creator->id,
                'status' => $status->value,
                'payment_status' => $payment->value,
                'payment_type' => ExpensePaymentType::Reimbursement->value,
                'wallet_settlement_status' => 'not_applicable',
                'current_level' => $currentLevel ?? $status->level(),
                'blocked_level' => null,
                'designated_approver_id' => null,
                'total_amount' => $amount,
                'content_revision' => 0,
                'submitted_at' => $status === ExpenseClaimStatus::Draft ? null : '2026-12-05 09:00:00',
                'final_approved_at' => $status === ExpenseClaimStatus::Approved ? '2026-11-27 12:00:00' : null,
            ],
        );

        $item = ExpenseItem::query()->updateOrCreate(
            ['expense_claim_id' => $claim->id, 'sort_order' => 0],
            [
                'expense_date' => '2026-12-04',
                'type' => $type->value,
                'amount' => $amount,
                'description' => $description,
            ],
        );

        if ($withFile) {
            $path = 'play-review/'.$number.'.txt';
            Storage::disk('local')->put($path, 'Fictional supporting note for '.$number.'. No receipt was copied.');
            $item->update([
                'receipt_disk' => 'local',
                'receipt_path' => $path,
                'receipt_original_name' => $number.'.txt',
                'receipt_mime' => 'text/plain',
            ]);
            ExpenseItemAttachment::query()->updateOrCreate(
                ['expense_item_id' => $item->id, 'path' => $path],
                [
                    'disk' => 'local',
                    'original_name' => $number.'.txt',
                    'mime' => 'text/plain',
                    'size' => strlen((string) Storage::disk('local')->get($path)),
                    'sort_order' => 0,
                    'uploaded_by' => $creator->id,
                ],
            );
        }

        return $claim;
    }

    /**
     * @param  array<string, User>  $users
     */
    private function payroll(Center $center, array $users, Employee $mobilizer, Employee $trainer, Employee $former): void
    {
        $setting = CenterPayrollSetting::query()
            ->where('center_id', $center->id)
            ->whereDate('effective_from', '2026-01-01')
            ->first() ?? new CenterPayrollSetting([
                'center_id' => $center->id,
                'effective_from' => '2026-01-01',
            ]);
        $setting->fill([
            'structure_method' => 'simple',
            'calculation_method' => 'actual_calendar_days',
            'weekly_off_days' => [0],
            'employer_name' => 'SkillNexus Demo Training Center',
            'employer_address' => 'Fictional Training Campus',
            'notes' => 'Sample payroll settings. No statutory filing is produced.',
            'created_by' => $users['manager']->id,
        ]);
        $setting->save();

        foreach ([$mobilizer, $trainer, $former] as $employee) {
            $structure = EmployeeSalaryStructure::query()
                ->where('employee_id', $employee->id)
                ->whereDate('effective_from', '2026-01-01')
                ->first() ?? new EmployeeSalaryStructure([
                    'employee_id' => $employee->id,
                    'effective_from' => '2026-01-01',
                ]);
            $structure->fill([
                'center_id' => $center->id,
                'structure_method' => 'simple',
                'monthly_gross' => $employee->salary,
                'components' => [],
                'statutory_lines' => [],
                'revision_reason' => 'Fictional opening salary',
                'created_by' => $users['manager']->id,
            ]);
            $structure->save();
            EmployeeBankDetail::query()->updateOrCreate(
                ['employee_id' => $employee->id, 'account_number' => '0000'.$employee->mobile],
                [
                    'account_holder_name' => $employee->full_name,
                    'bank_name' => 'Demo Cooperative Bank',
                    'ifsc_code' => 'DEMO0000001',
                    'branch_name' => 'Demo Branch',
                    'is_current' => true,
                    'created_by' => $users['finance']->id,
                ],
            );
        }

        $holiday = CenterHoliday::query()
            ->where('center_id', $center->id)
            ->whereDate('holiday_date', '2026-12-25')
            ->first() ?? new CenterHoliday([
                'center_id' => $center->id,
                'holiday_date' => '2026-12-25',
            ]);
        $holiday->fill([
            'name' => 'Demo Foundation Day',
            'is_paid' => true,
            'is_active' => true,
            'created_by' => $users['manager']->id,
        ]);
        $holiday->save();

        $paid = $this->run($center, $users['manager'], 2026, 11, PayrollRun::PAID, $trainer, '18000.00', 'paid', '18000.00');
        $this->run($center, $users['director'], 2026, 12, PayrollRun::PENDING_DIRECTOR, $mobilizer, '16000.00', 'unpaid', '0.00');
        $this->run($center, $users['coordinator'], 2026, 10, PayrollRun::RETURNED, $former, '15000.00', 'unpaid', '0.00');

        $line = $paid->lines()->where('employee_id', $trainer->id)->first();
        if ($line instanceof PayrollEmployeeLine) {
            PayrollPayment::query()->updateOrCreate(
                ['idempotency_key' => 'PLAY-REVIEW-SALARY-2026-11'],
                [
                    'payroll_employee_line_id' => $line->id,
                    'center_id' => $center->id,
                    'kind' => 'salary',
                    'amount' => '18000.00',
                    'payment_date' => '2026-12-02',
                    'payment_mode' => 'demo_reference',
                    'reference_number' => 'DEMO-SAL-2026-11',
                    'remarks' => 'Fictional salary payment. No bank was contacted.',
                    'recorded_by' => $users['finance']->id,
                ],
            );
        }
    }

    private function run(
        Center $center,
        User $actor,
        int $year,
        int $month,
        string $status,
        Employee $employee,
        string $net,
        string $paymentStatus,
        string $paidAmount,
    ): PayrollRun {
        $run = PayrollRun::query()->updateOrCreate(
            ['center_id' => $center->id, 'year' => $year, 'month' => $month],
            [
                'status' => $status,
                'structure_method' => 'simple',
                'calendar_days' => 30,
                'settings_snapshot' => ['employer_name' => self::CENTER_NAME, 'source' => 'play_review'],
                'totals' => ['net_payable' => $net],
                'submitted_by' => $actor->id,
                'submitted_at' => sprintf('%04d-%02d-28 10:00:00', $year, $month),
            ],
        );

        PayrollEmployeeLine::query()->updateOrCreate(
            ['payroll_run_id' => $run->id, 'employee_id' => $employee->id],
            [
                'employee_code' => $employee->employee_code,
                'employee_name' => $employee->full_name,
                'designation' => $employee->designation,
                'snapshot' => ['source' => 'play_review'],
                'monthly_gross' => $employee->salary,
                'earned_salary' => $net,
                'net_payable' => $net,
                'payment_status' => $paymentStatus,
                'paid_amount' => $paidAmount,
                'slip_number' => sprintf('PLAY-%04d-%02d-%d', $year, $month, $employee->id),
            ],
        );

        return $run;
    }
}
