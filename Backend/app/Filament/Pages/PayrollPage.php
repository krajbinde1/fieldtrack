<?php

namespace App\Filament\Pages;

use App\Filament\Pages\Concerns\HasPayrollCenterEmployees;
use App\Models\AttendanceCorrectionRequest;
use App\Models\Center;
use App\Models\CenterHoliday;
use App\Models\CenterPayrollSetting;
use App\Models\Employee;
use App\Models\EmployeeSalaryStructure;
use App\Models\FinalSettlement;
use App\Models\PayrollAuditLog;
use App\Models\PayrollEmployeeLine;
use App\Models\PayrollPayment;
use App\Models\PayrollPaymentBatch;
use App\Models\PayrollRun;
use App\Models\SalaryAdvanceRequest;
use App\Models\User;
use App\Services\Payroll\PayrollAccess;
use App\Services\Payroll\PayrollCalculator;
use App\Services\Payroll\PayrollException;
use App\Services\Payroll\PayrollService;
use App\Support\AttendanceCalendar;
use App\Support\Money;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Livewire\WithFileUploads;

class PayrollPage extends Page
{
    use HasPayrollCenterEmployees;
    use WithFileUploads;

    protected static ?string $slug = 'payroll';

    protected static ?string $navigationLabel = 'Payroll';

    protected static ?string $title = 'Payroll Management';

    protected static ?int $navigationSort = 1;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected string $view = 'filament.pages.payroll';

    public string $section = 'dashboard';

    public int $month;

    public int $year;

    public $centerId = null;

    public $employeeId = null;

    public ?string $notice = null;

    public ?string $error = null;

    public string $employerName = '';

    public string $employerAddress = '';

    public string $employerContact = '';

    public string $employerRegistration = '';

    public $employerLogo = null;

    public string $structureMethod = 'simple';

    public string $weeklyOff = '0';

    public string $effectiveFrom = '';

    public string $statutoryName = '';

    public string $statutoryEmployee = '0';

    public string $statutoryEmployer = '0';

    public string $monthlyGross = '';

    public string $basic = '';

    public string $hra = '';

    public string $specialAllowance = '';

    public string $conveyance = '';

    public string $otherAllowances = '';

    public string $revisionReason = '';

    public string $salaryEffective = '';

    public string $accountHolder = '';

    public string $bankName = '';

    public string $accountNumber = '';

    public string $confirmAccountNumber = '';

    public string $ifsc = '';

    public string $branch = '';

    public string $holidayName = '';

    public string $holidayDate = '';

    public bool $holidayPaid = true;

    public $correctionEmployeeId = null;

    public string $correctionDate = '';

    public string $correctionStatus = 'Present';

    public string $correctionIn = '';

    public string $correctionOut = '';

    public string $correctionReason = '';

    public string $paymentMode = 'neft';

    public string $paymentReference = '';

    public string $paymentDate = '';

    public string $advanceAmount = '';

    public string $advanceReason = '';

    public string $advanceMethod = 'full';

    public string $advanceStart = '';

    public string $settlementDate = '';

    public string $settlementReason = '';

    /** @var list<int|string> */
    public array $selectedLineIds = [];

    /** @var array<int|string, string> */
    public array $lineReferences = [];

    public string $batchReference = '';

    public $paymentProof = null;

    public string $reopenReason = '';

    public $reversalPaymentId = null;

    public string $reversalReason = '';

    public $reversalEvidence = null;

