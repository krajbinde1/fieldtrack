<?php

namespace App\Http\Controllers;

use App\Exports\PayrollArrayExport;
use App\Models\User;
use App\Services\Finance\CenterFinancialReportService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\Response;

class CenterFinancialReportsPdfController extends Controller
{
    public function __construct(private readonly CenterFinancialReportService $reports) {}

    public function pdf(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User && $this->reports->canView($user), 403);
        $report = (string) $request->query('report', 'overview');
        $centerId = $request->integer('center_id') ?: null;
        $period = $request->query('period');
        $from = $request->query('from');
        $to = $request->query('to');

        $excludeFundInterest = true;
        if ($report === 'interest_ledger') {
            $report = 'ledger';
        }
        if (in_array($report, ['ledger', 'asset', 'operating', 'interest_ledger'], true)) {
            $document = $this->reports->expenseLedgerDocument($user, $this->ledgerFilters($request, $report, $centerId, $period, $from, $to));
            $document['title'] = 'EXPENSES LEDGER REPORT';
            $pdf = Pdf::loadView('expenses.expense-ledger-report', $document)->setPaper('a4', 'landscape');
        } elseif (in_array($report, ['paid', 'paid_asset', 'paid_operating'], true)) {
            $classification = $report === 'paid_asset' ? 'asset' : ($report === 'paid_operating' ? 'operating' : null);
            $paid = $this->reports->paidBreakdown($user, $centerId, $period, $from, $to);
            $transactions = $classification === null
                ? array_merge(
                    $this->reports->paidTransactions($user, $centerId, 'asset', $period, $from, $to),
                    $this->reports->paidTransactions($user, $centerId, 'operating', $period, $from, $to),
                )
                : $this->reports->paidTransactions($user, $centerId, $classification, $period, $from, $to);
            $rows = [];
            foreach ($transactions as $row) {
                $rows[] = [$row['title'], $row['claim_number'], $row['classification'], $row['party'], $row['paid_on'] ?? '—', $row['paid_amount'], $row['payment_mode'], $row['reference']];
            }
            $payload = [
                'title' => 'Paid Expenses',
                'columns' => ['Expense Title', 'Expense ID', 'Category', 'Vendor / Employee', 'Payment Date', 'Actual Paid Amount', 'Payment Mode', 'Transaction Reference'],
                'rows' => $rows,
                'totals' => ['', '', '', '', 'Total', $paid['total_paid_expenses'], '', ''],
                'summary' => [
                    'as_of' => $paid['as_of'],
                    'paid_amount' => $this->reports->inr($paid['total_paid_expenses']),
                    'total_original_expenses' => $this->reports->inr($paid['total_paid_expenses']),
                    'total_accrued_interest' => null,
                    'total_expenses_including_interest' => $this->reports->inr($paid['total_paid_expenses']),
                    'exclude_fund_interest' => true,
                ],
            ];
            $pdf = Pdf::loadView('expenses.financial-report', $payload + ['generatedAt' => now('Asia/Kolkata')->toDateTimeString()])->setPaper('a4', 'landscape');
        } elseif ($report === 'budget' || $report === 'ledger_budget') {
            $board = $this->reports->board($user, $centerId, $period, $from, $to);
            $selectedCenterId = (int) ($board['selected_center_id'] ?? 0);
            if ($selectedCenterId > 0) {
                $ledger = app(\App\Services\Budget\CenterBudgetService::class)->unifiedLedger($user, $selectedCenterId, [
                    'from' => $from ?: $board['from'],
                    'to' => $to ?: $board['to'],
                    'transaction_type' => $request->query('transaction_type'),
                    'fund_reference' => $request->query('fund_reference') ?: $request->query('reference'),
                    'fund_status' => $request->query('fund_status'),
                    'review_status' => $request->query('review_status'),
                ]);
                $pdf = Pdf::loadView(
                    'budget.unified-ledger-report',
                    app(\App\Services\Budget\UnifiedBudgetLedgerService::class)->pdfDocument($selectedCenterId, $ledger),
                )->setPaper('a4', 'landscape');
            } else {
                $payload = app(\App\Services\Budget\CenterBudgetReportService::class)->report($user, array_filter([
                    'center_id' => $board['selected_center_id'],
                    'from' => $board['from'],
                    'to' => $board['to'],
                ]));
                $pdf = Pdf::loadView('budget.financial-report', $payload + ['generatedAt' => now('Asia/Kolkata')->toDateTimeString()])->setPaper('a4', 'landscape');
            }
        } elseif ($report === 'interest') {
            $board = $this->reports->board($user, $centerId, $period, $from, $to);
            $rows = [];
            if ($board['selected_center_id']) {
                $statement = app(\App\Services\Budget\CenterBudgetService::class)->interestStatement(
                    $user,
                    (int) $board['selected_center_id'],
                    $board['to'] ?: $board['as_of'],
                    $board['from'],
                );
                foreach ($statement['principal_ledger'] as $row) {
                    $rows[] = [
                        $row['fund_credit_date'] ?? $row['principal_repayment_date'] ?? '—',
                        $row['transaction_type'] ?? '—',
                        $row['fund_credit_amount'] ?? '0.00',
                        $row['principal_repayment_amount'] ?? '0.00',
                        $row['outstanding_principal'] ?? '0.00',
                        ($row['interest_rate'] ?? '2.00').'%',
                        $row['accrued_interest'] ?? '0.00',
                    ];
                }
            }
            if ($rows === []) {
                $summary = $board['summary'];
                $rows = [
                    ['—', 'Outstanding Company Fund', '0.00', '0.00', $summary['outstanding_company_fund'], ($summary['monthly_rate'] ?? '2.00').'%', $summary['total_accrued_interest']],
                    ['—', 'Monthly Interest', '0.00', '0.00', $summary['outstanding_company_fund'], ($summary['monthly_rate'] ?? '2.00').'%', $summary['monthly_interest']],
                ];
            }
            $payload = [
                'title' => 'Interest Statement',
                'columns' => ['Date', 'Type', 'Credit', 'Repayment', 'Outstanding Company Fund', 'Rate', 'Accrued Interest'],
                'rows' => $rows,
                'totals' => [],
                'summary' => ['from' => $board['from'], 'to' => $board['to']],
            ];
            $pdf = Pdf::loadView('finance.center-financial-report', $payload + ['generatedAt' => now('Asia/Kolkata')->toDateTimeString()])->setPaper('a4', 'landscape');
        } else {
            $payload = $this->reports->overviewPdf($user, $centerId, $period, $from, $to);
            $pdf = Pdf::loadView('finance.center-financial-report', $payload + ['generatedAt' => now('Asia/Kolkata')->toDateTimeString()])->setPaper('a4', 'portrait');
        }

