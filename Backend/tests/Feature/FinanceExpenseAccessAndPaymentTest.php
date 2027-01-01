<?php

use App\Enums\ExpenseClaimStatus;
use App\Enums\ExpensePaymentStatus;
use App\Enums\UserRole;
use App\Filament\Resources\ExpenseClaims\ExpenseClaimResource;
use App\Filament\Resources\ExpenseClaims\Pages\ListExpenseClaims;
use App\Filament\Resources\ExpenseClaims\Pages\ViewExpenseClaim;
use App\Models\CenterWalletTransaction;
use App\Models\EmployeeBankDetail;
use App\Models\ExpenseApproval;
use App\Models\ExpenseClaim;
use App\Models\ExpensePayment;
use App\Models\User;
use App\Models\Vendor;
use App\Services\Expenses\ExpenseClaimService;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;

function financeAccessUser(array $org, string $login, ?int $centerId = null): User
{
    $user = User::query()->create([
        'name' => $login,
        'email' => $login.'@test.local',
        'login_id' => $login,
        'password' => Hash::make('Finance@123'),
        'role' => UserRole::FinanceTeam->value,
        'is_active' => true,
        'must_change_password' => false,
    ]);
    $user->financeCenters()->attach($centerId ?? $org['centerA']->id);

    return $user;
}

function financeAccessCoordinator(array $org): User
{
    $coordinator = User::query()->create([
        'name' => 'Access Coordinator',
        'email' => 'access-coord@test.local',
        'login_id' => 'access-coord',
        'password' => Hash::make('Coordinator@123'),
        'role' => UserRole::CenterCoordinator->value,
        'is_active' => true,
    ]);
    $coordinator->coordinatedCenters()->attach($org['centerA']->id);

    return $coordinator;
}

function financeAccessPendingClaim(array $org, User $coordinator): int
{
    $id = (int) test()->actingAs($org['userA'], 'sanctum')->post('/api/expenses', expensePayload())->assertCreated()->json('data.id');
    test()->actingAs($org['centerManager'], 'sanctum')->postJson('/api/manager/expenses/'.$id.'/approve')->assertOk();
    test()->actingAs($coordinator, 'sanctum')->postJson('/api/director/expenses/'.$id.'/approve')->assertOk();
    test()->actingAs($org['director'], 'sanctum')->postJson('/api/director/expenses/'.$id.'/approve')->assertOk();

    return $id;
}

it('lets assigned finance open pending payment details and blocks other centers', function () {
    $org = seedOrg();
    $org['centerA']->update(['primary_center_manager_id' => $org['centerManager']->id]);
    $coordinator = financeAccessCoordinator($org);
    $id = financeAccessPendingClaim($org, $coordinator);
    $finance = financeAccessUser($org, 'access-finance');
    $outsider = financeAccessUser($org, 'access-outsider', (int) $org['centerB']->id);
    $claim = ExpenseClaim::query()->findOrFail($id);

    $vendor = Vendor::query()->create([
        'name' => 'Access Vendor',
        'bank_account_holder' => 'Access Vendor',
        'bank_name' => 'State Bank',
        'bank_account_number' => '12345678901',
        'bank_ifsc' => 'SBIN0001234',
        'is_active' => true,
        'created_by_user_id' => $org['admin']->id,
    ]);
    $claim->update(['vendor_id' => $vendor->id]);
    EmployeeBankDetail::query()->create([
        'employee_id' => $org['empA']->id,
        'account_holder_name' => 'Emp A',
        'bank_name' => 'HDFC Bank',
        'account_number' => '9988776655',
        'ifsc_code' => 'HDFC0001111',
        'branch_name' => 'Pune',
        'account_type' => 'savings',
        'is_current' => true,
    ]);

    expect(collect($this->actingAs($finance, 'sanctum')->getJson('/api/finance/expenses?status=pending')->assertOk()->json('data'))->pluck('id'))
        ->toContain($id);

    $details = $this->actingAs($finance, 'sanctum')
        ->getJson('/api/finance/expenses/'.$id)
        ->assertOk()
        ->json('data');

    expect($details['can_pay'])->toBeTrue()
        ->and($details['vendor_name'])->toBe('Access Vendor')
        ->and($details['vendor_bank']['account_number'] ?? null)->toBe('12345678901')
        ->and($details['vendor_bank']['ifsc'] ?? null)->toBe('SBIN0001234')
        ->and($details['employee_bank']['account_number'] ?? null)->toBe('9988776655')
        ->and($details['items'][0]['amount'] ?? null)->not->toBeEmpty()
        ->and($details['items'][0]['description'] ?? null)->not->toBeEmpty()
        ->and($details['approvals'])->not->toBeEmpty()
        ->and($details['payment_status'])->toBe('unpaid');

    $this->actingAs($outsider, 'sanctum')
        ->getJson('/api/finance/expenses/'.$id)
        ->assertForbidden()
        ->assertJsonPath('message', 'You cannot view this expense.');

    $this->actingAs($finance, 'web');
    Livewire::test(ViewExpenseClaim::class, ['record' => $id])
        ->assertOk()
        ->assertSee('Access Vendor')
        ->assertSee('12345678901')
        ->assertSee('Complete Payment')
        ->assertDontSee('Send Reminder');
    Livewire::test(ListExpenseClaims::class)
        ->set('activeTab', 'pending_payment')
        ->assertCanSeeTableRecords([$claim->fresh()])
        ->assertTableActionVisible('pay', $claim->fresh());

    $this->actingAs($outsider, 'web')
        ->get(ExpenseClaimResource::getUrl('view', ['record' => $id]))
        ->assertNotFound();
});

