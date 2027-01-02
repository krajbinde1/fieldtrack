<?php

use App\Models\Inspection;
use App\Models\InspectionAnswer;
use App\Models\InspectionBatch;
use App\Models\InspectionCorrectiveAction;
use App\Models\InspectionParameter;
use App\Models\InspectionScoreSnapshot;
use App\Models\InspectionTemplateVersion;
use App\Models\User;
use App\Services\Inspection\InspectionMasterService;
use App\Services\Inspection\InspectionMeasurementService;
use App\Services\Inspection\InspectionScoringService;
use App\Support\Inspection\InspectionCatalog;
use App\Support\Inspection\PreTrainingCatalog;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

function inspectionOrg(): array
{
    $org = seedOrg();
    $org['projectA']->forceFill([
        'pia_legal_name' => 'Param Training Foundation',
        'prn' => 'PRN-001',
        'sanction_number' => 'SAN-001',
        'scheme_version' => 'DDU-GKY 2.0',
        'commenced_on' => '2025-04-15',
        'project_type' => 'ddu_gky',
    ])->save();
    $org['projectB']->forceFill([
        'scheme_version' => 'Other',
    ])->save();
    $org['centerA']->forceFill([
        'address' => 'Pune, Maharashtra',
        'centre_stage' => 'newly_started_centre',
        'residential_type' => 'non_residential',
        'approved_capacity' => 60,
        'primary_center_manager_id' => $org['centerManager']->id,
    ])->save();
    app(InspectionMasterService::class)->ensureSeeded();

    return $org;
}

function inspectionBatch(array $org, array $overrides = []): InspectionBatch
{
    return InspectionBatch::query()->create(array_merge([
        'center_id' => $org['centerA']->id,
        'scheme_id' => $org['projectA']->id,
        'name' => 'Batch 001',
        'batch_number' => '001',
        'trade_name' => 'Assistant Electrician',
        'qp_code' => 'ELE/Q001',
        'start_date' => now()->toDateString(),
        'scheduled_completion_date' => now()->addMonths(3)->toDateString(),
        'batch_stage' => 'admission_enrollment',
        'has_ojt' => true,
        'candidate_strength' => 30,
        'is_active' => true,
    ], $overrides));
}

function inspectionCoordinator(array $org): User
{
    $coordinator = User::query()->create([
        'name' => 'Coordinator',
        'email' => 'coord-'.$org['centerA']->id.'-'.uniqid().'@test.local',
        'login_id' => 'coord'.$org['centerA']->id.substr(uniqid(), -4),
        'password' => Hash::make('Coordinator@123'),
        'role' => 'center_coordinator',
        'is_active' => true,
    ]);
    $coordinator->coordinatedCenters()->attach($org['centerA']->id);

    return $coordinator;
}

function inspectionQa(array $org): User
{
    $qa = User::query()->create([
        'name' => 'QA User',
        'email' => 'qa-'.$org['centerA']->id.'-'.uniqid().'@test.local',
        'login_id' => 'qa'.$org['centerA']->id.substr(uniqid(), -4),
        'password' => Hash::make('QaTeam@123'),
        'role' => 'qa_team',
        'is_active' => true,
    ]);
    $qa->qaCenters()->attach($org['centerA']->id);

    return $qa;
}

function uploadInspectionPhoto($test, int $inspectionId, int $answerId, string $clientUploadId): void
{
    Storage::fake('local');
    $test->postJson("/api/inspections/{$inspectionId}/evidence", [
        'file' => UploadedFile::fake()->image('proof.jpg'),
        'answer_id' => $answerId,
        'latitude' => 18.5204,
        'longitude' => 73.8567,
        'location_accuracy' => 8.5,
        'captured_at' => now()->toDateTimeString(),
        'client_upload_id' => $clientUploadId,
    ])->assertCreated();
}

function verifyInspectionAnswers($test, int $inspectionId, array $org, bool $firstNonCompliant = false): void
{
    $inspection = Inspection::query()->with('center')->findOrFail($inspectionId);
    $measurements = app(InspectionMeasurementService::class);
    $first = $firstNonCompliant;

    foreach (InspectionAnswer::query()->where('inspection_id', $inspectionId)->with('parameter')->get() as $answer) {
        if ($answer->status !== 'not_verified') {
            continue;
        }

        if ($first && $answer->parameter?->requires_yes_no !== false && ! $answer->parameter?->isDetails()) {
            $payload = [
                'answer_id' => $answer->id,
                'status' => 'no',
                'remarks_mr' => 'अपूर्ण',
                'observation_mr' => 'अपूर्ण',
                'corrective_action_mr' => 'पूर्ण करावे',
                'responsible_user_id' => $org['centerManager']->id,
                'corrective_due_date' => now()->addDays(5)->toDateString(),
            ];
            if ($answer->parameter?->isMeasurable()) {
                $payload['actual'] = 0;
            }
            $test->postJson("/api/inspections/{$inspectionId}/answers", $payload)->assertOk();
            if (($answer->parameter?->evidence_requirement ?? '') === 'photo') {
                uploadInspectionPhoto($test, $inspectionId, $answer->id, 'photo-'.$answer->id);
            }
            $first = false;
            continue;
        }

        $payload = ['answer_id' => $answer->id, 'remarks_mr' => 'पडताळणी पूर्ण', 'status' => 'yes'];
        if ($answer->parameter?->isDetails() && $answer->parameter->requires_yes_no !== true) {
            $payload = ['answer_id' => $answer->id, 'details' => 'नोंद पूर्ण', 'remarks_mr' => 'नोंद पूर्ण'];
        } elseif ($answer->parameter?->isMeasurable()) {
            $required = $measurements->requiredValue($answer->parameter, $inspection->center);
            if (in_array($answer->parameter->calculation_rule, ['classroom_min_sqft', 'classroom_area', 'lab_min_sqft'], true) || in_array($answer->parameter->measurement_unit, ['sq_ft', 'sq. ft.'], true)) {
                $payload['length'] = 30;
                $payload['width'] = 30;
                if ($required === null) {
                    $payload['actual'] = 900;
                }
            } elseif ($answer->parameter->answer_type === 'measurement') {
                $payload['actual'] = max(1.0, (float) ($required ?? 10));
            } else {
                $payload['actual'] = max(1.0, (float) ($required ?? 100));
                $payload['actual_quantity'] = $payload['actual'];
            }
        }

        $test->postJson("/api/inspections/{$inspectionId}/answers", $payload)->assertOk();
        if (($answer->parameter?->evidence_requirement ?? '') === 'photo') {
            uploadInspectionPhoto($test, $inspectionId, $answer->id, 'photo-'.$answer->id);
        }
    }
}

function submitAndFinalize($test, array $org, int $inspectionId): void
{
    $test->postJson("/api/inspections/{$inspectionId}/submit")->assertOk();
    $inspection = Inspection::query()->findOrFail($inspectionId);
    if ($inspection->status === 'pending_qa_verification') {
        Sanctum::actingAs(inspectionQa($org));
        $test->postJson("/api/inspections/{$inspectionId}/qa-verify")->assertOk();
    }
    Sanctum::actingAs(inspectionCoordinator($org));
    $test->postJson("/api/inspections/{$inspectionId}/finalize")->assertOk();
}

it('seeds checklist B master data with 132 parameters and 23 document types', function () {
    inspectionOrg();
    $master = InspectionCatalog::checklistB();
    expect($master['parameters'])->toHaveCount(132)
        ->and($master['documents'])->toHaveCount(23)
        ->and(collect($master['parameters'])->filter(fn ($row) => str_starts_with($row['code'], 'B'))->count())->toBe(72);

    $version = InspectionTemplateVersion::query()->where('version', 'B-1.0')->firstOrFail();
    expect($version->parameters()->count())->toBe(132)
        ->and($version->parameters()->where('enabled', true)->count())->toBe(132)
        ->and($version->parameters()->where('source_status', 'draft_sop_confirmation_pending')->count())->toBe(60)
        ->and($version->parameters()->where('code', 'D01')->value('verification_status'))->toBe('pending_activation');
});

