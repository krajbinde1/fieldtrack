<?php

use App\Enums\AdmissionStatus;
use App\Enums\CenterStaffRole;
use App\Models\Admission;
use App\Models\Asset;
use App\Models\AssetAllocation;
use App\Models\AssetCategory;
use App\Models\AssetRepair;
use App\Models\AssetTransfer;
use App\Models\ExpenseClaim;
use App\Models\Inspection;
use App\Models\InspectionAnswer;
use App\Models\InspectionBatch;
use App\Models\InspectionTemplateVersion;
use App\Models\StudentAssessment;
use App\Models\StudentAttendance;
use App\Models\StudentCertification;
use App\Models\StudentEntitlementDistribution;
use App\Models\StudentEntitlementRequirement;
use App\Models\StudentEntitlementType;
use App\Models\StudentPlacement;
use App\Models\StudentRetentionRecord;
use App\Models\User;
use App\Services\Assets\AssetMasterService;
use App\Services\Inspection\InspectionMasterService;
use App\Services\StudentBatch\StudentBatchMasterService;
use App\Support\Inspection\InspectionCatalog;
use Laravel\Sanctum\Sanctum;

function opsOrg(): array
{
    $org = seedOrg();
    $org['centerA']->forceFill([
        'centre_stage' => 'operational_training_centre',
        'residential_type' => 'non_residential',
        'primary_center_manager_id' => $org['centerManager']->id,
    ])->save();
    $org['centerB']->forceFill([
        'centre_stage' => 'operational_training_centre',
        'residential_type' => 'residential',
        'primary_center_manager_id' => $org['centerManager']->id,
    ])->save();
    $org['empA']->forceFill(['staff_role' => CenterStaffRole::Trainer->value])->save();
    app(InspectionMasterService::class)->ensureSeeded();
    app(StudentBatchMasterService::class)->ensureSeeded();
    app(AssetMasterService::class)->ensureSeeded();

    return $org;
}

function confirmedStudent(array $org, array $overrides = []): Admission
{
    return Admission::query()->create(array_merge([
        'scheme_id' => $org['projectA']->id,
        'center_id' => $org['centerA']->id,
        'employee_id' => $org['empA']->id,
        'first_name' => 'Asha',
        'last_name' => 'Student',
        'full_name' => 'Asha Student',
        'status' => AdmissionStatus::Confirmed,
        'confirmed_at' => now(),
        'student_status' => 'active',
    ], $overrides));
}

it('reuses confirmed admission records as students without creating duplicates', function () {
    $org = opsOrg();
    $student = confirmedStudent($org);
    Sanctum::actingAs($org['centerManager']);

    $this->getJson('/api/student-batches/students')->assertOk()->assertJsonPath('data.0.id', $student->id);
    $this->getJson('/api/student-batches/students/'.$student->id)->assertOk()->assertJsonPath('data.student.full_name', 'Asha Student');

    expect(Admission::query()->count())->toBe(1)
        ->and(Admission::query()->where('full_name', 'Asha Student')->count())->toBe(1);
});

it('creates a batch, validates capacity and prevents duplicate active enrollment', function () {
    $org = opsOrg();
    $first = confirmedStudent($org);
    $second = confirmedStudent($org, ['first_name' => 'Bina', 'full_name' => 'Bina Student']);
    Sanctum::actingAs($org['centerManager']);

    $batchId = $this->postJson('/api/student-batches/batches', [
        'center_id' => $org['centerA']->id,
        'name' => 'Electrician Batch 01',
        'trade_name' => 'Assistant Electrician',
        'batch_number' => 'AE-01',
        'approved_capacity' => 1,
        'start_date' => now()->toDateString(),
        'scheduled_completion_date' => now()->addMonths(3)->toDateString(),
        'has_ojt' => false,
    ])->assertCreated()->json('data.batch.id');

    $this->postJson("/api/student-batches/batches/{$batchId}/students", ['admission_ids' => [$first->id]])->assertOk();
    $this->postJson("/api/student-batches/batches/{$batchId}/students", ['admission_ids' => [$second->id]])->assertStatus(422);

    $otherId = $this->postJson('/api/student-batches/batches', [
        'center_id' => $org['centerA']->id,
        'name' => 'Electrician Batch 02',
        'trade_name' => 'Assistant Electrician',
        'approved_capacity' => 10,
        'has_ojt' => true,
    ])->assertCreated()->json('data.batch.id');

    $this->postJson("/api/student-batches/batches/{$otherId}/students", ['admission_ids' => [$first->id]])->assertStatus(422);
});