it('lets the assigned finance account pay a director-approved claim even when that finance account is linked to the approving director', function () {
    $org = seedOrg();
    $org['centerA']->update(['primary_center_manager_id' => $org['centerManager']->id]);
    $coordinator = financeAccessCoordinator($org);
    $id = financeAccessPendingClaim($org, $coordinator);
    $finance = financeAccessUser($org, 'linked-finance');
    $org['director']->update([
        'allow_multiple_accounts' => true,
        'authorized_finance_user_id' => $finance->id,
    ]);

    $service = app(ExpenseClaimService::class);
    $claim = ExpenseClaim::query()->findOrFail($id);
    expect($service->canRecordPayment($finance, $claim))->toBeTrue();

    expect(collect($this->actingAs($finance, 'sanctum')->getJson('/api/finance/expenses?status=pending')->assertOk()->json('data'))->pluck('id'))
        ->toContain($id);
    $this->actingAs($finance, 'sanctum')
        ->getJson('/api/finance/expenses/'.$id)
        ->assertOk()
        ->assertJsonPath('data.can_pay', true)
        ->assertJsonPath('data.reminder.can_send', false);

    $this->actingAs($finance, 'web');
    Livewire::test(ViewExpenseClaim::class, ['record' => $id])
        ->assertSee('Complete Payment')
        ->assertDontSee('Send Reminder');
});

it('lets finance view a pending payment that still needs remaining director approval', function () {
    $org = seedOrg();
    $org['centerA']->update(['primary_center_manager_id' => $org['centerManager']->id]);
    $second = User::query()->create([
        'name' => 'Second Director',
        'email' => 'second-director@test.local',
        'login_id' => 'second-director',
        'password' => Hash::make('Director@123'),
        'role' => UserRole::Director->value,
        'is_active' => true,
    ]);
    $second->directedCenters()->attach($org['centerA']->id);
    $finance = financeAccessUser($org, 'partial-director-finance');

    $claim = ExpenseClaim::query()->create([
        'employee_id' => $org['empA']->id,
        'center_id' => $org['centerA']->id,
        'scheme_id' => $org['centerA']->scheme_id,
        'created_by_user_id' => $org['userA']->id,
        'claim_number' => 'EXP-FIN-PARTIAL-DIR',
        'status' => ExpenseClaimStatus::Approved,
        'payment_status' => ExpensePaymentStatus::Unpaid,
        'current_level' => 3,
        'total_amount' => '250.00',
        'submitted_at' => now(),
        'final_approved_at' => now(),
        'required_director_user_ids' => [$org['director']->id, $second->id],
    ]);
    ExpenseApproval::query()->create([
        'expense_claim_id' => $claim->id,
        'level' => 3,
        'action' => 'approved',
        'user_id' => $org['director']->id,
        'approver_name' => 'Director',
        'role' => 'Director',
    ]);
    $claim->items()->create([
        'expense_date' => '2026-12-16',
        'type' => 'food',
        'amount' => 250,
        'description' => 'Partial director meal',
    ]);

    expect(collect($this->actingAs($finance, 'sanctum')->getJson('/api/finance/expenses?status=pending')->assertOk()->json('data'))->pluck('id'))
        ->toContain($claim->id);
    $this->actingAs($finance, 'sanctum')
        ->getJson('/api/finance/expenses/'.$claim->id)
        ->assertOk()
        ->assertJsonPath('data.can_pay', false);
    $this->actingAs($finance, 'sanctum')
        ->postJson('/api/finance/expenses/'.$claim->id.'/pay', [
            'completion_method' => 'vendor_payment',
            'amount' => 250,
            'payment_mode' => 'cash',
            'paid_on' => '2026-12-18',
        ])
        ->assertStatus(422);
});

