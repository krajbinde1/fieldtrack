<?php

namespace App\Services\Inspection;

use App\Models\Admission;
use App\Models\Center;
use App\Models\Inspection;
use App\Models\InspectionAnswer;
use App\Models\InspectionAuditLog;
use App\Models\InspectionBatch;
use App\Models\InspectionCorrectiveAction;
use App\Models\InspectionDocumentType;
use App\Models\InspectionDocumentVerification;
use App\Models\InspectionEvidence;
use App\Models\InspectionParameter;
use App\Models\User;
use App\Services\Assets\AssetService;
use App\Services\Notifications\WalletNotifier;
use App\Services\StudentBatch\StudentBatchService;
use App\Services\Tasks\TaskService;
use App\Support\Inspection\InspectionCatalog;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

final class InspectionService
{
    public function __construct(
        private readonly InspectionAccessService $access,
        private readonly InspectionMasterService $master,
        private readonly InspectionApplicabilityService $applicability,
        private readonly InspectionScoringService $scoring,
        private readonly TaskService $tasks,
        private readonly WalletNotifier $notifier,
        private readonly StudentBatchService $studentBatches,
        private readonly AssetService $assets,
    ) {}

    public function dashboard(User $user, array $filters = []): array
    {
        $this->master->ensureSeeded();
        $centers = $this->access->centerQuery($user)->with('scheme')->orderBy('name')->get();
        $centerIds = $centers->pluck('id');
        $inspections = Inspection::query()->whereIn('center_id', $centerIds);
        $completed = (clone $inspections)->where('status', 'submitted')->count();
        $pending = (clone $inspections)->whereIn('status', ['draft', 'verification_pending'])->count();
        $openActions = InspectionCorrectiveAction::query()->whereIn('center_id', $centerIds)->whereNotIn('status', ['resolved'])->count();
        $overdue = InspectionCorrectiveAction::query()->whereIn('center_id', $centerIds)->whereNotIn('status', ['resolved'])->whereDate('due_date', '<', now()->toDateString())->count();

        $latestScores = [];
        foreach ($centers as $center) {
            $latest = Inspection::query()->where('center_id', $center->id)->where('status', 'submitted')->latest('submitted_at')->first();
            $score = $latest?->scores()->where('score_scope', 'overall_centre')->latest('id')->first();
            $latestScores[] = $score?->compliance_percentage;
        }
        $verified = array_values(array_filter($latestScores, fn ($value) => $value !== null));
        $overall = $verified === [] ? null : round(array_sum($verified) / count($verified), 2);

        return [
            'metrics' => [
                'total_centres' => $centers->count(),
                'inspections_completed' => $completed,
                'inspections_pending' => $pending,
                'current_overall_compliance' => $overall,
                'current_overall_compliance_note' => 'DDU-GKY 2.0 Maharashtra Compliance',
                'open_corrective_actions' => $openActions,
                'overdue_corrective_actions' => $overdue,
            ],
            'centres' => $centers->map(fn (Center $center) => $this->centreCard($center, $user))->values()->all(),
            'permissions' => [
                'can_inspect' => $this->access->canInspect($user),
                'can_view_reports' => $this->access->canViewReports($user),
                'can_submit_rectification' => $this->access->canSubmitRectification($user),
                'can_review_corrective_action' => $this->access->canReviewCorrectiveAction($user),
            ],
            'compliance_name' => 'DDU-GKY 2.0 Maharashtra Compliance',
            'filters' => $filters,
        ];
    }

    public function centreDetail(User $user, int $centerId): array
    {
        $center = $this->access->assertCanViewCenter($user, $centerId);
        $center->load(['scheme', 'primaryCenterManager', 'centerManagers']);
        $batches = InspectionBatch::query()->where('center_id', $center->id)->where('is_active', true)->orderBy('name')->get();
        $latest = Inspection::query()->where('center_id', $center->id)->where('status', 'submitted')->latest('submitted_at')->first();

        return [
            'centre' => $this->centreCard($center, $user),
            'profile' => $this->basicDetails($user, $center, $batches),
            'batches' => $batches->map(fn (InspectionBatch $batch) => $this->batchCard($batch))->values()->all(),
            'history' => Inspection::query()->where('center_id', $center->id)->with(['center', 'inspector', 'scores'])->latest('id')->limit(50)->get()->map(fn (Inspection $inspection) => $this->inspectionSummary($inspection))->all(),
            'corrective_actions' => InspectionCorrectiveAction::query()->where('center_id', $center->id)->latest('id')->limit(50)->get(),
            'latest_score' => $latest?->scores()->where('score_scope', 'overall_centre')->latest('id')->first(),
            'permissions' => [
                'can_inspect' => $this->access->canInspect($user),
                'can_view_reports' => $this->access->canViewReports($user),
                'can_submit_rectification' => $this->access->canSubmitRectification($user),
            ],
        ];
    }

