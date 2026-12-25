<?php

use App\Models\Inspection;
use App\Models\InspectionAnswer;
use App\Models\InspectionScoreSnapshot;
use App\Models\InspectionTemplateVersion;
use App\Services\Inspection\InspectionCompletionService;
use App\Services\Inspection\InspectionScoringService;
use App\Support\Inspection\InspectionCatalog;
use Laravel\Sanctum\Sanctum;

function completeInspectionAnswer($test, int $inspectionId, InspectionAnswer $answer, array $org, ?string $status = null): void
{
    $answer->loadMissing('parameter');
    $payload = ['answer_id' => $answer->id, 'remarks_mr' => 'पडताळणी पूर्ण', 'draft' => true];
    if ($answer->parameter?->isDetails() && $answer->parameter->requires_yes_no !== true) {
        $payload['details'] = 'नोंद पूर्ण';
    } elseif ($answer->parameter?->isMeasurable()) {
        $payload['actual'] = 100;
        $payload['status'] = $status ?? 'yes';
        if (($status ?? 'yes') !== 'yes') {
            $payload['actual'] = 1;
        }
    } else {
        $payload['status'] = $status ?? 'yes';
    }
    $test->postJson("/api/inspections/{$inspectionId}/answers", $payload)->assertOk();
}

it('keeps exact master question counts and groups repeated responses inside original questions', function () {
    $org = inspectionOrg();
    Sanctum::actingAs($org['centerManager']);
    $org['centerA']->forceFill(['residential_type' => 'residential'])->save();

    $modules = [
        'per' => 85,
        'training_centre_dd' => 216,
        'residential_dd' => 94,
        'regular' => 170,
    ];

    foreach ($modules as $type => $count) {
        $inspectionId = $this->postJson('/api/inspections', [
            'center_id' => $org['centerA']->id,
            'inspection_type' => $type,
        ])->assertCreated()->json('data.inspection.id');
        $show = $this->getJson("/api/inspections/{$inspectionId}")->assertOk();
        $answers = collect($show->json('data.answers'));
        expect($answers)->toHaveCount($count)
            ->and($answers->pluck('code')->unique())->toHaveCount($count)
            ->and($show->json('data.inspection.total_master_questions'))->toBe($count)
            ->and($show->json('data.inspection.completed_master_questions'))->toBeGreaterThanOrEqual(0)
            ->and((float) $show->json('data.inspection.completion_percentage'))->toBeLessThan(100)
            ->and($show->json('data.inspection.completion_complete'))->toBeFalse()
            ->and($show->json('data.scores.overall.display'))->toBe('Inspection in Progress')
            ->and($show->json('data.scores.overall.compliance_percentage'))->toBeNull()
            ->and($answers->first()['code'])->toBe($answers->values()->first()['code']);
        expect($answers->values()->get(0)['code'])->not->toBeEmpty();
    }

    $regularId = Inspection::query()->where('inspection_type', 'regular')->latest('id')->value('id');
    $regular = $this->getJson("/api/inspections/{$regularId}")->assertOk();
    $candidate = collect($regular->json('data.answers'))->firstWhere('code', 'RI-011');
    expect($regular->json('data.answers'))->toHaveCount(170)
        ->and(InspectionAnswer::query()->where('inspection_id', $regularId)->count())->toBeGreaterThan(170)
        ->and($candidate['repeats'])->toHaveCount(5)
        ->and($candidate['repeat_count'])->toBe(5)
        ->and(collect($regular->json('data.answers'))->pluck('code')->all())->toBe(
            InspectionTemplateVersion::query()->where('version', 'B-2.0')->firstOrFail()->parameters()->orderBy('sort_order')->orderBy('id')->pluck('code')->all()
        );

    $perId = Inspection::query()->where('inspection_type', 'per')->latest('id')->value('id');
    $trade = collect($this->getJson("/api/inspections/{$perId}")->json('data.answers'))->firstWhere('code', 'PER-018');
    expect($trade['code'])->toBe('PER-018')
        ->and($this->getJson("/api/inspections/{$perId}")->json('data.answers'))->toHaveCount(85);

    $rfId = Inspection::query()->where('inspection_type', 'residential_dd')->latest('id')->value('id');
    $room = collect($this->getJson("/api/inspections/{$rfId}")->json('data.answers'))->firstWhere('repeat_scope', 'room');
    expect($this->getJson("/api/inspections/{$rfId}")->json('data.answers'))->toHaveCount(94)
        ->and($room)->not->toBeNull();
});