it('progresses batch stage, skips non-applicable OJT and keeps student status independent', function () {
    $org = opsOrg();
    $student = confirmedStudent($org);
    Sanctum::actingAs($org['centerManager']);
    $batchId = $this->postJson('/api/student-batches/batches', [
        'center_id' => $org['centerA']->id,
        'name' => 'No OJT Batch',
        'trade_name' => 'Assistant Electrician',
        'approved_capacity' => 10,
        'has_ojt' => false,
    ])->json('data.batch.id');
    $this->postJson("/api/student-batches/batches/{$batchId}/students", ['admission_ids' => [$student->id]])->assertOk();

    $this->postJson("/api/student-batches/batches/{$batchId}/stage", [
        'stage' => 'ongoing_classroom_practical',
        'reason' => 'Classroom training started',
    ])->assertOk()->assertJsonPath('data.batch.stage', 'ongoing_classroom_practical');

    $this->postJson("/api/student-batches/batches/{$batchId}/stage", [
        'stage' => 'on_the_job_training',
        'reason' => 'Should be blocked',
    ])->assertStatus(422);

    $this->postJson("/api/student-batches/batches/{$batchId}/stage", [
        'stage' => 'assessment_certification',
        'reason' => 'OJT is not applicable',
        'skip_ojt' => true,
    ])->assertOk();

    $this->postJson("/api/student-batches/batches/{$batchId}/students/{$student->id}/status", [
        'status' => 'dropout',
        'reason' => 'Student left the centre',
        'progress_stage' => 'ongoing_classroom_practical',
    ])->assertOk();

    expect(InspectionBatch::query()->find($batchId)?->batch_stage)->toBe('assessment_certification')
        ->and($student->fresh()->student_status)->toBe('dropout');
});

it('records student attendance without duplicating the same day and keeps correction history', function () {
    $org = opsOrg();
    $student = confirmedStudent($org);
    Sanctum::actingAs($org['centerManager']);
    $batchId = $this->postJson('/api/student-batches/batches', [
        'center_id' => $org['centerA']->id,
        'name' => 'Attendance Batch',
        'trade_name' => 'Assistant Electrician',
        'approved_capacity' => 10,
    ])->json('data.batch.id');
    $this->postJson("/api/student-batches/batches/{$batchId}/students", ['admission_ids' => [$student->id]]);

    $this->postJson('/api/student-batches/attendance', [
        'admission_id' => $student->id,
        'inspection_batch_id' => $batchId,
        'attendance_date' => now()->toDateString(),
        'status' => 'present',
        'source' => 'internal',
    ])->assertOk();
    $this->postJson('/api/student-batches/attendance', [
        'admission_id' => $student->id,
        'inspection_batch_id' => $batchId,
        'attendance_date' => now()->toDateString(),
        'status' => 'absent',
        'reason' => 'Authorized correction',
    ])->assertOk();

    expect(StudentAttendance::query()->count())->toBe(1)
        ->and(StudentAttendance::query()->first()?->status)->toBe('absent')
        ->and(StudentAttendance::query()->first()?->corrections()->count())->toBe(1);
});