    public function start(User $user, array $input): Inspection
    {
        $center = $this->access->assertCanInspectCenter($user, (int) ($input['center_id'] ?? 0));
        $checklist = strtoupper((string) ($input['checklist'] ?? 'B'));
        if ($checklist === 'A') {
            throw ValidationException::withMessages(['checklist' => 'Centre Inspection uses the DDU-GKY 2.0 Maharashtra Compliance questionnaire.']);
        }

        $scheme = $center->scheme;
        if (! $this->applicability->schemeEligibleForChecklistB($scheme)) {
            throw ValidationException::withMessages(['center_id' => 'This project is not evaluated under DDU-GKY 2.0 until the applicable scheme version is confirmed.']);
        }

        $idempotency = trim((string) ($input['idempotency_key'] ?? ''));
        if ($idempotency !== '') {
            $existing = Inspection::query()->where('idempotency_key', $idempotency)->first();
            if ($existing instanceof Inspection) {
                return $existing;
            }
        }

        $version = $this->master->activeVersion('B');
        $scope = (string) ($input['scope'] ?? 'full_centre');
        $batchIds = array_values(array_unique(array_map('intval', $input['batch_ids'] ?? [])));
        if ($scope === 'selected_batch' && $batchIds === []) {
            throw ValidationException::withMessages(['batch_ids' => 'Select at least one batch for a selected-batch inspection.']);
        }

        return DB::transaction(function () use ($user, $center, $scheme, $version, $scope, $batchIds, $idempotency, $input) {
            $batches = InspectionBatch::query()->where('center_id', $center->id)->where('is_active', true)
                ->when($scope === 'selected_batch', fn ($query) => $query->whereIn('id', $batchIds))
                ->get();

            $inspection = Inspection::query()->create([
                'checklist_code' => 'B',
                'inspection_template_version_id' => $version->id,
                'center_id' => $center->id,
                'scheme_id' => $scheme?->id,
                'inspector_user_id' => $user->id,
                'inspector_designation' => $user->roleEnum()->label(),
                'scope' => $scope,
                'status' => 'draft',
                'idempotency_key' => $idempotency !== '' ? $idempotency : null,
                'selected_batch_ids' => $batches->pluck('id')->all(),
                'latitude' => $input['latitude'] ?? null,
                'longitude' => $input['longitude'] ?? null,
                'started_at' => now(),
                'previous_inspection_id' => Inspection::query()->where('center_id', $center->id)->where('status', 'submitted')->latest('submitted_at')->value('id'),
                'basic_details' => $this->basicDetails($user, $center, $batches),
            ]);
            $inspection->forceFill([
                'reference_number' => 'INS-'.str_pad((string) $inspection->id, 6, '0', STR_PAD_LEFT),
            ])->save();

            $this->seedAnswers($inspection, $center, $batches);
            $this->seedDocumentVerifications($inspection);
            $this->audit($inspection, $user, 'started', ['scope' => $scope]);

            return $inspection->fresh(['answers.parameter.section', 'center', 'version']);
        });
    }

    public function show(User $user, Inspection $inspection): array
    {
        $this->access->assertCanViewInspection($user, $inspection);
        if ($inspection->status !== 'submitted') {
            $this->ensureAnswers($inspection);
        }
        $inspection->load(['answers.parameter.section', 'answers.batch', 'center.scheme', 'center.centerManagers', 'center.primaryCenterManager', 'center.coordinators', 'inspector', 'scores', 'correctiveActions.assignee', 'version.template', 'documentVerifications.type', 'documentVerifications.verifier']);
        $this->seedDocumentVerifications($inspection);

        return [
            'inspection' => $this->inspectionSummary($inspection),
            'basic_details' => $inspection->basic_details,
            'answers' => $inspection->answers->map(fn (InspectionAnswer $answer) => $this->answerPayload($answer, $inspection))->values()->all(),
            'erp_assist' => $this->erpAssist($inspection),
            'scores' => $inspection->status === 'submitted' ? $this->scoring->frozenScores($inspection) : $this->scoring->scoreInspection($inspection),
            'documents' => $this->documentPayload($inspection->fresh(['documentVerifications.type', 'documentVerifications.verifier'])),
            'reusable_documents' => $this->reusableDocuments($inspection),
            'staff' => $this->centreStaff($inspection->center),
            'corrective_actions' => $inspection->correctiveActions->map(fn (InspectionCorrectiveAction $action) => $this->correctivePayload($action))->values()->all(),
            'answers_meta' => InspectionCatalog::answerStatuses(),
            'permissions' => [
                'can_inspect' => $this->access->canInspect($user),
                'can_view_reports' => $this->access->canViewReports($user),
                'can_submit_rectification' => $this->access->canSubmitRectification($user),
                'can_review_corrective_action' => $this->access->canReviewCorrectiveAction($user),
            ],
            'language' => 'mr',
            'compliance_name' => 'DDU-GKY 2.0 Maharashtra Compliance',
        ];
    }

