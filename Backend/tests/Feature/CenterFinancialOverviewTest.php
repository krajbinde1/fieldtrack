<?php

use App\Enums\CenterIncomeStatus;
use App\Enums\ExpenseClassification;
use App\Enums\ExpensePaymentStatus;
use App\Enums\ExpenseClaimStatus;
use App\Models\CenterIncome;
use App\Models\ExpenseItem;
use App\Models\PayrollPayment;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;

it('calculates center profit and loss with verified income and approved expenses', function () {
    $org = seedOrg();
    CenterIncome::query()->create([
        'center_id' => $org['centerA']->id,
        'amount' => 10000,
        'income_date' => '2026-06-15',
        'category' => 'Training fees',
        'status' => CenterIncomeStatus::Verified,
        'created_by_user_id' => $org['director']->id,
    ]);
    CenterIncome::query()->create([
        'center_id' => $org['centerA']->id,
        'amount' => 500,
        'income_date' => '2026-06-20',
        'category' => 'Draft grant',
        'status' => CenterIncomeStatus::Draft,
        'created_by_user_id' => $org['director']->id,
    ]);

    $claim = \App\Models\ExpenseClaim::query()->create([
        'employee_id' => $org['empA']->id,
        'center_id' => $org['centerA']->id,
        'scheme_id' => $org['centerA']->scheme_id,
        'created_by_user_id' => $org['userA']->id,
        'claim_number' => 'CF-ASSET-1',
        'status' => ExpenseClaimStatus::Approved,
        'payment_status' => ExpensePaymentStatus::Paid,
        'current_level' => 3,
        'total_amount' => 2500,
        'submitted_at' => now(),
        'final_approved_at' => now(),
        'expense_classification' => ExpenseClassification::Asset,
    ]);
    ExpenseItem::query()->create([
        'expense_claim_id' => $claim->id,
        'expense_date' => '2026-06-10',
        'type' => 'equipment',
        'amount' => 2500,
        'description' => 'Laptop',
        'sort_order' => 0,
        'expense_classification' => ExpenseClassification::Asset,
    ]);

    $ops = \App\Models\ExpenseClaim::query()->create([
        'employee_id' => $org['empA']->id,
        'center_id' => $org['centerA']->id,
        'scheme_id' => $org['centerA']->scheme_id,
        'created_by_user_id' => $org['userA']->id,
        'claim_number' => 'CF-OPS-1',
        'status' => ExpenseClaimStatus::Approved,
        'payment_status' => ExpensePaymentStatus::Unpaid,
        'current_level' => 3,
        'total_amount' => 1200,
        'submitted_at' => now(),
        'final_approved_at' => now(),
    ]);
    ExpenseItem::query()->create([
        'expense_claim_id' => $ops->id,
        'expense_date' => '2026-06-12',
        'type' => 'food',
        'amount' => 1200,
        'description' => 'Workshop catering',
        'sort_order' => 0,
    ]);
    ExpenseItem::query()->create([
        'expense_claim_id' => $ops->id,
        'expense_date' => '2026-06-12',
        'type' => 'staff_salary',
        'amount' => 999,
        'description' => 'Should not double count',
        'sort_order' => 1,
    ]);

    PayrollPayment::query()->create([
        'center_id' => $org['centerA']->id,
        'kind' => 'salary',
        'amount' => 3000,
        'payment_date' => '2026-06-25',
        'payment_mode' => 'bank',
        'idempotency_key' => 'test-salary-'.$org['centerA']->id,
    ]);

    Sanctum::actingAs($org['director']);
    $response = $this->getJson('/api/director/centers/'.$org['centerA']->id.'/financial-overview?period=all_time')
        ->assertOk()
        ->assertJsonPath('data.total_income', 10000)
        ->assertJsonPath('data.asset_expenses', 2500)
        ->assertJsonPath('data.operating_expense_items', 1200)
        ->assertJsonPath('data.salary_expenses', 3000)
        ->assertJsonPath('data.operating_expenses', 4200)
        ->assertJsonPath('data.total_expenses', 6700)
        ->assertJsonPath('data.original_expenses', 6700)
        ->assertJsonPath('data.accrued_interest', 0)
        ->assertJsonPath('data.total_expenses_including_interest', 6700)
        ->assertJsonPath('data.net_profit_loss', 3300)
        ->assertJsonPath('data.profit_loss_margin', 33)
        ->assertJsonPath('data.outstanding_payments', 1200);

    expect($response->json('data.is_profit'))->toBeTrue();
});

it('blocks coordinators from other centers and allows income on assigned center', function () {
    $org = seedOrg();
    $coordinator = User::query()->create([
        'name' => 'Finance Coord',
        'email' => 'finance-coord@test.local',
        'login_id' => 'financecoord',
        'password' => Hash::make('Coordinator@123'),
        'role' => 'center_coordinator',
        'is_active' => true,
    ]);
    $coordinator->coordinatedCenters()->attach($org['centerA']->id);

    Sanctum::actingAs($coordinator);
    $this->getJson('/api/director/centers/'.$org['centerB']->id.'/financial-overview')
        ->assertForbidden();

    $this->postJson('/api/director/centers/'.$org['centerA']->id.'/incomes', [
        'amount' => 1500,
        'income_date' => '2026-07-01',
        'category' => 'Consultancy',
        'status' => 'verified',
    ])->assertCreated();

    $this->getJson('/api/director/centers/'.$org['centerA']->id.'/financial-overview?period=all_time')
        ->assertOk()
        ->assertJsonPath('data.total_income', 1500);
});