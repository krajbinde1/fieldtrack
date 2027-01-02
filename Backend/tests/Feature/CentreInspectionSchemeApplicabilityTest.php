<?php

use App\Filament\Pages\CentreInspectionDashboard;
use App\Filament\Pages\ComplianceScorecards;
use App\Filament\Pages\InspectionCorrectiveActions;
use App\Filament\Pages\InspectionHistory;
use App\Filament\Pages\InspectionReports;
use App\Filament\Pages\PreTrainingReadinessDashboard;
use App\Models\Inspection;
use App\Models\InspectionTemplateVersion;
use App\Models\Scheme;
use App\Models\User;
use App\Services\AdminCenterContext;
use App\Services\Inspection\InspectionApplicabilityService;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;

function ineligibleSchemeCenter(array $org, string $name, string $code, ?string $version): array
{
    $scheme = Scheme::query()->create([
        'name' => $name,
        'code' => $code,
        'is_active' => true,
        'scheme_version' => $version,
        'commenced_on' => '2025-04-15',
    ]);
    $center = \App\Models\Center::query()->create([
        'scheme_id' => $scheme->id,
        'name' => $name.' Centre',
        'code' => $code.'C',
        'is_active' => true,
        'residential_type' => 'non_residential',
    ]);
    $org['centerManager']->managedCenters()->syncWithoutDetaching([$center->id]);
    $org['director']->directedCenters()->syncWithoutDetaching([$center->id]);

    return [$scheme, $center];
}

it('treats only the exact DDU-GKY 2.0 scheme version as inspection eligible', function () {
    $service = app(InspectionApplicabilityService::class);

    expect($service->schemeEligibleForDdugkyInspection(new Scheme(['scheme_version' => 'DDU-GKY 2.0', 'commenced_on' => '2025-04-15'])))->toBeTrue()
        ->and($service->schemeEligibleForDdugkyInspection(new Scheme(['scheme_version' => ' ddu-gky 2.0 ', 'commenced_on' => '2025-04-15'])))->toBeTrue()
        ->and($service->schemeEligibleForDdugkyInspection(new Scheme(['scheme_version' => 'DDU-GKY 1.0'])))->toBeFalse()
        ->and($service->schemeEligibleForDdugkyInspection(new Scheme(['scheme_version' => 'BSDM'])))->toBeFalse()
        ->and($service->schemeEligibleForDdugkyInspection(new Scheme(['scheme_version' => 'IAHV'])))->toBeFalse()
        ->and($service->schemeEligibleForDdugkyInspection(new Scheme(['scheme_version' => 'DDU-GKY 2.0 Maharashtra'])))->toBeFalse()
        ->and($service->schemeEligibleForDdugkyInspection(new Scheme(['name' => 'DDU-GKY 2.0 Centre', 'scheme_version' => null])))->toBeTrue()
        ->and($service->schemeEligibleForDdugkyInspection(new Scheme(['name' => 'Legacy Scheme', 'scheme_version' => ''])))->toBeTrue();
});

it('lists only DDU-GKY 2.0 centers on the inspection dashboard and counts', function () {
    $org = inspectionOrg();
    [, $other] = ineligibleSchemeCenter($org, 'BSDM Project', 'BSDM', 'BSDM');
    [, $iahv] = ineligibleSchemeCenter($org, 'IAHV Project', 'IAHV', 'IAHV');
    [, $legacy] = ineligibleSchemeCenter($org, 'DDU-GKY 1.0 Project', 'DDU1', 'DDU-GKY 1.0');

    Sanctum::actingAs($org['admin']);
    $dashboard = $this->getJson('/api/inspections/dashboard')->assertOk()->json('data');
    $ids = collect($dashboard['centres'])->pluck('id');

    expect($ids)->toContain($org['centerA']->id)
        ->and($ids)->not->toContain($org['centerB']->id)
        ->and($ids)->not->toContain($other->id)
        ->and($ids)->not->toContain($iahv->id)
        ->and($ids)->not->toContain($legacy->id)
        ->and($dashboard['metrics']['total_centres'])->toBe(1)
        ->and(collect($dashboard['centres'])->pluck('name'))->not->toContain('Center B');

    $this->getJson('/api/dashboard')
        ->assertOk()
        ->assertJsonPath('data.inspection_module_visible', true);

    $this->getJson('/api/dashboard?center_id='.$org['centerB']->id)
        ->assertOk()
        ->assertJsonPath('data.inspection_module_visible', false);
});