it('calculates inspection completion from fully completed master questions and never rounds incomplete work to 100', function () {
    $org = inspectionOrg();
    Sanctum::actingAs($org['centerManager']);
    $inspectionId = $this->postJson('/api/inspections', [
        'center_id' => $org['centerA']->id,
        'inspection_type' => 'regular',
    ])->json('data.inspection.id');

    $show = $this->getJson("/api/inspections/{$inspectionId}")->assertOk();
    $before = (int) $show->json('data.inspection.completed_master_questions');
    $first = collect($show->json('data.answers'))->first(fn ($answer) => ($answer['status'] ?? '') === 'not_verified');
    $firstAnswer = InspectionAnswer::query()->findOrFail($first['id']);
    completeInspectionAnswer($this, $inspectionId, $firstAnswer, $org);

    $afterOne = $this->getJson("/api/inspections/{$inspectionId}")->assertOk();
    $completed = $before + 1;
    $expectedPercentage = min(99.99, floor(($completed / 170) * 10000) / 100);
    expect($afterOne->json('data.inspection.completed_master_questions'))->toBe($completed)
        ->and($afterOne->json('data.inspection.total_master_questions'))->toBe(170)
        ->and((float) $afterOne->json('data.inspection.completion_percentage'))->toBe($expectedPercentage)
        ->and($afterOne->json('data.inspection.completion_complete'))->toBeFalse()
        ->and((float) $afterOne->json('data.inspection.completion_percentage'))->toBeLessThan(100)
        ->and($afterOne->json('data.scores.overall.compliance_percentage'))->toBeNull();

    $card = collect($this->getJson('/api/inspections/dashboard?inspection_type=regular')->json('data.centres'))->firstWhere('id', $org['centerA']->id);
    expect($card['compliance_label'])->toBe('Inspection Completion')
        ->and($card['score_kind'])->toBe('completion')
        ->and($card['completed_master_questions'])->toBe($completed)
        ->and((float) $card['latest_compliance'])->toBe($expectedPercentage);

    $candidate = collect($afterOne->json('data.answers'))->firstWhere('code', 'RI-011');
    completeInspectionAnswer($this, $inspectionId, InspectionAnswer::query()->findOrFail($candidate['repeats'][0]['id']), $org);
    $partialRepeat = $this->getJson("/api/inspections/{$inspectionId}")->assertOk();
    $candidateAfter = collect($partialRepeat->json('data.answers'))->firstWhere('code', 'RI-011');
    expect($candidateAfter['master_complete'])->toBeFalse()
        ->and($partialRepeat->json('data.inspection.completed_master_questions'))->toBe($completed);

    $this->postJson("/api/inspections/{$inspectionId}/submit")->assertStatus(422);

    $reopened = $this->getJson("/api/inspections/{$inspectionId}")->assertOk();
    expect($reopened->json('data.inspection.completed_master_questions'))->toBe($completed)
        ->and((float) $reopened->json('data.inspection.completion_percentage'))->toBe($expectedPercentage)
        ->and($reopened->json('data.inspection.status'))->toBe('verification_pending');
});

