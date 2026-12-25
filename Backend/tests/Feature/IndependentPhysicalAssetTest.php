<?php

use App\Filament\Pages\AssetDashboard;
use App\Models\Asset;
use App\Models\AssetCategory;
use App\Models\AssetLocation;
use App\Models\DomainLabEquipment;
use App\Models\InspectionBatch;
use App\Services\Assets\AssetMasterService;
use Laravel\Sanctum\Sanctum;

function physicalAssetOrg(): array
{
    $org = seedOrg();
    app(AssetMasterService::class)->ensureSeeded();
    $org['centerA']->forceFill(['approved_capacity' => 30])->save();

    return $org;
}

it('lets only the centre manager register assets and auto-selects a single assigned centre', function () {
    $org = physicalAssetOrg();

    Sanctum::actingAs($org['admin']);
    $this->postJson('/api/assets', [
        'center_id' => $org['centerA']->id,
        'asset_category_id' => AssetCategory::query()->where('code', 'IT')->value('id'),
        'name' => 'Admin Laptop',
    ])->assertForbidden();

    Sanctum::actingAs($org['centerCoordinator'] ?? $org['director']);
    $dashboard = $this->getJson('/api/assets/dashboard')->assertOk()->json('data');
    expect($dashboard['can_register'])->toBeFalse();

    Sanctum::actingAs($org['centerManager']);
    $dashboard = $this->getJson('/api/assets/dashboard')->assertOk()->json('data');
    expect($dashboard['can_register'])->toBeTrue()
        ->and($dashboard['hide_center_dropdown'])->toBeTrue()
        ->and($dashboard['selected_center_id'])->toBe($org['centerA']->id)
        ->and($dashboard['metrics'])->not->toHaveKey('total_purchase_value');

    $this->actingAs($org['centerManager'], 'web')->get(AssetDashboard::getUrl())
        ->assertOk()
        ->assertSee('+ Add Asset')
        ->assertSee('Domain Lab Equipment')
        ->assertDontSee('Total Purchase Value');
});

it('registers domain lab equipment from the approved master and calculates shortages', function () {
    $org = physicalAssetOrg();
    InspectionBatch::query()->create([
        'center_id' => $org['centerA']->id,
        'scheme_id' => $org['centerA']->scheme_id,
        'name' => 'Electrician Batch',
        'trade_name' => 'Assistant Electrician',
        'qp_code' => 'ELE/Q0101',
        'approved_capacity' => 30,
        'is_active' => true,
    ]);
    $locationId = AssetLocation::query()->create([
        'center_id' => $org['centerA']->id,
        'location_type' => 'domain_lab',
        'name' => 'Electrical Lab',
        'is_active' => true,
    ])->id;

    Sanctum::actingAs($org['admin']);
    $master = $this->postJson('/api/assets/equipment-masters', [
        'job_role' => 'Assistant Electrician',
        'qp_code' => 'ELE/Q0101',
        'equipment_name' => 'Multimeter',
        'specification' => 'Digital',
        'required_quantity' => 10,
        'unit' => 'Nos',
        'training_capacity' => 30,
    ])->assertCreated()->json('data');

    Sanctum::actingAs($org['centerManager']);
    $roles = collect($this->getJson('/api/assets/job-roles?center_id='.$org['centerA']->id)->json('data'))->pluck('job_role');
    expect($roles)->toContain('Assistant Electrician');

    $approved = $this->getJson('/api/assets/domain-lab/approved?center_id='.$org['centerA']->id.'&job_role=Assistant Electrician')->assertOk()->json('data');
    expect($approved[0]['equipment_name'])->toBe('Multimeter')
        ->and($approved[0]['required_quantity'])->toBe(10);

    $this->postJson('/api/assets/domain-lab', [
        'center_id' => $org['centerA']->id,
        'job_role' => 'Assistant Electrician',
        'domain_lab_equipment_id' => $master['id'],
        'asset_location_id' => $locationId,
        'quantity' => 7,
        'working_quantity' => 5,
        'non_working_quantity' => 1,
        'under_repair_quantity' => 2,
    ])->assertStatus(422);

    $created = $this->postJson('/api/assets/domain-lab', [
        'center_id' => $org['centerA']->id,
        'job_role' => 'Assistant Electrician',
        'domain_lab_equipment_id' => $master['id'],
        'asset_location_id' => $locationId,
        'quantity' => 7,
        'working_quantity' => 5,
        'non_working_quantity' => 1,
        'under_repair_quantity' => 1,
    ])->assertCreated()->json('data');

    expect($created['required_quantity'])->toBe(10)
        ->and($created['actual_quantity'])->toBe(7)
        ->and($created['physical_shortage'])->toBe(3)
        ->and($created['working_shortage'])->toBe(5)
        ->and($created['status'])->toBe('Partial Availability')
        ->and(Asset::query()->where('domain_lab_equipment_id', $master['id'])->count())->toBe(1);

    $this->postJson('/api/assets/domain-lab', [
        'center_id' => $org['centerA']->id,
        'job_role' => 'Assistant Electrician',
        'domain_lab_equipment_id' => $master['id'],
        'quantity' => 7,
        'working_quantity' => 5,
        'non_working_quantity' => 1,
        'under_repair_quantity' => 1,
    ])->assertStatus(422);

    $updated = $this->postJson('/api/assets/domain-lab/'.$created['id'], [
        'quantity' => 10,
        'working_quantity' => 10,
        'non_working_quantity' => 0,
        'under_repair_quantity' => 0,
    ])->assertOk()->json('data');
    expect($updated['physical_shortage'])->toBe(0)
        ->and($updated['working_shortage'])->toBe(0)
        ->and($updated['status'])->toBe('Available');
});

it('keeps domain lab quantities as inspection reference without marking compliance', function () {
    $org = physicalAssetOrg();
    DomainLabEquipment::query()->create([
        'job_role' => 'Assistant Electrician',
        'equipment_name' => 'Clamp Meter',
        'required_quantity' => 4,
        'unit' => 'Nos',
        'is_active' => true,
    ]);
    Sanctum::actingAs($org['centerManager']);
    $this->postJson('/api/assets/domain-lab', [
        'center_id' => $org['centerA']->id,
        'job_role' => 'Assistant Electrician',
        'domain_lab_equipment_id' => DomainLabEquipment::query()->value('id'),
        'quantity' => 2,
        'working_quantity' => 2,
        'non_working_quantity' => 0,
        'under_repair_quantity' => 0,
    ])->assertCreated();

    $assist = app(\App\Services\Assets\AssetService::class)->inspectionAssist($org['centerA']->id);
    expect($assist['domain_lab_equipment']['equipment'][0]['equipment_name'])->toBe('Clamp Meter')
        ->and($assist['note'])->toContain('independently verify');
});
