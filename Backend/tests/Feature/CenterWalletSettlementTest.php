<?php

use App\Enums\ExpenseClaimStatus;
use App\Enums\ExpensePaymentStatus;
use App\Enums\ExpensePaymentType;
use App\Enums\UserRole;
use App\Filament\Resources\ExpenseClaims\Pages\ListExpenseClaims;
use App\Filament\Resources\ExpenseClaims\Pages\ViewExpenseClaim;
use App\Models\CenterWalletTransaction;
use App\Models\ExpenseClaim;
use App\Models\ExpensePayment;
use App\Models\User;
use App\Models\Vendor;
use Livewire\Livewire;
use App\Services\Expenses\ExpenseApprovalTimeline;
use App\Services\Expenses\ExpenseClaimService;
use Illuminate\Support\Facades\Hash;

function settlementCoordinator(array $org): User
{
    $coordinator = User::query()->create([
        'name' => 'Settlement Coordinator',
        'email' => 'settle-coord@test.local',
        'login_id' => 'settle-coord',
        'password' => Hash::make('Coordinator@123'),
        'role' => UserRole::CenterCoordinator->value,
        'is_active' => true,
    ]);
    $coordinator->coordinatedCenters()->attach($org['centerA']->id);

    return $coordinator;
}

function settlementFinance(array $org, string $name = 'Anita Finance'): User
{
    $user = User::query()->create([
        'name' => $name,
        'email' => strtolower(str_replace(' ', '.', $name)).'@test.local',
        'login_id' => strtolower(str_replace(' ', '', $name)),
        'password' => Hash::make('Finance@123'),
        'role' => UserRole::FinanceTeam->value,
        'is_active' => true,
        'must_change_password' => false,
    ]);
    $user->financeCenters()->attach($org['centerA']->id);

    return $user;
}

function fundSettlementWallet(array $org, string $amount = '10000.00', string $key = 'settle-fund'): void
{
    test()->actingAs($org['admin'], 'sanctum')->postJson('/api/wallets/fund-transfers', [
        'center_id' => $org['centerA']->id,
        'amount' => $amount,
        'payment_date' => '2026-12-10',
        'payment_mode' => 'bank_transfer',
        'payment_reference' => 'UTR-'.$key,
        'idempotency_key' => $key,
    ])->assertCreated();
}

function approvedWalletClaim(array $org, User $coordinator, string $amount = '250.00'): int
{
    $id = walletClaim($org['centerManager'], (int) $org['centerA']->id, $amount, 'wallet', 'office_expenses');
    test()->actingAs($coordinator, 'sanctum')->postJson('/api/director/expenses/'.$id.'/approve', ['remarks' => 'Coordinator ok'])->assertOk();
    test()->actingAs($org['director'], 'sanctum')->postJson('/api/director/expenses/'.$id.'/approve', ['remarks' => 'Director ok'])->assertOk()
        ->assertJsonPath('data.status', 'approved')
        ->assertJsonPath('data.payment_status', 'unpaid');

    return $id;
}