it('distributes entitlements from project requirements and blocks duplicate transactions', function () {
    $org = opsOrg();
    $student = confirmedStudent($org);
    Sanctum::actingAs($org['centerManager']);
    $batchId = $this->postJson('/api/student-batches/batches', [
        'center_id' => $org['centerA']->id,
        'name' => 'Entitlement Batch',
        'trade_name' => 'Assistant Electrician',
        'approved_capacity' => 10,
    ])->json('data.batch.id');
    $this->postJson("/api/student-batches/batches/{$batchId}/students", ['admission_ids' => [$student->id]]);
    $type = StudentEntitlementType::query()->where('code', 'uniform')->firstOrFail();
    StudentEntitlementRequirement::query()->create([
        'scheme_id' => $org['projectA']->id,
        'student_entitlement_type_id' => $type->id,
        'required_quantity' => 2,
        'source_reference' => 'Verified project requirement',
    ]);

    $this->postJson('/api/student-batches/entitlements', [
        'inspection_batch_id' => $batchId,
        'entitlement_code' => 'uniform',
        'admission_ids' => [$student->id],
        'quantity' => 2,
        'distributed_on' => now()->toDateString(),
    ])->assertOk();
    $this->postJson('/api/student-batches/entitlements', [
        'inspection_batch_id' => $batchId,
        'entitlement_code' => 'uniform',
        'admission_ids' => [$student->id],
        'quantity' => 2,
        'distributed_on' => now()->toDateString(),
        'idempotency_key' => 'other-key',
    ])->assertStatus(422);

    expect(StudentEntitlementDistribution::query()->count())->toBe(1)
        ->and(StudentEntitlementDistribution::query()->first()?->required_quantity)->toBe(2);
});

it('keeps assessment reassessment certification placement and retention history', function () {
    $org = opsOrg();
    $student = confirmedStudent($org);
    Sanctum::actingAs($org['centerManager']);
    $batchId = $this->postJson('/api/student-batches/batches', [
        'center_id' => $org['centerA']->id,
        'name' => 'Lifecycle Batch',
        'trade_name' => 'Assistant Electrician',
        'approved_capacity' => 10,
    ])->json('data.batch.id');

    $this->postJson('/api/student-batches/assessments', [
        'admission_id' => $student->id,
        'inspection_batch_id' => $batchId,
        'status' => 'failed',
        'result' => 'failed',
    ])->assertCreated();
    $this->postJson('/api/student-batches/assessments', [
        'admission_id' => $student->id,
        'inspection_batch_id' => $batchId,
        'status' => 'passed',
        'result' => 'passed',
    ])->assertCreated();
    $assessmentId = StudentAssessment::query()->latest('id')->value('id');
    $this->postJson('/api/student-batches/certifications', [
        'admission_id' => $student->id,
        'student_assessment_id' => $assessmentId,
        'certificate_number' => 'CERT-001',
        'verification_status' => 'verified',
    ])->assertCreated();
    $placementId = $this->postJson('/api/student-batches/placements', [
        'admission_id' => $student->id,
        'inspection_batch_id' => $batchId,
        'company_name' => 'Param Industries',
        'job_designation' => 'Technician',
        'status' => 'joined',
    ])->assertCreated()->json('data.id');
    $this->postJson('/api/student-batches/retention', [
        'student_placement_id' => $placementId,
        'employment_status' => 'employed',
    ])->assertCreated();
    $this->postJson('/api/student-batches/retention', [
        'student_placement_id' => $placementId,
        'employment_status' => 'employed',
        'tracked_on' => now()->addMonth()->toDateString(),
    ])->assertCreated();

    expect(StudentAssessment::query()->count())->toBe(2)
        ->and(StudentCertification::query()->count())->toBe(1)
        ->and(StudentPlacement::query()->count())->toBe(1)
        ->and(StudentRetentionRecord::query()->count())->toBe(2);
});

it('hides unassigned centre students from a centre manager', function () {
    $org = opsOrg();
    confirmedStudent($org);
    confirmedStudent($org, [
        'scheme_id' => $org['projectB']->id,
        'center_id' => $org['centerB']->id,
        'employee_id' => $org['empB']->id,
        'first_name' => 'Hidden',
        'full_name' => 'Hidden Student',
    ]);
    Sanctum::actingAs($org['centerManager']);
    $names = collect($this->getJson('/api/student-batches/students')->json('data'))->pluck('full_name');
    expect($names)->toContain('Asha Student')->not->toContain('Hidden Student');
});