it('blocks incomplete submission, allows drafts, and scores compliance only after 100 percent completion', function () {
    $org = inspectionOrg();
    inspectionBatch($org, ['batch_stage' => 'ongoing_classroom_practical', 'has_ojt' => false]);
    Sanctum::actingAs($org['centerManager']);
    $inspectionId = $this->postJson('/api/inspections', [
        'center_id' => $org['centerA']->id,
        'inspection_type' => 'regular',
    ])->json('data.inspection.id');

    $this->postJson("/api/inspections/{$inspectionId}/submit")->assertStatus(422);
    expect($this->getJson("/api/inspections/{$inspectionId}")->json('data.scores.overall.display'))->toBe('Inspection in Progress');

    verifyInspectionAnswers($this, $inspectionId, $org, true);
    $ready = $this->getJson("/api/inspections/{$inspectionId}")->assertOk();
    expect($ready->json('data.inspection.completion_complete'))->toBeTrue()
        ->and($ready->json('data.inspection.completion_percentage'))->toEqual(100)
        ->and($ready->json('data.inspection.completed_master_questions'))->toBe(170)
        ->and($ready->json('data.answers'))->toHaveCount(170)
        ->and($ready->json('data.scores.overall.compliance_percentage'))->toBeNull();

    $this->postJson("/api/inspections/{$inspectionId}/submit")->assertOk()
        ->assertJsonPath('data.inspection.completion_percentage', 100);

    $submitted = $this->getJson("/api/inspections/{$inspectionId}")->assertOk();
    $score = $submitted->json('data.scores.overall.compliance_percentage');
    expect($submitted->json('data.inspection.completion_percentage'))->toEqual(100)
        ->and($submitted->json('data.inspection.final_compliance_score'))->toEqual($score)
        ->and($score)->not->toBeNull()
        ->and((float) $score)->toBeLessThan(100)
        ->and($submitted->json('data.scores.overall.display'))->not->toBe('Inspection in Progress');

    $snapshot = InspectionScoreSnapshot::query()->where('inspection_id', $inspectionId)->where('score_scope', 'overall_centre')->firstOrFail();
    expect((float) $snapshot->compliance_percentage)->toBe((float) $score);

    $card = collect($this->getJson('/api/inspections/dashboard?inspection_type=regular')->json('data.centres'))->firstWhere('id', $org['centerA']->id);
    expect($card['score_kind'])->toBe('compliance')
        ->and($card['completion_percentage'])->toEqual(100)
        ->and((float) $card['latest_compliance'])->toBe((float) $score);

    $history = collect($this->getJson('/api/inspections/history?center_id='.$org['centerA']->id)->json('data'))->firstWhere('id', $inspectionId);
    expect($history['completion_percentage'])->toEqual(100)
        ->and((float) $history['final_compliance_score'])->toBe((float) $score)
        ->and((float) $history['compliance_percentage'])->toBe((float) $score);

    $this->get("/api/inspections/{$inspectionId}/pdf")->assertOk();
});

