<?php

use App\Enums\ExpenseClaimStatus;
use App\Enums\ExpensePaymentStatus;
use App\Enums\UserRole;
use App\Filament\Resources\ExpenseClaims\Pages\ListExpenseClaims;
use App\Filament\Resources\ExpenseClaims\Pages\ViewExpenseClaim;
use App\Models\AppNotification;
use App\Models\CenterWalletTransaction;
use App\Models\ExpenseApproval;
use App\Models\ExpenseClaim;
use App\Models\ExpensePayment;
use App\Models\User;
use App\Services\Expenses\ExpenseClaimService;
use App\Services\Expenses\ExpenseInterestCalculator;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;

function financeRejectCoordinator(array $org): User
{
    $coordinator = User::query()->create([
        'name' => 'Reject Finance Coordinator',
        'email' => 'finance-reject-coord@test.local',
        'login_id' => 'financerejectcoord',
        'password' => Hash::make('Coordinator@123'),
        'role' => UserRole::CenterCoordinator->value,
        'is_active' => true,
    ]);
    $coordinator->coordinatedCenters()->attach($org['centerA']->id);

    return $coordinator;
}

function financeRejectUser(array $org, string $name = 'Reject Finance', ?int $centerId = null): User
{
    $user = User::query()->create([
        'name' => $name,
        'email' => strtolower(str_replace(' ', '.', $name)).uniqid().'@test.local',
        'login_id' => strtolower(str_replace(' ', '', $name)).uniqid(),
        'password' => Hash::make('Finance@123'),
        'role' => UserRole::FinanceTeam->value,
        'is_active' => true,
        'must_change_password' => false,
    ]);
    $user->financeCenters()->attach($centerId ?? $org['centerA']->id);

    return $user;
}

function financeRejectPendingClaim(array $org, User $coordinator, string $paymentType = 'reimbursement'): int
{
    $id = (int) test()->actingAs($org['userA'], 'sanctum')->post('/api/expenses', expensePayload())->assertCreated()->json('data.id');
    if ($paymentType === 'wallet') {
        ExpenseClaim::query()->whereKey($id)->update(['payment_type' => 'wallet']);
    }
    test()->actingAs($org['centerManager'], 'sanctum')->postJson('/api/manager/expenses/'.$id.'/approve')->assertOk();
    test()->actingAs($coordinator, 'sanctum')->postJson('/api/director/expenses/'.$id.'/approve')->assertOk();
    test()->actingAs($org['director'], 'sanctum')->postJson('/api/director/expenses/'.$id.'/approve')->assertOk()
        ->assertJsonPath('data.status', 'approved')
        ->assertJsonPath('data.payment_status', 'unpaid');

    return $id;
}

it('lets finance reject an existing director-approved pending payment with a mandatory reason', function () {
    $org = seedOrg();
    $org['centerA']->update(['primary_center_manager_id' => $org['centerManager']->id]);
    $coordinator = financeRejectCoordinator($org);
    $id = financeRejectPendingClaim($org, $coordinator);
    $finance = financeRejectUser($org, 'Pending Reject Finance');
    $approvalsBefore = ExpenseApproval::query()->where('expense_claim_id', $id)->where('action', 'approved')->count();

    $this->actingAs($finance, 'sanctum')
        ->postJson('/api/finance/expenses/'.$id.'/reject', [])
        ->assertStatus(422);

    $this->actingAs($finance, 'sanctum')
        ->getJson('/api/finance/expenses/'.$id)
        ->assertOk()
        ->assertJsonPath('data.can_pay', true)
        ->assertJsonPath('data.can_reject_payment', true);

    $this->actingAs($finance, 'sanctum')
        ->postJson('/api/finance/expenses/'.$id.'/reject', ['remarks' => 'Invoice does not match the approved amount'])
        ->assertOk()
        ->assertJsonPath('data.status', 'rejected')
        ->assertJsonPath('data.status_label', 'Rejected by Finance')
        ->assertJsonPath('data.payment_status', 'unpaid')
        ->assertJsonPath('data.can_pay', false)
        ->assertJsonPath('data.can_reject_payment', false);

    $claim = ExpenseClaim::query()->findOrFail($id);
    expect($claim->status)->toBe(ExpenseClaimStatus::Rejected)
        ->and($claim->payment_status)->toBe(ExpensePaymentStatus::Unpaid)
        ->and($claim->rejection_remarks)->toBe('Invoice does not match the approved amount')
        ->and(ExpensePayment::query()->where('expense_claim_id', $id)->count())->toBe(0)
        ->and(CenterWalletTransaction::query()->where('expense_id', $id)->count())->toBe(0)
        ->and(ExpenseApproval::query()->where('expense_claim_id', $id)->where('action', 'approved')->count())->toBe($approvalsBefore)
        ->and(ExpenseApproval::query()->where('expense_claim_id', $id)->where('level', 5)->where('action', 'rejected')->value('approver_name'))->toBe('Pending Reject Finance');

    expect(collect($this->actingAs($finance, 'sanctum')->getJson('/api/finance/expenses?status=pending')->assertOk()->json('data'))->pluck('id'))
        ->not->toContain($id)
        ->and(collect($this->actingAs($finance, 'sanctum')->getJson('/api/finance/expenses?status=rejected')->assertOk()->json('data'))->pluck('id'))
        ->toContain($id)
        ->and($this->actingAs($finance, 'sanctum')->getJson('/api/finance/expenses?status=pending')->json('counts.pending'))->toBe(0)
        ->and($this->actingAs($finance, 'sanctum')->getJson('/api/finance/expenses?status=rejected')->json('counts.rejected'))->toBe(1);
});