    public function saveAnswer(User $user, Inspection $inspection, array $input): InspectionAnswer
    {
        $this->access->assertCanInspectCenter($user, (int) $inspection->center_id);
        abort_unless($inspection->status !== 'submitted', 422);
        abort_unless((int) $inspection->inspector_user_id === (int) $user->id || $user->isAdmin(), 403);

        $answer = InspectionAnswer::query()
            ->where('inspection_id', $inspection->id)
            ->whereKey((int) ($input['answer_id'] ?? 0))
            ->firstOrFail();

        $status = (string) ($input['status'] ?? $answer->status);
        abort_unless(array_key_exists($status, InspectionCatalog::answerStatuses()), 422);

        if (in_array($answer->auto_status, ['not_applicable', 'not_yet_due'], true) && $status !== $answer->auto_status) {
            if (blank($input['override_reason'] ?? null)) {
                throw ValidationException::withMessages(['override_reason' => 'Authorized overrides require a reason, supporting evidence and approval.']);
            }
            $answer->override_requested = true;
            $answer->override_reason = (string) $input['override_reason'];
            $answer->override_status = 'pending';
        }

        if ($status === 'non_compliant') {
            foreach (['observation_mr', 'corrective_action_mr', 'corrective_due_date'] as $field) {
                if (blank($input[$field] ?? $answer->{$field})) {
                    throw ValidationException::withMessages([$field => 'Non-compliant answers require Marathi observation, corrective action, responsible person and due date.']);
                }
            }
            if ((int) ($input['responsible_user_id'] ?? $answer->responsible_user_id) <= 0) {
                throw ValidationException::withMessages(['responsible_user_id' => 'Non-compliant answers require Marathi observation, corrective action, responsible person and due date.']);
            }
        }

        $answer->fill([
            'status' => $status,
            'values' => $input['values'] ?? $answer->values,
            'remarks_mr' => $input['remarks_mr'] ?? $answer->remarks_mr,
            'observation_mr' => $input['observation_mr'] ?? $answer->observation_mr,
            'corrective_action_mr' => $input['corrective_action_mr'] ?? $answer->corrective_action_mr,
            'responsible_user_id' => $input['responsible_user_id'] ?? $answer->responsible_user_id,
            'corrective_due_date' => $input['corrective_due_date'] ?? $answer->corrective_due_date,
        ])->save();

        $this->audit($inspection, $user, 'answer_saved', ['answer_id' => $answer->id, 'status' => $status]);

        return $answer->fresh('parameter');
    }

    public function submit(User $user, Inspection $inspection): Inspection
    {
        $this->access->assertCanInspectCenter($user, (int) $inspection->center_id);
        abort_unless($inspection->status !== 'submitted', 422);

        $this->ensureAnswers($inspection);
        $pending = $inspection->answers()->where('status', 'not_verified')->whereHas('parameter', fn ($query) => $query->where('enabled', true))->count();
        if ($pending > 0) {
            $inspection->forceFill(['status' => 'verification_pending'])->save();
            throw ValidationException::withMessages(['status' => 'Final inspection submit is blocked while any applicable question remains Not Verified.']);
        }

        return DB::transaction(function () use ($user, $inspection) {
            $inspection->load(['answers.parameter']);
            foreach ($inspection->answers as $answer) {
                $parameter = $answer->parameter;
                if (! in_array($parameter?->answer_type, ['quantity', 'compliance', 'candidate'], true)) {
                    continue;
                }
                $category = match ($parameter?->code) {
                    'B07' => 'IT',
                    'B04' => 'FUR',
                    'B62' => 'TAB',
                    default => null,
                };
                if (! $category && $parameter?->answer_type !== 'quantity') {
                    continue;
                }
                $values = is_array($answer->values) ? $answer->values : [];
                $values['asset_assist_snapshot'] = $this->assets->inspectionAssist((int) $inspection->center_id, $category, $answer->inspection_batch_id);
                $values['asset_assist_snapshot']['required_quantity'] = $parameter?->required_quantity;
                $values['asset_assist_snapshot']['physically_verified_working_quantity'] = $values['physically_verified_working_quantity'] ?? null;
                $answer->forceFill(['values' => $values])->save();
            }
            $inspection->forceFill([
                'status' => 'submitted',
                'submitted_at' => now(),
            ])->save();
            $this->scoring->persistSnapshots($inspection->fresh(['answers.parameter', 'answers.batch', 'center', 'version']));
            $this->createCorrectiveActions($user, $inspection->fresh(['answers.parameter', 'center']));
            $this->audit($inspection, $user, 'submitted', []);

            return $inspection->fresh(['scores', 'correctiveActions']);
        });
    }

    public function submitRectification(User $user, InspectionCorrectiveAction $action, array $input): InspectionCorrectiveAction
    {
        abort_unless($this->access->canSubmitRectification($user), 403);
        $this->access->assertCanViewCenter($user, (int) $action->center_id);
        abort_if(in_array($action->status, ['resolved'], true), 422);

        $action->forceFill([
            'status' => 'rectification_submitted',
            'rectification_remarks_mr' => (string) ($input['remarks_mr'] ?? ''),
            'completed_at' => now(),
        ])->save();

        $this->notifier->notify(
            $action->inspection->inspector,
            'inspection_rectification_submitted',
            'inspection-rectification:'.$action->id,
            'Rectification submitted',
            $action->observation_mr,
            '/inspections/corrective-actions',
        );

        return $action->fresh();
    }

