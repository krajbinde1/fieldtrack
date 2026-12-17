<?php

namespace App\Http\Controllers\Api;

use App\Exports\PayrollArrayExport;
use App\Http\Controllers\Controller;
use App\Models\AttendanceCorrectionRequest;
use App\Models\Center;
use App\Models\CenterHoliday;
use App\Models\Employee;
use App\Models\EmployeeSalaryStructure;
use App\Models\FinalSettlement;
use App\Models\PayrollEmployeeLine;
use App\Models\PayrollRun;
use App\Models\SalaryAdvanceRequest;
use App\Models\User;
use App\Services\Payroll\PayrollAccess;
use App\Services\Payroll\PayrollException;
use App\Services\Payroll\PayrollService;
use App\Support\AttendanceCalendar;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\Response;

class PayrollController extends Controller
{
    public function __construct(
        private readonly PayrollService $payroll,
        private readonly PayrollAccess $access,
    ) {}

    public function dashboard(Request $request): JsonResponse
    {
        $actor = $this->actor($request);

        return $this->ok($this->payroll->dashboard(
            $actor,
            (int) $request->query('year', AttendanceCalendar::today()->year),
            (int) $request->query('month', AttendanceCalendar::today()->month),
        ));
    }

    public function saveSettings(Request $request): JsonResponse
    {
        return $this->call(fn () => $this->payroll->saveSettings($this->actor($request), $request->all()));
    }

    public function saveSalary(Request $request, Employee $employee): JsonResponse
    {
        return $this->call(fn () => $this->payroll->saveSalary($this->actor($request), $employee, $request->all()));
    }

    public function salary(Request $request, Employee $employee): JsonResponse
    {
        $actor = $this->actor($request);
        $this->access->assertCenter($actor, (int) $employee->center_id);
        $this->access->assertOwnEmployee($actor, $employee);

        return $this->ok(EmployeeSalaryStructure::query()->where('employee_id', $employee->id)->orderByDesc('effective_from')->get());
    }

    public function saveBank(Request $request, Employee $employee): JsonResponse
    {
        return $this->call(fn () => $this->payroll->saveBank($this->actor($request), $employee, $request->all()));
    }

    public function bank(Request $request, Employee $employee): JsonResponse
    {
        return $this->call(fn () => $this->payroll->bankPayload($this->actor($request), $employee));
    }

    public function saveHoliday(Request $request): JsonResponse
    {
        return $this->call(fn () => $this->payroll->saveHoliday($this->actor($request), $request->all()));
    }

    public function holidays(Request $request): JsonResponse
    {
        $actor = $this->actor($request);
        $centerId = (int) $request->query('center_id');
        $this->access->assertCenter($actor, $centerId);

        return $this->ok(CenterHoliday::query()->where('center_id', $centerId)->orderBy('holiday_date')->get());
    }

    public function attendanceDay(Request $request): JsonResponse
    {
        return $this->call(fn () => $this->payroll->attendanceDay(
            $this->actor($request),
            (int) $request->query('employee_id'),
            (string) $request->query('attendance_date'),
        ));
    }

    public function submitCorrection(Request $request): JsonResponse
    {
        return $this->call(function () use ($request) {
            $data = $request->all();
            if ($request->hasFile('evidence')) {
                $data['evidence_path'] = $this->payroll->storePrivateFile($request->file('evidence'), 'payroll/corrections');
            }

            return $this->payroll->submitCorrection($this->actor($request), $data);
        });
    }

    public function corrections(Request $request): JsonResponse
    {
        $actor = $this->actor($request);
        $ids = $this->access->centerIds($actor) ?? Center::query()->pluck('id')->all();
        $query = AttendanceCorrectionRequest::query()->with('employee:id,full_name')->whereIn('center_id', $ids)->latest('id');
        if ($actor->isEmployeeUser()) {
            $query->where('employee_id', $actor->employee_id);
        }

        return $this->ok($query->limit(100)->get());
    }

    public function decideCorrection(Request $request, AttendanceCorrectionRequest $correction): JsonResponse
    {
        return $this->call(fn () => $this->payroll->decideCorrection(
            $this->actor($request),
            $correction,
            (string) $request->input('decision'),
            $request->input('reason'),
        ));
    }

    public function generate(Request $request): JsonResponse
    {
        return $this->call(fn () => $this->payroll->generate(
            $this->actor($request),
            (int) $request->input('center_id'),
            (int) $request->input('year'),
            (int) $request->input('month'),
        )->load('lines'));
    }

    public function runs(Request $request): JsonResponse
    {
        $actor = $this->actor($request);
        abort_if($actor->isEmployeeUser(), 403);
        $ids = $this->access->centerIds($actor);
        $query = PayrollRun::query()->with('center:id,name')->latest('id');
        if ($ids !== null) {
            $query->whereIn('center_id', $ids);
        }

        return $this->ok($query->limit(24)->get());
    }

    public function showRun(Request $request, PayrollRun $run): JsonResponse
    {
        $actor = $this->actor($request);
        $this->access->assertCenter($actor, (int) $run->center_id);
        if ($actor->isEmployeeUser()) {
            abort(403);
        }

        return $this->ok($run->load('lines'));
    }