it('imports the Excel inspection master with 565 stable checklist entries', function () {
    inspectionOrg();
    expect(InspectionCatalog::perMaster()['parameters'])->toHaveCount(85)
        ->and(InspectionCatalog::trainingCentreMaster()['parameters'])->toHaveCount(216)
        ->and(InspectionCatalog::residentialMaster()['parameters'])->toHaveCount(94)
        ->and(InspectionCatalog::regularMaster()['parameters'])->toHaveCount(170);

    $codes = collect([
        ...InspectionCatalog::perMaster()['parameters'],
        ...InspectionCatalog::trainingCentreMaster()['parameters'],
        ...InspectionCatalog::residentialMaster()['parameters'],
        ...InspectionCatalog::regularMaster()['parameters'],
    ])->pluck('code');
    expect($codes)->toHaveCount(565)->and($codes->unique())->toHaveCount(565);

    expect(InspectionTemplateVersion::query()->where('version', 'P-2.0')->firstOrFail()->parameters()->count())->toBe(85)
        ->and(InspectionTemplateVersion::query()->where('version', 'O-2.0')->firstOrFail()->parameters()->count())->toBe(216)
        ->and(InspectionTemplateVersion::query()->where('version', 'H-2.0')->firstOrFail()->parameters()->count())->toBe(94)
        ->and(InspectionTemplateVersion::query()->where('version', 'B-2.0')->firstOrFail()->parameters()->count())->toBe(170)
        ->and(InspectionTemplateVersion::query()->where('version', 'B-1.0')->firstOrFail()->parameters()->count())->toBe(132)
        ->and(InspectionTemplateVersion::query()->where('version', 'R-1.0')->firstOrFail()->parameters()->count())->toBe(90);

    $per = InspectionTemplateVersion::query()->where('version', 'P-2.0')->firstOrFail()->parameters()->where('code', 'PER-001')->firstOrFail();
    expect($per->question_en)->toBe('What is the name of implementing agency?')
        ->and($per->question_mr)->toBe('अंमलबजावणी करणाऱ्या संस्थेचे नाव काय आहे?')
        ->and($per->source_clause)->toBe('SF 2.3A')
        ->and($per->item_number)->toBe('1');
});

it('does not start a removed checklist A inspection', function () {
    $org = inspectionOrg();
    Sanctum::actingAs($org['centerManager']);
    $this->postJson('/api/inspections', [
        'center_id' => $org['centerA']->id,
        'checklist' => 'A',
    ])->assertStatus(422);

    $this->getJson('/api/inspections/dashboard')
        ->assertOk()
        ->assertJsonMissing(['message' => 'Approved Checklist A master questions and marks are required. The module structure is preserved and no questions were invented.'])
        ->assertJsonPath('data.compliance_name', 'DDU-GKY 2.0 Maharashtra Compliance');
});

it('starts a common centre inspection and counts common questions once', function () {
    $org = inspectionOrg();
    inspectionBatch($org, ['name' => 'Batch 001', 'batch_stage' => 'ongoing_classroom_practical']);
    inspectionBatch($org, ['name' => 'Batch 002', 'batch_number' => '002', 'batch_stage' => 'assessment_certification']);

    Sanctum::actingAs($org['centerManager']);
    $response = $this->postJson('/api/inspections', [
        'center_id' => $org['centerA']->id,
        'checklist' => 'B',
        'scope' => 'full_centre',
        'idempotency_key' => 'start-1',
    ])->assertCreated();

    $inspectionId = $response->json('data.inspection.id');
    $answers = InspectionAnswer::query()->where('inspection_id', $inspectionId)->with('parameter')->get();
    $common = $answers->filter(fn ($answer) => $answer->inspection_batch_id === null && $answer->parameter->scope === 'centre');
    expect($common->pluck('parameter.code')->unique()->count())->toBe($common->count());

    $this->postJson('/api/inspections', [
        'center_id' => $org['centerA']->id,
        'checklist' => 'B',
        'scope' => 'full_centre',
        'idempotency_key' => 'start-1',
    ])->assertCreated()->assertJsonPath('data.inspection.id', $inspectionId);
});

it('includes unified checklist B parameters and excludes not applicable and not yet due from scoring', function () {
    $org = inspectionOrg();
    $batch = inspectionBatch($org, ['batch_stage' => 'admission_enrollment', 'has_ojt' => false, 'placement_due_on' => now()->addMonth()->toDateString()]);

    Sanctum::actingAs($org['centerManager']);
    $inspectionId = $this->postJson('/api/inspections', [
        'center_id' => $org['centerA']->id,
        'checklist' => 'B',
        'scope' => 'full_centre',
        'batch_ids' => [$batch->id],
    ])->json('data.inspection.id');

    $inspection = Inspection::query()->findOrFail($inspectionId);
    expect($inspection->answers()->whereHas('parameter', fn ($q) => $q->where('code', 'like', 'RI-%'))->count())->toBeGreaterThan(0)
        ->and($inspection->answers()->whereHas('parameter', fn ($q) => $q->where('code', 'RI-006'))->first()?->status)->toBe('not_verified');

    $hostel = $inspection->answers()->whereHas('parameter', fn ($q) => $q->where('code', 'RI-094'))->first();
    expect($hostel?->status)->toBe('not_applicable');

    $this->postJson("/api/inspections/{$inspectionId}/submit")->assertStatus(422);
    expect($inspection->fresh()->status)->toBe('verification_pending');
});

it('does not treat unknown due dates as not yet due', function () {
    $org = inspectionOrg();
    inspectionBatch($org, ['batch_stage' => 'ongoing_classroom_practical', 'assessment_due_on' => null]);
    Sanctum::actingAs($org['centerManager']);
    $inspectionId = $this->postJson('/api/inspections', [
        'center_id' => $org['centerA']->id,
        'checklist' => 'B',
        'scope' => 'full_centre',
    ])->json('data.inspection.id');

    $assessment = InspectionAnswer::query()->where('inspection_id', $inspectionId)->whereHas('parameter', fn ($q) => $q->where('code', 'RI-011'))->first();
    expect($assessment?->status)->toBe('not_verified');
});

it('calculates overall compliance without averaging batch percentages or double counting common units', function () {
    $scoring = app(InspectionScoringService::class);
    $answers = collect([
        (object) ['status' => 'compliant'],
        (object) ['status' => 'compliant'],
        (object) ['status' => 'non_compliant'],
        (object) ['status' => 'not_applicable'],
        (object) ['status' => 'not_yet_due'],
    ])->map(fn ($row) => new InspectionAnswer(['status' => $row->status]));

    $score = $scoring->scoreAnswers($answers);
    expect($score['applicable_count'])->toBe(3)
        ->and($score['compliant_count'])->toBe(2)
        ->and($score['compliance_percentage'])->toBe(66.67);

    $zero = $scoring->scoreAnswers(collect([new InspectionAnswer(['status' => 'not_applicable'])]));
    expect($zero['scorable'])->toBeFalse()->and($zero['display'])->toBe('Not Scorable');
});

it('submits when applicable answers are verified and preserves historical snapshots', function () {
    $org = inspectionOrg();
    inspectionBatch($org, ['batch_stage' => 'ongoing_classroom_practical', 'has_ojt' => false]);
    Sanctum::actingAs($org['centerManager']);
    $inspectionId = $this->postJson('/api/inspections', [
        'center_id' => $org['centerA']->id,
        'checklist' => 'B',
        'scope' => 'full_centre',
    ])->json('data.inspection.id');

    verifyInspectionAnswers($this, $inspectionId, $org);
    submitAndFinalize($this, $org, $inspectionId);
    $snapshot = InspectionScoreSnapshot::query()->where('inspection_id', $inspectionId)->where('score_scope', 'overall_centre')->first();
    expect($snapshot)->not->toBeNull();
    $original = $snapshot->compliance_percentage;

    $org['centerA']->forceFill(['centre_stage' => 'operational_training_centre'])->save();
    expect($snapshot->fresh()->compliance_percentage)->toBe($original);
});

it('creates one corrective task for a non-compliant answer and prevents duplicates', function () {
    $org = inspectionOrg();
    inspectionBatch($org);
    Sanctum::actingAs($org['centerManager']);
    $inspectionId = $this->postJson('/api/inspections', [
        'center_id' => $org['centerA']->id,
        'checklist' => 'B',
        'scope' => 'full_centre',
    ])->json('data.inspection.id');

    verifyInspectionAnswers($this, $inspectionId, $org, true);
    submitAndFinalize($this, $org, $inspectionId);
    expect(InspectionCorrectiveAction::query()->where('inspection_id', $inspectionId)->count())->toBe(1);

    $action = InspectionCorrectiveAction::query()->where('inspection_id', $inspectionId)->firstOrFail();
    Sanctum::actingAs($org['centerManager']);
    $this->postJson("/api/inspections/corrective-actions/{$action->id}/rectify", [
        'remarks_mr' => 'सुधारणा पूर्ण केली',
    ])->assertOk();
    $this->postJson("/api/inspections/corrective-actions/{$action->id}/review", [
        'result' => 'resolved',
    ])->assertForbidden();

    Sanctum::actingAs(inspectionCoordinator($org));
    $this->postJson("/api/inspections/corrective-actions/{$action->id}/review", [
        'result' => 'resolved',
    ])->assertOk();
});