    public function reviewCorrectiveAction(User $user, InspectionCorrectiveAction $action, string $result, ?string $remarks = null): InspectionCorrectiveAction
    {
        abort_unless($this->access->canReviewCorrectiveAction($user), 403);
        abort_if($user->isCenterManager(), 403);
        $this->access->assertCanViewCenter($user, (int) $action->center_id);

        $action->forceFill([
            'status' => $result === 'resolved' ? 'resolved' : 'reopened',
            'reviewed_at' => now(),
            'reviewed_by_user_id' => $user->id,
            'rectification_remarks_mr' => $remarks ?: $action->rectification_remarks_mr,
        ])->save();

        return $action->fresh();
    }

    public function storeEvidence(User $user, Inspection $inspection, UploadedFile $file, ?int $answerId = null): InspectionEvidence
    {
        $this->access->assertCanViewInspection($user, $inspection);
        $allowed = ['image/jpeg', 'image/png', 'application/pdf'];
        abort_unless(in_array($file->getMimeType(), $allowed, true), 422);
        abort_unless($file->getSize() <= 8 * 1024 * 1024, 422);

        $path = $file->store('inspections/'.$inspection->id, 'local');

        return InspectionEvidence::query()->create([
            'inspection_id' => $inspection->id,
            'inspection_answer_id' => $answerId,
            'disk' => 'local',
            'path' => $path,
            'original_name' => $file->getClientOriginalName(),
            'mime_type' => $file->getMimeType(),
            'size_bytes' => $file->getSize(),
            'kind' => str_starts_with((string) $file->getMimeType(), 'image/') ? 'photo' : 'document',
            'uploaded_by_user_id' => $user->id,
        ]);
    }

    public function changeCentreStage(User $user, Center $center, string $stage, string $reason): Center
    {
        abort_unless($user->isAdmin() || $this->access->canInspect($user), 403);
        $this->access->assertCanViewCenter($user, (int) $center->id);
        abort_unless(array_key_exists($stage, InspectionCatalog::centreStages()), 422);
        abort_if(trim($reason) === '', 422);

        $from = $center->centre_stage;
        $center->forceFill(['centre_stage' => $stage])->save();
        $center->stageHistories()->create([
            'from_stage' => $from,
            'to_stage' => $stage,
            'changed_at' => now(),
            'changed_by_user_id' => $user->id,
            'reason' => $reason,
        ]);

        return $center->fresh();
    }

    private function ensureAnswers(Inspection $inspection): void
    {
        $inspection->loadMissing('center');
        $center = $inspection->center;
        if (! $center instanceof Center) {
            return;
        }

        $batchIds = array_values(array_filter(array_map('intval', $inspection->selected_batch_ids ?? [])));
        $batches = InspectionBatch::query()->where('center_id', $center->id)->where('is_active', true)
            ->when($batchIds !== [], fn ($query) => $query->whereIn('id', $batchIds))
            ->get();
        $this->seedAnswers($inspection, $center, $batches);
    }

    private function seedAnswers(Inspection $inspection, Center $center, $batches): void
    {
        $hasPrevious = Inspection::query()->where('center_id', $center->id)->where('status', 'submitted')->exists();
        $parameters = InspectionParameter::query()
            ->where('inspection_template_version_id', $inspection->inspection_template_version_id)
            ->orderBy('sort_order')
            ->get();

        foreach ($parameters as $parameter) {
            if ($parameter->scope === 'centre') {
                $this->createUnit($inspection, $parameter, $center, null, null, 'centre', $hasPrevious);
                continue;
            }

            foreach ($batches as $batch) {
                if ($parameter->scope === 'candidate') {
                    $candidates = $batch->candidates;
                    if ($candidates->isEmpty()) {
                        $this->createUnit($inspection, $parameter, $center, $batch, null, 'batch-'.$batch->id, $hasPrevious);
                    } else {
                        foreach ($candidates as $candidate) {
                            $this->createUnit($inspection, $parameter, $center, $batch, $candidate, 'candidate-'.$candidate->id, $hasPrevious);
                        }
                    }
                    continue;
                }

                $this->createUnit($inspection, $parameter, $center, $batch, null, 'batch-'.$batch->id, $hasPrevious);
            }
        }
    }

    private function createUnit(Inspection $inspection, InspectionParameter $parameter, Center $center, ?InspectionBatch $batch, ?Admission $candidate, string $unitKey, bool $hasPrevious): void
    {
        $evaluation = $this->applicability->evaluate($parameter, $center, $batch, $hasPrevious);
        if ($evaluation['inactive']) {
            return;
        }

        $exists = InspectionAnswer::query()
            ->where('inspection_id', $inspection->id)
            ->where('inspection_parameter_id', $parameter->id)
            ->where('unit_key', $unitKey)
            ->exists();
        if ($exists) {
            return;
        }

        InspectionAnswer::query()->create([
            'inspection_id' => $inspection->id,
            'inspection_parameter_id' => $parameter->id,
            'unit_key' => $unitKey,
            'inspection_batch_id' => $batch?->id,
            'admission_id' => $candidate?->id,
            'status' => $evaluation['status'] ?? 'not_verified',
            'auto_status' => in_array($evaluation['status'], ['not_applicable', 'not_yet_due'], true) ? $evaluation['status'] : null,
        ]);
    }