it('does not treat partially available as compliant and keeps historical inspections intact', function () {
    $scoring = app(InspectionScoringService::class);
    $org = inspectionOrg();
    Sanctum::actingAs($org['centerManager']);
    $inspectionId = $this->postJson('/api/inspections', [
        'center_id' => $org['centerA']->id,
        'inspection_type' => 'training_centre_dd',
    ])->json('data.inspection.id');
    $partial = InspectionAnswer::query()->with('parameter')->where('inspection_id', $inspectionId)->whereHas('parameter', fn ($query) => $query->where('allows_partial', true))->firstOrFail();
    $payload = [
        'answer_id' => $partial->id,
        'status' => 'partially_available',
        'remarks_mr' => 'अंशतः उपलब्ध',
        'draft' => true,
    ];
    if ($partial->parameter?->isMeasurable()) {
        $payload['actual'] = 1;
    }
    $this->postJson("/api/inspections/{$inspectionId}/answers", $payload)->assertOk();

    $partial->refresh()->load('parameter');
    $score = $scoring->scoreAnswers(collect([$partial]));
    expect($score['compliant_count'])->toBe(0)
        ->and($score['non_compliant_count'])->toBe(1)
        ->and($score['compliance_percentage'])->toEqual(0);

    $legacyVersion = InspectionTemplateVersion::query()->where('version', 'B-1.0')->firstOrFail();
    $legacy = Inspection::query()->create([
        'reference_number' => 'LEGACY-KEEP-B1',
        'checklist_code' => 'B',
        'inspection_type' => 'regular',
        'inspection_template_version_id' => $legacyVersion->id,
        'center_id' => $org['centerA']->id,
        'scheme_id' => $org['centerA']->scheme_id,
        'inspector_user_id' => $org['centerManager']->id,
        'inspector_designation' => 'Center Manager',
        'scope' => 'full_centre',
        'status' => 'draft',
        'started_at' => now(),
    ]);
    InspectionAnswer::query()->create([
        'inspection_id' => $legacy->id,
        'inspection_parameter_id' => $legacyVersion->parameters()->orderBy('sort_order')->value('id'),
        'unit_key' => 'centre',
        'status' => 'yes',
        'remarks_mr' => 'historical draft',
    ]);

    $legacyShow = $this->getJson('/api/inspections/'.$legacy->id)->assertOk();
    expect($legacyShow->json('data.inspection.template_version'))->toBe('B-1.0')
        ->and(Inspection::query()->findOrFail($legacy->id)->status)->toBe('draft')
        ->and(InspectionAnswer::query()->where('inspection_id', $legacy->id)->where('remarks_mr', 'historical draft')->value('status'))->toBe('yes')
        ->and(InspectionTemplateVersion::query()->where('version', 'B-1.0')->firstOrFail()->parameters()->count())->toBe(132)
        ->and(InspectionTemplateVersion::query()->where('version', 'R-1.0')->firstOrFail()->parameters()->count())->toBe(90)
        ->and(collect($legacyShow->json('data.answers'))->pluck('code')->unique()->count())->toBeGreaterThan(0);

    $completion = app(InspectionCompletionService::class)->summarize(Inspection::query()->findOrFail($inspectionId));
    expect($completion['complete'])->toBeFalse()
        ->and($completion['percentage'])->toBeLessThan(100);
});

it('completes each Excel module only after every master question is valid', function () {
    $org = inspectionOrg();
    Sanctum::actingAs($org['centerManager']);
    $org['centerA']->forceFill(['residential_type' => 'residential'])->save();

    foreach (['per' => 85, 'training_centre_dd' => 216, 'residential_dd' => 94] as $type => $count) {
        $inspectionId = $this->postJson('/api/inspections', [
            'center_id' => $org['centerA']->id,
            'inspection_type' => $type,
        ])->assertCreated()->json('data.inspection.id');
        $this->postJson("/api/inspections/{$inspectionId}/submit")->assertStatus(422);
        verifyInspectionAnswers($this, $inspectionId, $org);
        $show = $this->getJson("/api/inspections/{$inspectionId}")->assertOk();
        expect($show->json('data.answers'))->toHaveCount($count)
            ->and($show->json('data.inspection.completion_complete'))->toBeTrue()
            ->and($show->json('data.inspection.completion_percentage'))->toEqual(100);
        $this->postJson("/api/inspections/{$inspectionId}/submit")->assertOk();
        $submitted = $this->getJson("/api/inspections/{$inspectionId}")->assertOk();
        expect($submitted->json('data.inspection.final_compliance_score'))->not->toBeNull()
            ->and($submitted->json('data.scores.overall.compliance_percentage'))->not->toBeNull();
    }
});

