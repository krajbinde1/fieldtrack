<?php

namespace App\Http\Controllers;

use App\Exports\PayrollArrayExport;
use App\Models\User;
use App\Services\Budget\CenterBudgetAccess;
use App\Services\Budget\CenterBudgetReportService;
use App\Services\Budget\CenterBudgetService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\Response;

class CenterBudgetReportController extends Controller
{
    public function __construct(
        private readonly CenterBudgetReportService $reports,
        private readonly CenterBudgetService $budgets,
        private readonly CenterBudgetAccess $access,
    ) {}

    public function pdf(Request $request): Response
    {
        $report = $this->report($request);
        $pdf = Pdf::loadView('budget.financial-report', $report + [
            'generatedAt' => now('Asia/Kolkata')->toDateTimeString(),
        ])->setPaper('a4', 'landscape');

        return $pdf->download('center-budget-report.pdf');
    }

    public function excel(Request $request): Response
    {
        $report = $this->report($request);
        $rows = [
            ['Center Budget & Fund Management'],
            ['From', $report['from'] ?? ''],
            ['To', $report['to'] ?? ''],
            [],
            ['Center', 'Opening Budget', 'Company Fund Credits', 'Income Received', 'Paid Expenses', 'Reserved Budget', 'Withdrawals', 'Closing Available Budget', 'Outstanding Principal', 'Interest Accrued Period', 'Outstanding Accrued Interest'],
        ];
        foreach ($report['rows'] as $row) {
            $rows[] = [
                $row['center_name'],
                $row['opening_budget'],
                $row['company_fund_credits'],
                $row['income_received'],
                $row['paid_expenses'],
                $row['reserved_budget'],
                $row['withdrawals'],
                $row['closing_available_budget'],
                $row['outstanding_principal'],
                $row['interest_accrued_period'],
                $row['outstanding_accrued_interest'],
            ];
        }
        $totals = $report['totals'];
        $rows[] = [
            'Total',
            $totals['opening_budget'],
            $totals['company_fund_credits'],
            $totals['income_received'],
            $totals['paid_expenses'],
            $totals['reserved_budget'],
            $totals['withdrawals'],
            $totals['closing_available_budget'],
            $totals['outstanding_principal'],
            $totals['interest_accrued_period'],
            $totals['outstanding_accrued_interest'],
        ];
        $rows[] = [];
        $rows[] = ['Fund Credit Reference', 'Date', 'UTR', 'Mode', 'Amount'];
        foreach ($report['credits'] ?? [] as $credit) {
            $rows[] = [
                $credit['reference'],
                $credit['credited_on'],
                $credit['utr_display'] ?? '-',
                $credit['payment_mode'] ?? '',
                $credit['amount'],
            ];
        }

        return Excel::download(new PayrollArrayExport($rows, 'Center Budget'), 'center-budget-report.xlsx');
    }

    public function ledgerExcel(Request $request): Response
    {
        $user = $this->actor($request);
        $centerId = $request->integer('center_id');
        abort_unless($centerId > 0, 422, 'Select a center.');
        if ($request->query('transaction_type') === 'expense_payment' && ! $request->boolean('unified')) {
            $ledger = $this->budgets->ledger(
                $user,
                $centerId,
                $request->query('from'),
                $request->query('to'),
                $request->query('transaction_type'),
                $request->query('reference'),
                $request->query('review_status'),
            );
            $rows = [['Date', 'Particulars', 'Reference', 'Debit', 'Credit', 'Running Balance']];
            foreach ($ledger['entries'] as $entry) {
                $rows[] = [
                    $entry['date'],
                    $entry['description'],
                    $entry['reference'],
                    $entry['debit'],
                    $entry['credit'],
                    $entry['running_balance'],
                ];
            }

            return Excel::download(new PayrollArrayExport($rows, 'Budget Ledger'), 'center-budget-ledger.xlsx');
        }

        $ledger = $this->unifiedLedger($request, $user, $centerId);
        $rows = [
            ['Budget Ledger'],
            ['Fund Received', $ledger['period_totals']['fund_received'] ?? '0.00'],
            ['Income Received', $ledger['period_totals']['income_received'] ?? '0.00'],
            ['Interest Returned', $ledger['period_totals']['interest_returned'] ?? '0.00'],
            ['Principal Returned', $ledger['period_totals']['principal_returned'] ?? '0.00'],
            ['Available Budget', $ledger['current']['available_budget'] ?? '0.00'],
            ['Balance Outstanding', $ledger['current']['balance_outstanding'] ?? '0.00'],
            ['Current Monthly Interest Rate', $ledger['current']['monthly_rate'] ?? ''],
            ['Total Monthly Interest', $ledger['current']['current_monthly_interest'] ?? '0.00'],
            ['Total Principal Outstanding', $ledger['current']['outstanding_company_principal'] ?? '0.00'],
            ['Total Interest Outstanding', $ledger['current']['outstanding_accrued_interest'] ?? '0.00'],
            [],
            ['Transaction Date', 'Particulars', 'Fund Reference', 'Transaction Reference', 'Debit', 'Credit', 'Principal Outstanding', 'Monthly Interest', 'Interest Outstanding', 'Fund Status', 'Acknowledgement Status'],
        ];
        foreach ($ledger['entries'] as $entry) {
            $rows[] = [
                $entry['date'],
                $entry['description'],
                $entry['fund_reference'] ?? '',
                $entry['transaction_reference'] ?? $entry['reference'] ?? '',
                $entry['debit'],
                $entry['credit'],
                $entry['principal_outstanding'] ?? '',
                $entry['monthly_interest'] ?? '',
                $entry['interest_outstanding'] ?? '',
                (($entry['transaction_type'] ?? '') === 'company_fund_credit') ? ($entry['fund_status'] ?? '') : '',
                $entry['review_status_label'] ?? '',
            ];
        }

        return Excel::download(new PayrollArrayExport($rows, 'Budget Ledger'), 'center-budget-ledger.xlsx');
    }