    private function createCorrectiveActions(User $user, Inspection $inspection): void
    {
        foreach ($inspection->answers as $answer) {
            if ($answer->status !== 'non_compliant') {
                continue;
            }
            $key = 'insp-ca-'.$inspection->id.'-'.$answer->id;
            $existing = InspectionCorrectiveAction::query()->where('idempotency_key', $key)->first();
            if ($existing instanceof InspectionCorrectiveAction) {
                continue;
            }

            $assigneeId = (int) ($answer->responsible_user_id ?: $inspection->center?->primary_center_manager_id);
            $task = null;
            if ($assigneeId > 0 && $this->tasks->canAssign($user)) {
                try {
                    $task = $this->tasks->assign($user, [
                        'center_id' => $inspection->center_id,
                        'assignee_user_id' => $assigneeId,
                        'title' => 'Inspection corrective action '.$answer->parameter?->code,
                        'description' => trim(($answer->observation_mr ?? '')."\n".($answer->corrective_action_mr ?? '')),
                        'due_date' => optional($answer->corrective_due_date)->toDateString() ?: now()->addDays(7)->toDateString(),
                        'priority' => 'high',
                    ]);
                } catch (\Throwable) {
                    $task = null;
                }
            }

            InspectionCorrectiveAction::query()->create([
                'inspection_id' => $inspection->id,
                'inspection_answer_id' => $answer->id,
                'task_id' => $task?->id,
                'center_id' => $inspection->center_id,
                'inspection_batch_id' => $answer->inspection_batch_id,
                'status' => $task ? 'assigned' : 'open',
                'observation_mr' => (string) $answer->observation_mr,
                'corrective_action_mr' => (string) $answer->corrective_action_mr,
                'assigned_by_user_id' => $user->id,
                'assigned_to_user_id' => $assigneeId ?: null,
                'due_date' => $answer->corrective_due_date,
                'source_reference' => $answer->parameter?->code.' / '.$answer->parameter?->source_clause,
                'idempotency_key' => $key,
            ]);
        }
    }

    private function centreCard(Center $center, ?User $user = null): array
    {
        $draft = Inspection::query()->where('center_id', $center->id)->whereIn('status', ['draft', 'verification_pending'])->latest('id')->first();
        $submitted = Inspection::query()->where('center_id', $center->id)->where('status', 'submitted')->latest('submitted_at')->first();
        $score = $submitted?->scores()->where('score_scope', 'overall_centre')->latest('id')->first();
        $stage = $center->centre_stage ?: 'pre_opening_inspection';
        $canInspect = $user instanceof User && $this->access->canInspect($user);
        $complianceLabel = 'Not Inspected';
        if ($submitted instanceof Inspection) {
            $complianceLabel = $score?->scorable ? $score->compliance_percentage.'%' : 'Not Scorable';
        }

        return [
            'id' => $center->id,
            'name' => $center->name,
            'code' => $center->code,
            'stage' => $stage,
            'stage_label' => InspectionCatalog::centreStageLabel($stage),
            'stage_style' => InspectionCatalog::centreStages()[$stage] ?? InspectionCatalog::centreStages()['pre_opening_inspection'],
            'batch_count' => InspectionBatch::query()->where('center_id', $center->id)->where('is_active', true)->count(),
            'latest_compliance' => $submitted instanceof Inspection ? $score?->compliance_percentage : null,
            'compliance_label' => $complianceLabel,
            'compliance_name' => 'DDU-GKY 2.0 Maharashtra Compliance',
            'open_observations' => InspectionCorrectiveAction::query()->where('center_id', $center->id)->where('status', '!=', 'resolved')->count(),
            'last_inspection_date' => optional($submitted?->submitted_at)?->format('d F Y'),
            'last_inspection_id' => $submitted?->id,
            'draft_inspection_id' => $draft?->id,
            'inspection_status' => $draft instanceof Inspection ? 'Inspection in Progress' : ($submitted instanceof Inspection ? 'Completed' : 'Not Inspected'),
            'scope' => $submitted?->scope,
            'can_start' => $canInspect && ! $draft instanceof Inspection,
            'can_continue' => $canInspect && $draft instanceof Inspection,
            'can_view_report' => $submitted instanceof Inspection && $user instanceof User && $this->access->canViewReports($user),
            'can_share_pdf' => $submitted instanceof Inspection && $user instanceof User && $this->access->canViewReports($user),
        ];
    }

    private function batchCard(InspectionBatch $batch): array
    {
        $stage = $batch->batch_stage ?: 'admission_enrollment';

        return [
            'id' => $batch->id,
            'name' => $batch->name,
            'batch_number' => $batch->batch_number,
            'trade_name' => $batch->trade_name,
            'candidate_count' => $batch->candidate_strength ?? $batch->candidates()->count(),
            'stage' => $stage,
            'stage_label' => InspectionCatalog::batchStageLabel($stage),
            'stage_style' => InspectionCatalog::batchStages()[$stage] ?? InspectionCatalog::batchStages()['admission_enrollment'],
        ];
    }

