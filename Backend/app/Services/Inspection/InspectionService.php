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
use App\Models\InspectionCorrectionAudit;
use App\Models\InspectionOfficialApproval;
use App\Models\InspectionParameter;
use App\Models\ProjectReadinessRecord;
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
        private readonly InspectionMeasurementService $measurements,
        private readonly InspectionCompletionService $completion,
    ) {}

    public function dashboard(User $user, array $filters = []): array
    {
        $this->master->ensureSeeded();
        $type = $this->normalizeType($filters['inspection_type'] ?? $filters['type'] ?? null);
        $centers = $this->access->eligibleCenterQuery($user)->with('scheme')->orderBy('name')->get();
        $centerIds = $centers->pluck('id');
        $inspections = Inspection::query()->whereIn('center_id', $centerIds)
            ->when($type, fn ($query) => $query->where(function ($inner) use ($type): void {
                $inner->where('inspection_type', $type)->orWhere(function ($legacy) use ($type): void {
                    if ($type === InspectionCatalog::TYPE_REGULAR) {
                        $legacy->whereNull('inspection_type');
                    }
                    if ($type === InspectionCatalog::TYPE_PRE_TRAINING) {
                        $legacy->whereIn('inspection_type', [
                            InspectionCatalog::TYPE_PER,
                            InspectionCatalog::TYPE_TRAINING_CENTRE_DD,
                            InspectionCatalog::TYPE_RESIDENTIAL_DD,
                        ]);
                    }
                });
            }));
        $completed = (clone $inspections)->whereIn('status', InspectionCatalog::finalizedStatuses())->count();
        $pending = (clone $inspections)->whereIn('status', InspectionCatalog::openInspectionStatuses())->count();
        $openActions = InspectionCorrectiveAction::query()->whereIn('center_id', $centerIds)->whereNotIn('status', ['resolved'])->count();
        $overdue = InspectionCorrectiveAction::query()->whereIn('center_id', $centerIds)->whereNotIn('status', ['resolved'])->whereDate('due_date', '<', now()->toDateString())->count();

        $latestScores = [];
        foreach ($centers as $center) {
            $latest = Inspection::query()->where('center_id', $center->id)->whereIn('status', InspectionCatalog::finalizedStatuses())->where('scope', 'full_centre')->latest('submitted_at')->first();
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
            'centres' => $centers->map(fn (Center $center) => $this->centreCard($center, $user, $type ?: InspectionCatalog::TYPE_REGULAR))->values()->all(),
            'modules' => [
                $this->moduleSummary($user, InspectionCatalog::TYPE_PER),
                $this->moduleSummary($user, InspectionCatalog::TYPE_TRAINING_CENTRE_DD),
                $this->moduleSummary($user, InspectionCatalog::TYPE_RESIDENTIAL_DD),
                $this->moduleSummary($user, InspectionCatalog::TYPE_REGULAR),
            ],
            'structure' => [
                'card' => 'Center Inspection',
                'groups' => [
                    [
                        'code' => 'pre_training',
                        'label' => 'Pre-Training Readiness',
                        'options' => [
                            ['code' => InspectionCatalog::TYPE_PER, 'label' => InspectionCatalog::typeLabel(InspectionCatalog::TYPE_PER), 'level' => 'project'],
                            ['code' => InspectionCatalog::TYPE_TRAINING_CENTRE_DD, 'label' => InspectionCatalog::typeLabel(InspectionCatalog::TYPE_TRAINING_CENTRE_DD), 'level' => 'centre'],
                            ['code' => InspectionCatalog::TYPE_RESIDENTIAL_DD, 'label' => InspectionCatalog::typeLabel(InspectionCatalog::TYPE_RESIDENTIAL_DD), 'level' => 'facility'],
                        ],
                    ],
                    [
                        'code' => 'regular',
                        'label' => 'Regular Centre Inspection',
                        'options' => [
                            ['code' => InspectionCatalog::TYPE_REGULAR, 'label' => 'Ongoing Centre Inspection', 'level' => 'centre'],
                        ],
                    ],
                ],
            ],
            'review_queue' => $this->reviewQueue($user),
            'inspection_type' => $type,
            'permissions' => [
                'can_inspect' => $this->access->canInspect($user),
                'can_review' => $this->access->canReviewInspection($user),
                'can_qa_verify' => $this->access->canQaVerify($user),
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
        $center = $this->access->assertCanViewEligibleCenter($user, $centerId);
        $center->load(['scheme', 'primaryCenterManager', 'centerManagers']);
        $batches = InspectionBatch::query()->where('center_id', $center->id)->where('is_active', true)->orderBy('name')->get();
        $latest = Inspection::query()->where('center_id', $center->id)->whereIn('status', InspectionCatalog::finalizedStatuses())->latest('submitted_at')->first();

        return [
            'centre' => $this->centreCard($center, $user),
            'profile' => $this->basicDetails($user, $center, $batches),
            'inspector_name' => $user->name,
            'inspector_role' => $user->roleEnum()->label(),
            'inspection_date' => now()->format('d F Y'),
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
        $requestedChecklist = strtoupper((string) ($input['checklist'] ?? ''));
        $type = $this->normalizeType($input['inspection_type'] ?? null)
            ?: match ($requestedChecklist) {
                InspectionCatalog::CHECKLIST_PTR => InspectionCatalog::TYPE_PRE_TRAINING,
                InspectionCatalog::CHECKLIST_PER => InspectionCatalog::TYPE_PER,
                InspectionCatalog::CHECKLIST_TC => InspectionCatalog::TYPE_TRAINING_CENTRE_DD,
                InspectionCatalog::CHECKLIST_RF => InspectionCatalog::TYPE_RESIDENTIAL_DD,
                default => InspectionCatalog::TYPE_REGULAR,
            };
        if ($type === InspectionCatalog::TYPE_PRE_TRAINING || $requestedChecklist === InspectionCatalog::CHECKLIST_PTR) {
            throw ValidationException::withMessages(['inspection_type' => 'Select Project Execution Readiness (PER), Due Diligence of Training Centre, or Due Diligence of Residential Facilities.']);
        }
        $checklist = InspectionCatalog::checklistForType($type);
        if ($requestedChecklist === 'A') {
            throw ValidationException::withMessages(['checklist' => 'Checklist A is no longer available. Use Pre-Training Readiness or Regular Centre Inspection.']);
        }
        if (! InspectionCatalog::isCurrentExcelType($type)) {
            throw ValidationException::withMessages(['inspection_type' => 'Select a current Excel inspection module.']);
        }
        if ($type === InspectionCatalog::TYPE_RESIDENTIAL_DD && ! in_array($center->residential_type, ['residential', 'hybrid'], true)) {
            throw ValidationException::withMessages(['center_id' => 'Residential due diligence is available only for centres with a residential facility.']);
        }

        $scheme = $center->scheme;
        if (! $this->applicability->schemeEligibleForChecklistB($scheme)) {
            throw ValidationException::withMessages(['center_id' => 'This project is not evaluated under DDU-GKY 2.0 until the applicable scheme version is confirmed.']);
        }

        $currentVersion = InspectionCatalog::currentVersionForType($type);
        $existingDraft = Inspection::query()
            ->where('center_id', $center->id)
            ->where('inspection_type', $type)
            ->whereHas('version', fn ($query) => $query->where('version', $currentVersion))
            ->whereIn('status', ['draft', 'verification_pending', 'returned_for_correction'])
            ->latest('id')
            ->first();
        if ($existingDraft instanceof Inspection) {
            return $existingDraft->fresh(['answers.parameter.section', 'center', 'version']);
        }

        $idempotency = trim((string) ($input['idempotency_key'] ?? ''));
        if ($idempotency !== '') {
            $existing = Inspection::query()->where('idempotency_key', $idempotency)->first();
            if ($existing instanceof Inspection) {
                return $existing;
            }
        }

        $version = $this->master->activeVersion($checklist);
        $scope = InspectionCatalog::isPreTrainingFamily($type) ? 'full_centre' : (string) ($input['scope'] ?? 'full_centre');
        abort_unless(in_array($scope, ['full_centre', 'selected_batch', 'common_centre'], true), 422);
        $batchIds = array_values(array_unique(array_map('intval', $input['batch_ids'] ?? [])));
        if ($scope === 'selected_batch' && $batchIds === []) {
            throw ValidationException::withMessages(['batch_ids' => 'Select at least one batch for an individual batch inspection.']);
        }

        return DB::transaction(function () use ($user, $center, $scheme, $version, $scope, $batchIds, $idempotency, $input, $type, $checklist) {
            $batches = InspectionCatalog::isPreTrainingFamily($type) || $scope === 'common_centre'
                ? collect()
                : InspectionBatch::query()->where('center_id', $center->id)->where('is_active', true)
                    ->when($scope === 'selected_batch', fn ($query) => $query->whereIn('id', $batchIds))
                    ->get();

            $inspection = Inspection::query()->create([
                'checklist_code' => $checklist,
                'inspection_type' => $type,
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
                'previous_inspection_id' => Inspection::query()->where('center_id', $center->id)->where('inspection_type', $type)->whereIn('status', InspectionCatalog::finalizedStatuses())->latest('submitted_at')->value('id'),
                'basic_details' => $this->basicDetails($user, $center, $batches),
            ]);
            $inspection->forceFill([
                'reference_number' => 'INS-'.str_pad((string) $inspection->id, 6, '0', STR_PAD_LEFT),
            ])->save();

            $this->seedAnswers($inspection, $center, $batches);
            $this->seedDocumentVerifications($inspection, $center, $batches);
            $this->audit($inspection, $user, 'started', ['scope' => $scope]);

            return $inspection->fresh(['answers.parameter.section', 'center', 'version']);
        });
    }

    public function show(User $user, Inspection $inspection): array
    {
        $this->access->assertCanViewInspection($user, $inspection);
        if (! $inspection->isFinalized()) {
            $this->ensureAnswers($inspection);
            $inspection->loadMissing('center');
            $batchIds = array_values(array_filter(array_map('intval', $inspection->selected_batch_ids ?? [])));
            $batches = InspectionBatch::query()->where('center_id', $inspection->center_id)->where('is_active', true)
                ->when($inspection->scope === 'common_centre', fn ($query) => $query->whereRaw('1 = 0'))
                ->when($batchIds !== [], fn ($query) => $query->whereIn('id', $batchIds))
                ->get();
            if ($inspection->center instanceof Center) {
                $this->seedDocumentVerifications($inspection, $inspection->center, $batches);
            }
        }
        $inspection->load(['answers.parameter.section', 'answers.batch', 'answers.admission', 'answers.evidence', 'center.scheme', 'center.centerManagers', 'center.primaryCenterManager', 'center.coordinators', 'inspector', 'scores', 'correctiveActions.assignee', 'version.template', 'documentVerifications.type', 'documentVerifications.verifier', 'documentVerifications.batch']);

        $answers = $this->groupedMasterAnswers($inspection);

        return [
            'inspection' => $this->inspectionSummary($inspection),
            'basic_details' => $inspection->basic_details,
            'answers' => $answers,
            'section_progress' => $this->sectionProgress($answers),
            'erp_assist' => $this->erpAssist($inspection),
            'scores' => $this->visibleScores($inspection),
            'official_approvals' => $this->officialApprovals($inspection),
            'correction_audits' => $inspection->correctionAudits()->with('corrector')->latest('id')->get(),
            'documents' => $this->documentPayload($inspection->fresh(['documentVerifications.type', 'documentVerifications.verifier'])),
            'reusable_documents' => $this->reusableDocuments($inspection),
            'staff' => $this->centreStaff($inspection->center),
            'corrective_actions' => $inspection->correctiveActions->map(fn (InspectionCorrectiveAction $action) => $this->correctivePayload($action))->values()->all(),
            'answers_meta' => InspectionCatalog::answerStatuses(),
            'permissions' => [
                'can_inspect' => $this->access->canInspect($user) && ($inspection->isOpenForInspection() || ($inspection->status === 'pending_qa_verification' && $user->isQaTeam())),
                'can_review' => $this->access->canReviewInspection($user),
                'can_qa_verify' => $this->access->canQaVerify($user) && $inspection->status === 'pending_qa_verification',
                'can_finalize' => $this->access->canReviewInspection($user) && $inspection->status === 'pending_coordinator_review',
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
        $this->assertCanEditAnswers($user, $inspection);

        $answer = InspectionAnswer::query()
            ->where('inspection_id', $inspection->id)
            ->whereKey((int) ($input['answer_id'] ?? 0))
            ->firstOrFail();
        $answer->loadMissing('parameter');
        $inspection->loadMissing('center');

        $values = is_array($input['values'] ?? null) ? $input['values'] : (is_array($answer->values) ? $answer->values : []);
        foreach (['actual', 'actual_quantity', 'available_quantity', 'functional_quantity', 'length', 'width', 'height', 'required', 'details', 'selection', 'amount'] as $field) {
            if (array_key_exists($field, $input)) {
                $values[$field] = $input[$field];
            }
        }
        if (array_key_exists('length', $input) && array_key_exists('width', $input) && is_numeric($input['length']) && is_numeric($input['width']) && ! array_key_exists('actual', $input)) {
            $values['actual'] = (float) $input['length'] * (float) $input['width'];
        }
        if (array_key_exists('actual', $input) && ! array_key_exists('length', $input) && ! array_key_exists('width', $input)) {
            unset($values['length'], $values['width']);
        }

        $draft = filter_var($input['draft'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $manualStatus = isset($input['status']) ? (string) $input['status'] : null;
        if (in_array($manualStatus, ['compliant', 'non_compliant'], true)) {
            $manualStatus = $manualStatus === 'compliant' ? 'yes' : 'no';
        }
        $measurement = null;
        $parameter = $answer->parameter;
        if ($parameter?->isDetails() && ! $parameter->isMeasurable() && $parameter->requires_yes_no !== true) {
            $recorded = trim((string) ($values['details'] ?? $values['selection'] ?? $values['amount'] ?? $input['remarks_mr'] ?? ''));
            $status = $manualStatus === 'not_applicable' ? 'not_applicable' : ($recorded !== '' ? 'recorded' : ($draft ? ($answer->status ?: 'not_verified') : 'not_verified'));
        } elseif ($parameter?->isMeasurable() || isset($values['actual']) || isset($values['actual_quantity']) || isset($values['length'])) {
            $measurement = $this->measurements->evaluate($parameter, $inspection->center ?? Center::query()->findOrFail($inspection->center_id), $values, $draft ? null : $manualStatus);
            $values = $measurement['values'];
            $status = $this->resolvedAnswerStatus($answer, $parameter, $measurement['status'], $manualStatus, $draft);
        } else {
            $status = $manualStatus ?: ($draft ? ($answer->status ?: 'not_verified') : $answer->status);
            $status = match ($status) {
                'compliant' => 'yes',
                'non_compliant' => 'no',
                'pass' => 'yes',
                'fail' => 'no',
                default => $status ?: 'not_verified',
            };
            if ($status === 'partially_available' && ! $this->allowsPartial($parameter)) {
                throw ValidationException::withMessages(['status' => 'Partially Available is not applicable to this question.']);
            }
            if ($status === 'not_applicable' && $parameter?->allowsNotApplicable() !== true && ! in_array($answer->auto_status, ['not_applicable', 'not_yet_due'], true)) {
                throw ValidationException::withMessages(['status' => 'Not Applicable is not permitted for this question.']);
            }
        }
        abort_unless(array_key_exists($status, InspectionCatalog::answerStatuses()) || in_array($status, ['compliant', 'non_compliant'], true), 422);

        if (in_array($answer->auto_status, ['not_applicable', 'not_yet_due'], true) && $status !== $answer->auto_status) {
            if (blank($input['override_reason'] ?? null)) {
                throw ValidationException::withMessages(['override_reason' => 'Authorized overrides require a reason, supporting evidence and approval.']);
            }
            $answer->override_requested = true;
            $answer->override_reason = (string) $input['override_reason'];
            $answer->override_status = 'pending';
        }

        if (! in_array($answer->auto_status, ['not_applicable', 'not_yet_due'], true)
            && in_array($status, ['not_applicable', 'not_yet_due'], true)) {
            $reason = trim((string) ($input['override_reason'] ?? $input['remarks_mr'] ?? ''));
            if ($reason === '') {
                throw ValidationException::withMessages(['remarks_mr' => 'Not Applicable and Not Yet Due answers require a recorded applicability reason. Applicable questions cannot be excluded without a reason.']);
            }
            if ($parameter?->allowsNotApplicable() !== true) {
                $answer->override_requested = true;
                $answer->override_reason = $reason;
                $answer->override_status = 'pending';
            }
        }

        if (! $draft && in_array($status, ['non_compliant', 'no', 'partially_available'], true)) {
            if (blank($input['remarks_mr'] ?? $answer->remarks_mr) && blank($input['observation_mr'] ?? $answer->observation_mr)) {
                throw ValidationException::withMessages(['remarks_mr' => 'Failed or partially available requirements require remarks.']);
            }
        }

        $originalStatus = $answer->status;
        $originalValues = $answer->values;
        if ($user->isCenterCoordinator() && $inspection->status === 'pending_coordinator_review') {
            $reason = trim((string) ($input['correction_reason'] ?? ''));
            if ($reason === '') {
                throw ValidationException::withMessages(['correction_reason' => 'Coordinator corrections require a mandatory reason.']);
            }
        }

        $answer->fill([
            'status' => $status,
            'values' => $values,
            'remarks_mr' => $input['remarks_mr'] ?? $answer->remarks_mr,
            'observation_mr' => $input['observation_mr'] ?? $answer->observation_mr,
            'corrective_action_mr' => $input['corrective_action_mr'] ?? $answer->corrective_action_mr,
            'responsible_user_id' => array_key_exists('responsible_user_id', $input) ? $input['responsible_user_id'] : ($answer->responsible_user_id ?: $user->id),
            'corrective_due_date' => array_key_exists('corrective_due_date', $input) ? $input['corrective_due_date'] : $answer->corrective_due_date,
            'required_value' => $measurement['required_value'] ?? $answer->required_value,
            'actual_value' => $measurement['actual_value'] ?? $answer->actual_value,
            'shortfall' => $measurement['shortfall'] ?? $answer->shortfall,
            'measurement_unit' => $measurement['unit'] ?? $answer->measurement_unit,
            'fulfillment_percentage' => $measurement['fulfillment_percentage'] ?? $answer->fulfillment_percentage,
            'original_status' => $answer->original_status ?: $originalStatus,
            'original_values' => $answer->original_values ?: $originalValues,
        ])->save();

        if ($user->isCenterCoordinator() && $inspection->status === 'pending_coordinator_review') {
            InspectionCorrectionAudit::query()->create([
                'inspection_id' => $inspection->id,
                'inspection_answer_id' => $answer->id,
                'original_status' => $originalStatus,
                'original_values' => $originalValues,
                'corrected_status' => $status,
                'corrected_values' => $values,
                'correction_reason' => (string) $input['correction_reason'],
                'corrected_by_user_id' => $user->id,
                'corrected_by_designation' => $user->roleEnum()->label(),
                'corrected_at' => now(),
            ]);
            if ($answer->parameter?->mandatory_readiness) {
                $inspection->forceFill([
                    'qa_reverification_required' => true,
                    'status' => 'pending_qa_verification',
                    'qa_certification_status' => 'reverification_required',
                ])->save();
            }
        }

        $details = is_array($inspection->basic_details) ? $inspection->basic_details : [];
        $details['last_answer_id'] = (int) ($input['last_answer_id'] ?? $answer->id);
        $details['draft_saved_at'] = now()->toDateTimeString();
        $details['inspector_user_id'] = $user->id;
        $details['inspector_name'] = $user->name;
        $details['inspector_designation'] = $user->roleEnum()->label();
        $inspection->forceFill([
            'basic_details' => $details,
            'inspector_user_id' => $inspection->inspector_user_id ?: $user->id,
            'inspector_designation' => $inspection->inspector_designation ?: $user->roleEnum()->label(),
        ])->save();

        if (InspectionCatalog::isProjectLevelType($inspection->inspection_type) && $inspection->scheme_id && $answer->parameter?->code) {
            ProjectReadinessRecord::query()->updateOrCreate(
                ['scheme_id' => $inspection->scheme_id, 'parameter_code' => $answer->parameter->code],
                [
                    'status' => $answer->status,
                    'values' => $answer->values,
                    'remarks' => $answer->remarks_mr,
                    'verified_by_user_id' => $user->id,
                    'verified_at' => now(),
                    'master_version' => $answer->parameter->master_version,
                ],
            );
        }

        $this->audit($inspection, $user, 'answer_saved', ['answer_id' => $answer->id, 'status' => $status, 'draft' => $draft]);

        return $answer->fresh('parameter');
    }

    public function submit(User $user, Inspection $inspection): Inspection
    {
        $this->access->assertCanInspectCenter($user, (int) $inspection->center_id);
        abort_unless($inspection->isOpenForInspection() || $inspection->status === 'pending_qa_verification', 422);

        $this->ensureAnswers($inspection);
        $incomplete = $this->incompleteSubmissionQuestions($inspection);
        if ($incomplete !== []) {
            $inspection->forceFill(['status' => 'verification_pending'])->save();
            throw ValidationException::withMessages([
                'status' => 'Final inspection submit is blocked until every applicable question is complete.',
                'questions' => $incomplete,
            ]);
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
            $needsQa = $user->isCenterManager() || $inspection->qa_reverification_required;
            $inspection->forceFill([
                'status' => $needsQa ? 'pending_qa_verification' : 'pending_coordinator_review',
                'submitted_at' => now(),
                'qa_certification_status' => $user->isQaTeam() ? 'qa_verified' : ($needsQa ? 'pending' : $inspection->qa_certification_status),
                'qa_verified_by_user_id' => $user->isQaTeam() ? $user->id : $inspection->qa_verified_by_user_id,
                'qa_verified_at' => $user->isQaTeam() ? now() : $inspection->qa_verified_at,
                'qa_reverification_required' => false,
            ])->save();
            $this->syncProjectReadiness($inspection->fresh(['answers.parameter', 'center']));
            $this->scoring->persistSnapshots($inspection->fresh(['answers.parameter', 'answers.batch', 'center', 'version']));
            $this->audit($inspection, $user, 'submitted', ['status' => $inspection->status]);

            return $inspection->fresh(['scores', 'correctiveActions']);
        });
    }

    public function qaVerify(User $user, Inspection $inspection, array $input = []): Inspection
    {
        abort_unless($this->access->canQaVerify($user), 403);
        $this->access->assertCanViewCenter($user, (int) $inspection->center_id);
        abort_unless($inspection->status === 'pending_qa_verification', 422);
        $pending = $inspection->answers()->where('status', 'not_verified')->whereHas('parameter', fn ($query) => $query->where('enabled', true))->count();
        abort_if($pending > 0, 422);

        $inspection->forceFill([
            'status' => 'pending_coordinator_review',
            'qa_verified_by_user_id' => $user->id,
            'qa_verified_at' => now(),
            'qa_certification_status' => 'qa_verified',
            'qa_reverification_required' => false,
        ])->save();
        $this->audit($inspection, $user, 'qa_verified', $input);

        return $inspection->fresh();
    }

    public function returnForCorrection(User $user, Inspection $inspection, string $reason): Inspection
    {
        abort_unless($this->access->canReviewInspection($user), 403);
        $this->access->assertCanViewCenter($user, (int) $inspection->center_id);
        abort_unless(in_array($inspection->status, ['pending_coordinator_review', 'pending_qa_verification'], true), 422);
        abort_if(trim($reason) === '', 422);

        $inspection->forceFill([
            'status' => 'returned_for_correction',
            'return_reason' => $reason,
            'coordinator_reviewed_by_user_id' => $user->id,
            'coordinator_reviewed_at' => now(),
        ])->save();
        $this->audit($inspection, $user, 'returned_for_correction', ['reason' => $reason]);

        return $inspection->fresh();
    }

    public function finalize(User $user, Inspection $inspection): Inspection
    {
        abort_unless($this->access->canReviewInspection($user), 403);
        $this->access->assertCanViewCenter($user, (int) $inspection->center_id);
        abort_unless($inspection->status === 'pending_coordinator_review', 422);
        abort_if($inspection->qa_reverification_required, 422);
        $pending = $inspection->answers()->where('status', 'not_verified')->whereHas('parameter', fn ($query) => $query->where('enabled', true))->count();
        abort_if($pending > 0, 422);

        return DB::transaction(function () use ($user, $inspection) {
            $scores = $this->scoring->scoreInspection($inspection->fresh(['answers.parameter', 'answers.batch', 'center', 'version']));
            $inspection->forceFill([
                'status' => 'finalized',
                'finalized_at' => now(),
                'finalized_by_user_id' => $user->id,
                'coordinator_reviewed_by_user_id' => $user->id,
                'coordinator_reviewed_at' => now(),
                'internal_readiness_status' => $scores['overall']['readiness_status'] ?? null,
            ])->save();
            $this->scoring->persistSnapshots($inspection->fresh(['answers.parameter', 'answers.batch', 'center', 'version']));
            $this->createCorrectiveActions($user, $inspection->fresh(['answers.parameter', 'center']));
            $this->audit($inspection, $user, 'finalized', ['note' => 'Coordinator finalization is internal ERP approval, not government approval.']);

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
        abort_if((int) $action->assigned_to_user_id === (int) $user->id, 403);
        $this->access->assertCanViewCenter($user, (int) $action->center_id);

        $action->forceFill([
            'status' => $result === 'resolved' ? 'resolved' : 'reopened',
            'reviewed_at' => now(),
            'reviewed_by_user_id' => $user->id,
            'rectification_remarks_mr' => $remarks ?: $action->rectification_remarks_mr,
        ])->save();

        return $action->fresh();
    }

    public function storeEvidence(User $user, Inspection $inspection, UploadedFile $file, ?int $answerId = null, array $meta = []): InspectionEvidence
    {
        $this->access->assertCanViewInspection($user, $inspection);
        if (! $inspection->isFinalized()) {
            $this->assertCanEditAnswers($user, $inspection);
        }
        $mime = strtolower((string) $file->getMimeType());
        $extension = strtolower((string) $file->getClientOriginalExtension());
        $allowed = ['image/jpeg', 'image/jpg', 'image/png', 'image/webp', 'application/pdf'];
        $allowedExtensions = ['jpg', 'jpeg', 'png', 'webp', 'pdf'];
        if (! in_array($mime, $allowed, true) && in_array($extension, $allowedExtensions, true) && in_array($mime, ['application/octet-stream', 'binary/octet-stream', ''], true)) {
            $mime = $extension === 'pdf' ? 'application/pdf' : ($extension === 'png' ? 'image/png' : ($extension === 'webp' ? 'image/webp' : 'image/jpeg'));
        }
        if (! in_array($mime, $allowed, true)) {
            throw ValidationException::withMessages(['file' => 'Photo evidence must be a JPEG, PNG, or PDF file.']);
        }
        if ($file->getSize() > 8 * 1024 * 1024) {
            throw ValidationException::withMessages(['file' => 'Photo evidence must be 8 MB or smaller.']);
        }

        $kind = str_starts_with($mime, 'image/') ? 'photo' : 'document';
        $clientUploadId = trim((string) ($meta['client_upload_id'] ?? ''));
        if ($clientUploadId !== '') {
            $existing = InspectionEvidence::query()
                ->where('inspection_id', $inspection->id)
                ->where('client_upload_id', $clientUploadId)
                ->first();
            if ($existing instanceof InspectionEvidence) {
                return $existing;
            }
        }

        $latitude = isset($meta['latitude']) && is_numeric($meta['latitude']) ? (float) $meta['latitude'] : null;
        $longitude = isset($meta['longitude']) && is_numeric($meta['longitude']) ? (float) $meta['longitude'] : null;
        $accuracy = isset($meta['location_accuracy']) && is_numeric($meta['location_accuracy']) ? (float) $meta['location_accuracy'] : null;
        $capturedAt = null;
        if (filled($meta['captured_at'] ?? null)) {
            try {
                $capturedAt = \Carbon\Carbon::parse((string) $meta['captured_at']);
            } catch (\Throwable) {
                throw ValidationException::withMessages(['captured_at' => 'Photo evidence requires a valid capture date and time.']);
            }
        }
        if ($kind === 'photo') {
            if ($latitude === null || $longitude === null || $latitude < -90 || $latitude > 90 || $longitude < -180 || $longitude > 180 || ($latitude === 0.0 && $longitude === 0.0)) {
                throw ValidationException::withMessages(['latitude' => 'Photo evidence requires a valid GPS location captured with the photo.']);
            }
            if ($capturedAt === null) {
                throw ValidationException::withMessages(['captured_at' => 'Photo evidence requires the capture date and time.']);
            }
        }

        $answer = $answerId ? InspectionAnswer::query()->with('parameter')->where('inspection_id', $inspection->id)->whereKey($answerId)->first() : null;
        $path = $file->store('inspections/'.$inspection->id, 'local');
        $replaceId = (int) ($meta['replace_evidence_id'] ?? 0);
        $replaced = $replaceId > 0
            ? InspectionEvidence::query()->where('inspection_id', $inspection->id)->whereKey($replaceId)->first()
            : null;

        $created = InspectionEvidence::query()->create([
            'inspection_id' => $inspection->id,
            'inspection_answer_id' => $answerId,
            'disk' => 'local',
            'path' => $path,
            'original_name' => $file->getClientOriginalName(),
            'mime_type' => $mime,
            'size_bytes' => $file->getSize(),
            'kind' => $kind,
            'uploaded_by_user_id' => $user->id,
            'latitude' => $latitude,
            'longitude' => $longitude,
            'location_accuracy' => $accuracy,
            'captured_at' => $capturedAt,
            'client_upload_id' => $clientUploadId !== '' ? $clientUploadId : null,
            'center_id' => $inspection->center_id,
            'question_code' => $answer?->parameter?->code,
        ]);

        if ($replaced instanceof InspectionEvidence && (int) $replaced->id !== (int) $created->id) {
            Storage::disk($replaced->disk)->delete($replaced->path);
            $replaced->delete();
        }

        return $created;
    }

    public function deleteEvidence(User $user, Inspection $inspection, InspectionEvidence $evidence): void
    {
        $this->assertCanEditAnswers($user, $inspection);
        abort_unless((int) $evidence->inspection_id === (int) $inspection->id, 404);
        Storage::disk($evidence->disk)->delete($evidence->path);
        $evidence->delete();
    }

    public function changeCentreStage(User $user, Center $center, string $stage, string $reason): Center
    {
        abort_unless($this->access->canChangeStage($user), 403);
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
        $batches = InspectionCatalog::isPreTrainingFamily($inspection->inspection_type) || $inspection->scope === 'common_centre'
            ? collect()
            : InspectionBatch::query()->where('center_id', $center->id)->where('is_active', true)
                ->when($batchIds !== [], fn ($query) => $query->whereIn('id', $batchIds))
                ->get();
        $this->seedAnswers($inspection, $center, $batches);
    }

    private function seedAnswers(Inspection $inspection, Center $center, $batches): void
    {
        $hasPrevious = Inspection::query()->where('center_id', $center->id)->whereIn('status', InspectionCatalog::finalizedStatuses())->exists();
        $parameters = InspectionParameter::query()
            ->where('inspection_template_version_id', $inspection->inspection_template_version_id)
            ->orderBy('sort_order')
            ->get();

        foreach ($parameters as $parameter) {
            $scope = $parameter->repeat_scope ?: $parameter->scope;
            if (in_array($scope, ['centre', 'scheme', 'facility', 'room', 'trade'], true) || $parameter->scope === 'centre' || $parameter->scope === 'scheme' || ($parameter->requirement_level ?? '') === 'project') {
                $unitKey = match ($scope) {
                    'scheme' => 'scheme',
                    'facility' => 'facility',
                    'room' => 'room-1',
                    'trade' => 'trade-1',
                    default => ($parameter->scope === 'scheme' || ($parameter->requirement_level ?? '') === 'project') ? 'scheme' : 'centre',
                };
                $this->createUnit($inspection, $parameter, $center, null, null, $unitKey, $hasPrevious);
                continue;
            }

            if (($scope === 'candidate' || $parameter->scope === 'candidate') && $batches->isEmpty()) {
                for ($sample = 1; $sample <= 5; $sample++) {
                    $this->createUnit($inspection, $parameter, $center, null, null, 'sample-'.$sample, $hasPrevious);
                }
                continue;
            }

            foreach ($batches as $batch) {
                if ($scope === 'candidate' || $parameter->scope === 'candidate') {
                    $candidates = $batch->candidates()->limit(5)->get();
                    if ($candidates->isEmpty()) {
                        for ($sample = 1; $sample <= 5; $sample++) {
                            $this->createUnit($inspection, $parameter, $center, $batch, null, 'batch-'.$batch->id.'-sample-'.$sample, $hasPrevious);
                        }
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

        $status = $evaluation['status'] ?? 'not_verified';
        $values = ['applicability_reason' => $evaluation['reason'] ?? null];
        if (($parameter->requirement_level ?? '') === 'project' && $center->scheme_id) {
            $record = ProjectReadinessRecord::query()
                ->where('scheme_id', $center->scheme_id)
                ->where('parameter_code', $parameter->code)
                ->first();
            if ($record && ! in_array($status, ['not_applicable', 'not_yet_due'], true)) {
                $status = $record->status ?: $status;
                $values = array_merge($values, is_array($record->values) ? $record->values : [], ['reused_from_project' => true]);
            }
        }

        InspectionAnswer::query()->create([
            'inspection_id' => $inspection->id,
            'inspection_parameter_id' => $parameter->id,
            'unit_key' => $unitKey,
            'inspection_batch_id' => $batch?->id,
            'admission_id' => $candidate?->id,
            'status' => $status,
            'auto_status' => in_array($evaluation['status'], ['not_applicable', 'not_yet_due'], true) ? $evaluation['status'] : null,
            'values' => $values,
            'required_value' => $this->measurements->requiredValue($parameter, $center),
            'measurement_unit' => $parameter->measurement_unit,
        ]);
    }

    private function createCorrectiveActions(User $user, Inspection $inspection): void
    {
        foreach ($inspection->answers as $answer) {
            if (! in_array($answer->status, ['non_compliant', 'no', 'partially_available'], true)) {
                continue;
            }
            $key = 'insp-ca-'.$inspection->id.'-'.$answer->id;
            $existing = InspectionCorrectiveAction::query()->where('idempotency_key', $key)->first();
            if ($existing instanceof InspectionCorrectiveAction) {
                continue;
            }

            $assigneeId = (int) ($answer->responsible_user_id
                ?: $inspection->center?->primary_center_manager_id
                ?: $inspection->center?->centerManagers()->where('users.is_active', true)->where('users.is_center_login', false)->value('users.id'));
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
                'inspection_type' => $inspection->inspection_type ?: InspectionCatalog::TYPE_REGULAR,
                'parameter_code' => $answer->parameter?->code,
                'required_standard' => $answer->parameter?->required_standard,
                'actual_quantity' => $answer->actual_value,
                'shortfall' => $answer->shortfall,
            ]);
        }
    }

    private function centreCard(Center $center, ?User $user = null, string $type = InspectionCatalog::TYPE_REGULAR): array
    {
        $typeFilter = function ($query) use ($type): void {
            $query->where('inspection_type', $type);
            if ($type === InspectionCatalog::TYPE_REGULAR) {
                $query->orWhereNull('inspection_type');
            }
        };
        $currentVersion = InspectionCatalog::currentVersionForType($type);
        $draftVersions = $currentVersion !== null
            ? [$currentVersion]
            : [InspectionCatalog::VERSION_PER, InspectionCatalog::VERSION_TC, InspectionCatalog::VERSION_RF, InspectionCatalog::VERSION_B2];
        $draft = Inspection::query()->where('center_id', $center->id)->where($typeFilter)
            ->whereHas('version', fn ($version) => $version->whereIn('version', $draftVersions))
            ->whereIn('status', ['draft', 'verification_pending', 'returned_for_correction', 'pending_qa_verification', 'pending_coordinator_review'])->latest('id')->first();
        $submitted = Inspection::query()->with('inspector')->where('center_id', $center->id)->where($typeFilter)->whereIn('status', InspectionCatalog::finalizedStatuses())->where('scope', 'full_centre')->latest('submitted_at')->first();
        $latestAny = Inspection::query()->with('inspector')->where('center_id', $center->id)->where($typeFilter)->whereIn('status', InspectionCatalog::finalizedStatuses())->latest('submitted_at')->first();
        $awaitingReview = $draft instanceof Inspection && filled($draft->submitted_at);
        $scored = $submitted ?? ($awaitingReview ? $draft->loadMissing(['inspector', 'scores', 'version']) : null);
        $score = $scored?->scores()->where('score_scope', 'overall_centre')->latest('id')->first();
        $stage = $center->centre_stage ?: 'pre_opening_inspection';
        $canInspect = $user instanceof User && $this->access->canInspect($user);
        $hasCompleted = $scored instanceof Inspection || $latestAny instanceof Inspection;
        $inProgress = $draft instanceof Inspection && in_array($draft->status, ['draft', 'verification_pending', 'returned_for_correction'], true);
        $completion = $inProgress ? $this->completion->summarize($draft->loadMissing(['answers.parameter', 'answers.evidence', 'version'])) : null;
        $complianceLabel = 'Not Inspected';
        if ($inProgress) {
            $complianceLabel = 'Inspection Completion';
        } elseif ($scored instanceof Inspection) {
            $complianceLabel = $score?->scorable ? $score->compliance_percentage.'%' : 'Not Scorable';
        } elseif ($latestAny instanceof Inspection) {
            $complianceLabel = 'Partial inspection recorded';
        }
        $report = $scored ?? $latestAny;
        $inspector = $report?->inspector;
        $pendingReview = $draft instanceof Inspection && in_array($draft->status, ['pending_qa_verification', 'pending_coordinator_review'], true);
        $canViewReports = $user instanceof User && $this->access->canViewReports($user);

        return [
            'id' => $center->id,
            'name' => $center->name,
            'code' => $center->code,
            'stage' => $stage,
            'stage_label' => InspectionCatalog::centreStageLabel($stage),
            'stage_style' => InspectionCatalog::centreStages()[$stage] ?? InspectionCatalog::centreStages()['pre_opening_inspection'],
            'batch_count' => InspectionBatch::query()->where('center_id', $center->id)->where('is_active', true)->count(),
            'latest_compliance' => $inProgress ? ($completion['percentage'] ?? 0) : ($scored instanceof Inspection ? $score?->compliance_percentage : null),
            'compliance_label' => $complianceLabel,
            'completion_percentage' => $completion['percentage'] ?? ($scored instanceof Inspection ? 100 : null),
            'completed_master_questions' => $completion['completed'] ?? ($scored instanceof Inspection ? ($scored->version?->parameters()->where('enabled', true)->count()) : null),
            'total_master_questions' => $completion['total'] ?? ($scored?->version?->parameters()->where('enabled', true)->count()),
            'score_kind' => $inProgress ? 'completion' : ($scored instanceof Inspection ? 'compliance' : 'none'),
            'compliance_name' => 'DDU-GKY 2.0 Maharashtra Compliance',
            'open_observations' => InspectionCorrectiveAction::query()->where('center_id', $center->id)->where('status', '!=', 'resolved')->count(),
            'last_inspection_date' => optional($report?->submitted_at)?->format('d F Y'),
            'last_inspection_id' => $report?->id,
            'last_inspector_name' => $inspector?->name,
            'last_inspector_role' => $report?->inspector_designation,
            'draft_inspection_id' => $draft?->id,
            'review_inspection_id' => $pendingReview ? $draft->id : null,
            'inspection_type' => $type,
            'inspection_type_label' => InspectionCatalog::typeLabel($type),
            'inspection_status' => $draft instanceof Inspection ? InspectionCatalog::statusLabel($draft->status) : ($hasCompleted ? 'Finalized' : 'Not Inspected'),
            'can_continue' => $canInspect && $draft instanceof Inspection && (
                in_array($draft->status, ['draft', 'verification_pending', 'returned_for_correction'], true)
                || ($user instanceof User && $user->isQaTeam() && $draft->status === 'pending_qa_verification')
            ),
            'scope' => $report?->scope,
            'can_start' => $canInspect && ! $draft instanceof Inspection,
            'can_view_report' => $report instanceof Inspection && $canViewReports,
            'can_view_draft_report' => $inProgress && $canViewReports,
            'can_share_pdf' => $report instanceof Inspection && $canViewReports,
            'can_open_review' => $pendingReview && $canViewReports,
            'start_label' => $hasCompleted ? 'Start New Inspection' : 'Start Inspection',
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
        $managerNames = $center->centerManagers
            ->reject(fn (User $user): bool => $user->isCenterLogin())
            ->pluck('name')
            ->filter()
            ->unique()
            ->join(', ');
        $manager = $center->primaryCenterManager ?: $center->centerManagers->first();
        $previous = Inspection::query()->where('center_id', $center->id)->whereIn('status', InspectionCatalog::finalizedStatuses())->latest('submitted_at')->first();
        $missing = [];
        foreach ([
            'pia_legal_name' => $scheme?->pia_legal_name,
            'prn' => $scheme?->prn,
            'sanction_number' => $scheme?->sanction_number,
            'scheme_version' => $scheme?->scheme_version,
            'centre_address' => $center->address,
            'residential_type' => $center->residential_type,
            'approved_capacity' => $center->approved_capacity,
            'centre_manager' => $managerNames !== '' ? $managerNames : $manager?->name,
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
            'centre_manager' => $managerNames !== '' ? $managerNames : $manager?->name,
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
        $inspection->loadMissing(['center', 'inspector', 'scores', 'answers.parameter', 'answers.evidence', 'answers.batch', 'qaVerifier', 'coordinatorReviewer', 'finalizer', 'version']);
        $score = $inspection->scores->firstWhere('score_scope', 'overall_centre')
            ?? $inspection->scores()->where('score_scope', 'overall_centre')->latest('id')->first();
        $completed = $inspection->isFinalized() || filled($inspection->submitted_at);
        $completion = $this->completion->summarize($inspection);
        $frozenStage = $completed ? ($inspection->basic_details['centre_stage'] ?? null) : null;
        $batchStages = collect($inspection->basic_details['batches'] ?? [])->pluck('batch_stage')->filter()->unique()->values()->all();
        if ($batchStages === []) {
            $batchStages = $inspection->answers->pluck('batch.batch_stage')->filter()->unique()->map(fn ($stage) => InspectionCatalog::batchStageLabel($stage))->values()->all();
        }

        return [
            'id' => $inspection->id,
            'reference_number' => $inspection->reference_number,
            'checklist_code' => $inspection->checklist_code,
            'inspection_type' => $inspection->inspection_type ?: InspectionCatalog::TYPE_REGULAR,
            'inspection_type_label' => InspectionCatalog::typeLabel($inspection->inspection_type ?: InspectionCatalog::TYPE_REGULAR),
            'master_entry_count' => $inspection->version?->parameters()->count(),
            'template_version' => $inspection->version?->version,
            'completion_percentage' => $completion['percentage'],
            'completed_master_questions' => $completion['completed'],
            'total_master_questions' => $completion['total'],
            'remaining_master_questions' => max(0, $completion['total'] - $completion['completed']),
            'completion_complete' => $completion['complete'],
            'status' => $inspection->status,
            'status_label' => InspectionCatalog::statusLabel($inspection->status),
            'scope' => $inspection->scope,
            'scope_label' => match ($inspection->scope) {
                'selected_batch' => 'Individual Batch Inspection',
                'common_centre' => 'Common Centre Inspection',
                default => 'Complete Centre Inspection',
            },
            'center_id' => $inspection->center_id,
            'centre_name' => $inspection->basic_details['centre_name'] ?? $inspection->center?->name,
            'centre_stage' => $inspection->center?->centre_stage,
            'centre_stage_label' => $frozenStage ?: InspectionCatalog::centreStageLabel($inspection->center?->centre_stage),
            'batch_stage_labels' => $batchStages,
            'inspector_name' => $inspection->inspector?->name,
            'inspector_designation' => $inspection->inspector_designation,
            'inspector_user_id' => $inspection->inspector_user_id,
            'last_answer_id' => $inspection->basic_details['last_answer_id'] ?? null,
            'draft_saved_at' => $inspection->basic_details['draft_saved_at'] ?? optional($inspection->updated_at)?->toDateTimeString(),
            'started_at' => optional($inspection->started_at)?->toDateTimeString(),
            'submitted_at' => optional($inspection->submitted_at)?->toDateTimeString(),
            'inspection_date' => optional($inspection->submitted_at ?? $inspection->started_at)?->format('d F Y'),
            'compliance_percentage' => $completed ? $score?->compliance_percentage : null,
            'compliance_label' => $completed ? ($score?->scorable ? $score->compliance_percentage.'%' : 'Not Scorable') : 'Inspection Completion',
            'final_compliance_score' => $completed ? ($score?->scorable ? $score->compliance_percentage : null) : null,
            'reviewed_by' => $inspection->coordinatorReviewer?->name ?? $inspection->finalizer?->name,
            'qa_verified_by' => $inspection->qaVerifier?->name,
            'compliance_name' => 'DDU-GKY 2.0 Maharashtra Compliance',
            'is_full_centre' => $inspection->scope !== 'selected_batch',
        ];
    }

    private function answerPayload(InspectionAnswer $answer, ?Inspection $inspection = null): array
    {
        $parameter = $answer->parameter;
        $assist = null;
        $snapshot = is_array($answer->values) ? ($answer->values['asset_assist_snapshot'] ?? null) : null;
        if ($inspection && $inspection->isFinalized() && is_array($snapshot)) {
            $assist = $snapshot;
        } elseif ($inspection && ! $inspection->isFinalized() && in_array($parameter?->answer_type, ['quantity', 'compliance', 'candidate', 'measurement'], true)) {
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
            'section' => $parameter?->section?->name_en ?: $parameter?->section?->name_mr,
            'section_en' => $parameter?->section?->name_en,
            'section_mr' => $parameter?->section?->name_mr,
            'question_mr' => $parameter?->question_mr,
            'question_en' => $parameter?->question_en,
            'checklist_id' => $parameter?->checklist_id ?: $parameter?->code,
            'item_number' => $parameter?->item_number,
            'source_clause' => $parameter?->source_clause ?: $parameter?->section?->source_clause,
            'sf_reference' => InspectionCatalog::verifiedSfReference($parameter?->source_clause, $parameter?->section?->source_clause) ?: $parameter?->source_clause,
            'sf_number' => $parameter?->source_clause,
            'allows_partial' => $this->allowsPartial($parameter),
            'allows_na' => $parameter?->allowsNotApplicable() === true,
            'negative_question' => (bool) $parameter?->negative_question,
            'scoring_hold' => (bool) $parameter?->scoring_hold,
            'source_note' => $parameter?->source_note,
            'response_type' => $parameter?->response_type,
            'requires_details' => $parameter?->isDetails() === true,
            'requires_yes_no' => $parameter?->requires_yes_no !== false,
            'selection_options' => $parameter?->selection_options ?? [],
            'repeat_scope' => $parameter?->repeat_scope ?: $parameter?->scope,
            'unit_key' => $answer->unit_key,
            'evidence_requirement' => $parameter?->evidence_requirement,
            'evidence' => $answer->evidence->map(fn (InspectionEvidence $evidence) => $this->evidencePayload($evidence))->values()->all(),
            'source_status' => $parameter?->source_status,
            'scope' => $parameter?->scope,
            'answer_type' => $parameter?->answer_type,
            'answer_mode' => $parameter?->isMeasurable() ? 'measurable' : 'qualitative',
            'description_mr' => $parameter?->description_mr ?: $parameter?->question_mr,
            'description_en' => $parameter?->description_en ?: $parameter?->question_en,
            'required_standard' => $parameter?->required_standard,
            'required_standard_en' => $parameter?->required_standard,
            'required_standard_mr' => $parameter?->required_standard_mr,
            'required_value' => $answer->required_value ?? ($inspection?->center ? $this->measurements->requiredValue($parameter, $inspection->center) : $parameter?->required_measurement),
            'actual_value' => $answer->actual_value,
            'shortfall' => $answer->shortfall,
            'measurement_unit' => $answer->measurement_unit ?: $parameter?->measurement_unit,
            'comparator' => $parameter?->comparator ?: 'minimum',
            'calculation_rule' => $parameter?->calculation_rule,
            'fulfillment_percentage' => $answer->fulfillment_percentage,
            'mandatory_readiness' => (bool) $parameter?->mandatory_readiness,
            'verification_status' => $parameter?->verification_status,
            'source_document' => $parameter?->source_document,
            'source_page' => $parameter?->source_page,
            'asset_assist' => $assist,
            'status' => $answer->status,
            'status_label' => InspectionCatalog::answerStatuses()[$answer->status]['label_en'] ?? $answer->status,
            'auto_status' => $answer->auto_status,
            'batch_name' => $answer->batch?->name,
            'trade_name' => $answer->batch?->trade_name,
            'batch_stage' => $answer->batch?->batch_stage,
            'batch_stage_label' => $answer->batch ? InspectionCatalog::batchStageLabel($answer->batch->batch_stage) : null,
            'candidate_name' => $answer->admission?->full_name,
            'repeat_label' => $this->repeatLabel($answer),
            'remarks_mr' => $answer->remarks_mr,
            'observation_mr' => $answer->observation_mr,
            'corrective_action_mr' => $answer->corrective_action_mr,
            'responsible_user_id' => $answer->responsible_user_id,
            'corrective_due_date' => optional($answer->corrective_due_date)?->toDateString(),
            'values' => $answer->values,
            'applicability_reason' => is_array($answer->values) ? ($answer->values['applicability_reason'] ?? $answer->override_reason) : $answer->override_reason,
            'excluded' => in_array($answer->status, ['not_applicable', 'not_yet_due'], true),
        ];
    }

    private function erpAssist(Inspection $inspection): array
    {
        if ($inspection->isFinalized()) {
            return ['frozen' => true, 'note' => 'Finalized inspection snapshots are not replaced by later student, batch or asset changes.'];
        }

        $batches = InspectionBatch::query()->whereIn('id', $inspection->selected_batch_ids ?: [])->with('trainers')->get();

        return [
            'frozen' => false,
            'batches' => $batches->map(fn (InspectionBatch $batch) => $this->studentBatches->inspectionAssist($batch))->all(),
            'centre_assets' => $this->assets->inspectionAssist((int) $inspection->center_id),
            'domain_lab_equipment' => $this->assets->inspectionAssist((int) $inspection->center_id)['domain_lab_equipment'] ?? ['equipment' => [], 'note' => 'Domain Lab Equipment quantities are a reference only.'],
            'note' => 'ERP data assists verification. It does not mark a requirement Compliant. Inspectors must independently verify Domain Lab Equipment before recording inspection answers.',
        ];
    }

    public function history(User $user, ?int $centerId = null): array
    {
        $ids = $this->access->eligibleCenterQuery($user)->pluck('id');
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
        $ids = $this->access->eligibleCenterQuery($user)->pluck('id');
        if ($centerId) {
            $this->access->assertCanViewEligibleCenter($user, $centerId);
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
        abort_unless(! $inspection->isFinalized() || $user->isAdmin(), 422);
        if (! $inspection->isFinalized()) {
            $inspection->loadMissing('center');
            $batchIds = array_values(array_filter(array_map('intval', $inspection->selected_batch_ids ?? [])));
            $batches = InspectionBatch::query()->where('center_id', $inspection->center_id)
                ->when($batchIds !== [], fn ($query) => $query->whereIn('id', $batchIds))
                ->get();
            if ($inspection->center instanceof Center) {
                $this->seedDocumentVerifications($inspection, $inspection->center, $batches);
            }
        }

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
        $verification->loadMissing('type');
        if (in_array($verification->type?->code, ['DOC05', 'DOC06'], true)) {
            abort_unless($this->access->canInspect($user) || $user->isAdmin() || $user->isCenterManager(), 403);
        }

        return Storage::disk('local')->download($verification->reuse_path, basename((string) $verification->reuse_path));
    }

    private function seedDocumentVerifications(Inspection $inspection, Center $center, $batches): void
    {
        if ($inspection->inspection_type === InspectionCatalog::TYPE_PRE_TRAINING) {
            return;
        }

        $this->master->ensureSeeded();
        $hasPrevious = Inspection::query()->where('center_id', $center->id)->whereIn('status', InspectionCatalog::finalizedStatuses())->where('id', '!=', $inspection->id)->exists();

        foreach (InspectionDocumentType::query()->orderBy('sort_order')->get() as $type) {
            $scope = $this->applicability->documentScope((string) $type->code);
            if ($scope === 'batch') {
                foreach ($batches as $batch) {
                    $this->createDocumentUnit($inspection, $type, $center, $batch, $hasPrevious);
                }
                continue;
            }

            $this->createDocumentUnit($inspection, $type, $center, null, $hasPrevious);
        }
    }

    private function createDocumentUnit(Inspection $inspection, InspectionDocumentType $type, Center $center, ?InspectionBatch $batch, bool $hasPrevious): void
    {
        $evaluation = $this->applicability->evaluateDocument((string) $type->code, $center, $batch, $hasPrevious);
        InspectionDocumentVerification::query()->firstOrCreate(
            [
                'inspection_id' => $inspection->id,
                'inspection_document_type_id' => $type->id,
                'inspection_batch_id' => $batch?->id,
                'admission_id' => null,
            ],
            [
                'status' => $evaluation['status'],
                'auto_status' => in_array($evaluation['status'], ['not_applicable', 'not_yet_due'], true) ? $evaluation['status'] : null,
                'applicability_reason' => $evaluation['reason'],
                'applicability_scope' => $evaluation['scope'],
            ],
        );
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
                'auto_status' => $row->auto_status,
                'applicability_reason' => $row->applicability_reason,
                'applicability_scope' => $row->applicability_scope ?: ($row->inspection_batch_id ? 'batch' : 'centre'),
                'batch_id' => $row->inspection_batch_id,
                'batch_name' => $row->batch?->name,
                'batch_stage_label' => $row->batch ? InspectionCatalog::batchStageLabel($row->batch->batch_stage) : null,
                'reference_number' => $row->reference_number,
                'issue_date' => optional($row->issue_date)?->toDateString(),
                'expiry_date' => optional($row->expiry_date)?->toDateString(),
                'verified_by_user_id' => $row->verified_by_user_id,
                'verified_by_name' => $row->verifier?->name,
                'verified_at' => optional($row->verified_at)?->format('d F Y H:i'),
                'remarks_mr' => $row->remarks_mr,
                'has_document' => filled($row->reuse_path),
                'confidential' => in_array($row->type?->code, ['DOC05', 'DOC06'], true),
                'excluded' => in_array($row->status, ['not_applicable', 'not_yet_due'], true),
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

    private function normalizeType(mixed $type): ?string
    {
        $value = strtolower(trim((string) $type));

        return in_array($value, InspectionCatalog::currentTypes(), true) ? $value : null;
    }

    private function allowsPartial(?InspectionParameter $parameter): bool
    {
        return $parameter?->allowsPartialAvailability() === true;
    }

    /**
     * @param  array{status: string, actual_value: ?float, required_value: ?float}  $measurement
     */
    private function resolvedAnswerStatus(InspectionAnswer $answer, ?InspectionParameter $parameter, string $computed, ?string $manualStatus, bool $draft): string
    {
        if ($manualStatus === 'partially_available' && ! $this->allowsPartial($parameter)) {
            throw ValidationException::withMessages(['status' => 'Partially Available is not applicable to this question.']);
        }

        if ($manualStatus !== null && $manualStatus !== '' && $manualStatus !== 'not_verified') {
            if (in_array($computed, ['yes', 'no', 'partially_available'], true) && $manualStatus !== $computed) {
                if ($draft) {
                    return $manualStatus;
                }
                throw ValidationException::withMessages(['status' => 'The selected answer does not match the actual SOP measurement.']);
            }

            return $manualStatus;
        }

        if ($draft) {
            $current = match ($answer->status) {
                'compliant' => 'yes',
                'non_compliant' => 'no',
                default => $answer->status,
            };
            if (in_array($current, ['yes', 'no', 'partially_available'], true) && in_array($computed, ['yes', 'no', 'partially_available'], true) && $current !== $computed) {
                return 'not_verified';
            }

            return $current ?: 'not_verified';
        }

        return $computed;
    }

    /**
     * @return list<array{answer_id: int, code: ?string, reason: string}>
     */
    private function incompleteSubmissionQuestions(Inspection $inspection): array
    {
        $inspection->loadMissing(['answers.parameter', 'answers.evidence']);
        $incomplete = [];
        foreach ($inspection->answers as $answer) {
            if ($this->completion->unitComplete($answer)) {
                continue;
            }
            $code = $answer->parameter?->code;
            if ($answer->status === 'not_verified' || blank($answer->status)) {
                $incomplete[] = ['answer_id' => $answer->id, 'code' => $code, 'reason' => 'Answer is required.'];
                continue;
            }
            if ($answer->parameter?->isDetails() && $answer->parameter->requires_yes_no !== true && $answer->status !== 'recorded' && $answer->status !== 'not_applicable') {
                $incomplete[] = ['answer_id' => $answer->id, 'code' => $code, 'reason' => 'Required details must be recorded.'];
            }
            if ($answer->parameter?->isMeasurable() && $answer->actual_value === null) {
                $incomplete[] = ['answer_id' => $answer->id, 'code' => $code, 'reason' => 'Actual quantity or area is required.'];
            }
            if (in_array($answer->status, ['no', 'non_compliant', 'partially_available'], true) && blank($answer->remarks_mr) && blank($answer->observation_mr)) {
                $incomplete[] = ['answer_id' => $answer->id, 'code' => $code, 'reason' => 'Remarks are required.'];
            }
            if (($answer->parameter?->evidence_requirement ?? '') === 'photo' && $answer->evidence->where('kind', 'photo')->isEmpty()) {
                $incomplete[] = ['answer_id' => $answer->id, 'code' => $code, 'reason' => 'Photo evidence is required.'];
            }
        }

        $summary = $this->completion->summarize($inspection);
        if (! $summary['complete'] && $incomplete === []) {
            $incomplete[] = ['answer_id' => 0, 'code' => null, 'reason' => 'Every master question must be complete before submission.'];
        }

        return $incomplete;
    }

    /**
     * @param  list<array<string, mixed>>  $answers
     * @return list<array<string, mixed>>
     */
    public function sectionProgress(array $answers): array
    {
        $order = [];
        $sections = [];
        foreach ($answers as $answer) {
            $name = trim((string) (($answer['section_en'] ?? '') !== '' ? $answer['section_en'] : ($answer['section'] ?? 'Section')));
            if ($name === '') {
                $name = 'Section';
            }
            if (! isset($sections[$name])) {
                $order[] = $name;
                $sections[$name] = [
                    'section' => $name,
                    'section_mr' => $answer['section_mr'] ?? $name,
                    'total' => 0,
                    'answered' => 0,
                ];
            }
            $sections[$name]['total']++;
            if (! empty($answer['master_complete'])) {
                $sections[$name]['answered']++;
            }
        }

        $progress = [];
        foreach ($order as $index => $name) {
            $row = $sections[$name];
            $total = (int) $row['total'];
            $answered = (int) $row['answered'];
            $complete = $total > 0 && $answered >= $total;
            $percentage = $total === 0 ? 0.0 : ($answered / $total) * 100;
            $percentage = $complete ? 100.0 : min(99.99, floor($percentage * 100) / 100);
            $progress[] = [
                'index' => $index,
                'section' => $name,
                'section_mr' => $row['section_mr'],
                'total' => $total,
                'answered' => $answered,
                'remaining' => max(0, $total - $answered),
                'percentage' => $percentage,
                'status' => $answered === 0 ? 'Not Started' : ($complete ? 'Completed' : 'In Progress'),
            ];
        }

        return $progress;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function groupedMasterAnswers(Inspection $inspection): array
    {
        $units = $inspection->answers
            ->sortBy(fn (InspectionAnswer $answer) => sprintf('%05d-%05d', (int) ($answer->parameter?->sort_order ?? 0), (int) $answer->id))
            ->map(fn (InspectionAnswer $answer) => $this->answerPayload($answer, $inspection))
            ->values();

        $grouped = [];
        foreach ($units as $unit) {
            $code = (string) ($unit['code'] ?? $unit['id']);
            if (! isset($grouped[$code])) {
                $grouped[$code] = $unit;
                $grouped[$code]['repeats'] = [];
            }
            $grouped[$code]['repeats'][] = $unit;
        }

        return collect($grouped)->map(function (array $question) {
            $repeats = $question['repeats'];
            $question['repeat_count'] = count($repeats);
            $question['master_complete'] = collect($repeats)->every(function (array $repeat) {
                if (($repeat['status'] ?? '') === 'not_verified') {
                    return false;
                }
                if (in_array($repeat['status'] ?? '', ['not_applicable', 'not_yet_due'], true)) {
                    return true;
                }
                if (($repeat['requires_details'] ?? false) && ($repeat['requires_yes_no'] ?? true) !== true && ($repeat['status'] ?? '') !== 'recorded') {
                    return false;
                }
                if (($repeat['answer_mode'] ?? '') === 'measurable' && ($repeat['actual_value'] ?? null) === null) {
                    return false;
                }
                if (in_array($repeat['status'] ?? '', ['no', 'partially_available', 'non_compliant'], true) && blank($repeat['remarks_mr'] ?? null) && blank($repeat['observation_mr'] ?? null)) {
                    return false;
                }
                if (($repeat['evidence_requirement'] ?? '') === 'photo' && (($repeat['evidence'] ?? []) === [])) {
                    return false;
                }

                return true;
            });
            if (count($repeats) <= 1) {
                $question['repeats'] = [];
            } else {
                $question['status'] = $question['master_complete']
                    ? (collect($repeats)->contains(fn (array $repeat) => in_array($repeat['status'] ?? '', ['no', 'non_compliant', 'partially_available'], true)) ? 'no' : ($repeats[0]['status'] ?? 'yes'))
                    : 'not_verified';
            }

            return $question;
        })->values()->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function visibleScores(Inspection $inspection): array
    {
        if ($inspection->submitted_at || $inspection->isFinalized()) {
            return $inspection->scores->isNotEmpty()
                ? $this->scoring->frozenScores($inspection)
                : $this->scoring->scoreInspection($inspection);
        }

        $empty = $this->scoring->scoreAnswers(collect());
        $empty['display'] = 'Inspection in Progress';
        $empty['compliance_percentage'] = null;

        return [
            'common' => $empty,
            'batches' => [],
            'sections' => [],
            'overall' => $empty,
        ];
    }

    private function repeatLabel(InspectionAnswer $answer): string
    {
        if (filled($answer->admission?->full_name)) {
            return (string) $answer->admission->full_name;
        }
        if (filled($answer->batch?->name) && str_starts_with((string) $answer->unit_key, 'batch-')) {
            return (string) $answer->batch->name;
        }
        if (preg_match('/sample-(\d+)$/', (string) $answer->unit_key, $matches) === 1) {
            return 'Sample '.$matches[1];
        }
        if (str_starts_with((string) $answer->unit_key, 'room-')) {
            return 'Room '.substr((string) $answer->unit_key, 5);
        }
        if (str_starts_with((string) $answer->unit_key, 'trade-')) {
            return 'Trade '.substr((string) $answer->unit_key, 6);
        }

        return (string) ($answer->unit_key ?: 'Response');
    }

    /**
     * @return array<string, mixed>
     */
    private function evidencePayload(InspectionEvidence $evidence): array
    {
        return [
            'id' => $evidence->id,
            'kind' => $evidence->kind,
            'original_name' => $evidence->original_name,
            'latitude' => $evidence->latitude,
            'longitude' => $evidence->longitude,
            'location_accuracy' => $evidence->location_accuracy,
            'captured_at' => optional($evidence->captured_at)?->toDateTimeString(),
            'uploaded_by_user_id' => $evidence->uploaded_by_user_id,
            'question_code' => $evidence->question_code,
            'url' => '/api/inspections/'.$evidence->inspection_id.'/evidence/'.$evidence->id,
        ];
    }

    private function assertCanEditAnswers(User $user, Inspection $inspection): void
    {
        $this->access->assertCanViewCenter($user, (int) $inspection->center_id);
        if ($this->access->canInspect($user) && ($inspection->isOpenForInspection() || ($inspection->status === 'pending_qa_verification' && $user->isQaTeam()))) {
            return;
        }
        if ($this->access->canReviewInspection($user) && $inspection->status === 'pending_coordinator_review') {
            return;
        }

        abort(403);
    }

    /** @return array<string, mixed> */
    private function moduleSummary(User $user, string $type): array
    {
        return [
            'inspection_type' => $type,
            'label' => InspectionCatalog::typeLabel($type),
            'centres' => $this->access->eligibleCenterQuery($user)->orderBy('name')->get()->map(fn (Center $center) => $this->centreCard($center, $user, $type))->values()->all(),
        ];
    }

    /** @return array<string, mixed> */
    private function reviewQueue(User $user): array
    {
        $ids = $this->access->eligibleCenterQuery($user)->pluck('id');
        $base = Inspection::query()->whereIn('center_id', $ids);

        return [
            'pending_readiness_reviews' => (clone $base)->where('inspection_type', InspectionCatalog::TYPE_PRE_TRAINING)->where('status', 'pending_coordinator_review')->count(),
            'pending_regular_reviews' => (clone $base)->where(function ($query): void {
                $query->where('inspection_type', InspectionCatalog::TYPE_REGULAR)->orWhereNull('inspection_type');
            })->where('status', 'pending_coordinator_review')->count(),
            'pending_qa_verifications' => (clone $base)->where('status', 'pending_qa_verification')->count(),
            'returned_inspections' => (clone $base)->where('status', 'returned_for_correction')->count(),
            'finalized_scorecards' => (clone $base)->whereIn('status', InspectionCatalog::finalizedStatuses())->count(),
        ];
    }

    /** @return list<array<string, mixed>> */
    private function officialApprovals(Inspection $inspection): array
    {
        return InspectionOfficialApproval::query()
            ->where(function ($query) use ($inspection): void {
                $query->where('center_id', $inspection->center_id)
                    ->orWhere('scheme_id', $inspection->scheme_id);
            })
            ->latest('id')
            ->get()
            ->map(fn (InspectionOfficialApproval $row) => [
                'approval_type' => $row->approval_type,
                'status' => $row->status,
                'reference_number' => $row->reference_number,
                'approving_authority' => $row->approving_authority,
                'approval_date' => optional($row->approval_date)?->toDateString(),
            ])
            ->all();
    }

    private function syncProjectReadiness(Inspection $inspection): void
    {
        if ($inspection->inspection_type !== InspectionCatalog::TYPE_PRE_TRAINING || ! $inspection->scheme_id) {
            return;
        }

        foreach ($inspection->answers as $answer) {
            if (($answer->parameter?->requirement_level ?? '') !== 'project') {
                continue;
            }
            ProjectReadinessRecord::query()->updateOrCreate(
                ['scheme_id' => $inspection->scheme_id, 'parameter_code' => $answer->parameter?->code],
                [
                    'status' => $answer->status,
                    'values' => $answer->values,
                    'remarks' => $answer->remarks_mr,
                    'verified_by_user_id' => $inspection->inspector_user_id,
                    'verified_at' => now(),
                    'master_version' => $answer->parameter?->master_version,
                ],
            );
        }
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