    public function ledgerPdf(Request $request): Response
    {
        $user = $this->actor($request);
        $centerId = $request->integer('center_id');
        abort_unless($centerId > 0, 422, 'Select a center.');
        if ($request->query('transaction_type') === 'expense_payment' && ! $request->boolean('unified')) {
            $ledger = $this->budgets->ledger(
                $user,
                $centerId,
                $request->query('from'),
                $request->query('to'),
                $request->query('transaction_type'),
                $request->query('reference'),
                $request->query('review_status'),
            );
            $pdf = Pdf::loadView('budget.ledger-report', [
                'entries' => $ledger['entries'],
                'summary' => $ledger['summary'],
                'generatedAt' => now('Asia/Kolkata')->toDateTimeString(),
            ])->setPaper('a4', 'landscape');

            return $pdf->download('center-budget-ledger.pdf');
        }

        $ledger = $this->unifiedLedger($request, $user, $centerId);
        $pdf = Pdf::loadView('budget.unified-ledger-report', [
            'entries' => $ledger['entries'],
            'periodTotals' => $ledger['period_totals'],
            'current' => $ledger['current'],
            'filters' => $ledger['filters'],
            'generatedAt' => now('Asia/Kolkata')->toDateTimeString(),
        ])->setPaper('a4', 'landscape');

        return $pdf->download('center-budget-ledger.pdf');
    }

    /**
     * @return array<string, mixed>
     */
    private function unifiedLedger(Request $request, User $user, int $centerId): array
    {
        return $this->budgets->unifiedLedger($user, $centerId, [
            'from' => $request->query('from'),
            'to' => $request->query('to'),
            'transaction_type' => $request->query('transaction_type'),
            'fund_reference' => $request->query('fund_reference') ?: $request->query('reference'),
            'fund_status' => $request->query('fund_status'),
            'review_status' => $request->query('review_status'),
        ]);
    }

    public function interestPdf(Request $request): Response
    {
        $user = $this->actor($request);
        $centerId = $request->integer('center_id');
        abort_unless($centerId > 0, 422, 'Select a center.');
        $statement = $this->budgets->interestStatement(
            $user,
            $centerId,
            $request->query('to') ?: $request->query('as_of'),
            $request->query('from'),
        );
        $pdf = Pdf::loadView('budget.interest-report', [
            'summary' => $statement['summary'],
            'lots' => $statement['lots'],
            'history' => $statement['history'] ?? [],
            'generatedAt' => now('Asia/Kolkata')->toDateTimeString(),
        ])->setPaper('a4', 'landscape');

        return $pdf->download('center-budget-interest.pdf');
    }

    /**
     * @return array<string, mixed>
     */
    private function report(Request $request): array
    {
        return $this->reports->report($this->actor($request), $request->all());
    }

    private function actor(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User && $this->access->canView($user), 403);

        return $user;
    }
}