    private function basicDetails(User $user, Center $center, $batches): array
    {
        $scheme = $center->scheme;
        $manager = $center->primaryCenterManager ?: $center->centerManagers->first();
        $previous = Inspection::query()->where('center_id', $center->id)->where('status', 'submitted')->latest('submitted_at')->first();
        $missing = [];
        foreach ([
            'pia_legal_name' => $scheme?->pia_legal_name,
            'prn' => $scheme?->prn,
            'sanction_number' => $scheme?->sanction_number,
            'scheme_version' => $scheme?->scheme_version,
            'centre_address' => $center->address,
            'residential_type' => $center->residential_type,
            'approved_capacity' => $center->approved_capacity,
            'centre_manager' => $manager?->name,
        ] as $field => $value) {
            if (blank($value)) {
                $missing[] = $field;
            }
        }

        return [
            'pia_legal_name' => $scheme?->pia_legal_name,
            'prn' => $scheme?->prn,
            'project_name' => $scheme?->name,
            'sanction_number' => $scheme?->sanction_number,
            'scheme_version' => $scheme?->scheme_version,
            'centre_name' => $center->name,
            'centre_id' => $center->code ?: (string) $center->id,
            'centre_address' => $center->address,
            'centre_stage' => InspectionCatalog::centreStageLabel($center->centre_stage),
            'residential_type' => $center->residential_type,
            'approved_capacity' => $center->approved_capacity,
            'centre_manager' => $manager?->name,
            'batches' => collect($batches)->map(fn (InspectionBatch $batch) => [
                'name' => $batch->name,
                'batch_number' => $batch->batch_number,
                'trade_name' => $batch->trade_name,
                'qp_code' => $batch->qp_code,
                'start_date' => optional($batch->start_date)?->toDateString(),
                'scheduled_completion_date' => optional($batch->scheduled_completion_date)?->toDateString(),
                'batch_stage' => InspectionCatalog::batchStageLabel($batch->batch_stage),
                'candidate_strength' => $batch->candidate_strength,
            ])->all(),
            'inspector_name' => $user->name,
            'inspector_designation' => $user->roleEnum()->label(),
            'inspection_datetime' => now()->toDateTimeString(),
            'previous_inspection_reference' => $previous?->reference_number,
            'missing_fields' => $missing,
        ];
    }

    private function inspectionSummary(Inspection $inspection): array
    {
        $inspection->loadMissing(['center', 'inspector', 'scores', 'answers.batch']);
        $score = $inspection->scores->firstWhere('score_scope', 'overall_centre')
            ?? $inspection->scores()->where('score_scope', 'overall_centre')->latest('id')->first();
        $completed = $inspection->status === 'submitted';
        $frozenStage = $completed ? ($inspection->basic_details['centre_stage'] ?? null) : null;
        $batchStages = collect($inspection->basic_details['batches'] ?? [])->pluck('batch_stage')->filter()->unique()->values()->all();
        if ($batchStages === []) {
            $batchStages = $inspection->answers->pluck('batch.batch_stage')->filter()->unique()->map(fn ($stage) => InspectionCatalog::batchStageLabel($stage))->values()->all();
        }

        return [
            'id' => $inspection->id,
            'reference_number' => $inspection->reference_number,
            'checklist_code' => $inspection->checklist_code,
            'status' => $inspection->status,
            'status_label' => $completed ? 'Completed' : 'Inspection in Progress',
            'scope' => $inspection->scope,
            'scope_label' => $inspection->scope === 'selected_batch' ? 'Selected Batch Inspection' : 'Full Centre Inspection',
            'center_id' => $inspection->center_id,
            'centre_name' => $inspection->basic_details['centre_name'] ?? $inspection->center?->name,
            'centre_stage' => $inspection->center?->centre_stage,
            'centre_stage_label' => $frozenStage ?: InspectionCatalog::centreStageLabel($inspection->center?->centre_stage),
            'batch_stage_labels' => $batchStages,
            'inspector_name' => $inspection->inspector?->name,
            'inspector_designation' => $inspection->inspector_designation,
            'started_at' => optional($inspection->started_at)?->toDateTimeString(),
            'submitted_at' => optional($inspection->submitted_at)?->toDateTimeString(),
            'inspection_date' => optional($inspection->submitted_at ?? $inspection->started_at)?->format('d F Y'),
            'compliance_percentage' => $completed ? $score?->compliance_percentage : null,
            'compliance_label' => $completed ? ($score?->scorable ? $score->compliance_percentage.'%' : 'Not Scorable') : 'Inspection in Progress',
            'compliance_name' => 'DDU-GKY 2.0 Maharashtra Compliance',
            'is_full_centre' => $inspection->scope !== 'selected_batch',
            'template_version' => $inspection->version?->version,
        ];
    }