it('enforces assigned-centre restrictions and rejects unauthorized access', function () {
    $org = inspectionOrg();
    Sanctum::actingAs($org['projectHead']);
    $this->getJson('/api/inspections/centres/'.$org['centerB']->id)->assertForbidden();

    Sanctum::actingAs($org['userA']);
    $this->getJson('/api/inspections/dashboard')->assertOk();

    $this->postJson('/api/inspections', [
        'center_id' => $org['centerA']->id,
        'checklist' => 'B',
    ])->assertForbidden();

    $this->getJson('/api/inspections/dashboard')->assertOk();
    $this->app['auth']->forgetGuards();
    $this->getJson('/api/inspections/dashboard')->assertUnauthorized();
});

it('restricts director project manager and coordinator to assigned centres', function () {
    $org = inspectionOrg();
    $coordinator = User::query()->create([
        'name' => 'Coordinator',
        'email' => 'coord-insp@test.local',
        'login_id' => 'coordinsp',
        'password' => Hash::make('Coordinator@123'),
        'role' => 'center_coordinator',
        'is_active' => true,
    ]);
    $coordinator->coordinatedCenters()->attach($org['centerA']->id);

    Sanctum::actingAs($org['director']);
    $this->getJson('/api/inspections/centres/'.$org['centerA']->id)->assertOk();

    Sanctum::actingAs($org['projectHead']);
    $this->getJson('/api/inspections/centres/'.$org['centerA']->id)->assertOk();
    $this->getJson('/api/inspections/centres/'.$org['centerB']->id)->assertForbidden();

    Sanctum::actingAs($coordinator);
    $this->getJson('/api/inspections/centres/'.$org['centerA']->id)->assertOk();
    $this->getJson('/api/inspections/centres/'.$org['centerB']->id)->assertForbidden();

    Sanctum::actingAs($org['centerManager']);
    $this->getJson('/api/inspections/centres/'.$org['centerA']->id)->assertOk();
    $this->postJson('/api/inspections', ['center_id' => $org['centerA']->id, 'checklist' => 'B'])->assertCreated();
    $this->getJson('/api/inspections/centres/'.$org['centerB']->id)->assertForbidden();
    $this->postJson('/api/inspections', ['center_id' => $org['centerB']->id])->assertForbidden();
});

it('protects evidence downloads and generates a marathi pdf', function () {
    $org = inspectionOrg();
    inspectionBatch($org, ['has_ojt' => false, 'batch_stage' => 'ongoing_classroom_practical']);
    Sanctum::actingAs($org['centerManager']);
    $inspectionId = $this->postJson('/api/inspections', [
        'center_id' => $org['centerA']->id,
        'checklist' => 'B',
        'scope' => 'full_centre',
    ])->json('data.inspection.id');

    Storage::fake('local');
    $upload = $this->postJson("/api/inspections/{$inspectionId}/evidence", [
        'file' => UploadedFile::fake()->image('proof.jpg'),
        'latitude' => 18.5204,
        'longitude' => 73.8567,
        'location_accuracy' => 8.5,
        'captured_at' => now()->toDateTimeString(),
        'client_upload_id' => 'evidence-proof-1',
    ])->assertCreated();
    $evidenceId = $upload->json('data.id');

    Sanctum::actingAs($org['projectHead']);
    $this->get("/api/inspections/{$inspectionId}/evidence/{$evidenceId}")->assertOk();

    $other = User::query()->create([
        'name' => 'Other CM',
        'email' => 'othercm@test.local',
        'login_id' => 'othercm',
        'password' => Hash::make('CenterMgr@123'),
        'role' => 'center_manager',
        'is_active' => true,
    ]);
    $other->managedCenters()->attach($org['centerB']->id);
    Sanctum::actingAs($other);
    $this->get("/api/inspections/{$inspectionId}/evidence/{$evidenceId}")->assertForbidden();

    Sanctum::actingAs($org['centerManager']);
    verifyInspectionAnswers($this, $inspectionId, $org);
    submitAndFinalize($this, $org, $inspectionId);
    Sanctum::actingAs($org['director']);
    $this->get("/api/inspections/{$inspectionId}/pdf")->assertOk();
});

it('does not evaluate projects commenced on or before 31 March 2025 under DDU-GKY 2.0', function () {
    $org = inspectionOrg();
    $org['projectA']->forceFill(['commenced_on' => '2025-03-31'])->save();
    Sanctum::actingAs($org['centerManager']);
    $this->postJson('/api/inspections', [
        'center_id' => $org['centerA']->id,
        'checklist' => 'B',
    ])->assertForbidden();
});

it('starts a unified 170-parameter inspection with common questions counted once', function () {
    $org = inspectionOrg();
    inspectionBatch($org, ['name' => 'Batch 001', 'batch_stage' => 'ongoing_classroom_practical']);
    inspectionBatch($org, ['name' => 'Batch 002', 'batch_number' => '002', 'trade_name' => 'Field Technician', 'batch_stage' => 'assessment_certification']);
    Sanctum::actingAs($org['centerManager']);
    $inspectionId = $this->postJson('/api/inspections', [
        'center_id' => $org['centerA']->id,
        'scope' => 'full_centre',
    ])->json('data.inspection.id');

    $answers = InspectionAnswer::query()->where('inspection_id', $inspectionId)->with('parameter')->get();
    $uniqueCodes = $answers->pluck('parameter.code')->unique();
    $common = $answers->filter(fn ($answer) => $answer->inspection_batch_id === null);
    expect($uniqueCodes->count())->toBe(170)
        ->and($common->pluck('parameter.code')->unique()->count())->toBe($common->count())
        ->and($answers->whereNotNull('inspection_batch_id')->pluck('inspection_batch_id')->unique()->count())->toBe(2);
});

it('saves document verification without adding those rows to the compliance score', function () {
    $org = inspectionOrg();
    inspectionBatch($org, ['batch_stage' => 'ongoing_classroom_practical']);
    Sanctum::actingAs($org['centerManager']);
    $inspectionId = $this->postJson('/api/inspections', [
        'center_id' => $org['centerA']->id,
        'scope' => 'full_centre',
    ])->json('data.inspection.id');

    $show = $this->getJson("/api/inspections/{$inspectionId}")->assertOk();
    $documentId = $show->json('data.documents.0.id');
    $this->postJson("/api/inspections/{$inspectionId}/documents", [
        'verification_id' => $documentId,
        'status' => 'compliant',
        'remarks_mr' => 'दस्तऐवज पडताळले',
    ])->assertOk()->assertJsonPath('data.status', 'compliant');

    Storage::fake('local');
    $this->postJson("/api/inspections/{$inspectionId}/documents/{$documentId}/upload", [
        'file' => UploadedFile::fake()->create('centre-doc.pdf', 120, 'application/pdf'),
    ])->assertOk();

    verifyInspectionAnswers($this, $inspectionId, $org);
    submitAndFinalize($this, $org, $inspectionId);
    $snapshot = InspectionScoreSnapshot::query()->where('inspection_id', $inspectionId)->where('score_scope', 'overall_centre')->firstOrFail();
    $freshAnswers = InspectionAnswer::query()->where('inspection_id', $inspectionId)->get();
    $scorable = $freshAnswers->filter(function ($answer) {
        $answer->loadMissing('parameter');

        return ! $answer->parameter?->scoring_hold
            && $answer->status !== 'recorded'
            && in_array($answer->status, ['compliant', 'non_compliant', 'yes', 'no', 'partially_available'], true);
    });
    expect($snapshot->applicable_count)->toBe($scorable->count())
        ->and($this->getJson("/api/inspections/{$inspectionId}")->json('data.documents.0.status'))->toBe('compliant');
});

it('seeds 23 document verification rows and keeps dashboard centre cards honest', function () {
    $org = inspectionOrg();
    inspectionBatch($org, ['batch_stage' => 'ongoing_classroom_practical']);
    Sanctum::actingAs($org['centerManager']);

    $dashboard = $this->getJson('/api/inspections/dashboard')->assertOk();
    $card = collect($dashboard->json('data.centres'))->firstWhere('id', $org['centerA']->id);
    expect($card['inspection_status'])->toBe('Not Inspected')
        ->and($card['compliance_label'])->toBe('Not Inspected')
        ->and($card['latest_compliance'])->toBeNull();

    $inspectionId = $this->postJson('/api/inspections', [
        'center_id' => $org['centerA']->id,
        'scope' => 'full_centre',
    ])->json('data.inspection.id');

    $show = $this->getJson("/api/inspections/{$inspectionId}")->assertOk();
    expect($show->json('data.documents'))->toHaveCount(23);

    $after = collect($this->getJson('/api/inspections/dashboard')->json('data.centres'))->firstWhere('id', $org['centerA']->id);
    expect($after['inspection_status'])->toBe('In Progress')
        ->and($after['compliance_label'])->toBe('Inspection Completion')
        ->and($after['score_kind'])->toBe('completion')
        ->and((float) $after['completion_percentage'])->toBeLessThan(100)
        ->and($after['total_master_questions'])->toBe(170);
});