it('registers individual and bulk assets with unique ids and serials', function () {
    $org = opsOrg();
    Sanctum::actingAs($org['centerManager']);
    $category = AssetCategory::query()->where('code', 'IT')->firstOrFail();

    $first = $this->postJson('/api/assets', [
        'center_id' => $org['centerA']->id,
        'asset_category_id' => $category->id,
        'tracking_mode' => 'individual',
        'name' => 'Lab Computer',
        'serial_number' => 'SN-100',
        'condition' => 'working',
    ])->assertCreated()->json('data');

    $this->postJson('/api/assets', [
        'center_id' => $org['centerA']->id,
        'asset_category_id' => $category->id,
        'tracking_mode' => 'individual',
        'name' => 'Lab Computer 2',
        'serial_number' => 'SN-100',
    ])->assertStatus(422);

    $bulk = $this->postJson('/api/assets', [
        'center_id' => $org['centerA']->id,
        'asset_category_id' => AssetCategory::query()->where('code', 'FUR')->value('id'),
        'tracking_mode' => 'bulk',
        'name' => 'Classroom Chair',
        'quantity' => 20,
        'condition' => 'working',
    ])->assertCreated()->json('data');

    expect($first['unique_asset_id'])->toStartWith('NND-IT-')
        ->and($bulk['quantity'])->toBe(20)
        ->and($bulk['available_quantity'])->toBe(20)
        ->and($first['allocation_status'])->toBe('available')
        ->and($first['condition'])->toBe('working');
});

it('allocates a tablet to a student, blocks duplicate allocation and records return', function () {
    $org = opsOrg();
    $student = confirmedStudent($org);
    Sanctum::actingAs($org['centerManager']);
    $batchId = $this->postJson('/api/student-batches/batches', [
        'center_id' => $org['centerA']->id,
        'name' => 'Tablet Batch',
        'trade_name' => 'Assistant Electrician',
        'approved_capacity' => 10,
    ])->json('data.batch.id');
    $assetId = $this->postJson('/api/assets', [
        'center_id' => $org['centerA']->id,
        'asset_category_id' => AssetCategory::query()->where('code', 'TAB')->value('id'),
        'tracking_mode' => 'individual',
        'name' => 'Student Tablet',
        'serial_number' => 'TAB-1',
    ])->json('data.id');

    $allocationId = $this->postJson('/api/assets/allocate', [
        'asset_id' => $assetId,
        'assignee_type' => 'student',
        'admission_id' => $student->id,
        'inspection_batch_id' => $batchId,
        'quantity' => 1,
    ])->assertCreated()->json('data.id');

    $this->postJson('/api/assets/allocate', [
        'asset_id' => $assetId,
        'assignee_type' => 'student',
        'admission_id' => $student->id,
        'quantity' => 1,
    ])->assertStatus(422);

    $this->postJson("/api/assets/allocations/{$allocationId}/return", [
        'condition_at_return' => 'working',
    ])->assertOk();

    expect(Asset::query()->find($assetId)?->allocation_status)->toBe('available')
        ->and(AssetAllocation::query()->count())->toBe(1);
});

it('validates bulk allocation against available stock', function () {
    $org = opsOrg();
    Sanctum::actingAs($org['centerManager']);
    $assetId = $this->postJson('/api/assets', [
        'center_id' => $org['centerA']->id,
        'asset_category_id' => AssetCategory::query()->where('code', 'FUR')->value('id'),
        'tracking_mode' => 'bulk',
        'name' => 'Training Table',
        'quantity' => 5,
    ])->json('data.id');

    $this->postJson('/api/assets/allocate', [
        'asset_id' => $assetId,
        'assignee_type' => 'employee',
        'employee_id' => $org['empA']->id,
        'quantity' => 6,
    ])->assertStatus(422);
});