    private function answerPayload(InspectionAnswer $answer, ?Inspection $inspection = null): array
    {
        $parameter = $answer->parameter;
        $assist = null;
        $snapshot = is_array($answer->values) ? ($answer->values['asset_assist_snapshot'] ?? null) : null;
        if ($inspection && $inspection->status === 'submitted' && is_array($snapshot)) {
            $assist = $snapshot;
        } elseif ($inspection && $inspection->status !== 'submitted' && in_array($parameter?->answer_type, ['quantity', 'compliance', 'candidate'], true)) {
            $category = match ($parameter?->code) {
                'B07' => 'IT',
                'B04' => 'FUR',
                'B62' => 'TAB',
                default => null,
            };
            if ($category || in_array($parameter?->answer_type, ['quantity'], true)) {
                $assist = $this->assets->inspectionAssist((int) $inspection->center_id, $category, $answer->inspection_batch_id);
                $assist['required_quantity'] = $parameter?->required_quantity;
                $assist['physically_verified_working_quantity'] = is_array($answer->values) ? ($answer->values['physically_verified_working_quantity'] ?? null) : null;
            }
        }

        return [
            'id' => $answer->id,
            'code' => $parameter?->code,
            'section' => $parameter?->section?->name_mr,
            'question_mr' => $parameter?->question_mr,
            'question_en' => $parameter?->question_en,
            'source_clause' => $parameter?->source_clause,
            'source_status' => $parameter?->source_status,
            'scope' => $parameter?->scope,
            'answer_type' => $parameter?->answer_type,
            'asset_assist' => $assist,
            'status' => $answer->status,
            'auto_status' => $answer->auto_status,
            'batch_name' => $answer->batch?->name,
            'trade_name' => $answer->batch?->trade_name,
            'batch_stage' => $answer->batch?->batch_stage,
            'batch_stage_label' => $answer->batch ? InspectionCatalog::batchStageLabel($answer->batch->batch_stage) : null,
            'remarks_mr' => $answer->remarks_mr,
            'observation_mr' => $answer->observation_mr,
            'corrective_action_mr' => $answer->corrective_action_mr,
            'responsible_user_id' => $answer->responsible_user_id,
            'corrective_due_date' => optional($answer->corrective_due_date)?->toDateString(),
            'values' => $answer->values,
        ];
    }

    private function erpAssist(Inspection $inspection): array
    {
        if ($inspection->status === 'submitted') {
            return ['frozen' => true, 'note' => 'Submitted inspection snapshots are not replaced by later student, batch or asset changes.'];
        }

        $batches = InspectionBatch::query()->whereIn('id', $inspection->selected_batch_ids ?: [])->with('trainers')->get();

        return [
            'frozen' => false,
            'batches' => $batches->map(fn (InspectionBatch $batch) => $this->studentBatches->inspectionAssist($batch))->all(),
            'centre_assets' => $this->assets->inspectionAssist((int) $inspection->center_id),
            'note' => 'ERP data assists verification. It does not mark a requirement Compliant.',
        ];
    }

    public function history(User $user, ?int $centerId = null): array
    {
        $ids = $this->access->centerQuery($user)->pluck('id');
        if ($centerId) {
            $this->access->assertCanViewCenter($user, $centerId);
            $ids = collect([$centerId]);
        }

        return Inspection::query()
            ->with(['center', 'inspector', 'scores'])
            ->whereIn('center_id', $ids)
            ->latest('id')
            ->limit(200)
            ->get()
            ->map(fn (Inspection $inspection) => $this->inspectionSummary($inspection))
            ->all();
    }

    public function correctiveActionList(User $user, ?int $centerId = null): array
    {
        $ids = $this->access->centerQuery($user)->pluck('id');
        if ($centerId) {
            $this->access->assertCanViewCenter($user, $centerId);
            $ids = collect([$centerId]);
        }

        return InspectionCorrectiveAction::query()
            ->with(['inspection.center', 'assignee'])
            ->whereIn('center_id', $ids)
            ->latest('id')
            ->limit(200)
            ->get()
            ->map(fn (InspectionCorrectiveAction $action) => $this->correctivePayload($action))
            ->all();
    }

    public function saveDocumentVerification(User $user, Inspection $inspection, array $input): InspectionDocumentVerification
    {
        $this->access->assertCanInspectCenter($user, (int) $inspection->center_id);
        abort_unless($inspection->status !== 'submitted' || $user->isAdmin(), 422);
        $this->seedDocumentVerifications($inspection);

        $verification = InspectionDocumentVerification::query()
            ->where('inspection_id', $inspection->id)
            ->whereKey((int) ($input['verification_id'] ?? 0))
            ->firstOrFail();

        $status = (string) ($input['status'] ?? $verification->status);
        abort_unless(in_array($status, ['compliant', 'non_compliant', 'not_applicable', 'not_yet_due', 'not_verified'], true), 422);

        $reusePath = $verification->reuse_path;
        $reuseId = (int) ($input['reuse_verification_id'] ?? 0);
        if ($reuseId > 0) {
            $source = InspectionDocumentVerification::query()->with(['inspection', 'type'])->findOrFail($reuseId);
            $this->access->assertCanViewInspection($user, $source->inspection);
            abort_unless((int) $source->inspection?->center_id === (int) $inspection->center_id, 403);
            abort_if(in_array($source->type?->code, ['DOC05', 'DOC06'], true), 403);
            abort_unless(filled($source->reuse_path), 422);
            $reusePath = $source->reuse_path;
        }

        $verification->forceFill([
            'status' => $status,
            'reference_number' => $input['reference_number'] ?? $verification->reference_number,
            'issue_date' => $input['issue_date'] ?? $verification->issue_date,
            'expiry_date' => $input['expiry_date'] ?? $verification->expiry_date,
            'remarks_mr' => $input['remarks_mr'] ?? $verification->remarks_mr,
            'reuse_path' => $reusePath,
            'verified_by_user_id' => $user->id,
            'verified_at' => now(),
        ])->save();

        $this->audit($inspection, $user, 'document_verified', ['verification_id' => $verification->id, 'status' => $status]);

        return $verification->fresh('type');
    }