it('shows director-approved wallet expenses in finance pending settlement for assigned centers only', function () {
    $org = seedOrg();
    $org['centerA']->update(['primary_center_manager_id' => $org['centerManager']->id]);
    $coordinator = settlementCoordinator($org);
    fundSettlementWallet($org);
    $id = approvedWalletClaim($org, $coordinator);
    $finance = settlementFinance($org);
    $outsider = User::query()->create([
        'name' => 'Other Finance',
        'email' => 'other-finance@test.local',
        'login_id' => 'otherfinance',
        'password' => Hash::make('Finance@123'),
        'role' => UserRole::FinanceTeam->value,
        'is_active' => true,
    ]);
    $outsider->financeCenters()->attach($org['centerB']->id);

    $pending = $this->actingAs($finance, 'sanctum')->getJson('/api/finance/expenses?status=pending')->assertOk()->json('data');
    expect(collect($pending)->pluck('id'))->toContain($id)
        ->and(collect($pending)->firstWhere('id', $id)['settlement_action'])->toBe('settle')
        ->and(collect($pending)->firstWhere('id', $id)['can_pay'])->toBeTrue();

    $this->actingAs($outsider, 'sanctum')->getJson('/api/finance/expenses?status=pending')->assertOk()
        ->assertJsonMissing(['id' => $id]);
    $this->actingAs($outsider, 'sanctum')->getJson('/api/finance/expenses/'.$id)->assertForbidden();
    $this->actingAs($outsider, 'sanctum')->postJson('/api/finance/expenses/'.$id.'/pay', [
        'confirm_settlement' => true,
        'paid_on' => '2026-12-18',
        'remarks' => 'Should not settle',
    ])->assertForbidden();

    expect(ExpenseClaim::query()->findOrFail($id)->payment_status)->toBe(ExpensePaymentStatus::Unpaid)
        ->and(CenterWalletTransaction::query()->where('expense_id', $id)->count())->toBe(0);
});

it('blocks settlement until every required director has approved', function () {
    $org = seedOrg();
    $org['centerA']->update(['primary_center_manager_id' => $org['centerManager']->id]);
    $coordinator = settlementCoordinator($org);
    $second = User::query()->create([
        'name' => 'Second Director',
        'email' => 'second-director@test.local',
        'login_id' => 'seconddirector',
        'password' => Hash::make('Director@123'),
        'role' => UserRole::Director->value,
        'is_active' => true,
    ]);
    $second->directedCenters()->attach($org['centerA']->id);
    fundSettlementWallet($org, '5000.00', 'dual-fund');
    $id = walletClaim($org['centerManager'], (int) $org['centerA']->id, '300.00', 'wallet', 'office_expenses');
    $this->actingAs($coordinator, 'sanctum')->postJson('/api/director/expenses/'.$id.'/approve')->assertOk();
    $this->actingAs($org['director'], 'sanctum')->postJson('/api/director/expenses/'.$id.'/approve')->assertOk()
        ->assertJsonPath('data.status', 'pending_director');

    $finance = settlementFinance($org, 'Dual Finance');
    $this->actingAs($finance, 'sanctum')->getJson('/api/finance/expenses?status=pending')->assertOk()
        ->assertJsonMissing(['id' => $id]);
    $this->actingAs($finance, 'sanctum')->postJson('/api/finance/expenses/'.$id.'/pay', [
        'confirm_settlement' => true,
        'paid_on' => '2026-12-18',
    ])->assertStatus(422);

    $this->actingAs($second, 'sanctum')->postJson('/api/director/expenses/'.$id.'/approve')->assertOk()
        ->assertJsonPath('data.status', 'approved');
    $this->actingAs($finance, 'sanctum')->getJson('/api/finance/expenses?status=pending')->assertOk()
        ->assertJsonFragment(['id' => $id]);
});