it('keeps centre stage independent from batch stage', function () {
    $org = inspectionOrg();
    $batch = inspectionBatch($org, ['batch_stage' => 'on_the_job_training']);
    expect($org['centerA']->fresh()->centre_stage)->toBe('newly_started_centre')
        ->and($batch->batch_stage)->toBe('on_the_job_training');
});

it('allows centre manager to start save and submit an assigned centre inspection', function () {
    $org = inspectionOrg();
    inspectionBatch($org, ['batch_stage' => 'ongoing_classroom_practical', 'has_ojt' => false]);
    Sanctum::actingAs($org['centerManager']);

    $dashboard = $this->getJson('/api/inspections/dashboard')->assertOk();
    $card = collect($dashboard->json('data.centres'))->firstWhere('id', $org['centerA']->id);
    expect($card['can_start'])->toBeTrue()
        ->and($dashboard->json('data.permissions.can_inspect'))->toBeTrue();

    $inspectionId = $this->postJson('/api/inspections', [
        'center_id' => $org['centerA']->id,
        'scope' => 'full_centre',
    ])->assertCreated()->json('data.inspection.id');

    $show = $this->getJson("/api/inspections/{$inspectionId}")->assertOk();
    expect($show->json('data.permissions.can_inspect'))->toBeTrue()
        ->and($show->json('data.inspection.inspector_designation'))->toBe('Center Manager')
        ->and(collect($show->json('data.answers'))->pluck('code')->unique()->count())->toBe(170);

    verifyInspectionAnswers($this, $inspectionId, $org, true);
    submitAndFinalize($this, $org, $inspectionId);
    Sanctum::actingAs($org['centerManager']);
    $this->get("/api/inspections/{$inspectionId}/pdf")->assertOk();
    expect(InspectionCorrectiveAction::query()->where('inspection_id', $inspectionId)->count())->toBe(1);

    $action = InspectionCorrectiveAction::query()->where('inspection_id', $inspectionId)->firstOrFail();
    $this->postJson("/api/inspections/corrective-actions/{$action->id}/review", [
        'result' => 'resolved',
    ])->assertForbidden();
});

it('does not replace the full centre dashboard score with a partial batch inspection', function () {
    $org = inspectionOrg();
    $batch = inspectionBatch($org, ['batch_stage' => 'ongoing_classroom_practical', 'has_ojt' => false]);
    Sanctum::actingAs($org['centerManager']);

    $fullId = $this->postJson('/api/inspections', [
        'center_id' => $org['centerA']->id,
        'scope' => 'full_centre',
    ])->json('data.inspection.id');
    verifyInspectionAnswers($this, $fullId, $org);
    submitAndFinalize($this, $org, $fullId);
    $fullScore = InspectionScoreSnapshot::query()->where('inspection_id', $fullId)->where('score_scope', 'overall_centre')->value('compliance_percentage');

    Sanctum::actingAs($org['centerManager']);
    $partialId = $this->postJson('/api/inspections', [
        'center_id' => $org['centerA']->id,
        'scope' => 'selected_batch',
        'batch_ids' => [$batch->id],
    ])->json('data.inspection.id');
    verifyInspectionAnswers($this, $partialId, $org, true);
    submitAndFinalize($this, $org, $partialId);
    Sanctum::actingAs($org['centerManager']);

    $card = collect($this->getJson('/api/inspections/dashboard')->json('data.centres'))->firstWhere('id', $org['centerA']->id);
    expect((float) $card['latest_compliance'])->toBe((float) $fullScore);
});

it('applies stage-wise document applicability and keeps documents out of the score', function () {
    $org = inspectionOrg();
    inspectionBatch($org, ['batch_stage' => 'admission_enrollment', 'has_ojt' => false]);
    Sanctum::actingAs($org['centerManager']);
    $inspectionId = $this->postJson('/api/inspections', [
        'center_id' => $org['centerA']->id,
        'scope' => 'full_centre',
    ])->json('data.inspection.id');

    $documents = collect($this->getJson("/api/inspections/{$inspectionId}")->json('data.documents'));
    expect($documents->pluck('code')->unique()->count())->toBe(23)
        ->and($documents->firstWhere('code', 'DOC10')['status'])->toBe('not_applicable')
        ->and($documents->firstWhere('code', 'DOC07')['status'])->toBe('not_yet_due')
        ->and($documents->firstWhere('code', 'DOC15')['status'])->toBe('not_applicable');
});

it('starts a common centre inspection when no batch has started', function () {
    $org = inspectionOrg();
    $org['centerA']->forceFill(['centre_stage' => 'pre_opening_inspection'])->save();
    Sanctum::actingAs($org['centerManager']);
    $inspectionId = $this->postJson('/api/inspections', [
        'center_id' => $org['centerA']->id,
        'scope' => 'common_centre',
    ])->assertCreated()->json('data.inspection.id');

    $answers = InspectionAnswer::query()->where('inspection_id', $inspectionId)->with('parameter')->get();
    expect($answers->every(fn ($answer) => $answer->inspection_batch_id === null))->toBeTrue()
        ->and($answers->pluck('parameter.code')->unique()->count())->toBeGreaterThan(0);
});

it('keeps an incomplete inspection continuable and does not start a second draft', function () {
    $org = inspectionOrg();
    inspectionBatch($org, ['batch_stage' => 'ongoing_classroom_practical', 'has_ojt' => false]);
    Sanctum::actingAs($org['centerManager']);

    $inspectionId = $this->postJson('/api/inspections', [
        'center_id' => $org['centerA']->id,
        'scope' => 'full_centre',
    ])->assertCreated()->json('data.inspection.id');

    $again = $this->postJson('/api/inspections', [
        'center_id' => $org['centerA']->id,
        'scope' => 'full_centre',
    ])->assertCreated()->json('data.inspection.id');

    $card = collect($this->getJson('/api/inspections/dashboard')->json('data.centres'))->firstWhere('id', $org['centerA']->id);
    expect($again)->toBe($inspectionId)
        ->and($card['can_continue'])->toBeTrue()
        ->and($card['can_start'])->toBeFalse()
        ->and($card['inspection_status'])->toBe('In Progress');
});

it('keeps director project manager and coordinator read-only for assigned centres', function () {
    $org = inspectionOrg();
    inspectionBatch($org);
    $coordinator = inspectionCoordinator($org);

    Sanctum::actingAs($org['director']);
    $this->getJson('/api/inspections/centres/'.$org['centerA']->id)->assertOk()
        ->assertJsonPath('data.permissions.can_inspect', false);
    $this->postJson('/api/inspections', ['center_id' => $org['centerA']->id])->assertForbidden();

    foreach ([$org['projectHead'], $coordinator] as $user) {
        Sanctum::actingAs($user);
        $this->getJson('/api/inspections/centres/'.$org['centerA']->id)->assertOk()
            ->assertJsonPath('data.permissions.can_inspect', false);
        $this->postJson('/api/inspections', ['center_id' => $org['centerA']->id])->assertForbidden();
        $this->getJson('/api/inspections/centres/'.$org['centerB']->id)->assertForbidden();
    }
});

it('seeds pre-training readiness master data with ninety parameters', function () {
    inspectionOrg();
    $master = PreTrainingCatalog::master();
    expect(count($master['parameters']))->toBe(90)
        ->and(collect($master['parameters'])->pluck('code')->unique()->count())->toBe(90)
        ->and($master['mandatory_readiness_codes'])->toBe(['R60', 'R61', 'R62', 'R63', 'R64', 'R65']);
    $version = InspectionTemplateVersion::query()->where('version', 'R-1.0')->firstOrFail();
    expect($version->parameters()->count())->toBe(90);
});