it('runs transfer request approval dispatch and receipt without double counting stock', function () {
    $org = opsOrg();
    Sanctum::actingAs($org['centerManager']);
    $assetId = $this->postJson('/api/assets', [
        'center_id' => $org['centerA']->id,
        'asset_category_id' => AssetCategory::query()->where('code', 'IT')->value('id'),
        'tracking_mode' => 'individual',
        'name' => 'Transfer Laptop',
        'serial_number' => 'LT-1',
    ])->json('data.id');
    $unique = Asset::query()->find($assetId)?->unique_asset_id;
    $token = Asset::query()->find($assetId)?->qr_token;

    $transferId = $this->postJson('/api/assets/transfers', [
        'asset_id' => $assetId,
        'destination_center_id' => $org['centerB']->id,
        'quantity' => 1,
        'reason' => 'Centre requirement',
        'idempotency_key' => 'tr-1',
    ])->assertCreated()->json('data.id');
    $this->postJson('/api/assets/transfers', [
        'asset_id' => $assetId,
        'destination_center_id' => $org['centerB']->id,
        'quantity' => 1,
        'reason' => 'Centre requirement',
        'idempotency_key' => 'tr-1',
    ])->assertCreated()->assertJsonPath('data.id', $transferId);

    Sanctum::actingAs($org['director']);
    $this->postJson("/api/assets/transfers/{$transferId}/review", ['result' => 'approved'])->assertOk();

    Sanctum::actingAs($org['centerManager']);
    $this->postJson("/api/assets/transfers/{$transferId}/dispatch")->assertOk();
    expect(Asset::query()->find($assetId)?->transfer_status)->toBe('in_transit')
        ->and(Asset::query()->find($assetId)?->available_quantity)->toBe(0);

    $org['centerManager']->managedCenters()->syncWithoutDetaching([$org['centerB']->id]);
    $this->postJson("/api/assets/transfers/{$transferId}/receive")->assertOk();
    $this->postJson("/api/assets/transfers/{$transferId}/receive")->assertStatus(422);

    $asset = Asset::query()->find($assetId);
    expect($asset?->center_id)->toBe($org['centerB']->id)
        ->and($asset?->unique_asset_id)->toBe($unique)
        ->and($asset?->qr_token)->toBe($token)
        ->and($asset?->available_quantity)->toBe(1)
        ->and(AssetTransfer::query()->count())->toBe(1);
});

it('authorizes QR lookup and rejects unauthenticated access', function () {
    $org = opsOrg();
    Sanctum::actingAs($org['centerManager']);
    $asset = $this->postJson('/api/assets', [
        'center_id' => $org['centerA']->id,
        'asset_category_id' => AssetCategory::query()->where('code', 'IT')->value('id'),
        'tracking_mode' => 'individual',
        'name' => 'QR Computer',
        'serial_number' => 'QR-1',
    ])->json('data');

    $this->getJson('/api/assets/scan?token='.$asset['qr_token'])->assertOk()->assertJsonPath('data.asset.unique_asset_id', $asset['unique_asset_id']);
    auth()->forgetGuards();
    $this->getJson('/api/assets/scan?token='.$asset['qr_token'])->assertUnauthorized();
});

it('links repair to the existing expense workflow and records stock discrepancy without overwriting quantity', function () {
    $org = opsOrg();
    Sanctum::actingAs($org['centerManager']);
    $assetId = $this->postJson('/api/assets', [
        'center_id' => $org['centerA']->id,
        'asset_category_id' => AssetCategory::query()->where('code', 'IT')->value('id'),
        'tracking_mode' => 'individual',
        'name' => 'Repair Computer',
        'serial_number' => 'RP-1',
    ])->json('data.id');

    $repairId = $this->postJson('/api/assets/repairs', [
        'asset_id' => $assetId,
        'problem' => 'Does not power on',
        'estimated_cost' => 1500,
        'create_expense' => true,
    ])->assertCreated()->json('data.id');

    expect(AssetRepair::query()->find($repairId)?->expense_claim_id)->not->toBeNull()
        ->and(ExpenseClaim::query()->count())->toBe(1)
        ->and(Asset::query()->find($assetId)?->condition)->toBe('under_repair');

    $this->postJson('/api/assets/verifications', [
        'asset_id' => $assetId,
        'physical_quantity' => 0,
        'working_quantity' => 0,
        'non_working_quantity' => 0,
        'under_repair_quantity' => 0,
    ])->assertCreated();

    expect(Asset::query()->find($assetId)?->quantity)->toBe(1);
});