it('settles a wallet expense once and records the finance timeline', function () {
    $org = seedOrg();
    $org['centerA']->update(['primary_center_manager_id' => $org['centerManager']->id]);
    $coordinator = settlementCoordinator($org);
    fundSettlementWallet($org, '2000.00', 'settle-once');
    $id = approvedWalletClaim($org, $coordinator, '400.00');
    $finance = settlementFinance($org, 'Ravi Finance');

    $before = $this->actingAs($finance, 'sanctum')->getJson('/api/finance/expenses/'.$id)->assertOk()->json('data');
    $paymentStage = collect($before['timeline']['stages'])->firstWhere('key', 'payment');
    expect($paymentStage['title'])->toBe('Center Wallet Settlement')
        ->and($paymentStage['status_label'])->toBe('Pending')
        ->and($before['wallet']['current_balance'])->toBe('2000.00')
        ->and($before['wallet']['balance_after_settlement'])->toBe('1600.00');

    $this->actingAs($finance, 'sanctum')->postJson('/api/finance/expenses/'.$id.'/pay', [
        'paid_on' => '2026-12-18',
        'remarks' => 'Wallet settled',
    ])->assertStatus(422);

    $this->actingAs($finance, 'sanctum')->postJson('/api/finance/expenses/'.$id.'/pay', [
        'confirm_settlement' => true,
        'paid_on' => '2026-12-18',
        'remarks' => 'Wallet settled',
    ])->assertOk()
        ->assertJsonPath('data.payment_status', 'settled_via_wallet')
        ->assertJsonPath('data.can_pay', false);

    expect(walletBalance((int) $org['centerA']->id))->toBe('1600.00')
        ->and(CenterWalletTransaction::query()->where('expense_id', $id)->count())->toBe(1)
        ->and(ExpensePayment::query()->where('expense_claim_id', $id)->exists())->toBeFalse();

    $this->actingAs($finance, 'sanctum')->postJson('/api/finance/expenses/'.$id.'/pay', [
        'confirm_settlement' => true,
        'paid_on' => '2026-12-18',
        'remarks' => 'Retry',
    ])->assertStatus(422);

    expect(walletBalance((int) $org['centerA']->id))->toBe('1600.00')
        ->and(CenterWalletTransaction::query()->where('expense_id', $id)->count())->toBe(1);

    $after = $this->actingAs($org['director'], 'sanctum')->getJson('/api/director/expenses/'.$id)->assertOk()->json('data');
    $settled = collect($after['timeline']['stages'])->firstWhere('key', 'payment');
    expect($settled['title'])->toBe('Center Wallet Settlement')
        ->and($settled['status_label'])->toBe('Settled')
        ->and($settled['person_name'])->toBe('Ravi Finance')
        ->and($settled['role'])->toBe('Finance Team')
        ->and($settled['remarks'])->toBe('Wallet settled')
        ->and($settled['detail'])->toContain('400.00');
});

it('records one payment for a reimbursement and refuses a second payment', function () {
    $org = seedOrg();
    $org['centerA']->update(['primary_center_manager_id' => $org['centerManager']->id]);
    $coordinator = settlementCoordinator($org);
    $id = test()->actingAs($org['userA'], 'sanctum')->post('/api/expenses', expensePayload())->assertCreated()->json('data.id');
    $this->actingAs($org['centerManager'], 'sanctum')->postJson('/api/manager/expenses/'.$id.'/approve')->assertOk();
    $this->actingAs($coordinator, 'sanctum')->postJson('/api/director/expenses/'.$id.'/approve')->assertOk();
    $this->actingAs($org['director'], 'sanctum')->postJson('/api/director/expenses/'.$id.'/approve')->assertOk();

    $finance = settlementFinance($org, 'Pay Finance');
    $shown = $this->actingAs($finance, 'sanctum')->getJson('/api/finance/expenses/'.$id)->assertOk()->json('data');
    expect($shown['settlement_action'])->toBe('pay');

    $this->actingAs($finance, 'sanctum')->postJson('/api/finance/expenses/'.$id.'/pay', [
        'amount' => 250,
        'payment_mode' => 'upi',
        'reference_number' => 'UTR-SETTLE-1',
        'paid_on' => '2026-12-18',
        'remarks' => 'Paid by finance',
    ])->assertOk()->assertJsonPath('data.payment_status', 'paid');

    $this->actingAs($finance, 'sanctum')->postJson('/api/finance/expenses/'.$id.'/pay', [
        'amount' => 250,
        'payment_mode' => 'upi',
        'reference_number' => 'UTR-SETTLE-2',
        'paid_on' => '2026-12-18',
    ])->assertStatus(422);

    expect(ExpensePayment::query()->where('expense_claim_id', $id)->count())->toBe(1)
        ->and(CenterWalletTransaction::query()->where('expense_id', $id)->count())->toBe(0);

    $paid = $this->actingAs($finance, 'sanctum')->getJson('/api/finance/expenses/'.$id)->assertOk()->json('data');
    $stage = collect($paid['timeline']['stages'])->firstWhere('key', 'payment');
    expect($stage['status_label'])->toBe('Paid')
        ->and($stage['person_name'])->toBe('Pay Finance')
        ->and($stage['detail'])->toContain('UTR-SETTLE-1');
});

