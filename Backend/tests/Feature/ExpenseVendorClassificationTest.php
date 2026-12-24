<?php

use App\Enums\ExpenseClassification;
use App\Enums\ExpensePaymentType;
use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use App\Models\Vendor;
use App\Services\Vendors\VendorService;
use Database\Seeders\ExpenseCategoryCatalogSeeder;

beforeEach(function () {
    $this->seed(ExpenseCategoryCatalogSeeder::class);
});

it('returns expense categories filtered by classification', function () {
    $user = User::factory()->create();
    $this->actingAs($user, 'sanctum')
        ->getJson('/api/expense-categories?classification=asset')
        ->assertOk()
        ->assertJsonFragment(['code' => 'furniture']);

    $this->actingAs($user, 'sanctum')
        ->getJson('/api/expense-categories?classification=operating')
        ->assertOk()
        ->assertJsonFragment(['code' => 'hostel_expenses'])
        ->assertJsonMissing(['code' => 'furniture']);

    $this->actingAs($user, 'sanctum')
        ->getJson('/api/expense-categories?classification=asset')
        ->assertOk()
        ->assertJsonMissing(['code' => 'office_expenses']);
});

it('lets a center manager load asset categories and rejects an operating category on an asset expense', function () {
    $org = seedOrg();
    $manager = $org['centerManager'];
    $coordinator = User::create([
        'name' => 'Asset Coordinator',
        'email' => 'asset-coord@test.local',
        'login_id' => 'assetcoord',
        'password' => Hash::make('Coordinator@123'),
        'role' => UserRole::CenterCoordinator->value,
        'is_active' => true,
    ]);
    $coordinator->coordinatedCenters()->attach($org['centerA']->id);

    $this->actingAs($manager, 'sanctum')
        ->getJson('/api/expense-categories?classification=asset')
        ->assertOk()
        ->assertJsonFragment(['code' => 'furniture'])
        ->assertJsonFragment(['code' => 'other_assets'])
        ->assertJsonMissing(['code' => 'office_expenses']);

    $mismatchVendor = Vendor::query()->create(['name' => 'Asset Vendor', 'is_active' => true]);
    $mismatchVendor->centers()->sync([(int) $org['centerA']->id]);
    $this->actingAs($manager, 'sanctum')
        ->post('/api/expenses', [
            'action' => 'submit',
            'center_id' => $org['centerA']->id,
            'payment_type' => ExpensePaymentType::VendorPayment->value,
            'vendor_id' => $mismatchVendor->id,
            'items' => json_encode([[
                'expense_date' => now()->toDateString(),
                'type' => 'office_expenses',
                'expense_classification' => ExpenseClassification::Asset->value,
                'amount' => '150.00',
                'description' => 'Wrong category',
            ]]),
        ])
        ->assertStatus(422);

    $vendor = Vendor::query()->create(['name' => 'Furniture Vendor', 'is_active' => true]);
    $vendor->centers()->sync([(int) $org['centerA']->id]);
    $this->actingAs($manager, 'sanctum')
        ->post('/api/expenses', [
            'action' => 'submit',
            'center_id' => $org['centerA']->id,
            'payment_type' => ExpensePaymentType::VendorPayment->value,
            'vendor_id' => $vendor->id,
            'items' => json_encode([[
                'expense_date' => now()->toDateString(),
                'type' => 'furniture',
                'expense_classification' => ExpenseClassification::Asset->value,
                'amount' => '150.00',
                'description' => 'Office chairs',
            ]]),
        ])
        ->assertCreated()
        ->assertJsonPath('data.items.0.type', 'furniture')
        ->assertJsonPath('data.items.0.expense_classification', ExpenseClassification::Asset->value);
});

it('lets a center manager create a vendor scoped to a center', function () {
    $org = seedOrg();
    $manager = $org['centerManager'];

    $vendor = app(VendorService::class)->create($manager, [
        'name' => 'Acme Supplies',
        'mobile' => '9999999999',
    ], (int) $org['centerA']->id);

    expect($vendor->centers)->toHaveCount(1)
        ->and($vendor->centers->first()?->id)->toBe($org['centerA']->id);
});

