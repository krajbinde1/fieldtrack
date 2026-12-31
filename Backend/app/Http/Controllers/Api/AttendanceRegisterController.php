<?php

namespace App\Http\Controllers\Api;

use App\Exports\PayrollArrayExport;
use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\User;
use App\Services\Attendance\AttendanceRegisterService;
use App\Services\OrganizationAccessService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\Response;

class AttendanceRegisterController extends Controller
{
    public function __construct(
        private readonly AttendanceRegisterService $register,
        private readonly OrganizationAccessService $access,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return response()->json($this->register->register($user, $this->filters($request)));
    }

    public function show(Request $request, Attendance $attendance): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return response()->json([
            'data' => $this->register->detail($user, $attendance),
        ]);
    }

    public function export(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $document = $this->register->exportDocument($user, $this->filters($request));
        $format = strtolower((string) $request->query('format', 'pdf'));

        if ($format === 'xlsx' || $format === 'excel') {
            $rows = [
                [$document['title']],
                ['Organization Name', $document['organization_name']],
                ['Center Name', $document['center_name']],
                ['Employee', $document['employee_name']],
                ['Reporting Period', $document['period']],
                ['Generated', $document['generated_at']],
                [],
                ['Attendance Date', 'Employee Name', 'Punch In', 'Punch Out', 'Working Hours', 'Attendance Status'],
            ];
            foreach ($document['rows'] as $row) {
                $rows[] = [
                    $row['attendance_date'],
                    $row['employee_name'],
                    $row['punch_in_label'] ?? '—',
                    $row['punch_out_label'] ?? '—',
                    $row['working_hours'] ?? '—',
                    $row['status_label'],
                ];
            }

            return Excel::download(new PayrollArrayExport($rows, 'Attendance Register'), 'attendance-register.xlsx');
        }

        $pdf = Pdf::loadView('attendance.attendance-register', $document)->setPaper('a4', 'landscape');

        return $request->boolean('download')
            ? $pdf->download('attendance-register.pdf')
            : $pdf->stream('attendance-register.pdf');
    }

    /**
     * @return array<string, mixed>
     */
    private function filters(Request $request): array
    {
        $validated = $request->validate([
            'filter' => ['nullable', 'string', 'max:20'],
            'date' => ['nullable', 'date'],
            'focus_date' => ['nullable', 'date'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'month' => ['nullable', 'date_format:Y-m'],
            'center_id' => ['nullable', 'integer'],
            'employee_id' => ['nullable', 'integer'],
            'status' => ['nullable', 'string', 'max:40'],
            'format' => ['nullable', 'string', 'max:10'],
        ]);

        $validated['center_id'] = $this->access->requestedCenterId($request);

        return $validated;
    }
}
