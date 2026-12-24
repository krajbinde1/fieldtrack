<?php

use App\Enums\ExpenseClassification;
use App\Enums\ExpenseClaimStatus;
use App\Enums\ExpensePaymentStatus;
use App\Enums\ExpensePaymentType;
use App\Enums\UserRole;
use App\Filament\Pages\AssetDashboard;
use App\Filament\Pages\AssetRegisterPage;
use App\Models\Asset;
use App\Models\AssetCategory;
use App\Models\AssetLocation;
use App\Models\CenterWalletTransaction;
use App\Models\ExpenseClaim;
use App\Models\ExpenseItem;
use App\Models\User;
use App\Services\Assets\AssetMasterService;
use Laravel\Sanctum\Sanctum;

function assetUpgradeOrg(): array
{
    $org = seedOrg();
    app(AssetMasterService::class)->ensureSeeded();

    return $org;
}

it('seeds the upgraded asset categories and keeps historical category codes', function () {
    assetUpgradeOrg();

    expect(AssetCategory::query()->where('code', 'IT')->value('name'))->toBe('IT & Computer Equipment')
        ->and(AssetCategory::query()->where('code', 'NET')->value('name'))->toBe('Networking & Internet')
        ->and(AssetCategory::query()->where('code', 'TAB')->exists())->toBeTrue()
        ->and(AssetCategory::query()->where('name', 'Classroom Furniture')->exists())->toBeTrue();
});

it('manages categories and centre locations without leaking another centre', function () {
    $org = assetUpgradeOrg();
    Sanctum::actingAs($org['admin']);
    $this->postJson('/api/assets/categories', ['name' => 'IT & Computer Equipment'])->assertStatus(422);
    $created = $this->postJson('/api/assets/categories', ['name' => 'Temporary Tools'])->assertCreated()->json('data');
    $this->postJson('/api/assets/categories/'.$created['id'], ['is_active' => false])->assertOk()->assertJsonPath('data.is_active', false);

    $this->postJson('/api/assets/locations', [
        'center_id' => $org['centerA']->id,
        'location_type' => 'classroom',
        'name' => 'Classroom 01',
    ])->assertCreated();
    $this->postJson('/api/assets/locations', [
        'center_id' => $org['centerB']->id,
        'location_type' => 'domain_lab',
        'name' => 'Nursing Lab',
    ])->assertCreated();

    Sanctum::actingAs($org['centerManager']);
    $names = collect($this->getJson('/api/assets/locations')->json('data'))->pluck('name');
    expect($names)->toContain('Classroom 01')->not->toContain('Nursing Lab');
    $dashboard = $this->getJson('/api/assets/dashboard')->assertOk()->json('data');
    expect($dashboard['selected_center_id'])->toBe($org['centerA']->id);
});

it('registers individual units and bulk quantities with stable ids and condition counts', function () {
    $org = assetUpgradeOrg();
    Sanctum::actingAs($org['centerManager']);
    $locationId = AssetLocation::query()->create([
        'center_id' => $org['centerA']->id,
        'location_type' => 'it_lab',
        'name' => 'IT Lab',
        'is_active' => true,
    ])->id;

    $this->postJson('/api/assets', [
        'center_id' => $org['centerA']->id,
        'asset_category_id' => AssetCategory::query()->where('code', 'IT')->value('id'),
        'asset_location_id' => $locationId,
        'tracking_mode' => 'individual',
        'name' => 'Lab Laptop',
        'quantity' => 2,
        'serial_numbers' => ['LT-A', 'LT-B'],
        'purchase_amount' => '20000.00',
        'sop_form' => 'sf_4_2af',
    ])->assertCreated();

    $units = Asset::query()->where('name', 'Lab Laptop')->orderBy('id')->get();
    expect($units)->toHaveCount(2)
        ->and($units[0]->unique_asset_id)->not->toBe($units[1]->unique_asset_id)
        ->and($units[0]->qr_token)->not->toBe($units[1]->qr_token)
        ->and($units->pluck('serial_number')->all())->toBe(['LT-A', 'LT-B']);

    $bulk = $this->postJson('/api/assets', [
        'center_id' => $org['centerA']->id,
        'asset_category_id' => AssetCategory::query()->where('code', 'FUR')->value('id'),
        'tracking_mode' => 'bulk',
        'name' => 'Classroom Chair',
        'quantity' => 10,
        'working_quantity' => 8,
        'non_working_quantity' => 1,
        'under_repair_quantity' => 1,
        'purchase_amount' => '5000.00',
    ])->assertCreated()->json('data');

    $dashboard = $this->getJson('/api/assets/dashboard')->assertOk()->json('data.metrics');
    expect($dashboard['total_units'])->toBe(12)
        ->and($dashboard['working'])->toBe(10)
        ->and($dashboard['non_working'])->toBe(1)
        ->and($dashboard['under_repair'])->toBe(1)
        ->and($dashboard['allocated'])->toBe(0)
        ->and($bulk['available_quantity'])->toBe(10);

    $this->postJson('/api/assets/allocate', [
        'asset_id' => $bulk['id'],
        'assignee_type' => 'employee',
        'employee_id' => $org['empA']->id,
        'quantity' => 11,
    ])->assertStatus(422);
});