it('exposes exclusive Excel sections and keeps draft reports free of final compliance scores', function () {
    $org = inspectionOrg();
    Sanctum::actingAs($org['centerManager']);
    $org['centerA']->forceFill(['residential_type' => 'residential'])->save();

    $modules = [
        'per' => ['count' => 85, 'label' => 'Project Execution Readiness (PER)', 'master' => InspectionCatalog::perMaster()],
        'training_centre_dd' => ['count' => 216, 'label' => 'Due Diligence of Training Centre', 'master' => InspectionCatalog::trainingCentreMaster()],
        'residential_dd' => ['count' => 94, 'label' => 'Due Diligence of Residential Facilities', 'master' => InspectionCatalog::residentialMaster()],
        'regular' => ['count' => 170, 'label' => 'Regular Centre Inspection', 'master' => InspectionCatalog::regularMaster()],
    ];

    foreach ($modules as $type => $module) {
        $inspectionId = $this->postJson('/api/inspections', [
            'center_id' => $org['centerA']->id,
            'inspection_type' => $type,
        ])->assertCreated()->json('data.inspection.id');
        $show = $this->getJson("/api/inspections/{$inspectionId}")->assertOk();
        $answers = collect($show->json('data.answers'));
        $sections = collect($show->json('data.section_progress'));
        $expectedSections = collect($module['master']['parameters'])->pluck('section')->unique()->values();

        expect($show->json('data.inspection.inspection_type_label'))->toBe($module['label'])
            ->and($answers)->toHaveCount($module['count'])
            ->and($answers->pluck('section_en')->unique()->values()->all())->toBe($expectedSections->all())
            ->and($sections->pluck('section')->all())->toBe($expectedSections->all())
            ->and($sections->sum('total'))->toBe($module['count'])
            ->and($sections->every(fn ($section) => $section['status'] === 'Not Started'))->toBeTrue()
            ->and($show->json('data.scores.overall.display'))->toBe('Inspection in Progress')
            ->and($show->json('data.inspection.final_compliance_score'))->toBeNull();

        $first = $answers->first();
        $payload = ['answer_id' => $first['id'], 'draft' => true, 'last_answer_id' => $first['id']];
        if (($first['requires_details'] ?? false) && ($first['requires_yes_no'] ?? true) !== true) {
            $payload['details'] = 'नोंद पूर्ण';
        } else {
            $payload['status'] = 'yes';
            $payload['remarks_mr'] = 'पडताळणी पूर्ण';
        }
        $this->postJson("/api/inspections/{$inspectionId}/answers", $payload)->assertOk();
        $after = $this->getJson("/api/inspections/{$inspectionId}")->assertOk();
        $firstSection = collect($after->json('data.section_progress'))->first();
        expect($firstSection['answered'])->toBeGreaterThanOrEqual(0)
            ->and($firstSection['status'])->toBeIn(['Not Started', 'In Progress', 'Completed'])
            ->and((float) $after->json('data.inspection.completion_percentage'))->toBeLessThan(100);

        $this->actingAs($org['centerManager'], 'web')
            ->get('/admin/centre-inspection/conduct/'.$inspectionId)
            ->assertOk()
            ->assertSee($module['label'])
            ->assertSee('Answered Questions / Total Questions')
            ->assertSee('Remaining Questions')
            ->assertSee($expectedSections->first())
            ->assertDontSee('Question 1 of '.$module['count']);

        $this->actingAs($org['centerManager'], 'web')
            ->get('/admin/centre-inspection/conduct/'.$inspectionId.'?section=0')
            ->assertOk()
            ->assertSee($expectedSections->first())
            ->assertSee('Previous Section')
            ->assertSee('Save as Draft')
            ->assertSee('Next Section')
            ->assertSee($module['master']['parameters'][0]['question_en'])
            ->assertSee($module['master']['parameters'][0]['question_mr'])
            ->assertSee('Photo Evidence')
            ->assertSee('Capture Photo')
            ->assertSee('Remarks');

        $this->actingAs($org['centerManager'], 'web')
            ->get('/admin/centre-inspection/scorecard/'.$inspectionId)
            ->assertOk()
            ->assertSee('Draft Report')
            ->assertSee('Inspection in Progress')
            ->assertDontSee('Final SOP Compliance Score');
    }
});