it('refuses settlement when the wallet balance is insufficient and leaves the ledger unchanged', function () {
    $org = seedOrg();
    $org['centerA']->update(['primary_center_manager_id' => $org['centerManager']->id]);
    $coordinator = settlementCoordinator($org);
    fundSettlementWallet($org, '400.00', 'low-fund');
    $id = approvedWalletClaim($org, $coordinator, '250.00');
    $drain = approvedWalletClaim($org, $coordinator, '200.00');
    $finance = settlementFinance($org, 'Low Finance');
    $this->actingAs($finance, 'sanctum')->postJson('/api/finance/expenses/'.$drain.'/pay', [
        'confirm_settlement' => true,
        'paid_on' => '2026-12-18',
    ])->assertOk();
    $ledger = CenterWalletTransaction::query()->count();

    $this->actingAs($finance, 'sanctum')->postJson('/api/finance/expenses/'.$id.'/pay', [
        'confirm_settlement' => true,
        'paid_on' => '2026-12-18',
    ])->assertStatus(422);

    expect(walletBalance((int) $org['centerA']->id))->toBe('200.00')
        ->and(CenterWalletTransaction::query()->count())->toBe($ledger)
        ->and(ExpenseClaim::query()->findOrFail($id)->payment_status)->toBe(ExpensePaymentStatus::Unpaid);
});

it('links an existing wallet debit instead of posting a second debit', function () {
    $org = seedOrg();
    $org['centerA']->update(['primary_center_manager_id' => $org['centerManager']->id]);
    $coordinator = settlementCoordinator($org);
    fundSettlementWallet($org, '2000.00', 'existing-debit');
    $id = approvedWalletClaim($org, $coordinator, '200.00');
    $finance = settlementFinance($org, 'Link Finance');
    $claim = ExpenseClaim::query()->findOrFail($id);
    $transaction = app(\App\Services\Wallets\WalletService::class)->settleExpense($finance, $claim, 'Already posted', '2026-12-18');

    expect(walletBalance((int) $org['centerA']->id))->toBe('1800.00');

    $this->actingAs($finance, 'sanctum')->postJson('/api/finance/expenses/'.$id.'/pay', [
        'confirm_settlement' => true,
        'paid_on' => '2026-12-18',
        'remarks' => 'Complete settlement',
    ])->assertOk()->assertJsonPath('data.payment_status', 'settled_via_wallet');

    expect(walletBalance((int) $org['centerA']->id))->toBe('1800.00')
        ->and(CenterWalletTransaction::query()->where('expense_id', $id)->count())->toBe(1)
        ->and(ExpenseClaim::query()->findOrFail($id)->wallet_transaction_id)->toBe($transaction->id);
});

it('keeps historical director-approved wallet expenses pending until finance settles them', function () {
    $org = seedOrg();
    $org['centerA']->update(['primary_center_manager_id' => $org['centerManager']->id]);
    $coordinator = settlementCoordinator($org);
    fundSettlementWallet($org, '3000.00', 'history-fund');
    $id = approvedWalletClaim($org, $coordinator, '150.00');
    ExpenseClaim::query()->whereKey($id)->update([
        'status' => ExpenseClaimStatus::Approved,
        'payment_status' => ExpensePaymentStatus::Unpaid,
        'payment_type' => ExpensePaymentType::Wallet,
        'wallet_settlement_status' => 'pending',
        'wallet_transaction_id' => null,
        'wallet_settled_at' => null,
    ]);

    $finance = settlementFinance($org, 'History Finance');
    $this->actingAs($finance, 'sanctum')->getJson('/api/finance/expenses?status=pending')->assertOk()
        ->assertJsonFragment(['id' => $id, 'payment_status' => 'unpaid']);
    expect(ExpenseClaim::query()->findOrFail($id)->payment_status)->toBe(ExpensePaymentStatus::Unpaid)
        ->and(CenterWalletTransaction::query()->where('expense_id', $id)->count())->toBe(0);

    $timeline = app(ExpenseApprovalTimeline::class)->forClaim(ExpenseClaim::query()->findOrFail($id));
    $stage = collect($timeline['stages'])->firstWhere('key', 'payment');
    expect($stage['title'])->toBe('Center Wallet Settlement')
        ->and($stage['status_label'])->toBe('Pending');

    expect(app(ExpenseClaimService::class)->canRecordPayment($finance, ExpenseClaim::query()->findOrFail($id)))->toBeTrue();
});