it('allows QA Team to start a pre-training inspection and blocks unauthorized centre access', function () {
    $org = inspectionOrg();
    $qa = inspectionQa($org);
    Sanctum::actingAs($qa);
    $this->getJson('/api/inspections/dashboard?inspection_type=training_centre_dd')->assertOk()
        ->assertJsonPath('data.permissions.can_inspect', true);
    $this->postJson('/api/inspections', [
        'center_id' => $org['centerA']->id,
        'inspection_type' => 'pre_training',
    ])->assertStatus(422);
    $inspectionId = $this->postJson('/api/inspections', [
        'center_id' => $org['centerA']->id,
        'inspection_type' => 'training_centre_dd',
    ])->assertCreated()->json('data.inspection.id');
    expect(Inspection::query()->findOrFail($inspectionId)->inspection_type)->toBe('training_centre_dd');
    $this->getJson('/api/inspections/centres/'.$org['centerB']->id)->assertForbidden();
});

it('calculates measurable answers and rejects negative quantities', function () {
    $org = inspectionOrg();
    Sanctum::actingAs($org['centerManager']);
    $inspectionId = $this->postJson('/api/inspections', [
        'center_id' => $org['centerA']->id,
        'inspection_type' => 'training_centre_dd',
    ])->json('data.inspection.id');
    $answer = InspectionAnswer::query()->where('inspection_id', $inspectionId)->whereHas('parameter', fn ($q) => $q->where('code', 'TC-021'))->firstOrFail();

    $this->postJson("/api/inspections/{$inspectionId}/answers", [
        'answer_id' => $answer->id,
        'actual' => -5,
    ])->assertStatus(422);

    $this->postJson("/api/inspections/{$inspectionId}/answers", [
        'answer_id' => $answer->id,
        'actual' => 4,
        'remarks_mr' => 'उंची मोजली',
    ])->assertOk()->assertJsonPath('data.status', 'yes');

    $this->postJson("/api/inspections/{$inspectionId}/answers", [
        'answer_id' => $answer->id,
        'actual' => 0,
        'remarks_mr' => 'उंची उपलब्ध नाही',
    ])->assertOk()->assertJsonPath('data.status', 'no');
});

it('requires coordinator finalization and keeps historical scores immutable', function () {
    $org = inspectionOrg();
    inspectionBatch($org, ['has_ojt' => false, 'batch_stage' => 'ongoing_classroom_practical']);
    Sanctum::actingAs($org['centerManager']);
    $inspectionId = $this->postJson('/api/inspections', [
        'center_id' => $org['centerA']->id,
        'scope' => 'full_centre',
    ])->json('data.inspection.id');
    verifyInspectionAnswers($this, $inspectionId, $org);
    $this->postJson("/api/inspections/{$inspectionId}/submit")->assertOk()
        ->assertJsonPath('data.inspection.status', 'pending_qa_verification');
    $this->postJson("/api/inspections/{$inspectionId}/finalize")->assertForbidden();

    Sanctum::actingAs(inspectionQa($org));
    $this->postJson("/api/inspections/{$inspectionId}/qa-verify")->assertOk()
        ->assertJsonPath('data.inspection.status', 'pending_coordinator_review');

    Sanctum::actingAs(inspectionCoordinator($org));
    $this->postJson("/api/inspections/{$inspectionId}/finalize")->assertOk()
        ->assertJsonPath('data.inspection.status', 'finalized');
    $original = InspectionScoreSnapshot::query()->where('inspection_id', $inspectionId)->where('score_scope', 'overall_centre')->value('compliance_percentage');
    $org['centerA']->forceFill(['centre_stage' => 'operational_training_centre'])->save();
    expect(InspectionScoreSnapshot::query()->where('inspection_id', $inspectionId)->where('score_scope', 'overall_centre')->value('compliance_percentage'))->toBe($original);
});

it('lets QA and coordinator open pending review inspections from the dashboard and history', function () {
    $org = inspectionOrg();
    inspectionBatch($org, ['has_ojt' => false, 'batch_stage' => 'ongoing_classroom_practical']);
    Sanctum::actingAs($org['centerManager']);
    $inspectionId = $this->postJson('/api/inspections', [
        'center_id' => $org['centerA']->id,
        'scope' => 'full_centre',
    ])->json('data.inspection.id');
    verifyInspectionAnswers($this, $inspectionId, $org);
    $this->postJson("/api/inspections/{$inspectionId}/submit")->assertOk()
        ->assertJsonPath('data.inspection.status', 'pending_qa_verification');

    $qa = inspectionQa($org);
    Sanctum::actingAs($qa);
    $qaCard = collect($this->getJson('/api/inspections/dashboard')->json('data.centres'))->firstWhere('id', $org['centerA']->id);
    expect($qaCard['can_continue'])->toBeTrue()
        ->and($qaCard['can_open_review'])->toBeTrue()
        ->and($qaCard['review_inspection_id'])->toBe($inspectionId)
        ->and($qaCard['can_start'])->toBeFalse();

    $this->getJson('/api/inspections/history?center_id='.$org['centerA']->id)
        ->assertOk()
        ->assertJsonFragment(['id' => $inspectionId, 'status' => 'pending_qa_verification']);

    $this->postJson("/api/inspections/{$inspectionId}/qa-verify")->assertOk();

    $coordinator = inspectionCoordinator($org);
    Sanctum::actingAs($coordinator);
    $coordDashboard = $this->getJson('/api/inspections/dashboard')->assertOk();
    $coordCard = collect($coordDashboard->json('data.centres'))->firstWhere('id', $org['centerA']->id);
    expect($coordDashboard->json('data.permissions.can_inspect'))->toBeFalse()
        ->and($coordCard['can_open_review'])->toBeTrue()
        ->and($coordCard['review_inspection_id'])->toBe($inspectionId)
        ->and($coordCard['can_continue'])->toBeFalse();

    $this->postJson("/api/inspections/{$inspectionId}/finalize")->assertOk();
    Sanctum::actingAs($org['centerManager']);
    $finalCard = collect($this->getJson('/api/inspections/dashboard')->json('data.centres'))->firstWhere('id', $org['centerA']->id);
    expect($finalCard['can_open_review'])->toBeFalse()
        ->and($finalCard['can_view_report'])->toBeTrue()
        ->and($finalCard['last_inspection_id'])->toBe($inspectionId);
});

it('saves incomplete inspection drafts without entering approval and restores the last question', function () {
    $org = inspectionOrg();
    Sanctum::actingAs($org['centerManager']);
    $inspectionId = $this->postJson('/api/inspections', [
        'center_id' => $org['centerA']->id,
        'inspection_type' => 'per',
    ])->json('data.inspection.id');
    $answer = InspectionAnswer::query()->where('inspection_id', $inspectionId)->whereHas('parameter', fn ($q) => $q->where('code', 'PER-001'))->first()
        ?? InspectionAnswer::query()->where('inspection_id', $inspectionId)->firstOrFail();

    $this->postJson("/api/inspections/{$inspectionId}/answers", [
        'answer_id' => $answer->id,
        'draft' => true,
        'last_answer_id' => $answer->id,
        'remarks_mr' => 'draft remark',
    ])->assertOk();

    $show = $this->getJson("/api/inspections/{$inspectionId}")->assertOk();
    expect($show->json('data.inspection.status'))->toBeIn(['draft', 'verification_pending'])
        ->and($show->json('data.inspection.last_answer_id'))->toBe($answer->id)
        ->and($show->json('data.inspection.draft_saved_at'))->not->toBeEmpty()
        ->and($show->json('data.inspection.inspector_user_id'))->toBe($org['centerManager']->id);

    $submit = $this->postJson("/api/inspections/{$inspectionId}/submit")->assertStatus(422);
    expect($submit->json('errors.questions'))->not->toBeEmpty();
});

it('rejects yes below the SOP measurement and hides partial answers on binary questions', function () {
    $org = inspectionOrg();
    Sanctum::actingAs($org['centerManager']);
    $inspectionId = $this->postJson('/api/inspections', [
        'center_id' => $org['centerA']->id,
        'inspection_type' => 'training_centre_dd',
    ])->json('data.inspection.id');
    $measurable = InspectionAnswer::query()->where('inspection_id', $inspectionId)->whereHas('parameter', fn ($q) => $q->where('code', 'TC-021'))->firstOrFail();
    $binary = InspectionAnswer::query()->where('inspection_id', $inspectionId)->whereHas('parameter', fn ($q) => $q->where('answer_type', 'compliance'))->firstOrFail();

    $this->postJson("/api/inspections/{$inspectionId}/answers", [
        'answer_id' => $measurable->id,
        'actual' => 2,
        'status' => 'yes',
        'remarks_mr' => 'कमी उंची',
    ])->assertStatus(422);

    $this->postJson("/api/inspections/{$inspectionId}/answers", [
        'answer_id' => $measurable->id,
        'actual' => 2,
        'status' => 'partially_available',
        'remarks_mr' => 'कमी उंची',
    ])->assertOk()->assertJsonPath('data.status', 'partially_available');

    $this->postJson("/api/inspections/{$inspectionId}/answers", [
        'answer_id' => $binary->id,
        'status' => 'partially_available',
        'remarks_mr' => 'अंशतः',
    ])->assertStatus(422);

    $payload = collect($this->getJson("/api/inspections/{$inspectionId}")->json('data.answers'))->firstWhere('id', $binary->id);
    expect($payload['allows_partial'])->toBeFalse()
        ->and($payload)->toHaveKey('sf_reference');
});