    public function adjust(Request $request, PayrollEmployeeLine $line): JsonResponse
    {
        return $this->call(fn () => $this->payroll->updateAdjustment($this->actor($request), $line, $request->all()));
    }

    public function submitRun(Request $request, PayrollRun $run): JsonResponse
    {
        return $this->call(fn () => $this->payroll->submitRun($this->actor($request), $run));
    }

    public function decideRun(Request $request, PayrollRun $run): JsonResponse
    {
        return $this->call(fn () => $this->payroll->decideRun(
            $this->actor($request),
            $run,
            (string) $request->input('decision'),
            $request->input('reason'),
        ));
    }

    public function slips(Request $request): JsonResponse
    {
        return $this->ok($this->payroll->ownSlips($this->actor($request)));
    }

    public function slipPdf(Request $request, PayrollEmployeeLine $line): Response
    {
        $actor = $this->actor($request);
        if (! $this->access->canViewLine($actor, $line)) {
            abort(403);
        }

        return $this->slipResponse($line);
    }

    public function sheetPdf(Request $request, PayrollRun $run): Response
    {
        $actor = $this->actor($request);
        $this->access->assertCenter($actor, (int) $run->center_id);
        abort_if($actor->isEmployeeUser(), 403);

        return $this->sheetResponse($run);
    }

    public function sheetExcel(Request $request, PayrollRun $run): Response
    {
        $actor = $this->actor($request);
        $this->access->assertCenter($actor, (int) $run->center_id);
        abort_if($actor->isEmployeeUser(), 403);
        $rows = [['Code', 'Name', 'Designation', 'Monthly', 'Payable days', 'Attendance deduction', 'Earned', 'Additional', 'Statutory', 'Advance', 'Other', 'Net', 'Payment']];
        foreach ($run->lines as $line) {
            $rows[] = [$line->employee_code, $line->employee_name, $line->designation, $line->monthly_gross, $line->snapshot['payable_days'] ?? '', $line->attendance_deduction, $line->earned_salary, $line->additional_earnings, $line->statutory_deduction, $line->advance_recovery, $line->other_deductions, $line->net_payable, $line->payment_status];
        }

        return Excel::download(new PayrollArrayExport($rows, 'Salary Sheet'), 'salary-sheet-'.$run->id.'.xlsx');
    }

    public function bankExcel(Request $request, PayrollRun $run): Response
    {
        $actor = $this->actor($request);
        abort_unless($actor->isFinanceTeam(), 403);
        $this->access->assertCenter($actor, (int) $run->center_id);
        abort_unless(in_array($run->status, [PayrollRun::APPROVED, PayrollRun::PARTIALLY_PAID, PayrollRun::PAID], true), 422, 'Bank export is available after director approval.');
        $run->load('lines.employee.bankDetails');
        $rows = [['Employee Code', 'Employee Name', 'Account Holder Name', 'Bank Name', 'Account Number', 'IFSC Code', 'Approved Net Payable Salary', 'Payment Reference / Remarks']];
        foreach ($run->lines as $line) {
            if (! in_array($line->payment_status, ['unpaid', 'partial'], true)) {
                continue;
            }
            $bank = $line->employee?->bankDetails()->where('is_current', true)->first();
            if ($bank === null || ! preg_match('/^[A-Z]{4}0[A-Z0-9]{6}$/', $bank->ifsc_code)) {
                abort(422, 'Missing or invalid bank details for '.$line->employee_name.'.');
            }
            $rows[] = [$line->employee_code, $line->employee_name, $bank->account_holder_name, $bank->bank_name, $bank->account_number, $bank->ifsc_code, $line->net_payable, 'Salary '.$run->month.'/'.$run->year];
        }
        $this->payroll->recordBankExport($actor, $run);

        return Excel::download(new PayrollArrayExport($rows, 'Bank Payment'), 'bank-payment-'.$run->id.'.xlsx');
    }

    public function pay(Request $request, PayrollEmployeeLine $line): JsonResponse
    {
        return $this->call(fn () => $this->payroll->payLine($this->actor($request), $line, $request->all()));
    }

    public function payBulk(Request $request, PayrollRun $run): JsonResponse
    {
        return $this->call(fn () => $this->payroll->payBulk($this->actor($request), $run, $request->all()));
    }

    public function payAdvance(Request $request, SalaryAdvanceRequest $advance): JsonResponse
    {
        return $this->call(fn () => $this->payroll->payAdvance($this->actor($request), $advance, $request->all()));
    }

    public function paySettlement(Request $request, FinalSettlement $settlement): JsonResponse
    {
        return $this->call(fn () => $this->payroll->paySettlement($this->actor($request), $settlement, $request->all()));
    }

    public function requestAdvance(Request $request): JsonResponse
    {
        return $this->call(fn () => $this->payroll->requestAdvance($this->actor($request), $request->all()));
    }