it('registers assets from a settled expense claim without creating financial transactions', function () {
    $org = assetUpgradeOrg();
    $claim = ExpenseClaim::query()->create([
        'employee_id' => $org['empA']->id,
        'center_id' => $org['centerA']->id,
        'scheme_id' => $org['centerA']->scheme_id,
        'created_by_user_id' => $org['userA']->id,
        'claim_number' => 'EXP-ASSET-1',
        'status' => ExpenseClaimStatus::Approved,
        'payment_status' => ExpensePaymentStatus::Paid,
        'payment_type' => ExpensePaymentType::Reimbursement,
        'expense_classification' => ExpenseClassification::Asset,
        'current_level' => 3,
        'total_amount' => '15000.00',
    ]);
    $item = ExpenseItem::query()->create([
        'expense_claim_id' => $claim->id,
        'expense_date' => '2026-12-10',
        'type' => 'other',
        'expense_classification' => ExpenseClassification::Asset,
        'amount' => '15000.00',
        'description' => 'Desktop computers',
    ]);
    $walletCount = CenterWalletTransaction::query()->count();
    $claimCount = ExpenseClaim::query()->count();

    Sanctum::actingAs($org['centerManager']);
    $this->getJson('/api/assets/expense-claims?center_id='.$org['centerA']->id)
        ->assertOk()
        ->assertJsonPath('data.0.claim_number', 'EXP-ASSET-1');

    $asset = $this->postJson('/api/assets', [
        'asset_source' => 'expense',
        'expense_claim_id' => $claim->id,
        'expense_item_id' => $item->id,
        'center_id' => $org['centerA']->id,
        'asset_category_id' => AssetCategory::query()->where('code', 'IT')->value('id'),
        'tracking_mode' => 'individual',
        'name' => 'Desktop Computer',
        'serial_number' => 'PC-EXP-1',
        'purchase_amount' => '15000.00',
    ])->assertCreated()->json('data');

    expect($asset['invoice_reference'] ?? Asset::query()->find($asset['id'])?->invoice_reference)->toBe('EXP-ASSET-1')
        ->and(ExpenseClaim::query()->count())->toBe($claimCount)
        ->and(CenterWalletTransaction::query()->count())->toBe($walletCount);

    $this->postJson('/api/assets', [
        'asset_source' => 'expense',
        'expense_claim_id' => $claim->id,
        'expense_item_id' => $item->id,
        'center_id' => $org['centerA']->id,
        'asset_category_id' => AssetCategory::query()->where('code', 'IT')->value('id'),
        'tracking_mode' => 'individual',
        'name' => 'Second Desktop',
        'serial_number' => 'PC-EXP-2',
        'purchase_amount' => '1.00',
    ])->assertStatus(422);
});

it('lets finance and QA view assigned assets and keeps unassigned centres hidden', function () {
    $org = assetUpgradeOrg();
    Sanctum::actingAs($org['admin']);
    $this->postJson('/api/assets', [
        'center_id' => $org['centerB']->id,
        'asset_category_id' => AssetCategory::query()->where('code', 'IT')->value('id'),
        'tracking_mode' => 'individual',
        'name' => 'Hidden Finance Asset',
        'serial_number' => 'HID-FIN',
        'purchase_amount' => '900.00',
    ])->assertCreated();
    $visible = $this->postJson('/api/assets', [
        'center_id' => $org['centerA']->id,
        'asset_category_id' => AssetCategory::query()->where('code', 'IT')->value('id'),
        'tracking_mode' => 'individual',
        'name' => 'Visible Finance Asset',
        'serial_number' => 'VIS-FIN',
        'purchase_amount' => '1200.00',
    ])->assertCreated()->json('data');

    $finance = User::query()->create([
        'name' => 'Asset Finance',
        'email' => 'asset-finance@test.local',
        'login_id' => 'asset-finance',
        'password' => bcrypt('Finance@123'),
        'role' => UserRole::FinanceTeam->value,
        'is_active' => true,
    ]);
    $finance->financeCenters()->attach($org['centerA']->id);
    Sanctum::actingAs($finance);
    $names = collect($this->getJson('/api/assets')->json('data'))->pluck('name');
    expect($names)->toContain('Visible Finance Asset')->not->toContain('Hidden Finance Asset');
    $this->getJson('/api/assets/'.$visible['id'])->assertOk()->assertJsonPath('data.asset.purchase_amount', '1200.00');
    $this->getJson('/api/assets/scan?token='.$visible['unique_asset_id'])->assertOk();

    $qa = User::query()->create([
        'name' => 'Asset QA',
        'email' => 'asset-qa@test.local',
        'login_id' => 'asset-qa',
        'password' => bcrypt('QaTeam@123'),
        'role' => UserRole::QaTeam->value,
        'is_active' => true,
    ]);
    $qa->qaCenters()->attach($org['centerA']->id);
    Sanctum::actingAs($qa);
    $this->getJson('/api/assets/dashboard')->assertOk();
    $this->postJson('/api/assets/verifications', [
        'asset_id' => $visible['id'],
        'physical_quantity' => 1,
        'working_quantity' => 1,
        'non_working_quantity' => 0,
        'under_repair_quantity' => 0,
    ])->assertCreated();

    $this->flushSession();
    $this->actingAs($finance, 'web')->get(AssetDashboard::getUrl())->assertOk()->assertSee('Total Purchase Value');
    $this->actingAs($finance, 'web')->get(AssetRegisterPage::getUrl())->assertOk()->assertSee('Asset Register')->assertDontSee('Add Asset');
});
