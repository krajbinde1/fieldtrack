<?php

namespace App\Services\StudentBatch;

use App\Enums\AdmissionStatus;
use App\Enums\CenterStaffRole;
use App\Models\Admission;
use App\Models\AssetAllocation;
use App\Models\Employee;
use App\Models\Inspection;
use App\Models\InspectionBatch;
use App\Models\StudentActivityLog;
use App\Models\StudentAssessment;
use App\Models\StudentAttendance;
use App\Models\StudentAttendanceCorrection;
use App\Models\StudentCertification;
use App\Models\StudentDocumentVerification;
use App\Models\StudentEntitlementDistribution;
use App\Models\StudentEntitlementRequirement;
use App\Models\StudentEntitlementType;
use App\Models\StudentOjtRecord;
use App\Models\StudentPlacement;
use App\Models\StudentProfile;
use App\Models\StudentRetentionRecord;
use App\Models\User;
use App\Support\Inspection\InspectionCatalog;
use App\Support\StudentBatch\StudentBatchCatalog;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class StudentBatchService
{
    public function __construct(
        private readonly StudentBatchAccessService $access,
        private readonly StudentBatchMasterService $master,
    ) {}

    public function dashboard(User $user, array $filters = []): array
    {
        $this->master->ensureSeeded();
        $students = $this->filteredStudents($user, $filters);
        $centerIds = (clone $students)->pluck('center_id')->unique()->filter()->all();
        $batches = InspectionBatch::query()->whereIn('center_id', $centerIds ?: [0])->where('is_active', true);
        if (! empty($filters['batch_id'])) {
            $batches->whereKey((int) $filters['batch_id']);
        }
        if (! empty($filters['trade'])) {
            $batches->where('trade_name', $filters['trade']);
        }

        $studentIds = (clone $students)->pluck('id');
        $today = now()->toDateString();
        $expected = (clone $batches)->withCount(['candidates as enrolled_count' => fn ($q) => $q->where(function ($inner) {
            $inner->whereNull('inspection_batch_candidates.enrollment_status')->orWhere('inspection_batch_candidates.enrollment_status', 'enrolled');
        })])->get()->sum('enrolled_count');
        $present = StudentAttendance::query()->whereIn('admission_id', $studentIds)->whereDate('attendance_date', $today)->where('status', 'present')->count();

        return [
            'metrics' => [
                'total_students' => (clone $students)->count(),
                'active_students' => (clone $students)->where(function ($q) {
                    $q->whereNull('student_status')->orWhere('student_status', 'active');
                })->count(),
                'active_batches' => (clone $batches)->count(),
                'today_present' => $present,
                'today_expected' => $expected,
                'assessment_pending' => StudentAssessment::query()->whereIn('admission_id', $studentIds)->whereIn('status', ['scheduled', 'not_yet_due', 'reassessment_required'])->count(),
                'certified_students' => StudentCertification::query()->whereIn('admission_id', $studentIds)->where('verification_status', 'verified')->distinct('admission_id')->count('admission_id'),
                'placed_students' => StudentPlacement::query()->whereIn('admission_id', $studentIds)->whereIn('status', ['joined', 'verified'])->distinct('admission_id')->count('admission_id'),
                'dropout_students' => (clone $students)->where('student_status', 'dropout')->count(),
            ],
            'filters' => $filters,
            'batch_stages' => InspectionCatalog::batchStages(),
        ];
    }

    public function students(User $user, array $filters = []): array
    {
        return $this->filteredStudents($user, $filters)->with(['center', 'scheme', 'district', 'taluka', 'studentProfile', 'inspectionBatches'])->orderBy('full_name')->limit(300)->get()
            ->map(fn (Admission $admission) => $this->studentCard($admission))->all();
    }

    public function profile(User $user, Admission $admission): array
    {
        $admission = $this->access->assertCanViewStudent($user, $admission);
        $admission->load(['center.scheme', 'scheme', 'district', 'taluka', 'documents', 'studentProfile', 'inspectionBatches.center']);
        $profile = $this->ensureProfile($admission);
        $batch = $admission->inspectionBatches->first();
        $residential = $this->isResidential($admission, $batch);

        return [
            'student' => $this->studentCard($admission),
            'personal' => [
                'full_name' => $admission->full_name,
                'photo_path' => $admission->photo_path,
                'date_of_birth' => optional($admission->date_of_birth)?->toDateString(),
                'gender' => $admission->gender,
                'mobile' => $this->maskMobile($admission->mobile),
                'parent_name' => $admission->parent_name,
                'parent_mobile' => $this->maskMobile($admission->parent_mobile),
                'address' => $admission->address ?: $admission->addressLabel(),
                'district' => $admission->district?->name,
                'taluka' => $admission->taluka?->name,
                'village' => $admission->village,
                'education' => $admission->education,
                'category' => $admission->caste,
            ],
            'admission' => [
                'centre' => $admission->center?->name,
                'pia' => $admission->scheme?->pia_legal_name ?: $admission->center?->scheme?->pia_legal_name,
                'project' => $admission->scheme?->name,
                'scheme' => $admission->scheme?->scheme_version ?: $admission->scheme?->name,
                'admission_number' => $admission->admission_number ?: ('ADM-'.$admission->id),
                'admission_date' => optional($admission->confirmed_at)?->toDateString(),
                'trade' => $admission->trade_name ?: $batch?->trade_name,
                'batch' => $batch?->name,
                'residential' => $residential ? 'Residential' : 'Non-Residential',
                'admission_status' => $admission->status?->label() ?? 'Confirmed',
            ],
            'documents' => $admission->documents->map(fn ($document) => [
                'id' => $document->id,
                'type' => $document->document_type,
                'label' => $document->typeEnum()?->label() ?? $document->document_type,
                'original_name' => $this->maskDocumentName($document->document_type, $document->original_name),
                'sensitive' => in_array($document->document_type, ['aadhaar', 'bank_passbook'], true),
            ])->all(),
            'hostel' => $residential ? [
                'hostel_name' => $profile->hostel_name,
                'room_number' => $profile->room_number,
                'bed_reference' => $profile->bed_reference,
                'hostel_admitted_on' => optional($profile->hostel_admitted_on)?->toDateString(),
                'hostel_left_on' => optional($profile->hostel_left_on)?->toDateString(),
                'accommodation_status' => $profile->accommodation_status,
            ] : ['status' => 'Not Applicable'],
            'attendance' => StudentAttendance::query()->where('admission_id', $admission->id)->latest('attendance_date')->limit(60)->get(),
            'entitlements' => StudentEntitlementDistribution::query()->where('admission_id', $admission->id)->with('type')->latest('id')->get(),
            'ojt' => StudentOjtRecord::query()->where('admission_id', $admission->id)->latest('id')->get(),
            'assessments' => StudentAssessment::query()->where('admission_id', $admission->id)->orderBy('attempt_number')->get(),
            'certifications' => StudentCertification::query()->where('admission_id', $admission->id)->latest('id')->get(),
            'placements' => StudentPlacement::query()->where('admission_id', $admission->id)->with('retentionRecords')->latest('id')->get(),
            'outstanding_assets' => AssetAllocation::query()->where('admission_id', $admission->id)->where('status', 'allocated')->with('asset')->get(),
            'inspection_history' => Inspection::query()->where('center_id', $admission->center_id)->whereHas('answers', fn ($q) => $q->where('admission_id', $admission->id))->latest('id')->limit(20)->get(['id', 'reference_number', 'status', 'submitted_at']),
            'activity' => StudentActivityLog::query()->where('admission_id', $admission->id)->latest('id')->limit(50)->get(),
        ];
    }

    public function attendanceRecords(User $user, array $filters = []): array
    {
        $studentIds = $this->filteredStudents($user, $filters)->pluck('id');

        return StudentAttendance::query()->whereIn('admission_id', $studentIds)->with('admission')->latest('attendance_date')->limit(300)->get()->all();
    }

    public function entitlementRecords(User $user, array $filters = []): array
    {
        $this->master->ensureSeeded();
        $studentIds = $this->filteredStudents($user, $filters)->pluck('id');

        return [
            'types' => StudentEntitlementType::query()->where('is_active', true)->orderBy('name')->get(),
            'distributions' => StudentEntitlementDistribution::query()->whereIn('admission_id', $studentIds)->with(['type', 'admission'])->latest('id')->limit(300)->get(),
        ];
    }

    public function ojtRecords(User $user, array $filters = []): array
    {
        $studentIds = $this->filteredStudents($user, $filters)->pluck('id');

        return StudentOjtRecord::query()->whereIn('admission_id', $studentIds)->with('admission')->latest('id')->limit(300)->get()->all();
    }

    public function assessmentRecords(User $user, array $filters = []): array
    {
        $studentIds = $this->filteredStudents($user, $filters)->pluck('id');

        return [
            'assessments' => StudentAssessment::query()->whereIn('admission_id', $studentIds)->with('admission')->latest('id')->limit(300)->get(),
            'certifications' => StudentCertification::query()->whereIn('admission_id', $studentIds)->with('admission')->latest('id')->limit(300)->get(),
        ];
    }

    public function placementRecords(User $user, array $filters = []): array
    {
        $studentIds = $this->filteredStudents($user, $filters)->pluck('id');

        return [
            'placements' => StudentPlacement::query()->whereIn('admission_id', $studentIds)->with(['admission', 'retentionRecords'])->latest('id')->limit(300)->get(),
        ];
    }

    public function reportCatalog(): array
    {
        return [
            'centre' => 'Centre-wise Student Report',
            'batch' => 'Batch-wise Student Report',
            'attendance' => 'Student Attendance Report',
            'entitlement' => 'Entitlement Distribution Report',
            'ojt' => 'OJT Report',
            'assessment' => 'Assessment Report',
            'certification' => 'Certification Report',
            'placement' => 'Placement Report',
            'retention' => 'Retention Report',
            'dropout' => 'Dropout Report',
            'documents' => 'Pending Document Verification Report',
        ];
    }

    public function updateProfile(User $user, Admission $admission, array $input): array
    {
        abort_unless($this->access->canManage($user), 403);
        $admission = $this->access->assertCanViewStudent($user, $admission);
        $admission->fill(collect($input)->only([
            'date_of_birth', 'mobile', 'parent_name', 'parent_mobile', 'address', 'education',
            'admission_number', 'trade_name', 'is_residential', 'student_status',
        ])->all())->save();
        $profile = $this->ensureProfile($admission);
        if ($this->isResidential($admission, $admission->inspectionBatches()->first())) {
            $profile->fill(collect($input)->only([
                'hostel_name', 'room_number', 'bed_reference', 'hostel_admitted_on', 'hostel_left_on', 'accommodation_status',
            ])->all())->save();
        } else {
            $profile->forceFill(['accommodation_status' => 'not_applicable'])->save();
        }
        $this->log($user, $admission->id, null, 'profile_updated', $input);

        return $this->profile($user, $admission->fresh());
    }

    public function batches(User $user, array $filters = []): array
    {
        $query = InspectionBatch::query()->with(['center', 'scheme', 'trainers'])->whereIn('center_id', $this->visibleCenterIds($user) ?: [0]);
        if (! empty($filters['center_id'])) {
            $this->access->assertCanViewCenter($user, (int) $filters['center_id']);
            $query->where('center_id', (int) $filters['center_id']);
        }
        if ($this->access->isTrainer($user)) {
            $query->whereHas('trainers', fn ($q) => $q->where('employees.id', $user->employee_id));
        }

        return $query->orderBy('name')->get()->map(fn (InspectionBatch $batch) => $this->batchCard($batch))->all();
    }

    public function createBatch(User $user, array $input): InspectionBatch
    {
        abort_unless($this->access->canManage($user) || $user->isDirector() || $user->isProjectHead() || $user->isCenterCoordinator(), 403);
        $center = $this->access->assertCanViewCenter($user, (int) ($input['center_id'] ?? 0));
        $capacity = isset($input['approved_capacity']) ? (int) $input['approved_capacity'] : null;
        if ($capacity !== null && $capacity < 1) {
            throw ValidationException::withMessages(['approved_capacity' => 'Approved capacity must come from the verified project requirement.']);
        }
        if (! empty($input['start_date']) && ! empty($input['scheduled_completion_date']) && $input['scheduled_completion_date'] < $input['start_date']) {
            throw ValidationException::withMessages(['scheduled_completion_date' => 'Scheduled completion cannot be before the batch start date.']);
        }

        $batch = InspectionBatch::query()->create([
            'center_id' => $center->id,
            'scheme_id' => $center->scheme_id,
            'name' => (string) ($input['name'] ?? ''),
            'batch_number' => $input['batch_number'] ?? null,
            'trade_name' => (string) ($input['trade_name'] ?? ''),
            'qp_code' => $input['qp_code'] ?? null,
            'start_date' => $input['start_date'] ?? null,
            'scheduled_completion_date' => $input['scheduled_completion_date'] ?? null,
            'batch_stage' => 'admission_enrollment',
            'has_ojt' => array_key_exists('has_ojt', $input) ? (bool) $input['has_ojt'] : null,
            'assessment_due_on' => $input['assessment_due_on'] ?? $input['assessment_scheduled_on'] ?? null,
            'placement_due_on' => $input['placement_due_on'] ?? null,
            'post_placement_due_on' => $input['post_placement_due_on'] ?? null,
            'approved_capacity' => $capacity,
            'training_hours' => $input['training_hours'] ?? null,
            'residential_mix' => $input['residential_mix'] ?? $center->residential_type,
            'scheme_version' => $input['scheme_version'] ?? $center->scheme?->scheme_version,
            'ojt_start_date' => $input['ojt_start_date'] ?? null,
            'ojt_end_date' => $input['ojt_end_date'] ?? null,
            'assessment_scheduled_on' => $input['assessment_scheduled_on'] ?? null,
            'candidate_strength' => 0,
            'lifecycle_status' => 'active',
            'is_active' => true,
        ]);

        foreach (array_unique(array_map('intval', $input['trainer_ids'] ?? [])) as $trainerId) {
            $this->assertTrainer($center->id, $trainerId);
            $batch->trainers()->syncWithoutDetaching([$trainerId]);
        }

        $this->log($user, null, $batch->id, 'batch_created', ['name' => $batch->name]);

        return $batch->fresh(['trainers', 'center']);
    }

    public function batchDetail(User $user, InspectionBatch $batch): array
    {
        $batch = $this->access->assertCanViewBatch($user, $batch);
        $batch->load(['center', 'scheme', 'trainers', 'candidates', 'stageHistories']);
        $today = now()->toDateString();
        $enrolled = $batch->candidates->filter(fn ($student) => in_array($student->pivot->enrollment_status ?: 'enrolled', ['enrolled'], true));
        $present = StudentAttendance::query()->where('inspection_batch_id', $batch->id)->whereDate('attendance_date', $today)->where('status', 'present')->count();
        $latestScore = Inspection::query()->where('center_id', $batch->center_id)->where('status', 'submitted')->latest('submitted_at')->first()
            ?->scores()->where('score_scope', 'batch')->where('inspection_batch_id', $batch->id)->latest('id')->first();

        return [
            'batch' => $this->batchCard($batch) + [
                'centre_name' => $batch->center?->name,
                'centre_stage' => InspectionCatalog::centreStageLabel($batch->center?->centre_stage),
                'approved_capacity' => $batch->approved_capacity,
                'enrolled_students' => $enrolled->count(),
                'active_students' => $enrolled->filter(fn ($student) => ($student->student_status ?: 'active') === 'active')->count(),
                'trainers' => $batch->trainers->map(fn (Employee $employee) => ['id' => $employee->id, 'name' => $employee->full_name])->all(),
                'today_present' => $present,
                'today_expected' => $enrolled->count(),
                'attendance_percentage' => $enrolled->count() > 0 ? round(($present / $enrolled->count()) * 100, 2) : null,
                'latest_inspection_score' => $latestScore?->compliance_percentage,
                'latest_inspection_score_label' => 'DDU-GKY 2.0 Maharashtra Compliance',
            ],
            'students' => $batch->candidates->map(fn (Admission $admission) => $this->studentCard($admission) + [
                'enrollment_status' => $admission->pivot->enrollment_status ?: 'enrolled',
                'progress_stage' => $admission->pivot->progress_stage ?: $batch->batch_stage,
            ])->all(),
            'stage_history' => $batch->stageHistories,
            'attendance' => StudentAttendance::query()->where('inspection_batch_id', $batch->id)->latest('attendance_date')->limit(100)->get(),
            'entitlements' => StudentEntitlementDistribution::query()->where('inspection_batch_id', $batch->id)->with('type')->latest('id')->get(),
            'ojt' => StudentOjtRecord::query()->where('inspection_batch_id', $batch->id)->latest('id')->get(),
            'assessments' => StudentAssessment::query()->where('inspection_batch_id', $batch->id)->latest('id')->get(),
            'placements' => StudentPlacement::query()->where('inspection_batch_id', $batch->id)->latest('id')->get(),
            'inspections' => Inspection::query()->where('center_id', $batch->center_id)->latest('id')->limit(20)->get(['id', 'reference_number', 'status', 'submitted_at']),
            'eligible_students' => Admission::query()
                ->where('center_id', $batch->center_id)
                ->where('scheme_id', $batch->scheme_id)
                ->where('status', AdmissionStatus::Confirmed)
                ->whereDoesntHave('inspectionBatches', function ($q) {
                    $q->where('inspection_batches.is_active', true)
                        ->where(function ($inner) {
                            $inner->whereNull('inspection_batch_candidates.enrollment_status')
                                ->orWhere('inspection_batch_candidates.enrollment_status', 'enrolled');
                        });
                })
                ->orderBy('full_name')
                ->get(['id', 'full_name'])
                ->map(fn (Admission $admission) => ['id' => $admission->id, 'full_name' => $admission->full_name])
                ->all(),
            'can_manage' => $this->access->canManage($user),
        ];
    }

    public function reportRows(User $user, string $report): array
    {
        $students = $this->students($user);
        $studentIds = collect($students)->pluck('id');

        return match ($report) {
            'batch' => array_merge(
                [['Batch', 'Centre', 'Trade', 'Stage', 'Batch Number']],
                collect($this->batches($user))->map(fn (array $batch) => [$batch['name'], $batch['centre'], $batch['trade_name'], $batch['stage_label'], $batch['batch_number']])->all(),
            ),
            'attendance' => array_merge(
                [['Student', 'Date', 'Status', 'Source']],
                collect($this->attendanceRecords($user))->map(fn ($row) => [$row->admission?->full_name, optional($row->attendance_date)?->toDateString(), $row->status, $row->source === 'imported' ? 'Officially imported' : 'Internally recorded'])->all(),
            ),
            'entitlement' => array_merge(
                [['Student', 'Entitlement', 'Distributed', 'Date']],
                collect($this->entitlementRecords($user)['distributions'] ?? [])->map(fn ($row) => [$row->admission?->full_name, $row->type?->name, $row->distributed_quantity, optional($row->distributed_on)?->toDateString()])->all(),
            ),
            'ojt' => array_merge(
                [['Student', 'Company', 'Status']],
                collect($this->ojtRecords($user))->map(fn ($row) => [$row->admission?->full_name, $row->company_name, $row->status])->all(),
            ),
            'assessment' => array_merge(
                [['Student', 'Attempt', 'Status', 'Result']],
                collect($this->assessmentRecords($user)['assessments'] ?? [])->map(fn ($row) => [$row->admission?->full_name, $row->attempt_number, $row->status, $row->result])->all(),
            ),
            'certification' => array_merge(
                [['Student', 'Certificate Number', 'Verification']],
                collect($this->assessmentRecords($user)['certifications'] ?? [])->map(fn ($row) => [$row->admission?->full_name, $row->certificate_number, $row->verification_status])->all(),
            ),
            'placement' => array_merge(
                [['Student', 'Company', 'Designation', 'Status']],
                collect($this->placementRecords($user)['placements'] ?? [])->map(fn ($row) => [$row->admission?->full_name, $row->company_name, $row->job_designation, $row->status])->all(),
            ),
            'retention' => array_merge(
                [['Student', 'Tracked On', 'Employment Status']],
                StudentRetentionRecord::query()->whereIn('admission_id', $studentIds)->with('admission')->latest('id')->get()
                    ->map(fn ($row) => [$row->admission?->full_name, optional($row->tracked_on)?->toDateString(), $row->employment_status])->all(),
            ),
            'dropout' => array_merge(
                [['Student', 'Centre', 'Status']],
                collect($students)->where('student_status', 'dropout')->map(fn (array $student) => [$student['full_name'], $student['centre'], $student['student_status']])->values()->all(),
            ),
            'documents' => array_merge(
                [['Student', 'Document Type', 'Status']],
                StudentDocumentVerification::query()->whereIn('admission_id', $studentIds)->where('status', '!=', 'verified')->with('admission')->get()
                    ->map(fn ($row) => [$row->admission?->full_name, $row->document_type, $row->status])->all(),
            ),
            default => array_merge(
                [['Student', 'Centre', 'Batch', 'Status']],
                collect($students)->map(fn (array $student) => [$student['full_name'], $student['centre'], $student['batch'], $student['student_status']])->all(),
            ),
        };
    }

    public function assignStudents(User $user, InspectionBatch $batch, array $admissionIds): InspectionBatch
    {
        abort_unless($this->access->canManage($user), 403);
        $batch = $this->access->assertCanViewBatch($user, $batch);

        return DB::transaction(function () use ($user, $batch, $admissionIds) {
            $ids = array_values(array_unique(array_map('intval', $admissionIds)));
            $current = $batch->candidates()->where(function ($q) {
                $q->whereNull('inspection_batch_candidates.enrollment_status')->orWhere('inspection_batch_candidates.enrollment_status', 'enrolled');
            })->count();
            if ($batch->approved_capacity && ($current + count($ids)) > $batch->approved_capacity) {
                throw ValidationException::withMessages(['admission_ids' => 'Approved capacity cannot be exceeded.']);
            }

            foreach ($ids as $admissionId) {
                $admission = Admission::query()->findOrFail($admissionId);
                $this->access->assertCanViewStudent($user, $admission);
                if ((int) $admission->center_id !== (int) $batch->center_id || (int) $admission->scheme_id !== (int) $batch->scheme_id) {
                    throw ValidationException::withMessages(['admission_ids' => 'Student must belong to the same eligible centre and project.']);
                }
                if ($admission->status !== AdmissionStatus::Confirmed) {
                    throw ValidationException::withMessages(['admission_ids' => 'Only confirmed Admission records can be assigned to a batch.']);
                }
                $active = $admission->inspectionBatches()->where('inspection_batches.id', '!=', $batch->id)->where('inspection_batches.is_active', true)
                    ->where(function ($q) {
                        $q->whereNull('inspection_batch_candidates.enrollment_status')->orWhere('inspection_batch_candidates.enrollment_status', 'enrolled');
                    })->exists();
                if ($active) {
                    throw ValidationException::withMessages(['admission_ids' => 'Student is already enrolled in an incompatible active batch.']);
                }
                $batch->candidates()->syncWithoutDetaching([
                    $admission->id => [
                        'is_residential' => $admission->is_residential,
                        'progress_stage' => $batch->batch_stage,
                        'enrollment_status' => 'enrolled',
                        'enrolled_at' => now(),
                    ],
                ]);
                $this->ensureProfile($admission);
                $this->log($user, $admission->id, $batch->id, 'student_assigned', []);
            }

            $batch->forceFill(['candidate_strength' => $batch->candidates()->count()])->save();

            return $batch->fresh('candidates');
        });
    }

    public function changeBatchStage(User $user, InspectionBatch $batch, string $stage, string $reason, bool $skipOjt = false): InspectionBatch
    {
        abort_unless($this->access->canManage($user) || $user->isDirector() || $user->isProjectHead() || $user->isCenterCoordinator(), 403);
        $batch = $this->access->assertCanViewBatch($user, $batch);
        abort_unless(array_key_exists($stage, InspectionCatalog::batchStages()), 422);
        abort_if(trim($reason) === '', 422);

        $from = $batch->batch_stage ?: 'admission_enrollment';
        if ($stage === 'on_the_job_training' && $batch->has_ojt === false) {
            throw ValidationException::withMessages(['stage' => 'OJT is not applicable for this batch.']);
        }
        if ($from === 'ongoing_classroom_practical' && $stage === 'assessment_certification' && $batch->has_ojt === false) {
            $skipOjt = true;
        }

        $batch->forceFill(['batch_stage' => $stage])->save();
        $batch->stageHistories()->create([
            'from_stage' => $from,
            'to_stage' => $stage,
            'changed_at' => now(),
            'changed_by_user_id' => $user->id,
            'reason' => $reason,
            'skipped' => $skipOjt,
        ]);
        $this->log($user, null, $batch->id, 'batch_stage_changed', ['from' => $from, 'to' => $stage, 'reason' => $reason]);

        return $batch->fresh('stageHistories');
    }

    public function updateStudentProgress(User $user, InspectionBatch $batch, Admission $admission, string $status, string $reason, ?string $progressStage = null): void
    {
        abort_unless($this->access->canManage($user), 403);
        $this->access->assertCanViewBatch($user, $batch);
        $this->access->assertCanViewStudent($user, $admission);
        abort_unless(array_key_exists($status, StudentBatchCatalog::enrollmentStatuses()) || array_key_exists($status, StudentBatchCatalog::studentStatuses()), 422);
        abort_if(trim($reason) === '', 422);

        $enrollment = array_key_exists($status, StudentBatchCatalog::enrollmentStatuses()) ? $status : ($status === 'active' ? 'enrolled' : $status);
        $batch->candidates()->updateExistingPivot($admission->id, [
            'enrollment_status' => $enrollment,
            'status_reason' => $reason,
            'progress_stage' => $progressStage ?: $batch->batch_stage,
            'exited_at' => in_array($enrollment, ['withdrawn', 'dropout', 'completed', 'transferred'], true) ? now() : null,
        ]);
        if (in_array($status, ['dropout', 'withdrawn', 'completed'], true)) {
            $admission->forceFill(['student_status' => $status])->save();
            $this->ensureProfile($admission)->forceFill(['student_status' => $status])->save();
        }
        $outstanding = AssetAllocation::query()->where('admission_id', $admission->id)->where('status', 'allocated')->count();
        $this->log($user, $admission->id, $batch->id, 'student_status_changed', ['status' => $status, 'reason' => $reason, 'outstanding_assets' => $outstanding]);
    }

    public function transferStudent(User $user, InspectionBatch $from, InspectionBatch $to, Admission $admission, string $reason): void
    {
        abort_unless($this->access->canManage($user), 403);
        $this->updateStudentProgress($user, $from, $admission, 'transferred', $reason);
        $this->assignStudents($user, $to, [$admission->id]);
    }

    public function recordAttendance(User $user, array $input): StudentAttendance
    {
        abort_unless($this->access->canRecordAttendance($user), 403);
        $batch = InspectionBatch::query()->findOrFail((int) ($input['inspection_batch_id'] ?? 0));
        $this->access->assertCanViewBatch($user, $batch);
        $admission = Admission::query()->findOrFail((int) ($input['admission_id'] ?? 0));
        $this->access->assertCanViewStudent($user, $admission);
        $status = (string) ($input['status'] ?? '');
        abort_unless(array_key_exists($status, StudentBatchCatalog::attendanceStatuses()), 422);
        $source = in_array($input['source'] ?? 'internal', ['internal', 'imported'], true) ? ($input['source'] ?? 'internal') : 'internal';

        $existing = StudentAttendance::query()
            ->where('admission_id', $admission->id)
            ->where('inspection_batch_id', $batch->id)
            ->whereDate('attendance_date', $input['attendance_date'] ?? now()->toDateString())
            ->first();
        if ($existing instanceof StudentAttendance) {
            if ($existing->status !== $status) {
                abort_unless($this->access->canManage($user), 403);
                StudentAttendanceCorrection::query()->create([
                    'student_attendance_id' => $existing->id,
                    'from_status' => $existing->status,
                    'to_status' => $status,
                    'corrected_by_user_id' => $user->id,
                    'reason' => (string) ($input['reason'] ?? 'Authorized correction'),
                ]);
                $existing->forceFill(['status' => $status, 'remarks' => $input['remarks'] ?? $existing->remarks])->save();
            }

            return $existing->fresh();
        }

        return StudentAttendance::query()->create([
            'admission_id' => $admission->id,
            'inspection_batch_id' => $batch->id,
            'center_id' => $batch->center_id,
            'attendance_date' => $input['attendance_date'] ?? now()->toDateString(),
            'status' => $status,
            'source' => $source,
            'recorded_by_user_id' => $user->id,
            'remarks' => $input['remarks'] ?? null,
        ]);
    }

    public function distributeEntitlement(User $user, array $input): array
    {
        abort_unless($this->access->canManage($user), 403);
        $this->master->ensureSeeded();
        $batch = InspectionBatch::query()->findOrFail((int) ($input['inspection_batch_id'] ?? 0));
        $this->access->assertCanViewBatch($user, $batch);
        $type = StudentEntitlementType::query()->where('code', $input['entitlement_code'] ?? '')->orWhere('id', $input['student_entitlement_type_id'] ?? 0)->firstOrFail();
        $requirement = StudentEntitlementRequirement::query()
            ->where('student_entitlement_type_id', $type->id)
            ->where(function ($q) use ($batch) {
                $q->whereNull('scheme_id')->orWhere('scheme_id', $batch->scheme_id);
            })->latest('id')->first();
        $created = [];
        foreach (array_unique(array_map('intval', $input['admission_ids'] ?? [])) as $admissionId) {
            $key = ($input['idempotency_key'] ?? 'ent').'-'.$batch->id.'-'.$type->id.'-'.$admissionId.'-'.($input['distributed_on'] ?? now()->toDateString());
            $existing = StudentEntitlementDistribution::query()->where('idempotency_key', $key)->first();
            if ($existing instanceof StudentEntitlementDistribution) {
                $created[] = $existing;
                continue;
            }
            $duplicate = StudentEntitlementDistribution::query()
                ->where('admission_id', $admissionId)
                ->where('inspection_batch_id', $batch->id)
                ->where('student_entitlement_type_id', $type->id)
                ->whereDate('distributed_on', $input['distributed_on'] ?? now()->toDateString())
                ->exists();
            if ($duplicate) {
                throw ValidationException::withMessages(['admission_ids' => 'Duplicate distribution transactions are not allowed.']);
            }
            $allocationId = $input['asset_allocation_id'] ?? null;
            if ($type->links_asset_allocation) {
                abort_unless(! empty($input['asset_id']), 422, 'Tablet distribution must use an existing Asset Allocation record.');
                $allocation = app(\App\Services\Assets\AssetService::class)->allocate($user, [
                    'asset_id' => (int) $input['asset_id'],
                    'assignee_type' => 'student',
                    'admission_id' => $admissionId,
                    'inspection_batch_id' => $batch->id,
                    'allocated_on' => $input['distributed_on'] ?? now()->toDateString(),
                    'quantity' => 1,
                    'idempotency_key' => 'tablet-'.$batch->id.'-'.$admissionId.'-'.($input['asset_id']),
                ]);
                $allocationId = $allocation->id;
            }
            $created[] = StudentEntitlementDistribution::query()->create([
                'admission_id' => $admissionId,
                'inspection_batch_id' => $batch->id,
                'student_entitlement_type_id' => $type->id,
                'required_quantity' => $requirement?->required_quantity,
                'distributed_quantity' => (int) ($input['quantity'] ?? 1),
                'distributed_on' => $input['distributed_on'] ?? now()->toDateString(),
                'distributed_by_user_id' => $user->id,
                'asset_allocation_id' => $allocationId,
                'acknowledged' => (bool) ($input['acknowledged'] ?? false),
                'idempotency_key' => $key,
                'remarks' => $input['remarks'] ?? null,
            ]);
        }

        return $created;
    }

    public function saveOjt(User $user, array $input): StudentOjtRecord
    {
        abort_unless($this->access->canManage($user), 403);
        $batch = InspectionBatch::query()->findOrFail((int) $input['inspection_batch_id']);
        $this->access->assertCanViewBatch($user, $batch);
        $applicable = $batch->has_ojt !== false && (($input['ojt_applicable'] ?? true) !== false);
        $status = $applicable ? (string) ($input['status'] ?? 'not_yet_due') : 'not_applicable';

        return StudentOjtRecord::query()->updateOrCreate(
            ['admission_id' => (int) $input['admission_id'], 'inspection_batch_id' => $batch->id],
            collect($input)->only([
                'company_name', 'location', 'supervisor_name', 'planned_start_on', 'actual_joining_on',
                'planned_completion_on', 'actual_completion_on', 'duration_hours', 'stipend_note', 'remarks',
            ])->all() + ['ojt_applicable' => $applicable, 'status' => $status],
        );
    }

    public function saveAssessment(User $user, array $input): StudentAssessment
    {
        abort_unless($this->access->canManage($user), 403);
        $previous = StudentAssessment::query()
            ->where('admission_id', (int) $input['admission_id'])
            ->where('inspection_batch_id', (int) $input['inspection_batch_id'])
            ->latest('attempt_number')
            ->first();

        return StudentAssessment::query()->create([
            'admission_id' => (int) $input['admission_id'],
            'inspection_batch_id' => (int) $input['inspection_batch_id'],
            'assessment_type' => $input['assessment_type'] ?? null,
            'assessment_agency' => $input['assessment_agency'] ?? null,
            'scheduled_on' => $input['scheduled_on'] ?? null,
            'actual_on' => $input['actual_on'] ?? null,
            'marks' => $input['marks'] ?? null,
            'result' => $input['result'] ?? null,
            'status' => $input['status'] ?? 'scheduled',
            'attempt_number' => ($previous?->attempt_number ?? 0) + 1,
            'previous_assessment_id' => $previous?->id,
        ]);
    }

    public function saveCertification(User $user, array $input): StudentCertification
    {
        abort_unless($this->access->canManage($user), 403);
        $assessment = isset($input['student_assessment_id']) ? StudentAssessment::query()->find($input['student_assessment_id']) : null;
        if ($assessment && ! in_array($assessment->status, ['passed', 'completed'], true) && ($input['verification_status'] ?? '') === 'verified') {
            throw ValidationException::withMessages(['student_assessment_id' => 'A student is not marked certified merely because training is completed.']);
        }

        return StudentCertification::query()->create([
            'admission_id' => (int) $input['admission_id'],
            'student_assessment_id' => $assessment?->id,
            'certification_agency' => $input['certification_agency'] ?? null,
            'certificate_number' => $input['certificate_number'] ?? null,
            'issued_on' => $input['issued_on'] ?? null,
            'verification_status' => $input['verification_status'] ?? 'pending',
            'distributed_on' => $input['distributed_on'] ?? null,
        ]);
    }

    public function savePlacement(User $user, array $input): StudentPlacement
    {
        abort_unless($this->access->canManage($user), 403);

        return StudentPlacement::query()->create(collect($input)->only([
            'admission_id', 'inspection_batch_id', 'company_name', 'job_designation', 'job_location',
            'joining_on', 'monthly_salary', 'employment_type', 'verification_status', 'status',
        ])->all());
    }

    public function saveRetention(User $user, array $input): StudentRetentionRecord
    {
        abort_unless($this->access->canManage($user), 403);
        $placement = StudentPlacement::query()->findOrFail((int) $input['student_placement_id']);

        return StudentRetentionRecord::query()->create([
            'student_placement_id' => $placement->id,
            'admission_id' => $placement->admission_id,
            'tracked_on' => $input['tracked_on'] ?? now()->toDateString(),
            'employment_status' => $input['employment_status'] ?? 'employed',
            'confirmation_source' => $input['confirmation_source'] ?? null,
            'verified_by_user_id' => $user->id,
            'remarks' => $input['remarks'] ?? null,
            'next_tracking_due_on' => $input['next_tracking_due_on'] ?? null,
        ]);
    }

    public function verifyDocument(User $user, Admission $admission, string $type, string $status, ?string $remarks = null): StudentDocumentVerification
    {
        abort_unless($this->access->canManage($user) || $user->isDirector(), 403);
        $this->access->assertCanViewStudent($user, $admission);

        return StudentDocumentVerification::query()->updateOrCreate(
            ['admission_id' => $admission->id, 'document_type' => $type],
            [
                'admission_document_id' => $admission->documents()->where('document_type', $type)->value('id'),
                'status' => $status,
                'verified_by_user_id' => $user->id,
                'verified_at' => now(),
                'remarks' => $remarks,
            ],
        );
    }

    public function inspectionAssist(InspectionBatch $batch): array
    {
        $today = now()->toDateString();
        $enrolled = $batch->candidates()->count();
        $present = StudentAttendance::query()->where('inspection_batch_id', $batch->id)->whereDate('attendance_date', $today)->where('status', 'present')->count();

        return [
            'batch_id' => $batch->id,
            'batch_name' => $batch->name,
            'batch_stage' => $batch->batch_stage,
            'candidate_count' => $enrolled,
            'trainers' => $batch->trainers()->pluck('full_name'),
            'attendance_today' => ['present' => $present, 'expected' => $enrolled],
            'ojt' => StudentOjtRecord::query()->where('inspection_batch_id', $batch->id)->get(['admission_id', 'status', 'planned_start_on']),
            'assessments' => StudentAssessment::query()->where('inspection_batch_id', $batch->id)->get(['admission_id', 'status', 'scheduled_on']),
            'placements' => StudentPlacement::query()->where('inspection_batch_id', $batch->id)->get(['admission_id', 'status']),
            'retention' => StudentRetentionRecord::query()->whereIn('admission_id', $batch->candidates()->pluck('admissions.id'))->get(['admission_id', 'employment_status', 'tracked_on']),
            'certifications' => StudentCertification::query()->whereIn('admission_id', $batch->candidates()->pluck('admissions.id'))->get(['admission_id', 'verification_status', 'certificate_number']),
            'documents_pending' => StudentDocumentVerification::query()->whereIn('admission_id', $batch->candidates()->pluck('admissions.id'))->where('status', '!=', 'verified')->count(),
            'entitlements' => StudentEntitlementDistribution::query()->where('inspection_batch_id', $batch->id)->count(),
            'tablet_allocations' => AssetAllocation::query()->where('inspection_batch_id', $batch->id)->where('assignee_type', 'student')->where('status', 'allocated')->count(),
            'note' => 'ERP records assist inspection. The inspecting officer must verify each requirement. Existing submitted answers are not overwritten.',
        ];
    }

    private function filteredStudents(User $user, array $filters)
    {
        $query = $this->access->studentQuery($user);
        if (! empty($filters['center_id'])) {
            $this->access->assertCanViewCenter($user, (int) $filters['center_id']);
            $query->where('center_id', (int) $filters['center_id']);
        }
        if (! empty($filters['scheme_id'])) {
            $query->where('scheme_id', (int) $filters['scheme_id']);
        }
        if (! empty($filters['student_status'])) {
            $query->where('student_status', $filters['student_status']);
        }
        if (array_key_exists('is_residential', $filters) && $filters['is_residential'] !== null && $filters['is_residential'] !== '') {
            $query->where('is_residential', filter_var($filters['is_residential'], FILTER_VALIDATE_BOOLEAN));
        }
        if (! empty($filters['batch_id'])) {
            $query->whereHas('inspectionBatches', fn ($q) => $q->where('inspection_batches.id', (int) $filters['batch_id']));
        }
        if (! empty($filters['trade'])) {
            $query->where(function ($q) use ($filters) {
                $q->where('trade_name', $filters['trade'])->orWhereHas('inspectionBatches', fn ($batch) => $batch->where('trade_name', $filters['trade']));
            });
        }

        return $query;
    }

    private function studentCard(Admission $admission): array
    {
        $batch = $admission->inspectionBatches->first();

        return [
            'id' => $admission->id,
            'full_name' => $admission->full_name,
            'centre' => $admission->center?->name,
            'project' => $admission->scheme?->name,
            'batch' => $batch?->name,
            'trade' => $admission->trade_name ?: $batch?->trade_name,
            'student_status' => $admission->student_status ?: ($admission->studentProfile?->student_status ?: 'active'),
            'admission_status' => $admission->status?->value ?? 'confirmed',
            'residential' => $this->isResidential($admission, $batch),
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
            'qp_code' => $batch->qp_code,
            'centre' => $batch->center?->name,
            'stage' => $stage,
            'stage_label' => InspectionCatalog::batchStageLabel($stage),
            'stage_style' => InspectionCatalog::batchStages()[$stage] ?? InspectionCatalog::batchStages()['admission_enrollment'],
            'start_date' => optional($batch->start_date)?->toDateString(),
            'scheduled_completion_date' => optional($batch->scheduled_completion_date)?->toDateString(),
            'has_ojt' => $batch->has_ojt,
            'approved_capacity' => $batch->approved_capacity,
        ];
    }

    private function ensureProfile(Admission $admission): StudentProfile
    {
        return StudentProfile::query()->firstOrCreate(
            ['admission_id' => $admission->id],
            ['student_status' => $admission->student_status ?: 'active'],
        );
    }

    private function isResidential(Admission $admission, ?InspectionBatch $batch): bool
    {
        if ($admission->is_residential !== null) {
            return (bool) $admission->is_residential;
        }

        return in_array($admission->center?->residential_type, ['residential', 'hybrid'], true)
            || in_array($batch?->residential_mix, ['residential', 'mixed'], true);
    }

    private function maskMobile(?string $value): ?string
    {
        if (! filled($value) || strlen($value) < 4) {
            return $value;
        }

        return str_repeat('X', max(strlen($value) - 4, 0)).substr($value, -4);
    }

    private function maskDocumentName(string $type, string $name): string
    {
        return in_array($type, ['aadhaar', 'bank_passbook'], true) ? 'Restricted document' : $name;
    }

    private function assertTrainer(int $centerId, int $employeeId): void
    {
        $trainer = Employee::query()->whereKey($employeeId)->where('center_id', $centerId)->first();
        if (! $trainer || $trainer->staff_role !== CenterStaffRole::Trainer->value) {
            throw ValidationException::withMessages(['trainer_ids' => 'Trainer assignment is valid only for a trainer at the same centre.']);
        }
    }

    /** @return list<int> */
    private function visibleCenterIds(User $user): array
    {
        return $this->access->centerQuery($user)->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    private function log(User $user, ?int $admissionId, ?int $batchId, string $action, array $context): void
    {
        StudentActivityLog::query()->create([
            'admission_id' => $admissionId,
            'inspection_batch_id' => $batchId,
            'actor_user_id' => $user->id,
            'action' => $action,
            'context' => $context,
        ]);
    }
}