it('blocks inspection creation for non DDU-GKY 2.0 centers through the API', function () {
    $org = inspectionOrg();
    $org['centerManager']->managedCenters()->syncWithoutDetaching([$org['centerB']->id]);
    Sanctum::actingAs($org['centerManager']);

    $this->postJson('/api/inspections', [
        'center_id' => $org['centerB']->id,
        'inspection_type' => 'regular',
    ])->assertForbidden();

    $this->getJson('/api/inspections/centres/'.$org['centerB']->id)->assertForbidden();

    $this->actingAs($org['centerManager'], 'web')
        ->withSession([AdminCenterContext::SESSION_KEY => $org['centerB']->id])
        ->get('/admin/centre-inspection/start/'.$org['centerB']->id)
        ->assertForbidden();

    $this->actingAs($org['centerManager'], 'web')
        ->withSession([AdminCenterContext::SESSION_KEY => $org['centerB']->id])
        ->post('/admin/centre-inspection/start/'.$org['centerB']->id, [
            'inspection_type' => 'regular',
            'scope' => 'full_centre',
        ])
        ->assertForbidden();

    $this->postJson('/api/inspections', [
        'center_id' => $org['centerA']->id,
        'inspection_type' => 'regular',
    ])->assertCreated();

    $qa = User::query()->create([
        'name' => 'QA Mixed',
        'email' => 'qa-mixed@test.local',
        'login_id' => 'qamixed',
        'password' => Hash::make('QaTeam@123'),
        'role' => 'qa_team',
        'is_active' => true,
    ]);
    $qa->qaCenters()->attach([$org['centerA']->id, $org['centerB']->id]);
    Sanctum::actingAs($qa);
    $this->postJson('/api/inspections', [
        'center_id' => $org['centerB']->id,
        'inspection_type' => 'regular',
    ])->assertForbidden();
    expect(collect($this->getJson('/api/inspections/dashboard')->json('data.centres'))->pluck('id'))
        ->toContain($org['centerA']->id)
        ->not->toContain($org['centerB']->id);
});

it('shows only assigned DDU-GKY 2.0 centers to a coordinator with mixed scheme assignments', function () {
    $org = inspectionOrg();
    $coordinator = User::query()->create([
        'name' => 'Mixed Coordinator',
        'email' => 'mixed-coord@test.local',
        'login_id' => 'mixedcoord',
        'password' => Hash::make('Coordinator@123'),
        'role' => 'center_coordinator',
        'is_active' => true,
    ]);
    $coordinator->coordinatedCenters()->attach([$org['centerA']->id, $org['centerB']->id]);

    Sanctum::actingAs($coordinator);
    $ids = collect($this->getJson('/api/inspections/dashboard')->assertOk()->json('data.centres'))->pluck('id');

    expect($ids)->toContain($org['centerA']->id)
        ->and($ids)->not->toContain($org['centerB']->id);

    $this->getJson('/api/dashboard?center_id='.$org['centerB']->id)
        ->assertOk()
        ->assertJsonPath('data.inspection_module_visible', false);
});

it('keeps historical inspections for non-applicable centers out of current compliance counts', function () {
    $org = inspectionOrg();
    $version = InspectionTemplateVersion::query()->where('version', 'B-2.0')->firstOrFail();

    $historical = Inspection::query()->create([
        'reference_number' => 'HIST-OTHER-1',
        'checklist_code' => 'B',
        'inspection_type' => 'regular',
        'inspection_template_version_id' => $version->id,
        'center_id' => $org['centerB']->id,
        'scheme_id' => $org['centerB']->scheme_id,
        'inspector_user_id' => $org['admin']->id,
        'inspector_designation' => 'Admin',
        'scope' => 'full_centre',
        'status' => 'finalized',
        'started_at' => now()->subDay(),
        'submitted_at' => now()->subDay(),
        'finalized_at' => now()->subDay(),
    ]);
    Sanctum::actingAs($org['admin']);
    $dashboard = $this->getJson('/api/inspections/dashboard')->assertOk()->json('data');

    expect($dashboard['metrics']['total_centres'])->toBe(1)
        ->and($dashboard['metrics']['inspections_completed'])->toBe(0)
        ->and(collect($this->getJson('/api/inspections/history')->json('data'))->pluck('id'))->not->toContain($historical->id);

    $this->getJson('/api/inspections/'.$historical->id)->assertOk();
    $this->getJson('/api/inspections/history?center_id='.$org['centerB']->id)
        ->assertOk()
        ->assertJsonFragment(['id' => $historical->id]);

    expect(Inspection::query()->whereKey($historical->id)->exists())->toBeTrue();
});