it('shows the finance rejection timeline to every authorized expense user', function () {
    $org = seedOrg();
    $org['centerA']->update(['primary_center_manager_id' => $org['centerManager']->id]);
    $coordinator = financeRejectCoordinator($org);
    $id = financeRejectPendingClaim($org, $coordinator);
    $finance = financeRejectUser($org, 'Timeline Reject Finance');

    $this->actingAs($finance, 'sanctum')
        ->postJson('/api/finance/expenses/'.$id.'/reject', ['remarks' => 'Duplicate vendor bill'])
        ->assertOk();

    $employee = $this->actingAs($org['userA'], 'sanctum')->getJson('/api/expenses/'.$id)->assertOk()->json('data');
    $stage = collect($employee['timeline']['stages'])->firstWhere('key', 'finance_rejection');
    expect($employee['status_label'])->toBe('Rejected by Finance')
        ->and($stage['title'])->toBe('Rejected by Finance')
        ->and($stage['person_name'])->toBe('Timeline Reject Finance')
        ->and($stage['remarks'])->toBe('Duplicate vendor bill')
        ->and($stage['status_label'])->toBe('Rejected')
        ->and($stage['color'])->toBe('red')
        ->and($stage['date'])->not->toBeEmpty()
        ->and($stage['time'])->not->toBeEmpty()
        ->and(collect($employee['timeline']['stages'])->firstWhere('key', 'center_manager')['status_label'])->toBe('Approved')
        ->and(collect($employee['timeline']['stages'])->firstWhere('key', 'center_coordinator')['status_label'])->toBe('Approved')
        ->and(collect($employee['timeline']['stages'])->firstWhere('key', 'director')['status_label'])->toBe('Approved');

    expect($this->actingAs($org['centerManager'], 'sanctum')->getJson('/api/manager/expenses/'.$id)->assertOk()->json('data.timeline'))->toEqual($employee['timeline'])
        ->and($this->actingAs($coordinator, 'sanctum')->getJson('/api/director/expenses/'.$id)->assertOk()->json('data.timeline'))->toEqual($employee['timeline'])
        ->and($this->actingAs($org['director'], 'sanctum')->getJson('/api/director/expenses/'.$id)->assertOk()->json('data.timeline'))->toEqual($employee['timeline'])
        ->and($this->actingAs($finance, 'sanctum')->getJson('/api/finance/expenses/'.$id)->assertOk()->json('data.timeline'))->toEqual($employee['timeline'])
        ->and($this->actingAs($org['admin'], 'sanctum')->getJson('/api/director/expenses/'.$id)->assertOk()->json('data.timeline'))->toEqual($employee['timeline']);
});