    public function advances(Request $request): JsonResponse
    {
        $actor = $this->actor($request);
        $query = SalaryAdvanceRequest::query()->latest('id');
        if ($actor->isEmployeeUser()) {
            $query->where('employee_id', $actor->employee_id);
        } else {
            $ids = $this->access->centerIds($actor);
            if ($ids !== null) {
                $query->whereIn('center_id', $ids);
            }
        }

        return $this->ok($query->limit(100)->get());
    }

    public function decideAdvance(Request $request, SalaryAdvanceRequest $advance): JsonResponse
    {
        return $this->call(fn () => $this->payroll->decideAdvance($this->actor($request), $advance, (string) $request->input('decision'), $request->all()));
    }

    public function ledger(Request $request): JsonResponse
    {
        $actor = $this->actor($request);
        $employeeId = $actor->isEmployeeUser() ? (int) $actor->employee_id : (int) $request->query('employee_id');
        $employee = Employee::query()->findOrFail($employeeId);
        $this->access->assertCenter($actor, (int) $employee->center_id);
        $this->access->assertOwnEmployee($actor, $employee);

        return $this->ok([
            'outstanding' => $this->payroll->advanceOutstanding($employeeId),
            'rows' => $this->payroll->ledgerRows($employeeId),
        ]);
    }

    public function startSettlement(Request $request): JsonResponse
    {
        return $this->call(fn () => $this->payroll->startSettlement($this->actor($request), $request->all()));
    }

    public function settlements(Request $request): JsonResponse
    {
        $actor = $this->actor($request);
        $query = FinalSettlement::query()->latest('id');
        if ($actor->isEmployeeUser()) {
            $query->where('employee_id', $actor->employee_id);
        } else {
            $ids = $this->access->centerIds($actor);
            if ($ids !== null) {
                $query->whereIn('center_id', $ids);
            }
        }

        return $this->ok($query->limit(100)->get());
    }

    public function decideSettlement(Request $request, FinalSettlement $settlement): JsonResponse
    {
        return $this->call(fn () => $this->payroll->decideSettlement($this->actor($request), $settlement, (string) $request->input('decision'), $request->input('reason')));
    }

    private function actor(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User && $this->access->canOpen($user), 403);

        return $user;
    }

    private function call(callable $callback): JsonResponse
    {
        try {
            return $this->ok($callback());
        } catch (PayrollException $exception) {
            return response()->json(['success' => false, 'message' => $exception->getMessage()], 422);
        }
    }

    private function ok(mixed $data): JsonResponse
    {
        return response()->json(['success' => true, 'data' => $data]);
    }

    private function slipResponse(PayrollEmployeeLine $line): Response
    {
        $line->load('run.center', 'employee', 'payments');
        $payment = $line->payments->firstWhere('kind', 'salary');
        $snapshot = $line->snapshot;
        $gross = number_format((float) $line->earned_salary + (float) $line->incentive + (float) $line->bonus + (float) ($snapshot['additional_earnings'] ?? 0), 2, '.', '');
        $deductions = number_format((float) $line->attendance_deduction + (float) $line->statutory_deduction + (float) $line->advance_recovery + (float) $line->other_deductions, 2, '.', '');
        $branding = $line->run->settings_snapshot ?? [];
        $approved = in_array($line->run->status, [PayrollRun::APPROVED, PayrollRun::PARTIALLY_PAID, PayrollRun::PAID], true);
        $pdf = Pdf::loadView('payroll.slip', [
            'line' => $line,
            'snapshot' => $snapshot,
            'employer' => $branding['employer_name'] ?? '',
            'address' => $branding['employer_address'] ?? '',
            'contact' => $branding['employer_contact'] ?? '',
            'registration' => $branding['employer_registration'] ?? '',
            'logo' => $this->payroll->logoDataUri($branding['logo_path'] ?? null),
            'center' => $line->run->center?->name,
            'month' => $line->run->month.'/'.$line->run->year,
            'slip' => $line->slip_number,
            'joining' => $line->employee?->joining_date?->toDateString(),
            'statusLabel' => $approved ? ($line->payment_status === 'paid' ? 'Paid' : 'Approved, not paid') : 'Draft preview',
            'draft' => ! $approved,
            'gross' => $gross,
            'deductions' => $deductions,
            'paymentDate' => $payment?->payment_date?->toDateString(),
            'reference' => $payment ? substr((string) $payment->reference_number, -4) : null,
        ]);

        return $pdf->download($line->slip_number.'.pdf');
    }

    private function sheetResponse(PayrollRun $run): Response
    {
        $run->load('center', 'lines');
        $pdf = Pdf::loadView('payroll.sheet', [
            'employer' => $run->settings_snapshot['employer_name'] ?? '',
            'center' => $run->center?->name,
            'period' => $run->month.'/'.$run->year,
            'statusLabel' => str_replace('_', ' ', $run->status),
            'draft' => $run->status === PayrollRun::DRAFT,
            'generatedAt' => now()->toDateTimeString(),
            'rows' => $run->lines,
            'net' => $run->totals['net_payable'] ?? '',
        ])->setPaper('a4', 'landscape');

        return $pdf->download('salary-sheet-'.$run->id.'.pdf');
    }
}