it('shows Center Inspection to a center manager when the assigned scheme version is blank', function () {
    $org = inspectionOrg();
    $org['projectA']->forceFill(['scheme_version' => null])->save();

    Sanctum::actingAs($org['centerManager']);
    $this->getJson('/api/dashboard')
        ->assertOk()
        ->assertJsonPath('data.inspection_module_visible', true);
    expect(collect($this->getJson('/api/inspections/dashboard')->assertOk()->json('data.centres'))->pluck('id'))
        ->toContain($org['centerA']->id)
        ->not->toContain($org['centerB']->id);

    $this->actingAs($org['centerManager'], 'web');
    expect(CentreInspectionDashboard::canAccess())->toBeTrue()
        ->and(PreTrainingReadinessDashboard::canAccess())->toBeTrue();
    $this->get(CentreInspectionDashboard::getUrl())
        ->assertOk()
        ->assertSee('Center A')
        ->assertSee('Regular Centre Inspection');
    $this->get(PreTrainingReadinessDashboard::getUrl())
        ->assertOk()
        ->assertSee('Pre-Training Readiness');
});

it('keeps a multi-center manager limited to assigned eligible centers', function () {
    $org = inspectionOrg();
    $second = \App\Models\Center::query()->create([
        'scheme_id' => $org['projectA']->id,
        'name' => 'Center C',
        'code' => 'CC',
        'is_active' => true,
    ]);
    $org['centerManager']->managedCenters()->sync([$org['centerA']->id, $second->id]);

    Sanctum::actingAs($org['centerManager']);
    $ids = collect($this->getJson('/api/inspections/dashboard')->assertOk()->json('data.centres'))->pluck('id');
    expect($ids)->toContain($org['centerA']->id)
        ->and($ids)->toContain($second->id)
        ->and($ids)->not->toContain($org['centerB']->id);

    $this->getJson('/api/dashboard?center_id='.$second->id)
        ->assertOk()
        ->assertJsonPath('data.inspection_module_visible', true);
    $this->getJson('/api/inspections/centres/'.$org['centerB']->id)->assertForbidden();
    $this->postJson('/api/inspections', [
        'center_id' => $org['centerB']->id,
        'inspection_type' => 'regular',
    ])->assertForbidden();
});

it('hides inspection navigation when the selected center is not DDU-GKY 2.0', function () {
    $org = inspectionOrg();

    $inspectionDashboard = $this->actingAs($org['admin'])
        ->withSession([AdminCenterContext::SESSION_KEY => $org['centerA']->id])
        ->get(CentreInspectionDashboard::getUrl())
        ->assertOk()
        ->assertSee('Center A');
    expect(htmlDoesNotShowCenterB($inspectionDashboard->getContent()))->toBeTrue();

    $this->actingAs($org['admin'])
        ->withSession([AdminCenterContext::SESSION_KEY => $org['centerB']->id]);

    expect(CentreInspectionDashboard::canAccess())->toBeFalse()
        ->and(PreTrainingReadinessDashboard::canAccess())->toBeFalse()
        ->and(InspectionHistory::canAccess())->toBeFalse()
        ->and(InspectionReports::canAccess())->toBeFalse()
        ->and(ComplianceScorecards::canAccess())->toBeFalse()
        ->and(InspectionCorrectiveActions::canAccess())->toBeFalse();

    $this->get(CentreInspectionDashboard::getUrl())->assertForbidden();
});
