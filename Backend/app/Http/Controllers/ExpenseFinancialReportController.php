<?php

namespace App\Http\Controllers;

use App\Exports\PayrollArrayExport;
use App\Models\User;
use App\Services\Expenses\ExpenseFinancialReportService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\Response;

class ExpenseFinancialReportController extends Controller
{
    public function __construct(private readonly ExpenseFinancialReportService $reports) {}

    public function pdf(Request $request): Response
    {
        $report = $this->build($request);
        $user = $request->user();
        $pdf = Pdf::loadView('expenses.financial-report', $report + [
            'generatedAt' => now()->toDateTimeString(),
            'summary' => $user instanceof User
                ? $this->reports->summary($user, (string) $request->query('report', 'item_wise'), $this->filters($request))
                : [],
        ])->setPaper('a4', 'landscape');

        return $pdf->download(\Illuminate\Support\Str::slug($report['title']).'.pdf');
    }

    public function excel(Request $request): Response
    {
        $report = $this->build($request);
        $user = $request->user();
        $summary = $user instanceof User
            ? $this->reports->summary($user, (string) $request->query('report', 'item_wise'), $this->filters($request))
            : [];
        $rows = [
            ['Calculation as-of date', $summary['as_of'] ?? ($report['as_of'] ?? '')],
            ['Total Original Expenses', $summary['total_original_expenses'] ?? $summary['total_expenses'] ?? ''],
            ['Paid Amount', $summary['paid_amount'] ?? ''],
            ['Pending Payment', $summary['pending_payment'] ?? ''],
            ['Total Accrued Interest', $summary['total_accrued_interest'] ?? ''],
            ['Total Expenses Including Interest', $summary['total_expenses_including_interest'] ?? ''],
            [],
            $report['columns'],
        ];
        foreach ($report['rows'] as $row) {
            $rows[] = $row;
        }
        if ($report['totals'] !== []) {
            $rows[] = $report['totals'];
        }

        return Excel::download(new PayrollArrayExport($rows, 'Expense Report'), \Illuminate\Support\Str::slug($report['title']).'.xlsx');
    }

    /**
     * @return array{title: string, columns: list<string>, rows: list<list<string>>, totals: list<string>}
     */
    private function build(Request $request): array
    {
        $user = $request->user();
        abort_unless($user instanceof User && ($user->isAdmin() || $user->isDirector() || $user->isFinanceTeam() || $user->isCenterCoordinator() || $user->isCenterManager()), 403);

        return $this->withoutViewColumn(
            $this->reports->build($user, (string) $request->query('report', 'item_wise'), $this->filters($request)),
        );
    }

    /**
     * @param  array{title: string, columns: list<string>, rows: list<list<string>>, totals: list<string>}  $report
     * @return array{title: string, columns: list<string>, rows: list<list<string>>, totals: list<string>}
     */
    private function withoutViewColumn(array $report): array
    {
        $index = array_search('View Expense', $report['columns'], true);
        if ($index === false) {
            return $report;
        }
        $strip = static function (array $row) use ($index): array {
            unset($row[$index]);

            return array_values($row);
        };
        $report['columns'] = $strip($report['columns']);
        $report['rows'] = array_map($strip, $report['rows']);
        if ($report['totals'] !== []) {
            $report['totals'] = $strip($report['totals']);
        }

        return $report;
    }

    /**
     * @return array<string, mixed>
     */
    private function filters(Request $request): array
    {
        return [
            'scheme_id' => $request->integer('scheme_id') ?: null,
            'center_id' => $request->integer('center_id') ?: null,
            'vendor_id' => $request->integer('vendor_id') ?: null,
            'classification' => $request->query('classification'),
            'payment_status' => $request->query('payment_status'),
            'payment_type' => $request->query('payment_type'),
            'from' => $request->query('from'),
            'to' => $request->query('to'),
            'category' => $request->query('category'),
            'as_of' => $request->query('as_of'),
            'interest_status' => $request->query('interest_status'),
            'income_from' => $request->query('income_from'),
            'income_to' => $request->query('income_to'),
        ];
    }
}