it('keeps a director-rejected expense out of finance payment and shows rejected', function () {
    $org = seedOrg();
    $org['centerA']->update(['primary_center_manager_id' => $org['centerManager']->id]);
    $coordinator = settlementCoordinator($org);
    $id = (int) $this->actingAs($org['userA'], 'sanctum')
        ->post('/api/expenses', expensePayload())
        ->assertCreated()
        ->json('data.id');
    $this->actingAs($org['centerManager'], 'sanctum')->postJson('/api/manager/expenses/'.$id.'/approve')->assertOk();
    $this->actingAs($coordinator, 'sanctum')->postJson('/api/director/expenses/'.$id.'/approve')->assertOk();
    $this->actingAs($org['director'], 'sanctum')
        ->postJson('/api/director/expenses/'.$id.'/reject', ['remarks' => 'Director rejected this claim'])
        ->assertOk()
        ->assertJsonPath('data.status', 'rejected')
        ->assertJsonPath('data.status_label', 'Rejected')
        ->assertJsonPath('data.payment_status_label', 'Rejected');

    $claim = ExpenseClaim::query()->findOrFail($id);
    $finance = settlementFinance($org, 'Reject Finance');
    expect($claim->status)->toBe(ExpenseClaimStatus::Rejected)
        ->and($claim->payment_status)->toBe(ExpensePaymentStatus::Unpaid)
        ->and($claim->rejection_remarks)->toBe('Director rejected this claim')
        ->and($claim->rejected_at)->not->toBeNull()
        ->and(app(ExpenseClaimService::class)->canRecordPayment($finance, $claim))->toBeFalse();

    $this->actingAs($finance, 'sanctum')->getJson('/api/finance/expenses?status=pending')->assertOk()
        ->assertJsonMissing(['id' => $id]);
    $this->actingAs($finance, 'sanctum')->postJson('/api/finance/expenses/'.$id.'/pay', [
        'amount' => 250,
        'payment_mode' => 'cash',
        'paid_on' => '2026-12-18',
    ])->assertStatus(422);
    expect(ExpensePayment::query()->where('expense_claim_id', $id)->exists())->toBeFalse()
        ->and(CenterWalletTransaction::query()->where('expense_id', $id)->count())->toBe(0);
});

