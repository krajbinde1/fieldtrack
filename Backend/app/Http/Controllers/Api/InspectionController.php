<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Center;
use App\Models\Inspection;
use App\Models\InspectionBatch;
use App\Models\InspectionCorrectiveAction;
use App\Models\InspectionDocumentVerification;
use App\Models\InspectionEvidence;
use App\Services\Assets\AssetService;
use App\Services\Inspection\InspectionAccessService;
use App\Services\Inspection\InspectionPdfService;
use App\Services\Inspection\InspectionService;
use App\Services\StudentBatch\StudentBatchService;
use App\Support\Inspection\InspectionCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class InspectionController extends Controller
{
    public function __construct(
        private readonly InspectionService $inspections,
        private readonly InspectionAccessService $access,
        private readonly InspectionPdfService $pdf,
        private readonly StudentBatchService $batches,
        private readonly AssetService $assets,
    ) {}

    public function dashboard(Request $request): JsonResponse
    {
        abort_unless($this->access->canViewModule($request->user()), 403);

        return response()->json(['data' => $this->inspections->dashboard($request->user(), $request->all())]);
    }

    public function centre(Request $request, Center $center): JsonResponse
    {
        return response()->json(['data' => $this->inspections->centreDetail($request->user(), (int) $center->id)]);
    }

    public function start(Request $request): JsonResponse
    {
        $inspection = $this->inspections->start($request->user(), $request->all());

        return response()->json(['data' => $this->inspections->show($request->user(), $inspection)], 201);
    }

    public function show(Request $request, Inspection $inspection): JsonResponse
    {
        return response()->json(['data' => $this->inspections->show($request->user(), $inspection)]);
    }

    public function saveAnswer(Request $request, Inspection $inspection): JsonResponse
    {
        $answer = $this->inspections->saveAnswer($request->user(), $inspection, $request->all());

        return response()->json(['data' => $answer]);
    }

    public function submit(Request $request, Inspection $inspection): JsonResponse
    {
        $inspection = $this->inspections->submit($request->user(), $inspection);

        return response()->json(['data' => $this->inspections->show($request->user(), $inspection)]);
    }

    public function evidence(Request $request, Inspection $inspection): JsonResponse
    {
        $request->validate(
            ['file' => ['required', 'file', 'max:8192']],
            ['file.max' => 'Photo evidence must be 8 MB or smaller.', 'file.required' => 'Capture a photo before uploading evidence.'],
        );
        $evidence = $this->inspections->storeEvidence(
            $request->user(),
            $inspection,
            $request->file('file'),
            $request->integer('answer_id') ?: null,
            $request->only(['latitude', 'longitude', 'location_accuracy', 'captured_at', 'client_upload_id', 'replace_evidence_id']),
        );

        return response()->json(['data' => $evidence], 201);
    }

    public function deleteEvidence(Request $request, Inspection $inspection, InspectionEvidence $evidence): JsonResponse
    {
        $this->inspections->deleteEvidence($request->user(), $inspection, $evidence);

        return response()->json(['data' => ['deleted' => true]]);
    }

    public function downloadEvidence(Request $request, Inspection $inspection, InspectionEvidence $evidence)
    {
        $this->access->assertCanViewInspection($request->user(), $inspection);
        abort_unless((int) $evidence->inspection_id === (int) $inspection->id, 404);

        return Storage::disk($evidence->disk)->download($evidence->path, $evidence->original_name);
    }

    public function pdf(Request $request, Inspection $inspection)
    {
        $this->access->assertCanViewInspection($request->user(), $inspection);
        abort_unless($this->access->canViewReports($request->user()), 403);

        return $this->pdf->download($inspection, (string) $request->query('type', 'centre'));
    }

    public function storeBatch(Request $request, Center $center): JsonResponse
    {
        $this->access->assertCanInspectCenter($request->user(), (int) $center->id);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'batch_number' => ['nullable', 'string', 'max:60'],
            'trade_name' => ['required', 'string', 'max:160'],
            'qp_code' => ['nullable', 'string', 'max:60'],
            'start_date' => ['nullable', 'date'],
            'scheduled_completion_date' => ['nullable', 'date'],
            'has_ojt' => ['nullable', 'boolean'],
            'candidate_strength' => ['nullable', 'integer', 'min:0'],
        ]);
        $batch = $this->batches->createBatch($request->user(), $data + ['center_id' => $center->id]);

        return response()->json(['data' => $batch], 201);
    }

    public function changeCentreStage(Request $request, Center $center): JsonResponse
    {
        $center = $this->inspections->changeCentreStage(
            $request->user(),
            $center,
            (string) $request->input('stage'),
            (string) $request->input('reason'),
        );

        return response()->json(['data' => $center]);
    }

    public function submitRectification(Request $request, InspectionCorrectiveAction $action): JsonResponse
    {
        return response()->json(['data' => $this->inspections->submitRectification($request->user(), $action, $request->all())]);
    }

    public function reviewCorrectiveAction(Request $request, InspectionCorrectiveAction $action): JsonResponse
    {
        abort_unless($this->access->canReviewCorrectiveAction($request->user()), 403);

        return response()->json(['data' => $this->inspections->reviewCorrectiveAction(
            $request->user(),
            $action,
            (string) $request->input('result', 'resolved'),
            $request->input('remarks_mr'),
        )]);
    }

    public function qaVerify(Request $request, Inspection $inspection): JsonResponse
    {
        $inspection = $this->inspections->qaVerify($request->user(), $inspection, $request->all());

        return response()->json(['data' => $this->inspections->show($request->user(), $inspection)]);
    }

    public function returnInspection(Request $request, Inspection $inspection): JsonResponse
    {
        $inspection = $this->inspections->returnForCorrection($request->user(), $inspection, (string) $request->input('reason', ''));

        return response()->json(['data' => $this->inspections->show($request->user(), $inspection)]);
    }

    public function finalize(Request $request, Inspection $inspection): JsonResponse
    {
        $inspection = $this->inspections->finalize($request->user(), $inspection);

        return response()->json(['data' => $this->inspections->show($request->user(), $inspection)]);
    }

    public function catalog(): JsonResponse
    {
        return response()->json(['data' => [
            'centre_stages' => InspectionCatalog::centreStages(),
            'batch_stages' => InspectionCatalog::batchStages(),
            'answers' => InspectionCatalog::answerStatuses(),
            'parameters' => InspectionCatalog::regularMaster()['parameters'] ?? [],
            'pre_training_parameters' => InspectionCatalog::trainingCentreMaster()['parameters'] ?? [],
            'per_parameters' => InspectionCatalog::perMaster()['parameters'] ?? [],
            'residential_parameters' => InspectionCatalog::residentialMaster()['parameters'] ?? [],
            'documents' => InspectionCatalog::checklistB()['documents'] ?? [],
            'inspection_types' => [
                ['code' => 'pre_training', 'label' => 'Pre-Training Readiness'],
                ['code' => 'per', 'label' => 'Project Execution Readiness (PER)'],
                ['code' => 'training_centre_dd', 'label' => 'Due Diligence of Training Centre'],
                ['code' => 'residential_dd', 'label' => 'Due Diligence of Residential Facilities'],
                ['code' => 'regular', 'label' => 'Regular Centre Inspection'],
            ],
            'checklist_counts' => [
                'per' => 85,
                'training_centre_dd' => 216,
                'residential_dd' => 94,
                'regular' => 170,
                'total' => 565,
            ],
            'compliance_name' => 'DDU-GKY 2.0 Maharashtra Compliance',
        ]]);
    }

    public function history(Request $request): JsonResponse
    {
        abort_unless($this->access->canViewModule($request->user()), 403);

        return response()->json(['data' => $this->inspections->history(
            $request->user(),
            $request->integer('center_id') ?: null,
        )]);
    }

    public function correctiveActions(Request $request): JsonResponse
    {
        abort_unless($this->access->canViewModule($request->user()), 403);

        return response()->json(['data' => $this->inspections->correctiveActionList(
            $request->user(),
            $request->integer('center_id') ?: null,
        )]);
    }

    public function saveDocument(Request $request, Inspection $inspection): JsonResponse
    {
        return response()->json(['data' => $this->inspections->saveDocumentVerification(
            $request->user(),
            $inspection,
            $request->all(),
        )]);
    }

    public function uploadDocument(Request $request, Inspection $inspection, InspectionDocumentVerification $verification): JsonResponse
    {
        $request->validate(['file' => ['required', 'file', 'max:8192']]);

        return response()->json(['data' => $this->inspections->storeDocumentEvidence(
            $request->user(),
            $inspection,
            $verification,
            $request->file('file'),
        )]);
    }

    public function downloadDocument(Request $request, Inspection $inspection, InspectionDocumentVerification $verification)
    {
        return $this->inspections->downloadDocument($request->user(), $inspection, $verification);
    }
}
