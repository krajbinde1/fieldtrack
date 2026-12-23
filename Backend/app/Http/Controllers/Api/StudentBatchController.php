<?php

namespace App\Http\Controllers\Api;

use App\Exports\PayrollArrayExport;
use App\Http\Controllers\Controller;
use App\Models\Admission;
use App\Models\InspectionBatch;
use App\Services\StudentBatch\StudentBatchAccessService;
use App\Services\StudentBatch\StudentBatchService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;

class StudentBatchController extends Controller
{
    public function __construct(
        private readonly StudentBatchService $students,
        private readonly StudentBatchAccessService $access,
    ) {}

    public function dashboard(Request $request): JsonResponse
    {
        abort_unless($this->access->canViewModule($request->user()), 403);

        return response()->json(['data' => $this->students->dashboard($request->user(), $request->all())]);
    }

    public function students(Request $request): JsonResponse
    {
        abort_unless($this->access->canViewModule($request->user()), 403);

        return response()->json(['data' => $this->students->students($request->user(), $request->all())]);
    }

    public function attendanceIndex(Request $request): JsonResponse
    {
        abort_unless($this->access->canViewModule($request->user()), 403);

        return response()->json(['data' => $this->students->attendanceRecords($request->user(), $request->all())]);
    }

    public function entitlementIndex(Request $request): JsonResponse
    {
        abort_unless($this->access->canViewModule($request->user()), 403);

        return response()->json(['data' => $this->students->entitlementRecords($request->user(), $request->all())]);
    }

    public function ojtIndex(Request $request): JsonResponse
    {
        abort_unless($this->access->canViewModule($request->user()), 403);

        return response()->json(['data' => $this->students->ojtRecords($request->user(), $request->all())]);
    }

    public function assessmentIndex(Request $request): JsonResponse
    {
        abort_unless($this->access->canViewModule($request->user()), 403);

        return response()->json(['data' => $this->students->assessmentRecords($request->user(), $request->all())]);
    }

    public function placementIndex(Request $request): JsonResponse
    {
        abort_unless($this->access->canViewModule($request->user()), 403);

        return response()->json(['data' => $this->students->placementRecords($request->user(), $request->all())]);
    }

    public function profile(Request $request, Admission $admission): JsonResponse
    {
        return response()->json(['data' => $this->students->profile($request->user(), $admission)]);
    }

    public function updateProfile(Request $request, Admission $admission): JsonResponse
    {
        return response()->json(['data' => $this->students->updateProfile($request->user(), $admission, $request->all())]);
    }

    public function batches(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->students->batches($request->user(), $request->all())]);
    }

    public function storeBatch(Request $request): JsonResponse
    {
        $batch = $this->students->createBatch($request->user(), $request->all());

        return response()->json(['data' => $this->students->batchDetail($request->user(), $batch)], 201);
    }

    public function batch(Request $request, InspectionBatch $batch): JsonResponse
    {
        return response()->json(['data' => $this->students->batchDetail($request->user(), $batch)]);
    }

    public function assign(Request $request, InspectionBatch $batch): JsonResponse
    {
        $batch = $this->students->assignStudents($request->user(), $batch, $request->input('admission_ids', []));

        return response()->json(['data' => $this->students->batchDetail($request->user(), $batch)]);
    }

    public function stage(Request $request, InspectionBatch $batch): JsonResponse
    {
        $batch = $this->students->changeBatchStage(
            $request->user(),
            $batch,
            (string) $request->input('stage'),
            (string) $request->input('reason'),
            (bool) $request->boolean('skip_ojt'),
        );

        return response()->json(['data' => $this->students->batchDetail($request->user(), $batch)]);
    }

    public function studentStatus(Request $request, InspectionBatch $batch, Admission $admission): JsonResponse
    {
        $this->students->updateStudentProgress(
            $request->user(),
            $batch,
            $admission,
            (string) $request->input('status'),
            (string) $request->input('reason'),
            $request->input('progress_stage'),
        );

        return response()->json(['data' => $this->students->profile($request->user(), $admission->fresh())]);
    }

    public function attendance(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->students->recordAttendance($request->user(), $request->all())]);
    }

    public function entitlements(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->students->distributeEntitlement($request->user(), $request->all())]);
    }

    public function ojt(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->students->saveOjt($request->user(), $request->all())]);
    }

    public function assessment(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->students->saveAssessment($request->user(), $request->all())], 201);
    }

    public function certification(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->students->saveCertification($request->user(), $request->all())], 201);
    }

    public function placement(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->students->savePlacement($request->user(), $request->all())], 201);
    }

    public function retention(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->students->saveRetention($request->user(), $request->all())], 201);
    }

    public function verifyDocument(Request $request, Admission $admission): JsonResponse
    {
        return response()->json(['data' => $this->students->verifyDocument(
            $request->user(),
            $admission,
            (string) $request->input('document_type'),
            (string) $request->input('status', 'verified'),
            $request->input('remarks'),
        )]);
    }

    public function export(Request $request)
    {
        abort_unless($this->access->canViewModule($request->user()), 403);
        $report = (string) $request->query('report', 'centre');
        $title = $this->students->reportCatalog()[$report] ?? 'Student Report';
        $rows = $this->students->reportRows($request->user(), $report);
        if ($request->query('format') === 'pdf') {
            $pdf = Pdf::loadView('student-batch.report', ['rows' => $rows, 'title' => $title])->setPaper('a4');

            return $pdf->download('student-report.pdf');
        }

        return Excel::download(new PayrollArrayExport($rows, 'Students'), 'student-report.xlsx');
    }
}