    public function mount(): void
    {
        $today = AttendanceCalendar::today();
        $this->month = (int) request('month', $today->month);
        $this->year = (int) request('year', $today->year);
        $this->centerId = request()->filled('center') ? (int) request('center') : null;
        $this->employeeId = request()->filled('employee') ? (int) request('employee') : null;
        $user = auth()->user();
        $this->section = (string) request('section', $user instanceof User && $user->isFinanceTeam() ? 'payments' : 'dashboard');
        $this->effectiveFrom = $today->startOfMonth()->toDateString();
        $this->salaryEffective = $today->toDateString();
        $this->paymentDate = $today->toDateString();
        $this->advanceStart = $today->startOfMonth()->toDateString();
        $this->settlementDate = $today->toDateString();
    }

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && app(PayrollAccess::class)->canOpen($user) && ! $user->isEmployeeUser();
    }

    public static function shouldRegisterNavigation(): bool
    {
        return static::canAccess();
    }

    public static function getNavigationGroup(): ?string
    {
        $user = auth()->user();

        return $user instanceof User && $user->isFinanceTeam() ? null : 'Payroll Management';
    }

    /**
     * @return list<array{id: string, label: string}>
     */
    public function sections(): array
    {
        $user = auth()->user();
        if (! $user instanceof User) {
            return [];
        }
        $items = [
            ['id' => 'dashboard', 'label' => 'Payroll Dashboard', 'show' => ! $user->isFinanceTeam()],
            ['id' => 'settings', 'label' => 'Payroll Settings', 'show' => $user->isAdminOrDirector()],
            ['id' => 'salary', 'label' => 'Employee Salary', 'show' => $user->isAdminOrDirector()],
            ['id' => 'bank', 'label' => 'Bank Details', 'show' => $user->isAdminOrDirector() || $user->isFinanceTeam()],
            ['id' => 'holidays', 'label' => 'Holiday Calendar', 'show' => $user->isAdminOrDirector() || $user->isCenterCoordinator() || $user->isCenterManager()],
            ['id' => 'corrections', 'label' => 'Attendance Correction', 'show' => ! $user->isFinanceTeam()],
            ['id' => 'generate', 'label' => 'Generate Monthly Payroll', 'show' => $user->isCenterManager() || $user->isAdmin()],
            ['id' => 'approvals', 'label' => 'Salary Approvals', 'show' => $user->isCenterCoordinator() || $user->isDirector() || $user->isAdmin()],
            ['id' => 'payments', 'label' => 'Salary Payments', 'show' => $user->isFinanceTeam() || $user->isAdmin() || $user->isDirector()],
            ['id' => 'bulk', 'label' => 'Bulk Salary Payment', 'show' => $user->isFinanceTeam()],
            ['id' => 'reopen', 'label' => 'Reopen Payroll', 'show' => $user->isDirector()],
            ['id' => 'reversals', 'label' => 'Financial Reversal', 'show' => $user->isFinanceTeam() || $user->isDirector()],
            ['id' => 'advances', 'label' => 'Salary Advance', 'show' => true],
            ['id' => 'ledger', 'label' => 'Advance Ledger', 'show' => ! $user->isEmployeeUser()],
            ['id' => 'settlements', 'label' => 'Full & Final Settlement', 'show' => true],
            ['id' => 'history', 'label' => 'Payroll History', 'show' => ! $user->isFinanceTeam()],
            ['id' => 'reports', 'label' => 'Payroll Reports', 'show' => true],
        ];

        return array_values(array_filter($items, fn (array $item): bool => $item['show']));
    }

    public function open(string $section): void
    {
        $this->section = $section;
        $this->notice = null;
        $this->error = null;
    }

    public function saveSettings(): void
    {
        $this->run(function (User $user): void {
            app(PayrollService::class)->saveSettings($user, [
                'center_id' => $this->centerId,
                'structure_method' => $this->structureMethod,
                'weekly_off_days' => array_map('intval', explode(',', $this->weeklyOff)),
                'effective_from' => $this->effectiveFrom,
                'employer_name' => $this->employerName,
                'employer_address' => $this->employerAddress,
                'employer_contact' => $this->employerContact,
                'employer_registration' => $this->employerRegistration,
                'logo' => $this->employerLogo,
                'statutory_lines' => $this->statutoryName === '' ? [] : [[
                    'name' => $this->statutoryName,
                    'employee_monthly' => $this->statutoryEmployee,
                    'employer_monthly' => $this->statutoryEmployer,
                ]],
            ]);
            $this->employerLogo = null;
        }, 'Payroll settings saved. Approved payroll is unchanged.');
    }

    public function saveSalary(): void
    {
        $this->run(function (User $user): void {
            $employee = Employee::query()->findOrFail($this->employeeId);
            app(PayrollService::class)->saveSalary($user, $employee, [
                'center_id' => $this->centerId,
                'monthly_gross' => $this->monthlyGross,
                'effective_from' => $this->salaryEffective,
                'revision_reason' => $this->revisionReason,
                'components' => [
                    'basic' => $this->basic,
                    'hra' => $this->hra,
                    'special_allowance' => $this->specialAllowance,
                    'conveyance' => $this->conveyance,
                    'other_allowances' => $this->otherAllowances,
                ],
                'statutory_lines' => $this->statutoryName === '' ? [] : [[
                    'name' => $this->statutoryName,
                    'employee_monthly' => $this->statutoryEmployee,
                    'employer_monthly' => $this->statutoryEmployer,
                ]],
            ]);
        }, 'Salary configuration saved.');
    }

    public function saveBank(): void
    {
        $this->run(function (User $user): void {
            $employee = Employee::query()->findOrFail($this->employeeId);
            app(PayrollService::class)->saveBank($user, $employee, [
                'center_id' => $this->centerId,
                'account_holder_name' => $this->accountHolder,
                'bank_name' => $this->bankName,
                'account_number' => $this->accountNumber,
                'confirm_account_number' => $this->confirmAccountNumber,
                'ifsc_code' => $this->ifsc,
                'branch_name' => $this->branch,
            ]);
            $this->accountNumber = '';
            $this->confirmAccountNumber = '';
        }, 'Bank details saved.');
    }

    public function saveHoliday(): void
    {
        $this->run(function (User $user): void {
            app(PayrollService::class)->saveHoliday($user, [
                'center_id' => $this->centerId,
                'name' => $this->holidayName,
                'holiday_date' => $this->holidayDate,
                'is_paid' => $this->holidayPaid,
            ]);
        }, 'Holiday saved.');
    }

    public function generate(): void
    {
        $this->run(function (User $user): void {
            app(PayrollService::class)->generate($user, (int) $this->centerId, $this->year, $this->month);
        }, 'Draft payroll calculated.');
    }

    public function submitRun(int $runId): void
    {
        $this->run(fn (User $user) => app(PayrollService::class)->submitRun($user, PayrollRun::query()->findOrFail($runId)), 'Payroll submitted for verification.');
    }

    public function decideRun(int $runId, string $decision): void
    {
        $this->run(fn (User $user) => app(PayrollService::class)->decideRun($user, PayrollRun::query()->findOrFail($runId), $decision, $this->revisionReason), 'Payroll decision recorded.');
    }

    public function submitCorrection(): void
    {
        $this->run(function (User $user): void {
            app(PayrollService::class)->submitCorrection($user, [
                'center_id' => $this->centerId,
                'employee_id' => $this->correctionEmployeeId,
                'attendance_date' => $this->correctionDate,
                'requested_status' => $this->correctionStatus,
                'requested_punch_in' => $this->correctionIn,
                'requested_punch_out' => $this->correctionOut,
                'reason' => $this->correctionReason,
            ]);
        }, 'Attendance correction submitted.');
    }

    public function decideCorrection(int $id, string $decision): void
    {
        $this->run(fn (User $user) => app(PayrollService::class)->decideCorrection($user, AttendanceCorrectionRequest::query()->findOrFail($id), $decision, $this->revisionReason), 'Correction decision recorded.');
    }

    public function selectAllPayable(): void
    {
        $run = $this->payableRun();
        $this->selectedLineIds = $run === null ? [] : $run->lines
            ->filter(fn (PayrollEmployeeLine $line): bool => in_array($line->payment_status, ['unpaid', 'partial'], true))
            ->pluck('id')
            ->map(fn ($id): string => (string) $id)
            ->all();
    }

    public function clearPayableSelection(): void
    {
        $this->selectedLineIds = [];
    }

    public function payBulkSelected(): void
    {
        $this->run(function (User $user): void {
            $run = $this->payableRun();
            if (! $run instanceof PayrollRun) {
                throw new PayrollException('Select a center and month with director-approved unpaid salary.');
            }
            $proof = app(PayrollService::class)->storePrivateFile($this->paymentProof, 'payroll/payments');
            app(PayrollService::class)->payBulk($user, $run, [
                'line_ids' => array_values(array_unique(array_map('intval', $this->selectedLineIds))),
                'payment_date' => $this->paymentDate,
                'payment_mode' => $this->paymentMode,
                'batch_reference' => $this->batchReference,
                'references' => $this->lineReferences,
                'proof_path' => $proof,
                'remarks' => 'Bulk salary payment recorded. No bank transfer was sent.',
            ]);
            $this->selectedLineIds = [];
            $this->lineReferences = [];
            $this->batchReference = '';
            $this->paymentProof = null;
        }, 'Bulk salary payment recorded. No bank transfer was sent.');
    }

    public function reopenRun(int $runId): void
    {
        $this->run(fn (User $user) => app(PayrollService::class)->reopen($user, PayrollRun::query()->findOrFail($runId), $this->reopenReason), 'Approved payroll was reopened as a draft. Recalculate it and send it through coordinator and director approval again.');
    }

    public function requestReversal(): void
    {
        $this->run(function (User $user): void {
            $evidence = app(PayrollService::class)->storePrivateFile($this->reversalEvidence, 'payroll/reversals');
            app(PayrollService::class)->requestReversal($user, [
                'payment_id' => $this->reversalPaymentId,
                'reason' => $this->reversalReason,
                'evidence_path' => $evidence,
            ]);
            $this->reversalReason = '';
            $this->reversalEvidence = null;
        }, 'Reversal requested. A director must authorize it before finance can record it.');
    }

    public function authorizeReversal(int $requestId): void
    {
        $this->run(fn (User $user) => app(PayrollService::class)->authorizeReversal($user, ['request_id' => $requestId]), 'Reversal authorized. Finance can now record it. The original payment was not deleted.');
    }

    public function executeReversal(int $authorizationId): void
    {
        $this->run(fn (User $user) => app(PayrollService::class)->executeReversal($user, PayrollAuditLog::query()->findOrFail($authorizationId)), 'Reversal recorded. The original payment remains in the history.');
    }

    public function payLine(int $lineId): void
    {
        $this->run(function (User $user) use ($lineId): void {
            $line = PayrollEmployeeLine::query()->findOrFail($lineId);
            app(PayrollService::class)->payLine($user, $line, [
                'payment_mode' => $this->paymentMode,
                'reference_number' => $this->paymentReference,
                'payment_date' => $this->paymentDate,
                'amount' => $line->net_payable,
            ]);
        }, 'Salary payment recorded. The center wallet was not changed.');
    }

    public function decideAdvance(int $id, string $decision): void
    {
        $this->run(fn (User $user) => app(PayrollService::class)->decideAdvance($user, SalaryAdvanceRequest::query()->findOrFail($id), $decision, [
            'reason' => $this->revisionReason,
            'approved_amount' => $this->advanceAmount !== '' ? $this->advanceAmount : null,
        ]), 'Advance decision recorded.');
    }

    public function payAdvance(int $id): void
    {
        $this->run(fn (User $user) => app(PayrollService::class)->payAdvance($user, SalaryAdvanceRequest::query()->findOrFail($id), [
            'payment_mode' => $this->paymentMode,
            'reference_number' => $this->paymentReference,
            'payment_date' => $this->paymentDate,
        ]), 'Advance payment recorded. The center wallet was not changed.');
    }

    public function startSettlement(): void
    {
        $this->run(fn (User $user) => app(PayrollService::class)->startSettlement($user, [
            'center_id' => $this->centerId,
            'employee_id' => $this->employeeId,
            'last_working_date' => $this->settlementDate,
            'exit_reason' => $this->settlementReason,
        ]), 'Settlement started. Gratuity, leave encashment, and notice recovery stay at zero until an authorized amount is entered.');
    }

    public function decideSettlement(int $id, string $decision): void
    {
        $this->run(fn (User $user) => app(PayrollService::class)->decideSettlement($user, FinalSettlement::query()->findOrFail($id), $decision, $this->revisionReason), 'Settlement decision recorded.');
    }

    public function paySettlement(int $id): void
    {
        $this->run(fn (User $user) => app(PayrollService::class)->paySettlement($user, FinalSettlement::query()->findOrFail($id), [
            'payment_mode' => $this->paymentMode,
            'reference_number' => $this->paymentReference,
            'payment_date' => $this->paymentDate,
        ]), 'Settlement payment recorded. The center wallet was not changed.');
    }

    /**
     * @return array<string, mixed>
     */
    public function summary(): array
    {
        $user = auth()->user();
        if (! $user instanceof User) {
            return [];
        }

        return app(PayrollService::class)->dashboard($user, $this->year, $this->month);
    }

    /**
     * @return Collection<int, Center>
     */
    public function centers()
    {
        $user = auth()->user();
        if (! $user instanceof User) {
            return collect();
        }
        $ids = app(PayrollAccess::class)->centerIds($user);

        return Center::query()->when($ids !== null, fn ($query) => $query->whereIn('id', $ids))->orderBy('name')->get();
    }

    /**
     * @return Collection<int, Employee>
     */
    public function employees()
    {
        if ($this->employeeSelectDisabled()) {
            return collect();
        }
        $user = auth()->user();
        if (! $user instanceof User) {
            return collect();
        }

        return app(PayrollAccess::class)->employeesForCenter($user, (int) $this->centerId);
    }

    public function employeeSelectPlaceholder(): string
    {
        if ($this->employeeSelectDisabled()) {
            return 'Select center first';
        }
        if ($this->employees()->isEmpty()) {
            return 'No employees found';
        }

        return 'Select';
    }

    /**
     * @return Collection<int, PayrollRun>
     */
    public function runs()
    {
        $centers = $this->centers()->pluck('id');

        return PayrollRun::query()->with('center', 'lines')->whereIn('center_id', $centers)->latest('id')->limit(24)->get();
    }

    public function statutoryNote(): string
    {
        return PayrollCalculator::STATUTORY_NOTE;
    }

    /**
     * @return Collection<int, CenterPayrollSetting>
     */
    public function settingHistory()
    {
        if ($this->centerId === null) {
            return collect();
        }

        return CenterPayrollSetting::query()->where('center_id', $this->centerId)->orderByDesc('effective_from')->get();
    }

    /**
     * @return Collection<int, EmployeeSalaryStructure>
     */
    public function salaryHistory()
    {
        if ($this->employeeId === null) {
            return collect();
        }

        return EmployeeSalaryStructure::query()->where('employee_id', $this->employeeId)->orderByDesc('effective_from')->get();
    }

    /**
     * @return Collection<int, CenterHoliday>
     */
    public function holidayRows()
    {
        if ($this->centerId === null) {
            return collect();
        }

        return CenterHoliday::query()->where('center_id', $this->centerId)->orderByDesc('holiday_date')->get();
    }

    /**
     * @return Collection<int, AttendanceCorrectionRequest>
     */
    public function correctionRows()
    {
        return AttendanceCorrectionRequest::query()->with('employee')->whereIn('center_id', $this->centers()->pluck('id'))->latest('id')->limit(50)->get();
    }

    /**
     * @return Collection<int, SalaryAdvanceRequest>
     */
    public function advanceRows()
    {
        return SalaryAdvanceRequest::query()->with('employee')->whereIn('center_id', $this->centers()->pluck('id'))->latest('id')->limit(50)->get();
    }

    /**
     * @return Collection<int, FinalSettlement>
     */
    public function settlementRows()
    {
        return FinalSettlement::query()->with('employee')->whereIn('center_id', $this->centers()->pluck('id'))->latest('id')->limit(50)->get();
    }

    /**
     * @return Collection<int, PayrollAuditLog>
     */
    public function auditRows()
    {
        return PayrollAuditLog::query()->whereIn('center_id', $this->centers()->pluck('id'))->latest('id')->limit(40)->get();
    }

    public function payableRun(): ?PayrollRun
    {
        if ($this->centerId === null || $this->centerId === '') {
            return null;
        }

        return PayrollRun::query()
            ->with(['center', 'lines'])
            ->where('center_id', $this->centerId)
            ->where('year', $this->year)
            ->where('month', $this->month)
            ->whereIn('status', [PayrollRun::APPROVED, PayrollRun::PARTIALLY_PAID])
            ->first();
    }

    public function selectedAmount(): string
    {
        $run = $this->payableRun();
        if (! $run instanceof PayrollRun) {
            return '0.00';
        }
        $ids = array_map('intval', $this->selectedLineIds);
        $minor = 0;
        foreach ($run->lines as $line) {
            if (in_array((int) $line->id, $ids, true) && in_array($line->payment_status, ['unpaid', 'partial'], true)) {
                $minor += Money::minor(Money::sub($line->net_payable, $line->paid_amount));
            }
        }

        return Money::fromMinor($minor);
    }

    public function paymentBatches()
    {
        return PayrollPaymentBatch::query()
            ->with('payments.line')
            ->whereIn('center_id', $this->centers()->pluck('id'))
            ->latest('id')
            ->limit(20)
            ->get();
    }

    public function reopenableRuns()
    {
        return PayrollRun::query()
            ->with('center')
            ->whereIn('center_id', $this->centers()->pluck('id'))
            ->where('status', PayrollRun::APPROVED)
            ->whereDoesntHave('lines', fn ($query) => $query->where('paid_amount', '>', 0))
            ->latest('id')
            ->limit(20)
            ->get();
    }

    public function reopenHistory()
    {
        return PayrollAuditLog::query()
            ->where('action', 'payroll_reopened')
            ->whereIn('center_id', $this->centers()->pluck('id'))
            ->latest('id')
            ->limit(20)
            ->get();
    }

    public function reversiblePayments()
    {
        return PayrollPayment::query()
            ->with('line')
            ->whereIn('kind', ['salary', 'advance'])
            ->whereIn('center_id', $this->centers()->pluck('id'))
            ->latest('id')
            ->limit(40)
            ->get();
    }

    public function reversalRows()
    {
        return PayrollAuditLog::query()
            ->whereIn('action', ['reversal_requested', 'reversal_authorized', 'reversal_executed'])
            ->whereIn('center_id', $this->centers()->pluck('id'))
            ->latest('id')
            ->limit(40)
            ->get();
    }

    private function run(callable $callback, string $success): void
    {
        $this->notice = null;
        $this->error = null;
        $user = auth()->user();
        if (! $user instanceof User) {
            $this->error = 'You are not signed in.';

            return;
        }

        try {
            $callback($user);
            $this->notice = $success;
        } catch (PayrollException $exception) {
            $this->error = $exception->getMessage();
        }
    }
}