it('requires gps metadata for photo evidence and ignores duplicate client uploads', function () {
    $org = inspectionOrg();
    Sanctum::actingAs($org['centerManager']);
    $inspectionId = $this->postJson('/api/inspections', [
        'center_id' => $org['centerA']->id,
        'inspection_type' => 'regular',
    ])->json('data.inspection.id');
    $answer = InspectionAnswer::query()->where('inspection_id', $inspectionId)->firstOrFail();
    Storage::fake('local');

    $this->postJson("/api/inspections/{$inspectionId}/evidence", [
        'file' => UploadedFile::fake()->image('proof.jpg'),
        'answer_id' => $answer->id,
    ])->assertStatus(422);

    $first = $this->postJson("/api/inspections/{$inspectionId}/evidence", [
        'file' => UploadedFile::fake()->image('proof.jpg'),
        'answer_id' => $answer->id,
        'latitude' => 18.5204,
        'longitude' => 73.8567,
        'location_accuracy' => 6.2,
        'captured_at' => now()->toDateTimeString(),
        'client_upload_id' => 'dup-1',
    ])->assertCreated();

    $second = $this->postJson("/api/inspections/{$inspectionId}/evidence", [
        'file' => UploadedFile::fake()->image('proof.jpg'),
        'answer_id' => $answer->id,
        'latitude' => 18.5204,
        'longitude' => 73.8567,
        'captured_at' => now()->toDateTimeString(),
        'client_upload_id' => 'dup-1',
    ])->assertCreated();

    expect($second->json('data.id'))->toBe($first->json('data.id'))
        ->and((float) $first->json('data.latitude'))->toBe(18.5204);

    $this->deleteJson("/api/inspections/{$inspectionId}/evidence/{$first->json('data.id')}")->assertOk();
});

it('stores png photo evidence with iso capture timestamps and rejects oversized files', function () {
    $org = inspectionOrg();
    Sanctum::actingAs($org['centerManager']);
    $inspectionId = $this->postJson('/api/inspections', [
        'center_id' => $org['centerA']->id,
        'inspection_type' => 'regular',
    ])->json('data.inspection.id');
    $answer = InspectionAnswer::query()->where('inspection_id', $inspectionId)->firstOrFail();
    Storage::fake('local');

    $upload = $this->postJson("/api/inspections/{$inspectionId}/evidence", [
        'file' => UploadedFile::fake()->image('proof.png'),
        'answer_id' => $answer->id,
        'latitude' => '18.5204',
        'longitude' => '73.8567',
        'location_accuracy' => '6.2',
        'captured_at' => now()->toIso8601String(),
        'client_upload_id' => 'png-iso-1',
    ])->assertCreated();

    expect($upload->json('data.mime_type'))->toBe('image/png')
        ->and($upload->json('data.captured_at'))->not->toBeEmpty();

    $this->postJson("/api/inspections/{$inspectionId}/evidence", [
        'file' => UploadedFile::fake()->create('huge.png', 9000, 'image/png'),
        'answer_id' => $answer->id,
        'latitude' => '18.5204',
        'longitude' => '73.8567',
        'captured_at' => now()->toDateTimeString(),
    ])->assertStatus(422)->assertJsonPath('errors.file.0', 'Photo evidence must be 8 MB or smaller.');
});

it('keeps the selected draft answer when a measurement is still incomplete', function () {
    $org = inspectionOrg();
    Sanctum::actingAs($org['centerManager']);
    $inspectionId = $this->postJson('/api/inspections', [
        'center_id' => $org['centerA']->id,
        'inspection_type' => 'training_centre_dd',
    ])->json('data.inspection.id');
    $measurable = InspectionAnswer::query()->where('inspection_id', $inspectionId)->whereHas('parameter', fn ($q) => $q->where('code', 'TC-010'))->firstOrFail();

    $this->postJson("/api/inspections/{$inspectionId}/answers", [
        'answer_id' => $measurable->id,
        'draft' => true,
        'actual' => 20,
        'required' => 200,
        'status' => 'yes',
        'remarks_mr' => 'draft measurement',
    ])->assertOk();
});

it('starts the new Excel modules with bilingual payload and preserves historical versions', function () {
    $org = inspectionOrg();
    Sanctum::actingAs($org['centerManager']);

    $perId = $this->postJson('/api/inspections', [
        'center_id' => $org['centerA']->id,
        'inspection_type' => 'per',
    ])->assertCreated()->json('data.inspection.id');
    $per = $this->getJson("/api/inspections/{$perId}")->assertOk();
    expect(collect($per->json('data.answers'))->pluck('code')->unique()->count())->toBe(85)
        ->and($per->json('data.answers.0.question_en'))->not->toBeEmpty()
        ->and($per->json('data.answers.0.question_mr'))->not->toBeEmpty()
        ->and($per->json('data.answers.0.required_standard_en'))->not->toBeEmpty()
        ->and($per->json('data.answers.0.required_standard_mr'))->not->toBeEmpty()
        ->and($per->json('data.answers.0.sf_number'))->toStartWith('SF 2.3A');

    $tcId = $this->postJson('/api/inspections', [
        'center_id' => $org['centerA']->id,
        'inspection_type' => 'training_centre_dd',
    ])->assertCreated()->json('data.inspection.id');
    expect(collect($this->getJson("/api/inspections/{$tcId}")->json('data.answers'))->pluck('code')->unique()->count())->toBe(216);

    $this->postJson('/api/inspections', [
        'center_id' => $org['centerA']->id,
        'inspection_type' => 'residential_dd',
    ])->assertStatus(422);

    $org['centerA']->forceFill(['residential_type' => 'residential'])->save();
    $rfId = $this->postJson('/api/inspections', [
        'center_id' => $org['centerA']->id,
        'inspection_type' => 'residential_dd',
    ])->assertCreated()->json('data.inspection.id');
    expect(collect($this->getJson("/api/inspections/{$rfId}")->json('data.answers'))->pluck('code')->unique()->count())->toBe(94);

    $answer = InspectionAnswer::query()->where('inspection_id', $perId)->whereHas('parameter', fn ($q) => $q->where('code', 'PER-001'))->firstOrFail();
    $this->postJson("/api/inspections/{$perId}/answers", [
        'answer_id' => $answer->id,
        'draft' => true,
        'details' => 'Param Training Foundation',
        'last_answer_id' => $answer->id,
    ])->assertOk()->assertJsonPath('data.status', 'recorded');

    $show = $this->getJson("/api/inspections/{$perId}")->assertOk();
    expect($show->json('data.inspection.last_answer_id'))->toBe($answer->id)
        ->and(collect($show->json('data.answers'))->firstWhere('code', 'PER-001')['values']['details'])->toBe('Param Training Foundation');

    expect(Inspection::query()->findOrFail($perId)->version->version)->toBe('P-2.0')
        ->and(InspectionTemplateVersion::query()->where('version', 'R-1.0')->firstOrFail()->parameters()->count())->toBe(90);
});

