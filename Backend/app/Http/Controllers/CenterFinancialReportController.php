<?php

namespace App\Http\Controllers;

use App\Exports\PayrollArrayExport;
use App\Models\User;
use App\Services\Finance\CenterFinancialOverviewService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\Response;

class CenterFinancialReportController extends Controller
{
    public function __construct(private readonly CenterFinancialOverviewService $finance) {}

    public function pdf(Request $request): Response
    {
        $report = $this->build($request);
        $pdf = Pdf::loadView('finance.center-financial-report', $report + [
            'generatedAt' => now()->toDateTimeString(),
        ])->setPaper('a4', 'portrait');

        return $pdf->download('center-financial-overview.pdf');
    }

    public function excel(Request $request): Response
    {
        $report = $this->build($request);
        $rows = [$report['columns']];
        foreach ($report['rows'] as $row) {
            $rows[] = $row;
        }

        return Excel::download(new PayrollArrayExport($rows, 'Center Finance'), 'center-financial-overview.xlsx');
    }

    /**
     * @return array<string, mixed>
     */
    private function build(Request $request): array
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $centerId = (int) $request->integer('center_id');
        abort_if($centerId <= 0, 422, 'center_id is required.');

        return $this->finance->report(
            $user,
            $centerId,
            $request->query('period'),
            $request->query('from'),
            $request->query('to'),
        );
    }
}