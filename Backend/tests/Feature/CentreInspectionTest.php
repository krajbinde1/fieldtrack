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
use App\Services\Inspection\InspectionScoringService;
use App\Support\Inspection\InspectionCatalog;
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

it('does not start a removed checklist A inspection', function () {
    $org = inspectionOrg();
    Sanctum::actingAs($org['director']);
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

    Sanctum::actingAs($org['director']);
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

    Sanctum::actingAs($org['director']);
    $inspectionId = $this->postJson('/api/inspections', [
        'center_id' => $org['centerA']->id,
        'checklist' => 'B',
        'scope' => 'full_centre',
        'batch_ids' => [$batch->id],
    ])->json('data.inspection.id');

    $inspection = Inspection::query()->findOrFail($inspectionId);
    expect($inspection->answers()->whereHas('parameter', fn ($q) => $q->where('code', 'like', 'D%'))->count())->toBeGreaterThan(0)
        ->and($inspection->answers()->whereHas('parameter', fn ($q) => $q->where('code', 'D02'))->first()?->status)->toBe('not_verified')
        ->and($inspection->answers()->whereHas('parameter', fn ($q) => $q->where('code', 'D01'))->first()?->status)->toBe('not_applicable');

    $hostel = $inspection->answers()->whereHas('parameter', fn ($q) => $q->where('code', 'B65'))->first();
    expect($hostel?->status)->toBe('not_applicable');

    $residentialDraft = $inspection->answers()->whereHas('parameter', fn ($q) => $q->where('code', 'D39'))->first();
    expect($residentialDraft?->status)->toBe('not_applicable');

    $ojt = $inspection->answers()->whereHas('parameter', fn ($q) => $q->where('code', 'B67'))->first();
    expect($ojt?->status)->toBe('not_applicable');

    $placement = $inspection->answers()->whereHas('parameter', fn ($q) => $q->where('code', 'B58'))->first();
    expect($placement?->status)->toBe('not_yet_due');

    $this->postJson("/api/inspections/{$inspectionId}/submit")->assertStatus(422);
    expect($inspection->fresh()->status)->toBe('verification_pending');
});

it('does not treat unknown due dates as not yet due', function () {
    $org = inspectionOrg();
    inspectionBatch($org, ['batch_stage' => 'ongoing_classroom_practical', 'assessment_due_on' => null]);
    Sanctum::actingAs($org['director']);
    $inspectionId = $this->postJson('/api/inspections', [
        'center_id' => $org['centerA']->id,
        'checklist' => 'B',
        'scope' => 'full_centre',
    ])->json('data.inspection.id');

    $assessment = InspectionAnswer::query()->where('inspection_id', $inspectionId)->whereHas('parameter', fn ($q) => $q->where('code', 'B57'))->first();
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
    Sanctum::actingAs($org['director']);
    $inspectionId = $this->postJson('/api/inspections', [
        'center_id' => $org['centerA']->id,
        'checklist' => 'B',
        'scope' => 'full_centre',
    ])->json('data.inspection.id');

    $answers = InspectionAnswer::query()->where('inspection_id', $inspectionId)->get();
    foreach ($answers as $answer) {
        if ($answer->status === 'not_verified') {
            $payload = ['answer_id' => $answer->id, 'status' => 'compliant', 'remarks_mr' => 'पडताळणी पूर्ण'];
            $this->postJson("/api/inspections/{$inspectionId}/answers", $payload)->assertOk();
        }
    }

    $this->postJson("/api/inspections/{$inspectionId}/submit")->assertOk();
    $snapshot = InspectionScoreSnapshot::query()->where('inspection_id', $inspectionId)->where('score_scope', 'overall_centre')->first();
    expect($snapshot)->not->toBeNull();
    $original = $snapshot->compliance_percentage;

    $org['centerA']->forceFill(['centre_stage' => 'operational_training_centre'])->save();
    expect($snapshot->fresh()->compliance_percentage)->toBe($original);
});

it('creates one corrective task for a non-compliant answer and prevents duplicates', function () {
    $org = inspectionOrg();
    inspectionBatch($org);
    Sanctum::actingAs($org['director']);
    $inspectionId = $this->postJson('/api/inspections', [
        'center_id' => $org['centerA']->id,
        'checklist' => 'B',
        'scope' => 'full_centre',
    ])->json('data.inspection.id');

    $answers = InspectionAnswer::query()->where('inspection_id', $inspectionId)->get();
    $first = true;
    foreach ($answers as $answer) {
        if ($answer->status !== 'not_verified') {
            continue;
        }
        if ($first) {
            $this->postJson("/api/inspections/{$inspectionId}/answers", [
                'answer_id' => $answer->id,
                'status' => 'non_compliant',
                'observation_mr' => 'ब्रँडिंग अपूर्ण आहे',
                'corrective_action_mr' => 'ब्रँडिंग पूर्ण करावे',
                'responsible_user_id' => $org['centerManager']->id,
                'corrective_due_date' => now()->addDays(5)->toDateString(),
            ])->assertOk();
            $first = false;
            continue;
        }
        $this->postJson("/api/inspections/{$inspectionId}/answers", [
            'answer_id' => $answer->id,
            'status' => 'compliant',
        ])->assertOk();
    }

    $this->postJson("/api/inspections/{$inspectionId}/submit")->assertOk();
    expect(InspectionCorrectiveAction::query()->where('inspection_id', $inspectionId)->count())->toBe(1);

    $action = InspectionCorrectiveAction::query()->where('inspection_id', $inspectionId)->firstOrFail();
    Sanctum::actingAs($org['centerManager']);
    $this->postJson("/api/inspections/corrective-actions/{$action->id}/rectify", [
        'remarks_mr' => 'सुधारणा पूर्ण केली',
    ])->assertOk();
    $this->postJson("/api/inspections/corrective-actions/{$action->id}/review", [
        'result' => 'resolved',
    ])->assertForbidden();

    Sanctum::actingAs($org['director']);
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
    $this->postJson('/api/inspections', ['center_id' => $org['centerA']->id, 'checklist' => 'B'])->assertForbidden();
});