    public function storeDocumentEvidence(User $user, Inspection $inspection, InspectionDocumentVerification $verification, UploadedFile $file): InspectionDocumentVerification
    {
        $this->access->assertCanViewInspection($user, $inspection);
        abort_unless((int) $verification->inspection_id === (int) $inspection->id, 404);
        abort_unless($this->access->canInspect($user) || $this->access->canSubmitRectification($user), 403);

        $evidence = $this->storeEvidence($user, $inspection, $file);
        $verification->forceFill([
            'reuse_path' => $evidence->path,
            'verified_by_user_id' => $user->id,
            'verified_at' => now(),
        ])->save();

        return $verification->fresh(['type', 'verifier']);
    }

    public function downloadDocument(User $user, Inspection $inspection, InspectionDocumentVerification $verification)
    {
        $this->access->assertCanViewInspection($user, $inspection);
        abort_unless((int) $verification->inspection_id === (int) $inspection->id, 404);
        abort_unless(filled($verification->reuse_path), 404);

        return Storage::disk('local')->download($verification->reuse_path, basename((string) $verification->reuse_path));
    }

    private function seedDocumentVerifications(Inspection $inspection): void
    {
        $this->master->ensureSeeded();
        foreach (InspectionDocumentType::query()->orderBy('sort_order')->get() as $type) {
            InspectionDocumentVerification::query()->firstOrCreate(
                [
                    'inspection_id' => $inspection->id,
                    'inspection_document_type_id' => $type->id,
                    'inspection_batch_id' => null,
                    'admission_id' => null,
                ],
                ['status' => 'not_verified'],
            );
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function documentPayload(Inspection $inspection): array
    {
        return $inspection->documentVerifications->map(function (InspectionDocumentVerification $row): array {
            return [
                'id' => $row->id,
                'code' => $row->type?->code,
                'name_mr' => $row->type?->name_mr,
                'name_en' => $row->type?->name_en,
                'label_mr' => $row->type?->label_mr,
                'status' => $row->status,
                'reference_number' => $row->reference_number,
                'issue_date' => optional($row->issue_date)?->toDateString(),
                'expiry_date' => optional($row->expiry_date)?->toDateString(),
                'verified_by_user_id' => $row->verified_by_user_id,
                'verified_by_name' => $row->verifier?->name,
                'verified_at' => optional($row->verified_at)?->format('d F Y H:i'),
                'remarks_mr' => $row->remarks_mr,
                'has_document' => filled($row->reuse_path),
                'confidential' => in_array($row->type?->code, ['DOC05', 'DOC06'], true),
            ];
        })->values()->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function reusableDocuments(Inspection $inspection): array
    {
        return InspectionDocumentVerification::query()
            ->with(['type', 'inspection'])
            ->whereHas('inspection', fn ($query) => $query->where('center_id', $inspection->center_id)->where('id', '!=', $inspection->id))
            ->whereNotNull('reuse_path')
            ->whereHas('type', fn ($query) => $query->whereNotIn('code', ['DOC05', 'DOC06']))
            ->latest('id')
            ->limit(50)
            ->get()
            ->map(fn (InspectionDocumentVerification $row) => [
                'verification_id' => $row->id,
                'inspection_id' => $row->inspection_id,
                'code' => $row->type?->code,
                'name_mr' => $row->type?->name_mr,
                'reference_number' => $row->inspection?->reference_number,
            ])
            ->values()
            ->all();
    }

    /**
     * @return list<array{id: int, name: string, role: string}>
     */
    private function centreStaff(?Center $center): array
    {
        if (! $center instanceof Center) {
            return [];
        }

        $center->loadMissing(['centerManagers', 'primaryCenterManager', 'coordinators']);
        $users = collect([$center->primaryCenterManager])
            ->merge($center->centerManagers)
            ->merge($center->coordinators)
            ->filter()
            ->unique('id')
            ->values();

        return $users->map(fn (User $user) => [
            'id' => $user->id,
            'name' => $user->name,
            'role' => $user->roleEnum()->label(),
        ])->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function correctivePayload(InspectionCorrectiveAction $action): array
    {
        $action->loadMissing(['assignee', 'inspection.center']);

        return [
            'id' => $action->id,
            'inspection_id' => $action->inspection_id,
            'center_id' => $action->center_id,
            'centre_name' => $action->inspection?->center?->name,
            'status' => $action->status,
            'observation_mr' => $action->observation_mr,
            'corrective_action_mr' => $action->corrective_action_mr,
            'rectification_remarks_mr' => $action->rectification_remarks_mr,
            'assigned_to_user_id' => $action->assigned_to_user_id,
            'assignee_name' => $action->assignee?->name,
            'due_date' => optional($action->due_date)?->format('d F Y'),
            'source_reference' => $action->source_reference,
            'task_id' => $action->task_id,
        ];
    }

    private function audit(Inspection $inspection, User $user, string $action, array $context): void
    {
        InspectionAuditLog::query()->create([
            'inspection_id' => $inspection->id,
            'actor_user_id' => $user->id,
            'action' => $action,
            'context' => $context,
        ]);
    }
}
