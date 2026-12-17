<?php

namespace App\Http\Controllers;

use App\Exports\PayrollArrayExport;
use App\Models\CenterPayrollSetting;
use App\Models\User;
use App\Services\Payroll\PayrollAccess;
use App\Services\Payroll\PayrollException;
use App\Services\Payroll\PayrollReportService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PayrollReportController extends Controller
{
    public function __construct(
        private readonly PayrollReportService $reports,
        private readonly PayrollAccess $access,
    ) {}

    public function pdf(Request $request): Response
    {
        $report = $this->report($request);
        $pdf = Pdf::loadView('payroll.report', $report + [
            'generatedAt' => now()->toDateTimeString(),
        ])->setPaper('a4', 'landscape');

        return $pdf->download(\Illuminate\Support\Str::slug($report['title']).'.pdf');
    }

    public function excel(Request $request): Response
    {
        $report = $this->report($request);
        $rows = [$report['columns']];
        foreach ($report['rows'] as $row) {
            $rows[] = $row;
        }
        if ($report['totals'] !== []) {
            $rows[] = [];
            foreach ($report['totals'] as $label => $value) {
                $rows[] = [$label, $value];
            }
        }
        if ($report['note'] !== '') {
            $rows[] = [$report['note']];
        }

        return Excel::download(new PayrollArrayExport($rows, 'Payroll Report'), \Illuminate\Support\Str::slug($report['title']).'.xlsx');
    }

    public function logo(Request $request, CenterPayrollSetting $setting): StreamedResponse
    {
        $actor = $this->actor($request);
        $this->access->assertCenter($actor, (int) $setting->center_id);
        abort_unless(is_string($setting->logo_path) && $setting->logo_path !== '' && Storage::disk('local')->exists($setting->logo_path), 404);
        $mime = Storage::disk('local')->mimeType($setting->logo_path) ?: 'application/octet-stream';
        abort_unless(in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true), 404);

        return Storage::disk('local')->response($setting->logo_path, 'employer-logo', [
            'Content-Type' => $mime,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * @return array{title: string, note: string, columns: list<string>, rows: list<list<string>>, totals: array<string, string>}
     */
    private function report(Request $request): array
    {
        $actor = $this->actor($request);

        try {
            return $this->reports->build($actor, (string) $request->query('type', ''), [
                'center_id' => $request->query('center_id'),
                'employee_id' => $request->query('employee_id'),
                'month' => $request->query('month'),
                'year' => $request->query('year'),
                'date_from' => $request->query('date_from'),
                'date_to' => $request->query('date_to'),
                'status' => $request->query('status'),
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