it('completes cash payment without utr, moves the claim to paid, and blocks duplicates', function () {
    $org = seedOrg();
    $org['centerA']->update(['primary_center_manager_id' => $org['centerManager']->id]);
    $coordinator = financeAccessCoordinator($org);
    $id = financeAccessPendingClaim($org, $coordinator);
    $finance = financeAccessUser($org, 'cash-finance');
    $claim = ExpenseClaim::query()->findOrFail($id);
    $ledger = CenterWalletTransaction::query()->count();

    $this->actingAs($finance, 'sanctum')
        ->postJson('/api/finance/expenses/'.$id.'/pay', [
            'completion_method' => 'vendor_payment',
            'amount' => (float) $claim->total_amount,
            'payment_mode' => 'upi',
            'paid_on' => '2026-12-18',
        ])
        ->assertStatus(422);

    $this->actingAs($finance, 'web');
    Livewire::test(ListExpenseClaims::class)
        ->set('activeTab', 'pending_payment')
        ->callTableAction('pay', $claim, [
            'completion_method' => 'vendor_payment',
            'amount' => (string) $claim->total_amount,
            'payment_mode' => 'cash',
            'paid_on' => '2026-12-18',
            'confirm_settlement' => true,
        ])
        ->assertHasNoActionErrors();

    $paid = ExpenseClaim::query()->findOrFail($id);
    expect($paid->payment_status)->toBe(ExpensePaymentStatus::Paid)
        ->and(ExpensePayment::query()->where('expense_claim_id', $id)->count())->toBe(1)
        ->and(ExpensePayment::query()->where('expense_claim_id', $id)->value('reference_number'))->toBeNull()
        ->and(CenterWalletTransaction::query()->count())->toBe($ledger);

    expect(collect($this->actingAs($finance, 'sanctum')->getJson('/api/finance/expenses?status=pending')->assertOk()->json('data'))->pluck('id'))
        ->not->toContain($id)
        ->and(collect($this->actingAs($finance, 'sanctum')->getJson('/api/finance/expenses?status=paid')->assertOk()->json('data'))->pluck('id'))
        ->toContain($id);

    $this->actingAs($finance, 'sanctum')
        ->postJson('/api/finance/expenses/'.$id.'/pay', [
            'completion_method' => 'vendor_payment',
            'amount' => (float) $claim->total_amount,
            'payment_mode' => 'cash',
            'paid_on' => '2026-12-18',
        ])
        ->assertStatus(422);
    expect(ExpensePayment::query()->where('expense_claim_id', $id)->count())->toBe(1)
        ->and(CenterWalletTransaction::query()->count())->toBe($ledger);

    $this->actingAs($finance, 'sanctum')
        ->getJson('/api/finance/expenses/'.$id)
        ->assertOk()
        ->assertJsonPath('data.payment_status', 'paid')
        ->assertJsonPath('data.payment.payment_mode', 'cash');
});

it('settles a wallet expense once and writes a single ledger debit', function () {
    $org = seedOrg();
    $org['centerA']->update(['primary_center_manager_id' => $org['centerManager']->id]);
    $coordinator = financeAccessCoordinator($org);
    $id = (int) $this->actingAs($org['userA'], 'sanctum')->post('/api/expenses', expensePayload())->assertCreated()->json('data.id');
    ExpenseClaim::query()->whereKey($id)->update(['payment_type' => 'wallet']);
    $this->actingAs($org['centerManager'], 'sanctum')->postJson('/api/manager/expenses/'.$id.'/approve', ['confirm_wallet_payment' => true])->assertOk();
    $this->actingAs($coordinator, 'sanctum')->postJson('/api/director/expenses/'.$id.'/approve')->assertOk();
    $this->actingAs($org['director'], 'sanctum')->postJson('/api/director/expenses/'.$id.'/approve')->assertOk();
    $finance = financeAccessUser($org, 'wallet-finance');

    $this->actingAs($org['admin'], 'sanctum')->postJson('/api/wallets/fund-transfers', [
        'center_id' => $org['centerA']->id,
        'amount' => '1000.00',
        'payment_date' => '2026-12-10',
        'payment_mode' => 'bank_transfer',
        'payment_reference' => 'UTR-FIN-ACCESS-WALLET',
        'idempotency_key' => 'finance-access-wallet-fund',
    ])->assertCreated();

    $this->actingAs($finance, 'sanctum')
        ->getJson('/api/finance/expenses/'.$id)
        ->assertOk()
        ->assertJsonPath('data.can_pay', true);

    $this->actingAs($finance, 'sanctum')
        ->postJson('/api/finance/expenses/'.$id.'/pay', [
            'completion_method' => 'wallet',
            'confirm_settlement' => true,
            'paid_on' => '2026-12-18',
        ])
        ->assertOk()
        ->assertJsonPath('data.payment_status', 'settled_via_wallet');

    expect(CenterWalletTransaction::query()->where('expense_id', $id)->count())->toBe(1);

    $this->actingAs($finance, 'sanctum')
        ->postJson('/api/finance/expenses/'.$id.'/pay', [
            'completion_method' => 'wallet',
            'confirm_settlement' => true,
            'paid_on' => '2026-12-18',
        ])
        ->assertStatus(422);
    expect(CenterWalletTransaction::query()->where('expense_id', $id)->count())->toBe(1)
        ->and(ExpenseClaim::query()->findOrFail($id)->payment_status)->toBe(ExpensePaymentStatus::SettledViaWallet);
});
