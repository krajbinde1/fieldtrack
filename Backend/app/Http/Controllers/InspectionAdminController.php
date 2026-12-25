<?php

namespace App\Http\Controllers;

use App\Models\Center;
use App\Models\Inspection;
use App\Models\InspectionCorrectiveAction;
use App\Models\InspectionDocumentVerification;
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

        return view('filament.pages.inspection-start', [
            'payload' => $inspections->centreDetail($user, (int) $center->id),
        ]);
    }

    public function start(Request $request, Center $center, InspectionAccessService $access, InspectionService $inspections)
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $access->assertCanInspectCenter($user, (int) $center->id);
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
