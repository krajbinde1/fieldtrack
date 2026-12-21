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
        ->assertJsonFragment(['code' => 'hostel_expenses']);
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
            'expense_classification' => ExpenseClassification::Operating->value,
            'vendor_id' => $vendor->id,
            'items' => json_encode([[
                'expense_date' => now()->toDateString(),
                'type' => 'office_expenses',
                'amount' => '150.00',
                'description' => 'Vendor test expense',
            ]]),
        ])
        ->assertCreated()
        ->assertJsonPath('data.payment_type', ExpensePaymentType::VendorPayment->value)
        ->assertJsonPath('data.vendor_id', $vendor->id)
        ->assertJsonPath('data.expense_classification', ExpenseClassification::Operating->value);
});

it('blocks reimbursement payment type for new center manager expenses', function () {
    $org = seedOrg();
    $manager = $org['centerManager'];

    $this->actingAs($manager, 'sanctum')
        ->post('/api/expenses', [
            'action' => 'save',
            'center_id' => $org['centerA']->id,
            'payment_type' => ExpensePaymentType::Reimbursement->value,
            'expense_classification' => ExpenseClassification::Operating->value,
            'items' => json_encode([[
                'expense_date' => now()->toDateString(),
                'type' => 'office_expenses',
                'amount' => '50.00',
                'description' => 'Should fail',
            ]]),
        ])
        ->assertStatus(422);
});