        $filename = 'financial-report-'.$report.'.pdf';
        if ($request->boolean('download')) {
            return $pdf->download($filename);
        }

        return $pdf->stream($filename);
    }

    public function excel(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User && $this->reports->canView($user), 403);
        $report = (string) $request->query('report', 'ledger');
        if ($report === 'interest_ledger') {
            $report = 'ledger';
        }
        $document = $this->reports->expenseLedgerDocument($user, $this->ledgerFilters(
            $request,
            $report,
            $request->integer('center_id') ?: null,
            $request->query('period'),
            $request->query('from'),
            $request->query('to'),
        ));
        $rows = [
            [$document['title']],
            ['Organization Name', $document['organization_name']],
            ['Center Name', $document['center_name']],
            ['Financial Year', $document['financial_year']],
            ['Report Period', $document['period_label']],
            ['Generated Date', $document['generated_at']],
            [],
            ['Asset Expenses', $document['summary']['asset_expenses'], 'Operating Expenses', $document['summary']['operating_expenses'], 'Total Expenses', $document['summary']['total_expenses']],
            [],
            $document['columns'],
        ];
        foreach ($document['rows'] as $row) {
            $rows[] = [
                $row['payment_reference'],
                $row['expense_date'],
                $row['particulars'],
                $row['expense_type'],
                $row['category'],
                $row['vendor'],
                $row['amount'],
                $row['payment_date'],
                $row['payment_mode'],
                $row['payment_status'],
            ];
        }
        $rows[] = ['Grand Total', '', '', '', '', '', $document['grand_total'], '', '', ''];

        return Excel::download(new PayrollArrayExport($rows, 'Expense Ledger'), 'expense-ledger.xlsx');
    }

    /**
     * @return array<string, mixed>
     */
    private function ledgerFilters(Request $request, string $report, ?int $centerId, mixed $period, mixed $from, mixed $to): array
    {
        return [
            'center_id' => $centerId,
            'period' => $period,
            'from' => $from,
            'to' => $to,
            'exclude_fund_interest' => true,
            'expense_type' => $report === 'asset' ? 'asset' : ($report === 'operating' ? 'operating' : 'all'),
            'payment_status' => $request->query('payment_status'),
            'category' => $request->query('category'),
            'search' => $request->query('search'),
            'sort' => $request->query('sort'),
            'date_basis' => $request->query('date_basis'),
            'expense_id' => $request->query('expense_id'),
            'reference' => $request->query('reference'),
            'party' => $request->query('party'),
            'payment_mode' => $request->query('payment_mode'),
        ];
    }
}