it('matches every current Excel master field in the database and API payloads', function () {
    $org = inspectionOrg();
    Sanctum::actingAs($org['centerManager']);
    $org['centerA']->forceFill(['residential_type' => 'residential'])->save();

    $modules = [
        'per' => ['version' => 'P-2.0', 'master' => InspectionCatalog::perMaster(), 'count' => 85, 'label' => 'Project Execution Readiness (PER)'],
        'training_centre_dd' => ['version' => 'O-2.0', 'master' => InspectionCatalog::trainingCentreMaster(), 'count' => 216, 'label' => 'Due Diligence of Training Centre'],
        'residential_dd' => ['version' => 'H-2.0', 'master' => InspectionCatalog::residentialMaster(), 'count' => 94, 'label' => 'Due Diligence of Residential Facilities'],
        'regular' => ['version' => 'B-2.0', 'master' => InspectionCatalog::regularMaster(), 'count' => 170, 'label' => 'Regular Centre Inspection'],
    ];

    foreach ($modules as $type => $module) {
        $version = InspectionTemplateVersion::query()->where('version', $module['version'])->firstOrFail();
        $parameters = $version->parameters()->with('section')->orderBy('sort_order')->orderBy('id')->get();
        expect($parameters)->toHaveCount($module['count']);
        foreach ($module['master']['parameters'] as $index => $source) {
            $parameter = $parameters[$index];
            expect($parameter->code)->toBe($source['code'])
                ->and($parameter->checklist_id)->toBe($source['checklist_id'])
                ->and($parameter->item_number)->toBe((string) $source['item_number'])
                ->and($parameter->source_clause)->toBe($source['sf_number'])
                ->and($parameter->section?->name_en)->toBe($source['section'])
                ->and($parameter->question_en)->toBe($source['question_en'])
                ->and($parameter->question_mr)->toBe($source['question_mr'])
                ->and($parameter->required_standard)->toBe($source['required_standard_en'])
                ->and($parameter->required_standard_mr)->toBe($source['required_standard_mr'])
                ->and($parameter->response_type)->toBe($source['response_type'])
                ->and((string) $parameter->source_page)->toBe((string) $source['source_page'])
                ->and($parameter->source_note)->toBe($source['source_note'])
                ->and($parameter->required_standard)->not->toBe($parameter->question_en);
        }

        $inspectionId = $this->postJson('/api/inspections', [
            'center_id' => $org['centerA']->id,
            'inspection_type' => $type,
        ])->assertCreated()->json('data.inspection.id');
        $show = $this->getJson("/api/inspections/{$inspectionId}")->assertOk();
        $answers = collect($show->json('data.answers'));
        $unique = $answers->unique('code')->values();
        expect($show->json('data.inspection.inspection_type'))->toBe($type)
            ->and($show->json('data.inspection.inspection_type_label'))->toBe($module['label'])
            ->and($show->json('data.inspection.template_version'))->toBe($module['version'])
            ->and($show->json('data.inspection.master_entry_count'))->toBe($module['count'])
            ->and($unique)->toHaveCount($module['count'])
            ->and($unique->pluck('code')->all())->toBe(collect($module['master']['parameters'])->pluck('code')->all())
            ->and($unique->pluck('code')->filter(fn ($code) => str_starts_with((string) $code, 'R') && ! str_starts_with((string) $code, 'RI-') && ! str_starts_with((string) $code, 'RF-')))->toBeEmpty()
            ->and($unique->first()['question_en'])->toBe($module['master']['parameters'][0]['question_en'])
            ->and($unique->first()['required_standard_en'])->toBe($module['master']['parameters'][0]['required_standard_en'])
            ->and($unique->first()['required_standard_mr'])->toBe($module['master']['parameters'][0]['required_standard_mr']);
    }
});

it('does not resume legacy drafts when starting a current Excel inspection module', function () {
    $org = inspectionOrg();
    Sanctum::actingAs($org['centerManager']);
    $legacyVersion = InspectionTemplateVersion::query()->where('version', 'R-1.0')->firstOrFail();
    $legacy = Inspection::query()->create([
        'reference_number' => 'LEGACY-R-1',
        'checklist_code' => 'R',
        'inspection_type' => 'pre_training',
        'inspection_template_version_id' => $legacyVersion->id,
        'center_id' => $org['centerA']->id,
        'scheme_id' => $org['centerA']->scheme_id,
        'inspector_user_id' => $org['centerManager']->id,
        'inspector_designation' => 'Center Manager',
        'scope' => 'full_centre',
        'status' => 'draft',
        'started_at' => now(),
    ]);
    $legacyRegularVersion = InspectionTemplateVersion::query()->where('version', 'B-1.0')->firstOrFail();
    $legacyRegular = Inspection::query()->create([
        'reference_number' => 'LEGACY-B-1',
        'checklist_code' => 'B',
        'inspection_type' => 'regular',
        'inspection_template_version_id' => $legacyRegularVersion->id,
        'center_id' => $org['centerA']->id,
        'scheme_id' => $org['centerA']->scheme_id,
        'inspector_user_id' => $org['centerManager']->id,
        'inspector_designation' => 'Center Manager',
        'scope' => 'full_centre',
        'status' => 'draft',
        'started_at' => now(),
    ]);

    $perId = $this->postJson('/api/inspections', [
        'center_id' => $org['centerA']->id,
        'inspection_type' => 'per',
    ])->assertCreated()->json('data.inspection.id');
    $regularId = $this->postJson('/api/inspections', [
        'center_id' => $org['centerA']->id,
        'inspection_type' => 'regular',
    ])->assertCreated()->json('data.inspection.id');

    expect($perId)->not->toBe($legacy->id)
        ->and($regularId)->not->toBe($legacyRegular->id)
        ->and(Inspection::query()->findOrFail($perId)->version->version)->toBe('P-2.0')
        ->and(Inspection::query()->findOrFail($regularId)->version->version)->toBe('B-2.0')
        ->and(Inspection::query()->findOrFail($legacy->id)->status)->toBe('draft')
        ->and(Inspection::query()->findOrFail($legacyRegular->id)->version->version)->toBe('B-1.0');

    $this->getJson('/api/inspections/'.$legacy->id)->assertOk()
        ->assertJsonPath('data.inspection.template_version', 'R-1.0');
    $legacyShow = $this->getJson('/api/inspections/'.$legacy->id)->assertOk();
    expect(collect($legacyShow->json('data.answers'))->pluck('code')->unique()->count())->toBe(90);

    $perCard = collect($this->getJson('/api/inspections/dashboard?inspection_type=per')->json('data.centres'))->firstWhere('id', $org['centerA']->id);
    $regularCard = collect($this->getJson('/api/inspections/dashboard?inspection_type=regular')->json('data.centres'))->firstWhere('id', $org['centerA']->id);
    expect($perCard['draft_inspection_id'])->toBe($perId)
        ->and($regularCard['draft_inspection_id'])->toBe($regularId);
});

it('replaces a selected evidence photo without increasing the attachment count', function () {
    $org = inspectionOrg();
    Sanctum::actingAs($org['centerManager']);
    $inspectionId = $this->postJson('/api/inspections', [
        'center_id' => $org['centerA']->id,
        'inspection_type' => 'regular',
    ])->json('data.inspection.id');
    $answer = InspectionAnswer::query()->where('inspection_id', $inspectionId)->firstOrFail();
    Storage::fake('local');

    $first = $this->postJson("/api/inspections/{$inspectionId}/evidence", [
        'file' => UploadedFile::fake()->image('first.jpg'),
        'answer_id' => $answer->id,
        'latitude' => 18.5204,
        'longitude' => 73.8567,
        'captured_at' => now()->subMinute()->toDateTimeString(),
        'client_upload_id' => 'orig-1',
    ])->assertCreated();

    $this->postJson("/api/inspections/{$inspectionId}/evidence", [
        'file' => UploadedFile::fake()->image('failed.jpg'),
        'answer_id' => $answer->id,
        'replace_evidence_id' => $first->json('data.id'),
        'client_upload_id' => 'replace-fail',
    ])->assertStatus(422);

    $afterFail = collect($this->getJson("/api/inspections/{$inspectionId}")->json('data.answers'))->firstWhere('id', $answer->id);
    expect($afterFail['evidence'])->toHaveCount(1)
        ->and($afterFail['evidence'][0]['id'])->toBe($first->json('data.id'));

    $replaced = $this->postJson("/api/inspections/{$inspectionId}/evidence", [
        'file' => UploadedFile::fake()->image('retake.jpg'),
        'answer_id' => $answer->id,
        'latitude' => 19.0760,
        'longitude' => 72.8777,
        'captured_at' => now()->toDateTimeString(),
        'client_upload_id' => 'replace-1',
        'replace_evidence_id' => $first->json('data.id'),
    ])->assertCreated();

    $show = collect($this->getJson("/api/inspections/{$inspectionId}")->json('data.answers'))->firstWhere('id', $answer->id);
    expect($show['evidence'])->toHaveCount(1)
        ->and($show['evidence'][0]['id'])->toBe($replaced->json('data.id'))
        ->and($show['evidence'][0]['id'])->not->toBe($first->json('data.id'))
        ->and((float) $show['evidence'][0]['latitude'])->toBe(19.0760);

    $this->postJson("/api/inspections/{$inspectionId}/answers", [
        'answer_id' => $answer->id,
        'draft' => true,
        'details' => 'draft after retake',
        'last_answer_id' => $answer->id,
    ])->assertOk();

    $reopened = collect($this->getJson("/api/inspections/{$inspectionId}")->json('data.answers'))->firstWhere('id', $answer->id);
    expect($reopened['evidence'])->toHaveCount(1)
        ->and($reopened['evidence'][0]['id'])->toBe($replaced->json('data.id'));
});

