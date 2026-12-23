<?php

namespace App\Http\Controllers;

use App\Exports\PayrollArrayExport;
use App\Models\PayrollEmployeeLine;
use App\Models\User;
use App\Services\Payroll\PayrollAccess;
use App\Services\Payroll\PayrollException;
use App\Services\Payroll\PayrollMonitorService;
use App\Services\Payroll\PayrollService;
use App\Support\Money;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\Response;

class PayrollMonitorController extends Controller
{
    public function __construct(
        private readonly PayrollMonitorService $monitor,
        private readonly PayrollAccess $access,
        private readonly PayrollService $payroll,
    ) {}

    public function slipView(Request $request, PayrollEmployeeLine $line): Response
    {
        $actor = $this->actor($request);
        abort_unless($this->access->canViewLine($actor, $line), 403);

        return response()->view('payroll.slip', $this->slipData($line) + [
            'printable' => true,
        ]);
    }

    public function ledgerPdf(Request $request): Response
    {
        $report = $this->ledger($request);
        $pdf = Pdf::loadView('payroll.ledger', $report + [
            'generatedAt' => now()->toDateTimeString(),
        ])->setPaper('a4', 'landscape');

        return $pdf->download('employee-salary-ledger.pdf');
    }

    public function ledgerExcel(Request $request): Response
    {
        $report = $this->ledger($request);
        $rows = [$report['columns']];
        foreach ($report['rows'] as $row) {
            $rows[] = $row;
        }
        foreach ($report['totals'] as $label => $value) {
            $rows[] = [$label, $value];
        }

        return Excel::download(new PayrollArrayExport($rows, 'Salary Ledger'), 'employee-salary-ledger.xlsx');
    }

    /**
     * @return array<string, mixed>
     */
    private function slipData(PayrollEmployeeLine $line): array
    {
        $line->load('run.center', 'employee', 'payments');
        $payment = $line->payments->firstWhere('kind', 'salary');
        $snapshot = $line->snapshot ?? [];
        $gross = number_format((float) $line->earned_salary + (float) $line->incentive + (float) $line->bonus + (float) ($snapshot['additional_earnings'] ?? 0), 2, '.', '');
        $deductions = number_format((float) $line->attendance_deduction + (float) $line->statutory_deduction + (float) $line->advance_recovery + (float) $line->other_deductions, 2, '.', '');
        $branding = $line->run->settings_snapshot ?? [];
        $approved = in_array($line->run->status, [\App\Models\PayrollRun::APPROVED, \App\Models\PayrollRun::PARTIALLY_PAID, \App\Models\PayrollRun::PAID], true);
        $status = (string) $line->payment_status;
        $statusLabel = $approved
            ? app(PayrollMonitorService::class)->paymentStatusLabel($status)
            : 'Draft preview';

        return [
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
            'statusLabel' => $statusLabel,
            'statusClass' => $approved ? $status : 'draft',
            'draft' => ! $approved,
            'runStatus' => $line->run->statusLabel(),
            'gross' => $gross,
            'deductions' => $deductions,
            'pending' => Money::sub((string) $line->net_payable, (string) $line->paid_amount),
            'paymentDate' => $payment?->payment_date?->toDateString(),
            'reference' => $payment?->reference_number,
        ];
    }

    /**
     * @return array{title: string, columns: list<string>, rows: list<list<string>>, totals: array<string, string>}
     */
    private function ledger(Request $request): array
    {
        $actor = $this->actor($request);
        try {
            return $this->monitor->ledgerExport($actor, [
                'employee_id' => $request->query('employee_id'),
                'month' => $request->query('month'),
                'year' => $request->query('year'),
                'financial_year' => $request->query('financial_year'),
                'center_id' => $request->query('center_id'),
                'project_id' => $request->query('project_id'),
            ]);
        } catch (PayrollException $exception) {
            abort(422, $exception->getMessage());
        }
    }

    private function actor(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User && $this->access->canOpen($user) && ! $user->isEmployeeUser(), 403);

        return $user;
    }
}
