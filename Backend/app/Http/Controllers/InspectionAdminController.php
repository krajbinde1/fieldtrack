<?php

namespace App\Http\Controllers;

use App\Models\Center;
use App\Models\Inspection;
use App\Models\InspectionCorrectiveAction;
use App\Models\InspectionDocumentVerification;
use App\Models\InspectionEvidence;
use App\Models\User;
use App\Services\Inspection\InspectionAccessService;
use App\Services\Inspection\InspectionService;
use Illuminate\Http\Request;

class InspectionAdminController extends Controller
{
    public function startForm(Request $request, Center $center, InspectionAccessService $access, InspectionService $inspections)
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $access->assertCanInspectCenter($user, (int) $center->id);
        $access->assertEligibleCenter($center);

        return view('filament.pages.inspection-start', [
            'payload' => $inspections->centreDetail($user, (int) $center->id),
        ]);
    }

    public function start(Request $request, Center $center, InspectionAccessService $access, InspectionService $inspections)
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $access->assertCanInspectCenter($user, (int) $center->id);
        $access->assertEligibleCenter($center);
        $inspection = $inspections->start($user, [
            'center_id' => $center->id,
            'checklist' => (string) $request->input('checklist', 'B'),
            'inspection_type' => (string) $request->input('inspection_type', 'regular'),
            'scope' => (string) $request->input('scope', 'full_centre'),
            'batch_ids' => array_map('intval', (array) $request->input('batch_ids', [])),
            'idempotency_key' => 'web-'.$center->id.'-'.$user->id.'-'.now()->timestamp,
        ]);

        return redirect('/admin/centre-inspection/conduct/'.$inspection->id);
    }

    public function scorecard(Request $request, Inspection $inspection, InspectionAccessService $access, InspectionService $inspections)
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $access->assertCanViewInspection($user, $inspection);
        abort_unless($access->canViewReports($user), 403);

        return view('filament.pages.inspection-scorecard', [
            'payload' => $inspections->show($user, $inspection),
        ]);
    }

    public function conduct(Request $request, Inspection $inspection, InspectionAccessService $access, InspectionService $inspections)
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $access->assertCanViewInspection($user, $inspection);
        abort_unless($access->canInspect($user) || $access->canReviewInspection($user) || $inspection->isFinalized(), 403);

        if ($inspection->isFinalized()) {
            return redirect('/admin/centre-inspection/scorecard/'.$inspection->id);
        }

        $inspection->loadMissing('center');
        if ($inspection->center instanceof Center) {
            $access->assertEligibleCenter($inspection->center);
        }

        return view('filament.pages.inspection-conduct', [
            'payload' => $inspections->show($user, $inspection),
            'error' => session('inspection_error'),
            'sectionIndex' => $request->query('section'),
        ]);
    }

    public function saveAnswer(Request $request, Inspection $inspection, InspectionService $inspections)
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        try {
            $inspections->saveAnswer($user, $inspection, $request->all());
        } catch (\Illuminate\Validation\ValidationException $exception) {
            return back()->with('inspection_error', collect($exception->errors())->flatten()->first());
        }

        $section = $request->input('section');
        if ($section !== null && $section !== '') {
            return redirect('/admin/centre-inspection/conduct/'.$inspection->id.'?section='.$section);
        }

        return back();
    }

    public function saveSection(Request $request, Inspection $inspection, InspectionService $inspections)
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        try {
            foreach ((array) $request->input('answers', []) as $answerId => $fields) {
                if (! is_array($fields)) {
                    continue;
                }
                $payload = $fields;
                $payload['answer_id'] = (int) $answerId;
                $payload['draft'] = true;
                if (($payload['status'] ?? '') === '') {
                    unset($payload['status']);
                }
                $inspections->saveAnswer($user, $inspection, $payload);
            }
        } catch (\Illuminate\Validation\ValidationException $exception) {
            return back()->with('inspection_error', collect($exception->errors())->flatten()->first());
        }

        $next = (string) $request->input('next', '');
        if ($next === 'workspace') {
            return redirect('/admin/centre-inspection/conduct/'.$inspection->id);
        }
        if ($next !== '' && is_numeric($next)) {
            return redirect('/admin/centre-inspection/conduct/'.$inspection->id.'?section='.$next);
        }

        $section = $request->input('section');
        if ($section !== null && $section !== '') {
            return redirect('/admin/centre-inspection/conduct/'.$inspection->id.'?section='.$section);
        }

        return back();
    }

    public function submit(Request $request, Inspection $inspection, InspectionService $inspections)
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        try {
            $inspections->submit($user, $inspection);
        } catch (\Illuminate\Validation\ValidationException $exception) {
            return back()->with('inspection_error', collect($exception->errors())->flatten()->first());
        }

        return redirect('/admin/centre-inspection/scorecard/'.$inspection->id);
    }

    public function qaVerify(Request $request, Inspection $inspection, InspectionService $inspections)
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $inspections->qaVerify($user, $inspection, $request->all());

        return redirect('/admin/centre-inspection/scorecard/'.$inspection->id);
    }

    public function returnForCorrection(Request $request, Inspection $inspection, InspectionService $inspections)
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $inspections->returnForCorrection($user, $inspection, (string) $request->input('reason', ''));

        return redirect('/admin/centre-inspection/scorecard/'.$inspection->id);
    }

    public function finalize(Request $request, Inspection $inspection, InspectionService $inspections)
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $inspections->finalize($user, $inspection);

        return redirect('/admin/centre-inspection/scorecard/'.$inspection->id);
    }

    public function saveDocument(Request $request, Inspection $inspection, InspectionService $inspections)
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $inspections->saveDocumentVerification($user, $inspection, $request->all());

        return back();
    }

    public function uploadDocument(Request $request, Inspection $inspection, InspectionDocumentVerification $verification, InspectionService $inspections)
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $request->validate(['file' => ['required', 'file', 'max:8192']]);
        $inspections->storeDocumentEvidence($user, $inspection, $verification, $request->file('file'));

        return back();
    }

    public function storeEvidence(Request $request, Inspection $inspection, InspectionService $inspections)
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $request->validate(
            ['file' => ['required', 'file', 'max:8192', 'mimes:jpg,jpeg,png,webp']],
            ['file.max' => 'Photo evidence must be 8 MB or smaller.', 'file.required' => 'Capture a photo before uploading evidence.', 'file.mimes' => 'Photo evidence must be captured with the camera.'],
        );
        try {
            $evidence = $inspections->storeEvidence(
                $user,
                $inspection,
                $request->file('file'),
                $request->integer('answer_id') ?: null,
                $request->only(['latitude', 'longitude', 'location_accuracy', 'captured_at', 'client_upload_id', 'replace_evidence_id']),
            );
        } catch (\Illuminate\Validation\ValidationException $exception) {
            if ($request->expectsJson()) {
                throw $exception;
            }

            return back()->with('inspection_error', collect($exception->errors())->flatten()->first());
        }

        if ($request->expectsJson()) {
            return response()->json(['data' => $evidence], 201);
        }

        return back();
    }

    public function deleteEvidence(Request $request, Inspection $inspection, InspectionEvidence $evidence, InspectionService $inspections)
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $inspections->deleteEvidence($user, $inspection, $evidence);

        if ($request->expectsJson()) {
            return response()->json(['data' => ['deleted' => true]]);
        }

        return back();
    }

    public function downloadEvidence(Request $request, Inspection $inspection, InspectionEvidence $evidence, InspectionAccessService $access)
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $access->assertCanViewInspection($user, $inspection);
        abort_unless((int) $evidence->inspection_id === (int) $inspection->id, 404);

        return \Illuminate\Support\Facades\Storage::disk($evidence->disk)->response($evidence->path, $evidence->original_name);
    }

    public function downloadDocument(Request $request, Inspection $inspection, InspectionDocumentVerification $verification, InspectionService $inspections)
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $inspections->downloadDocument($user, $inspection, $verification);
    }

    public function rectify(Request $request, InspectionCorrectiveAction $action, InspectionService $inspections)
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $inspections->submitRectification($user, $action, $request->all());

        return back();
    }

    public function review(Request $request, InspectionCorrectiveAction $action, InspectionService $inspections)
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        abort_unless(app(InspectionAccessService::class)->canReviewCorrectiveAction($user), 403);
        $inspections->reviewCorrectiveAction($user, $action, (string) $request->input('result', 'resolved'), $request->input('remarks_mr'));

        return back();
    }
}