it('accepts vendor payment on a new center manager expense without wallet settlement', function () {
    $org = seedOrg();
    $manager = $org['centerManager'];
    $coordinator = User::create([
        'name' => 'Coordinator',
        'email' => 'coord@test.local',
        'login_id' => 'coord',
        'password' => Hash::make('Coordinator@123'),
        'role' => UserRole::CenterCoordinator->value,
        'is_active' => true,
    ]);
    $coordinator->coordinatedCenters()->attach($org['centerA']->id);
    $vendor = Vendor::query()->create(['name' => 'Test Vendor', 'is_active' => true]);
    $vendor->centers()->sync([(int) $org['centerA']->id]);

    $this->actingAs($manager, 'sanctum')
        ->post('/api/expenses', [
            'action' => 'submit',
            'center_id' => $org['centerA']->id,
            'payment_type' => ExpensePaymentType::VendorPayment->value,
            'vendor_id' => $vendor->id,
            'items' => json_encode([[
                'expense_date' => now()->toDateString(),
                'type' => 'office_expenses',
                'expense_classification' => ExpenseClassification::Operating->value,
                'amount' => '150.00',
                'description' => 'Vendor test expense',
            ]]),
        ])
        ->assertCreated()
        ->assertJsonPath('data.payment_type', ExpensePaymentType::VendorPayment->value)
        ->assertJsonPath('data.vendor_id', $vendor->id)
        ->assertJsonPath('data.expense_classification', ExpenseClassification::Operating->value)
        ->assertJsonPath('data.items.0.expense_classification', ExpenseClassification::Operating->value);
});

it('stores mixed asset and operating items on one wallet expense request', function () {
    $org = seedOrg();
    $manager = $org['centerManager'];
    $coordinator = User::create([
        'name' => 'Coordinator',
        'email' => 'coord2@test.local',
        'login_id' => 'coord2',
        'password' => Hash::make('Coordinator@123'),
        'role' => UserRole::CenterCoordinator->value,
        'is_active' => true,
    ]);
    $coordinator->coordinatedCenters()->attach($org['centerA']->id);
    $centerId = (int) $org['centerA']->id;

    $this->actingAs($org['admin'], 'sanctum')->postJson('/api/wallets/fund-transfers', [
        'center_id' => $centerId,
        'amount' => '1000.00',
        'payment_date' => now()->toDateString(),
        'payment_mode' => 'bank_transfer',
        'payment_reference' => 'UTR-MULTI',
        'remarks' => 'Test funds',
    ])->assertCreated();

    $response = $this->actingAs($manager, 'sanctum')
        ->post('/api/expenses', [
            'action' => 'submit',
            'center_id' => $centerId,
            'payment_type' => ExpensePaymentType::Wallet->value,
            'items' => json_encode([
                [
                    'expense_date' => now()->toDateString(),
                    'type' => 'equipment_furniture',
                    'expense_classification' => ExpenseClassification::Asset->value,
                    'amount' => '100.00',
                    'description' => 'Bucket',
                ],
                [
                    'expense_date' => now()->toDateString(),
                    'type' => 'office_expenses',
                    'expense_classification' => ExpenseClassification::Operating->value,
                    'amount' => '200.00',
                    'description' => 'Whiteboard',
                ],
            ]),
        ])
        ->assertCreated()
        ->assertJsonPath('data.total_amount', '300.00')
        ->assertJsonPath('data.expense_classification', null);

    expect($response->json('data.items'))->toHaveCount(2);
});

it('blocks reimbursement payment type for new center manager expenses', function () {
    $org = seedOrg();
    $manager = $org['centerManager'];

    $this->actingAs($manager, 'sanctum')
        ->post('/api/expenses', [
            'action' => 'save',
            'center_id' => $org['centerA']->id,
            'payment_type' => ExpensePaymentType::Reimbursement->value,
            'items' => json_encode([[
                'expense_date' => now()->toDateString(),
                'type' => 'office_expenses',
                'expense_classification' => ExpenseClassification::Operating->value,
                'amount' => '50.00',
                'description' => 'Should fail',
            ]]),
        ])
        ->assertStatus(422);
});