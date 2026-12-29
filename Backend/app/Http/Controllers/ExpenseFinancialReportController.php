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
        $pdf = Pdf::loadView('expenses.financial-report', $report + [
            'generatedAt' => now()->toDateTimeString(),
        ])->setPaper('a4', 'landscape');

        return $pdf->download(\Illuminate\Support\Str::slug($report['title']).'.pdf');
    }

    public function excel(Request $request): Response
    {
        $report = $this->build($request);
        $rows = [$report['columns']];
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
        abort_unless($user instanceof User, 403);

        return $this->reports->build($user, (string) $request->query('report', 'item_wise'), [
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
        ]);
    }
}