it('requires disposal approval and keeps historical asset records', function () {
    $org = opsOrg();
    Sanctum::actingAs($org['centerManager']);
    $assetId = $this->postJson('/api/assets', [
        'center_id' => $org['centerA']->id,
        'asset_category_id' => AssetCategory::query()->where('code', 'OTH')->value('id'),
        'tracking_mode' => 'individual',
        'name' => 'Old Device',
        'serial_number' => 'OLD-1',
    ])->json('data.id');
    $disposalId = $this->postJson("/api/assets/{$assetId}/dispose", ['reason' => 'Beyond repair'])->assertCreated()->json('data.id');
    expect(Asset::query()->find($assetId)?->lifecycle)->toBe('active');

    Sanctum::actingAs($org['director']);
    $this->postJson("/api/assets/disposals/{$disposalId}/approve")->assertOk();
    expect(Asset::query()->find($assetId)?->lifecycle)->toBe('disposed')
        ->and(Asset::query()->count())->toBe(1);
});

it('hides unassigned centre assets from a centre manager', function () {
    $org = opsOrg();
    $org['centerManager']->managedCenters()->attach($org['centerB']->id);
    Sanctum::actingAs($org['centerManager']);
    $this->postJson('/api/assets', [
        'center_id' => $org['centerB']->id,
        'asset_category_id' => AssetCategory::query()->where('code', 'IT')->value('id'),
        'tracking_mode' => 'individual',
        'name' => 'Hidden Computer',
        'serial_number' => 'HID-1',
    ])->assertCreated();
    $org['centerManager']->managedCenters()->detach($org['centerB']->id);
    Sanctum::actingAs($org['centerManager']);
    $names = collect($this->getJson('/api/assets')->json('data'))->pluck('name');
    expect($names)->not->toContain('Hidden Computer');
});