it('protects evidence downloads and generates a marathi pdf', function () {
    $org = inspectionOrg();
    inspectionBatch($org, ['has_ojt' => false, 'batch_stage' => 'ongoing_classroom_practical']);
    Sanctum::actingAs($org['director']);
    $inspectionId = $this->postJson('/api/inspections', [
        'center_id' => $org['centerA']->id,
        'checklist' => 'B',
        'scope' => 'full_centre',
    ])->json('data.inspection.id');

    Storage::fake('local');
    $upload = $this->postJson("/api/inspections/{$inspectionId}/evidence", [
        'file' => UploadedFile::fake()->image('proof.jpg'),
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

    $answers = InspectionAnswer::query()->where('inspection_id', $inspectionId)->get();
    Sanctum::actingAs($org['director']);
    foreach ($answers as $answer) {
        if ($answer->status === 'not_verified') {
            $this->postJson("/api/inspections/{$inspectionId}/answers", ['answer_id' => $answer->id, 'status' => 'compliant'])->assertOk();
        }
    }
    $this->postJson("/api/inspections/{$inspectionId}/submit")->assertOk();
    $this->get("/api/inspections/{$inspectionId}/pdf")->assertOk();
});

it('does not evaluate projects commenced on or before 31 March 2025 under DDU-GKY 2.0', function () {
    $org = inspectionOrg();
    $org['projectA']->forceFill(['commenced_on' => '2025-03-31'])->save();
    Sanctum::actingAs($org['director']);
    $this->postJson('/api/inspections', [
        'center_id' => $org['centerA']->id,
        'checklist' => 'B',
    ])->assertStatus(422);
});

it('starts a unified 132-parameter inspection with common questions counted once', function () {
    $org = inspectionOrg();
    inspectionBatch($org, ['name' => 'Batch 001', 'batch_stage' => 'ongoing_classroom_practical']);
    inspectionBatch($org, ['name' => 'Batch 002', 'batch_number' => '002', 'trade_name' => 'Field Technician', 'batch_stage' => 'assessment_certification']);
    Sanctum::actingAs($org['director']);
    $inspectionId = $this->postJson('/api/inspections', [
        'center_id' => $org['centerA']->id,
        'scope' => 'full_centre',
    ])->json('data.inspection.id');

    $answers = InspectionAnswer::query()->where('inspection_id', $inspectionId)->with('parameter')->get();
    $uniqueCodes = $answers->pluck('parameter.code')->unique();
    $common = $answers->filter(fn ($answer) => $answer->inspection_batch_id === null);
    expect($uniqueCodes->count())->toBeGreaterThan(72)
        ->and($uniqueCodes->count())->toBeLessThanOrEqual(132)
        ->and($common->pluck('parameter.code')->unique()->count())->toBe($common->count())
        ->and($answers->whereNotNull('inspection_batch_id')->pluck('inspection_batch_id')->unique()->count())->toBe(2);
});

it('saves document verification without adding those rows to the compliance score', function () {
    $org = inspectionOrg();
    inspectionBatch($org, ['batch_stage' => 'ongoing_classroom_practical']);
    Sanctum::actingAs($org['director']);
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

    $answers = InspectionAnswer::query()->where('inspection_id', $inspectionId)->get();
    foreach ($answers as $answer) {
        if ($answer->status === 'not_verified') {
            $this->postJson("/api/inspections/{$inspectionId}/answers", ['answer_id' => $answer->id, 'status' => 'compliant'])->assertOk();
        }
    }
    $this->postJson("/api/inspections/{$inspectionId}/submit")->assertOk();
    $snapshot = InspectionScoreSnapshot::query()->where('inspection_id', $inspectionId)->where('score_scope', 'overall_centre')->firstOrFail();
    $freshAnswers = InspectionAnswer::query()->where('inspection_id', $inspectionId)->get();
    expect($snapshot->applicable_count)->toBe($freshAnswers->whereIn('status', ['compliant', 'non_compliant'])->count())
        ->and($this->getJson("/api/inspections/{$inspectionId}")->json('data.documents.0.status'))->toBe('compliant');
});

it('seeds 23 document verification rows and keeps dashboard centre cards honest', function () {
    $org = inspectionOrg();
    inspectionBatch($org, ['batch_stage' => 'ongoing_classroom_practical']);
    Sanctum::actingAs($org['director']);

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
    expect($after['inspection_status'])->toBe('Inspection in Progress')
        ->and($after['compliance_label'])->toBe('Not Inspected');
});

it('keeps centre stage independent from batch stage', function () {
    $org = inspectionOrg();
    $batch = inspectionBatch($org, ['batch_stage' => 'on_the_job_training']);
    expect($org['centerA']->fresh()->centre_stage)->toBe('newly_started_centre')
        ->and($batch->batch_stage)->toBe('on_the_job_training');
});
