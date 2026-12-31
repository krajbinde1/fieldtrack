<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Finance\CenterFinancialReportService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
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

        $excludeFundInterest = $request->boolean('exclude_fund_interest');
        if ($excludeFundInterest && $report === 'interest_ledger') {
            $report = 'ledger';
        }
        if (in_array($report, ['ledger', 'asset', 'operating', 'interest_ledger'], true)) {
            $ledger = $this->reports->ledger($user, [
                'center_id' => $centerId,
                'period' => $period,
                'from' => $from,
                'to' => $to,
                'exclude_fund_interest' => $excludeFundInterest,
                'expense_type' => $report === 'asset' ? 'asset' : ($report === 'operating' ? 'operating' : ($report === 'interest_ledger' ? 'interest' : 'all')),
                'payment_status' => $request->query('payment_status'),
                'category' => $request->query('category'),
                'search' => $request->query('search'),
                'sort' => $request->query('sort'),
                'date_basis' => $request->query('date_basis'),
                'page' => 1,
                'per_page' => 10000,
            ]);
            $rows = [];
            foreach ($ledger['all_rows'] as $row) {
                $rows[] = [
                    $row['expense_id'],
                    $row['expense_date'] ?? '—',
                    $row['title'],
                    $row['expense_type'],
                    $row['category'],
                    $row['party'],
                    $row['original_amount'],
                    $row['paid_amount'],
                    $row['outstanding_amount'],
                    $row['payment_date'] ?? '—',
                    $row['payment_mode'] ?? '—',
                    $row['reference'] ?? '—',
                    $row['payment_status'],
                ];
            }
            $payload = [
                'title' => 'Expense Ledger',
                'columns' => ['Expense ID', 'Expense Date', 'Particulars', 'Type', 'Category', 'Vendor / Employee', 'Original Amount', 'Paid Amount', 'Outstanding', 'Payment Date', 'Payment Mode', 'Reference', 'Payment Status'],
                'rows' => $rows,
                'totals' => ['', '', '', '', '', 'Total', $ledger['breakdown']['recognized_expenses'], $ledger['breakdown']['paid_amount'], '', '', '', '', ''],
                'summary' => [
                    'as_of' => $ledger['as_of'],
                    'total_original_expenses' => $this->reports->inr($ledger['breakdown']['recognized_expenses']),
                    'paid_amount' => $this->reports->inr($ledger['breakdown']['paid_amount']),
                    'total_accrued_interest' => $excludeFundInterest ? null : $this->reports->inr($ledger['breakdown']['accrued_interest']),
                    'total_expenses_including_interest' => $excludeFundInterest
                        ? $this->reports->inr($ledger['breakdown']['total_expenses'])
                        : $this->reports->inr($ledger['breakdown']['total_expenses']),
                    'exclude_fund_interest' => $excludeFundInterest,
                ],
                'as_of' => $ledger['as_of'],
            ];
            $pdf = Pdf::loadView('expenses.financial-report', $payload + ['generatedAt' => now('Asia/Kolkata')->toDateTimeString()])->setPaper('a4', 'landscape');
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
                    'total_accrued_interest' => '₹0.00',
                    'total_expenses_including_interest' => $this->reports->inr($paid['total_paid_expenses']),
                ],
            ];
            $pdf = Pdf::loadView('expenses.financial-report', $payload + ['generatedAt' => now('Asia/Kolkata')->toDateTimeString()])->setPaper('a4', 'landscape');
        } elseif ($report === 'budget' || $report === 'ledger_budget') {
            $board = $this->reports->board($user, $centerId, $period, $from, $to);
            $payload = app(\App\Services\Budget\CenterBudgetReportService::class)->report($user, array_filter([
                'center_id' => $board['selected_center_id'],
                'from' => $board['from'],
                'to' => $board['to'],
            ]));
            $pdf = Pdf::loadView('budget.financial-report', $payload + ['generatedAt' => now('Asia/Kolkata')->toDateTimeString()])->setPaper('a4', 'landscape');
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
}