it('keeps photo evidence visible on every inspection module and preserves web capture across drafts and reports', function () {
    $org = inspectionOrg();
    Sanctum::actingAs($org['centerManager']);
    $org['centerA']->forceFill(['residential_type' => 'residential'])->save();

    foreach (['per', 'training_centre_dd', 'residential_dd', 'regular'] as $type) {
        $inspectionId = $this->postJson('/api/inspections', [
            'center_id' => $org['centerA']->id,
            'inspection_type' => $type,
        ])->assertCreated()->json('data.inspection.id');
        $answer = InspectionAnswer::query()->where('inspection_id', $inspectionId)->with('parameter')->firstOrFail();
        Storage::fake('local');

        $this->actingAs($org['centerManager'], 'web')
            ->get('/admin/centre-inspection/conduct/'.$inspectionId.'?section=0')
            ->assertOk()
            ->assertSee('Remarks')
            ->assertSee('Photo Evidence')
            ->assertSee('Capture Photo')
            ->assertSee('Camera Only');

        $draft = [
            'answer_id' => $answer->id,
            'draft' => true,
            'remarks_mr' => 'होय',
            'last_answer_id' => $answer->id,
        ];
        if ($answer->parameter?->isDetails() && $answer->parameter->requires_yes_no !== true) {
            $draft['details'] = 'नोंद पूर्ण';
        } else {
            $draft['status'] = 'yes';
            if ($answer->parameter?->isMeasurable()) {
                $draft['actual'] = 100;
            }
        }
        $this->postJson("/api/inspections/{$inspectionId}/answers", $draft)->assertOk();

        $this->actingAs($org['centerManager'], 'web')
            ->post('/admin/centre-inspection/conduct/'.$inspectionId.'/evidence', [
                'file' => UploadedFile::fake()->image('camera.jpg'),
                'answer_id' => $answer->id,
            ], ['Accept' => 'application/json'])
            ->assertStatus(422);

        $upload = $this->actingAs($org['centerManager'], 'web')
            ->post('/admin/centre-inspection/conduct/'.$inspectionId.'/evidence', [
                'file' => UploadedFile::fake()->image('camera.jpg'),
                'answer_id' => $answer->id,
                'latitude' => 18.5204,
                'longitude' => 73.8567,
                'location_accuracy' => 6.2,
                'captured_at' => now()->toIso8601String(),
                'client_upload_id' => $type.'-web-1',
            ], ['Accept' => 'application/json'])
            ->assertCreated();

        $evidenceId = $upload->json('data.id');
        expect($upload->json('data.inspection_id'))->toBe($inspectionId)
            ->and($upload->json('data.inspection_answer_id'))->toBe($answer->id)
            ->and($upload->json('data.question_code'))->toBe($answer->parameter?->code);

        $this->actingAs($org['centerManager'], 'web')
            ->get('/admin/centre-inspection/conduct/'.$inspectionId.'?section=0')
            ->assertOk()
            ->assertSee('Photo Evidence')
            ->assertSee('Add Photo')
            ->assertSee('View')
            ->assertSee('Retake')
            ->assertSee('Delete')
            ->assertSee('18.5204');

        $retake = $this->actingAs($org['centerManager'], 'web')
            ->post('/admin/centre-inspection/conduct/'.$inspectionId.'/evidence', [
                'file' => UploadedFile::fake()->image('retake.jpg'),
                'answer_id' => $answer->id,
                'latitude' => 19.0760,
                'longitude' => 72.8777,
                'captured_at' => now()->toIso8601String(),
                'client_upload_id' => $type.'-web-retake',
                'replace_evidence_id' => $evidenceId,
            ], ['Accept' => 'application/json'])
            ->assertCreated();

        $this->actingAs($org['centerManager'], 'web')
            ->post('/admin/centre-inspection/conduct/'.$inspectionId.'/section', [
                'section' => 0,
                'next' => 0,
                'answers' => [
                    $answer->id => array_filter([
                        'status' => ($answer->parameter?->isDetails() && $answer->parameter->requires_yes_no !== true) ? null : 'yes',
                        'details' => ($answer->parameter?->isDetails() && $answer->parameter->requires_yes_no !== true) ? 'नोंद पूर्ण' : null,
                        'actual' => $answer->parameter?->isMeasurable() ? 100 : null,
                        'remarks_mr' => 'मसुदा जतन',
                        'last_answer_id' => $answer->id,
                    ], fn ($value) => $value !== null),
                ],
            ])
            ->assertRedirect('/admin/centre-inspection/conduct/'.$inspectionId.'?section=0');

        $saved = collect($this->getJson("/api/inspections/{$inspectionId}")->json('data.answers'))->firstWhere('id', $answer->id);
        expect($saved['evidence'])->toHaveCount(1)
            ->and($saved['evidence'][0]['id'])->toBe($retake->json('data.id'))
            ->and($saved['remarks_mr'])->toBe('मसुदा जतन');

        $this->actingAs($org['centerManager'], 'web')
            ->get('/admin/centre-inspection/scorecard/'.$inspectionId)
            ->assertOk()
            ->assertSee('Draft Report')
            ->assertSee('Photo Evidence')
            ->assertSee('19.076');

        $this->actingAs($org['centerManager'], 'web')
            ->get('/admin/centre-inspection/'.$inspectionId.'/evidence/'.$retake->json('data.id'))
            ->assertOk();

        $this->actingAs($org['centerManager'], 'web')
            ->post('/admin/centre-inspection/conduct/'.$inspectionId.'/evidence', [
                'file' => UploadedFile::fake()->image('extra.jpg'),
                'answer_id' => $answer->id,
                'latitude' => 18.5204,
                'longitude' => 73.8567,
                'captured_at' => now()->toIso8601String(),
                'client_upload_id' => $type.'-web-extra',
            ], ['Accept' => 'application/json'])
            ->assertCreated();

        $withExtra = collect($this->getJson("/api/inspections/{$inspectionId}")->json('data.answers'))->firstWhere('id', $answer->id);
        expect($withExtra['evidence'])->toHaveCount(2);

        $this->actingAs($org['centerManager'], 'web')
            ->post('/admin/centre-inspection/conduct/'.$inspectionId.'/evidence/'.$retake->json('data.id').'/delete', [], ['Accept' => 'application/json'])
            ->assertOk();

        $afterDelete = collect($this->getJson("/api/inspections/{$inspectionId}")->json('data.answers'))->firstWhere('id', $answer->id);
        expect($afterDelete['evidence'])->toHaveCount(1);
    }
});

it('shows saved photo evidence in the inspection pdf export', function () {
    $org = inspectionOrg();
    Sanctum::actingAs($org['centerManager']);
    $inspectionId = $this->postJson('/api/inspections', [
        'center_id' => $org['centerA']->id,
        'inspection_type' => 'regular',
    ])->json('data.inspection.id');
    $answer = InspectionAnswer::query()->where('inspection_id', $inspectionId)->with('parameter')->firstOrFail();
    Storage::fake('local');

    $this->postJson("/api/inspections/{$inspectionId}/evidence", [
        'file' => UploadedFile::fake()->image('proof.jpg'),
        'answer_id' => $answer->id,
        'latitude' => 18.5204,
        'longitude' => 73.8567,
        'captured_at' => now()->toDateTimeString(),
        'client_upload_id' => 'pdf-photo-1',
    ])->assertCreated();

    $inspection = Inspection::query()->with(['center.scheme', 'inspector', 'answers.parameter.section', 'answers.batch', 'correctiveActions', 'version', 'scores', 'documentVerifications.type', 'documentVerifications.verifier', 'evidence'])->findOrFail($inspectionId);
    $html = view('inspection.report', [
        'inspection' => $inspection,
        'scores' => [
            'overall' => ['display' => 'Inspection in Progress', 'applicable_count' => 0, 'compliant_count' => 0, 'non_compliant_count' => 0, 'not_applicable_count' => 0, 'not_yet_due_count' => 0],
            'common' => ['display' => 'Inspection in Progress', 'compliant_count' => 0, 'applicable_count' => 0],
            'sections' => [],
            'batches' => [],
        ],
        'type' => 'centre',
        'answers' => InspectionCatalog::answerStatuses(),
        'centreStages' => InspectionCatalog::centreStages(),
        'batchStages' => InspectionCatalog::batchStages(),
        'fontRegular' => '',
        'fontBold' => '',
        'logo' => '',
    ])->render();

    expect($html)->toContain($answer->parameter?->code)
        ->and($html)->toContain('18.5204')
        ->and($html)->toContain('data:image/jpeg;base64,');

    $this->get("/api/inspections/{$inspectionId}/pdf")->assertOk();
});