it('notifies the creator manager coordinator and directors after finance rejection', function () {
    $org = seedOrg();
    $org['centerA']->update(['primary_center_manager_id' => $org['centerManager']->id]);
    $coordinator = financeRejectCoordinator($org);
    $id = financeRejectPendingClaim($org, $coordinator);
    $finance = financeRejectUser($org, 'Notify Reject Finance');

    $this->actingAs($finance, 'sanctum')
        ->postJson('/api/finance/expenses/'.$id.'/reject', ['remarks' => 'Missing receipt'])
        ->assertOk();

    foreach ([$org['userA'], $org['centerManager'], $coordinator, $org['director']] as $recipient) {
        expect(AppNotification::query()->where('user_id', $recipient->id)->where('type', 'expense_rejected_by_finance')->exists())->toBeTrue();
    }
});

it('blocks unauthorized finance rejection and already paid expenses', function () {
    $org = seedOrg();
    $org['centerA']->update(['primary_center_manager_id' => $org['centerManager']->id]);
    $coordinator = financeRejectCoordinator($org);
    $id = financeRejectPendingClaim($org, $coordinator);
    $finance = financeRejectUser($org, 'Auth Reject Finance');
    $otherFinance = financeRejectUser($org, 'Other Center Finance', (int) $org['centerB']->id);

    $this->actingAs($org['centerManager'], 'sanctum')
        ->postJson('/api/manager/expenses/'.$id.'/reject', ['remarks' => 'Too late'])
        ->assertForbidden();
    $this->actingAs($org['director'], 'sanctum')
        ->postJson('/api/director/expenses/'.$id.'/reject', ['remarks' => 'Too late'])
        ->assertForbidden();
    $this->actingAs($otherFinance, 'sanctum')
        ->postJson('/api/finance/expenses/'.$id.'/reject', ['remarks' => 'Wrong center'])
        ->assertForbidden();

    $this->actingAs($finance, 'sanctum')->postJson('/api/finance/expenses/'.$id.'/pay', [
        'completion_method' => 'vendor_payment',
        'amount' => 250,
        'payment_mode' => 'cash',
        'paid_on' => '2026-12-18',
    ])->assertOk();

    $this->actingAs($finance, 'sanctum')
        ->postJson('/api/finance/expenses/'.$id.'/reject', ['remarks' => 'Already paid'])
        ->assertStatus(422);

    expect(ExpenseClaim::query()->findOrFail($id)->payment_status)->toBe(ExpensePaymentStatus::Paid)
        ->and(ExpenseClaim::query()->findOrFail($id)->status)->not->toBe(ExpenseClaimStatus::Rejected);
});

it('prevents payment after finance rejection and keeps wallet and interest unchanged', function () {
    $org = seedOrg();
    $org['centerA']->update(['primary_center_manager_id' => $org['centerManager']->id]);
    $coordinator = financeRejectCoordinator($org);
    $id = (int) test()->actingAs($org['userA'], 'sanctum')->post('/api/expenses', expensePayload())->assertCreated()->json('data.id');
    ExpenseClaim::query()->whereKey($id)->update(['payment_type' => 'wallet']);
    test()->actingAs($org['centerManager'], 'sanctum')->postJson('/api/manager/expenses/'.$id.'/approve', ['confirm_wallet_payment' => true])->assertOk();
    test()->actingAs($coordinator, 'sanctum')->postJson('/api/director/expenses/'.$id.'/approve')->assertOk();
    test()->actingAs($org['director'], 'sanctum')->postJson('/api/director/expenses/'.$id.'/approve')->assertOk();
    $finance = financeRejectUser($org, 'Wallet Reject Finance');
    $ledger = CenterWalletTransaction::query()->count();

    $this->actingAs($org['admin'], 'sanctum')->postJson('/api/wallets/fund-transfers', [
        'center_id' => $org['centerA']->id,
        'amount' => '1000.00',
        'payment_date' => '2026-12-10',
        'payment_mode' => 'bank_transfer',
        'payment_reference' => 'UTR-FIN-REJECT',
        'idempotency_key' => 'finance-reject-fund',
    ])->assertCreated();
    $funded = CenterWalletTransaction::query()->count();

    $this->actingAs($finance, 'sanctum')
        ->postJson('/api/finance/expenses/'.$id.'/reject', ['remarks' => 'Do not settle this'])
        ->assertOk();

    $this->actingAs($finance, 'sanctum')->postJson('/api/finance/expenses/'.$id.'/pay', [
        'completion_method' => 'wallet',
        'confirm_settlement' => true,
        'paid_on' => '2026-12-18',
    ])->assertStatus(422);

    $claim = ExpenseClaim::query()->findOrFail($id);
    $statement = app(ExpenseInterestCalculator::class)->statement($claim);
    expect($claim->status)->toBe(ExpenseClaimStatus::Rejected)
        ->and(ExpensePayment::query()->where('expense_claim_id', $id)->count())->toBe(0)
        ->and(CenterWalletTransaction::query()->count())->toBe($funded)
        ->and(CenterWalletTransaction::query()->where('expense_id', $id)->count())->toBe(0)
        ->and(app(ExpenseInterestCalculator::class)->isPaid($claim))->toBeFalse()
        ->and($statement['accrued_interest'] ?? '0.00')->toBe('0.00')
        ->and($ledger)->toBeLessThan($funded);
});