it('keeps wallet and vendor expenses in one finance expenses queue', function () {
    $org = seedOrg();
    $org['centerA']->update(['primary_center_manager_id' => $org['centerManager']->id]);
    $coordinator = settlementCoordinator($org);
    fundSettlementWallet($org, '4000.00', 'unify-fund');
    $walletId = approvedWalletClaim($org, $coordinator, '200.00');

    $vendor = Vendor::query()->create(['name' => 'Unify Vendor', 'is_active' => true]);
    $vendor->centers()->sync([(int) $org['centerA']->id]);
    $vendorId = (int) $this->actingAs($org['centerManager'], 'sanctum')
        ->post('/api/expenses', [
            'action' => 'submit',
            'center_id' => $org['centerA']->id,
            'payment_type' => ExpensePaymentType::VendorPayment->value,
            'vendor_id' => $vendor->id,
            'items' => json_encode([[
                'expense_date' => '2026-12-01',
                'type' => 'office_expenses',
                'expense_classification' => 'operating',
                'amount' => '180.00',
                'description' => 'Vendor unify expense',
            ]]),
        ])
        ->assertCreated()
        ->json('data.id');
    $this->actingAs($coordinator, 'sanctum')->postJson('/api/director/expenses/'.$vendorId.'/approve')->assertOk();
    $this->actingAs($org['director'], 'sanctum')->postJson('/api/director/expenses/'.$vendorId.'/approve')->assertOk();

    $finance = settlementFinance($org, 'Unify Finance');
    $pending = collect($this->actingAs($finance, 'sanctum')->getJson('/api/finance/expenses?status=pending')->assertOk()->json('data'));
    expect($pending->pluck('id'))->toContain($walletId)
        ->and($pending->pluck('id'))->toContain($vendorId)
        ->and($pending->firstWhere('id', $walletId)['payment_type'])->toBe('wallet')
        ->and($pending->firstWhere('id', $walletId)['settlement_action'])->toBe('settle')
        ->and($pending->firstWhere('id', $walletId)['can_pay'])->toBeTrue()
        ->and($pending->firstWhere('id', $vendorId)['payment_type'])->toBe('vendor_payment')
        ->and($pending->firstWhere('id', $vendorId)['settlement_action'])->toBe('pay')
        ->and($pending->firstWhere('id', $vendorId)['can_pay'])->toBeTrue();

    $this->flushSession();
    $this->app['auth']->forgetGuards();
    $this->app['auth']->shouldUse('web');
    Livewire::actingAs($finance)
        ->test(ListExpenseClaims::class)
        ->assertSee('Pending Settlement')
        ->assertSee('Settled/Paid')
        ->assertSee('Payment Type')
        ->assertSee('Center Wallet / Petty Cash')
        ->assertSee('Vendor Payment');
    Livewire::actingAs($finance)
        ->test(ViewExpenseClaim::class, ['record' => $walletId])
        ->assertSee('Payment Type')
        ->assertSee('Mark as Settled')
        ->assertDontSee('Mark as Paid');
    Livewire::actingAs($finance)
        ->test(ViewExpenseClaim::class, ['record' => $vendorId])
        ->assertSee('Payment Type')
        ->assertSee('Mark as Paid')
        ->assertDontSee('Mark as Settled');

    $this->actingAs($finance, 'sanctum')->postJson('/api/finance/expenses/'.$walletId.'/pay', [
        'confirm_settlement' => true,
        'paid_on' => '2026-12-18',
        'remarks' => 'Wallet settled',
    ])->assertOk()->assertJsonPath('data.payment_status', 'settled_via_wallet');
    $this->actingAs($finance, 'sanctum')->postJson('/api/finance/expenses/'.$vendorId.'/pay', [
        'amount' => 180,
        'payment_mode' => 'upi',
        'reference_number' => 'UTR-UNIFY-1',
        'paid_on' => '2026-12-18',
    ])->assertOk()->assertJsonPath('data.payment_status', 'paid');

    $paid = collect($this->actingAs($finance, 'sanctum')->getJson('/api/finance/expenses?status=paid')->assertOk()->json('data'))->pluck('id');
    $history = collect($this->actingAs($finance, 'sanctum')->getJson('/api/finance/expenses?status=history')->assertOk()->json('data'))->pluck('id');
    expect($paid)->toContain($walletId)
        ->and($paid)->toContain($vendorId)
        ->and($history)->toContain($walletId)
        ->and($history)->toContain($vendorId)
        ->and(CenterWalletTransaction::query()->where('expense_id', $walletId)->count())->toBe(1)
        ->and(ExpensePayment::query()->where('expense_claim_id', $vendorId)->count())->toBe(1)
        ->and(ExpensePayment::query()->where('expense_claim_id', $walletId)->exists())->toBeFalse();
});