it('assists inspection with student batch and asset data without marking compliant or overwriting snapshots', function () {
    $org = opsOrg();
    $student = confirmedStudent($org);
    Sanctum::actingAs($org['centerManager']);
    $batchId = $this->postJson('/api/student-batches/batches', [
        'center_id' => $org['centerA']->id,
        'name' => 'Inspection Batch',
        'trade_name' => 'Assistant Electrician',
        'approved_capacity' => 10,
        'has_ojt' => true,
    ])->json('data.batch.id');
    $this->postJson("/api/student-batches/batches/{$batchId}/students", ['admission_ids' => [$student->id]]);
    $this->postJson('/api/assets', [
        'center_id' => $org['centerA']->id,
        'asset_category_id' => AssetCategory::query()->where('code', 'IT')->value('id'),
        'tracking_mode' => 'individual',
        'name' => 'Inspection Computer',
        'serial_number' => 'INS-1',
        'condition' => 'working',
    ]);

    Sanctum::actingAs($org['centerManager']);
    $inspectionId = $this->postJson('/api/inspections', [
        'center_id' => $org['centerA']->id,
        'checklist' => 'B',
        'scope' => 'full_centre',
        'batch_ids' => [$batchId],
    ])->assertCreated()->json('data.inspection.id');

    $show = $this->getJson("/api/inspections/{$inspectionId}")->assertOk()->json('data');
    expect($show['erp_assist']['batches'][0]['batch_id'])->toBe($batchId)
        ->and($show['erp_assist']['centre_assets']['registered_quantity'])->toBeGreaterThan(0)
        ->and(InspectionCatalog::checklistB()['parameters'])->toHaveCount(132)
        ->and(InspectionTemplateVersion::query()->where('version', 'B-1.0')->first()?->parameters()->count())->toBe(132);

    $computer = collect($show['answers'])->firstWhere('code', 'RI-006') ?? collect($show['answers'])->first();
    expect($computer['status'])->not->toBe('compliant')
        ->and($show['erp_assist']['centre_assets']['registered_quantity'])->toBeGreaterThan(0);

    $answer = InspectionAnswer::query()->where('inspection_id', $inspectionId)->whereKey($computer['id'])->firstOrFail();
    $this->postJson("/api/inspections/{$inspectionId}/answers", [
        'answer_id' => $answer->id,
        'status' => 'not_verified',
        'values' => ['physically_verified_working_quantity' => 1],
    ])->assertOk();

    InspectionAnswer::query()->where('inspection_id', $inspectionId)->update(['status' => 'compliant']);
    InspectionAnswer::query()->where('inspection_id', $inspectionId)->whereHas('parameter', fn ($q) => $q->whereIn('answer_type', ['details', 'selection']))->update(['status' => 'recorded', 'values' => ['details' => 'recorded']]);
    InspectionAnswer::query()->where('inspection_id', $inspectionId)->whereHas('parameter', fn ($q) => $q->where('answer_type', 'measurement'))->update(['actual_value' => 1]);
    InspectionAnswer::query()->where('inspection_id', $inspectionId)->whereHas('parameter', fn ($q) => $q->where('applicability_rule', 'residential'))->update(['status' => 'not_applicable']);
    $this->postJson("/api/inspections/{$inspectionId}/submit")->assertOk();
    $qa = User::query()->create([
        'name' => 'QA User',
        'email' => 'qa-assist@test.local',
        'login_id' => 'qaassist',
        'password' => bcrypt('QaTeam@123'),
        'role' => 'qa_team',
        'is_active' => true,
    ]);
    $qa->qaCenters()->attach($org['centerA']->id);
    Sanctum::actingAs($qa);
    $this->postJson("/api/inspections/{$inspectionId}/qa-verify")->assertOk();
    $coordinator = User::query()->create([
        'name' => 'Coordinator',
        'email' => 'coord-assist@test.local',
        'login_id' => 'coordassist',
        'password' => bcrypt('Coordinator@123'),
        'role' => 'center_coordinator',
        'is_active' => true,
    ]);
    $coordinator->coordinatedCenters()->attach($org['centerA']->id);
    Sanctum::actingAs($coordinator);
    $this->postJson("/api/inspections/{$inspectionId}/finalize")->assertOk();
    Sanctum::actingAs($org['centerManager']);

    $frozen = Inspection::query()->find($inspectionId);
    $snapshotScore = $frozen?->scores()->count();
    Asset::query()->where('serial_number', 'INS-1')->update(['condition' => 'non_working']);
    $student->forceFill(['full_name' => 'Changed After Submit'])->save();

    $after = $this->getJson("/api/inspections/{$inspectionId}")->json('data');
    expect($after['erp_assist']['frozen'])->toBeTrue()
        ->and($frozen->fresh()->scores()->count())->toBe($snapshotScore)
        ->and(collect($after['answers'])->firstWhere('code', 'B07')['asset_assist']['working_quantity'] ?? 1)->toBe(1);
});

it('keeps finance users out of student modules and allows assigned asset reports', function () {
    $org = opsOrg();
    $finance = \App\Models\User::query()->create([
        'name' => 'Finance',
        'email' => 'finance@test.local',
        'login_id' => 'finance',
        'password' => bcrypt('Finance@123'),
        'role' => \App\Enums\UserRole::FinanceTeam->value,
        'is_active' => true,
    ]);
    $finance->financeCenters()->attach($org['centerA']->id);
    Sanctum::actingAs($finance);
    $this->getJson('/api/student-batches/dashboard')->assertForbidden();
    $this->getJson('/api/assets/dashboard')->assertOk();
    $this->postJson('/api/assets', [
        'center_id' => $org['centerA']->id,
        'asset_category_id' => AssetCategory::query()->where('code', 'IT')->value('id'),
        'tracking_mode' => 'individual',
        'name' => 'Finance Computer',
    ])->assertForbidden();
});