it('lets admin reject a pending payment from the web panel and keeps the claim closed', function () {
    $org = seedOrg();
    $org['centerA']->update(['primary_center_manager_id' => $org['centerManager']->id]);
    $coordinator = financeRejectCoordinator($org);
    $id = financeRejectPendingClaim($org, $coordinator);
    $finance = financeRejectUser($org, 'Web Reject Finance');

    $this->actingAs($finance, 'web');
    Livewire::test(ViewExpenseClaim::class, ['record' => $id])
        ->assertSee('Complete Payment')
        ->assertSee('Reject')
        ->callAction('rejectPayment', ['remarks' => 'Web finance rejection'])
        ->assertHasNoActionErrors();

    $claim = ExpenseClaim::query()->findOrFail($id);
    expect($claim->status)->toBe(ExpenseClaimStatus::Rejected)
        ->and($claim->displayStatus())->toBe('Rejected by Finance')
        ->and(app(ExpenseClaimService::class)->claimIsEditable($claim))->toBeFalse();

    Livewire::actingAs($finance)
        ->test(ListExpenseClaims::class)
        ->assertSee('Rejected')
        ->set('activeTab', 'rejected')
        ->assertCanSeeTableRecords([$claim])
        ->assertSee('Rejected by Finance');

    $this->actingAs($org['userA'], 'sanctum')
        ->postJson('/api/expenses/'.$id.'/submit')
        ->assertStatus(422);
});

it('prevents payment and rejection from both succeeding on the same pending expense', function () {
    $org = seedOrg();
    $org['centerA']->update(['primary_center_manager_id' => $org['centerManager']->id]);
    $coordinator = financeRejectCoordinator($org);
    $rejectFirst = financeRejectPendingClaim($org, $coordinator);
    $payFirst = financeRejectPendingClaim($org, $coordinator);
    $finance = financeRejectUser($org, 'Race Reject Finance');

    $this->actingAs($finance, 'sanctum')
        ->postJson('/api/finance/expenses/'.$rejectFirst.'/reject', ['remarks' => 'Stop this payment'])
        ->assertOk();
    $this->actingAs($finance, 'sanctum')->postJson('/api/finance/expenses/'.$rejectFirst.'/pay', [
        'completion_method' => 'vendor_payment',
        'amount' => 250,
        'payment_mode' => 'cash',
        'paid_on' => '2026-12-18',
    ])->assertStatus(422);

    $this->actingAs($finance, 'sanctum')->postJson('/api/finance/expenses/'.$payFirst.'/pay', [
        'completion_method' => 'vendor_payment',
        'amount' => 250,
        'payment_mode' => 'cash',
        'paid_on' => '2026-12-18',
    ])->assertOk();
    $this->actingAs($finance, 'sanctum')
        ->postJson('/api/finance/expenses/'.$payFirst.'/reject', ['remarks' => 'Too late to reject'])
        ->assertStatus(422);

    expect(ExpenseClaim::query()->findOrFail($rejectFirst)->status)->toBe(ExpenseClaimStatus::Rejected)
        ->and(ExpensePayment::query()->where('expense_claim_id', $rejectFirst)->count())->toBe(0)
        ->and(ExpenseClaim::query()->findOrFail($payFirst)->payment_status)->toBe(ExpensePaymentStatus::Paid)
        ->and(ExpenseClaim::query()->findOrFail($payFirst)->status)->not->toBe(ExpenseClaimStatus::Rejected);
});
