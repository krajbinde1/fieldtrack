<?php

use App\Enums\ExpenseClaimStatus;
use App\Enums\ExpensePaymentStatus;
use App\Filament\Resources\ExpenseClaims\Pages\ListExpenseClaims;
use App\Filament\Resources\ExpenseClaims\Pages\ViewExpenseClaim;
use App\Models\CenterWalletTransaction;
use App\Models\ExpenseClaim;
use App\Models\ExpensePayment;
use App\Services\Expenses\ExpenseClaimService;
use Livewire\Livewire;

it('hides payment actions and refreshes the details after a vendor payment', function () {
    $org = seedOrg();
    $org['centerA']->update(['primary_center_manager_id' => $org['centerManager']->id]);
    $coordinator = financeRejectCoordinator($org);
    $id = financeRejectPendingClaim($org, $coordinator);
    $finance = financeRejectUser($org, 'Refresh Vendor Finance');
    $claim = ExpenseClaim::query()->findOrFail($id);
    $pendingBefore = app(ExpenseClaimService::class)->pendingCountFor($finance);

    $this->actingAs($finance, 'web');
    $component = Livewire::test(ViewExpenseClaim::class, ['record' => $id])
        ->assertActionVisible('pay')
        ->assertActionVisible('rejectPayment')
        ->assertSee('Approved – Pending Payment')
        ->callAction('pay', [
            'completion_method' => 'vendor_payment',
            'amount' => (string) $claim->total_amount,
            'payment_mode' => 'cash',
            'paid_on' => '2026-12-18',
            'confirm_settlement' => true,
        ])
        ->assertHasNoActionErrors()
        ->assertActionHidden('pay')
        ->assertActionHidden('rejectPayment')
        ->assertSee('Paid')
        ->assertSee('Direct Paid to Vendor')
        ->assertDontSee('Accrued interest')
        ->assertDontSee('Interest status')
        ->assertSee('Payment Details')
        ->assertDispatched('refresh-sidebar');

    expect(ExpenseClaim::query()->findOrFail($id)->payment_status)->toBe(ExpensePaymentStatus::Paid)
        ->and(ExpensePayment::query()->where('expense_claim_id', $id)->count())->toBe(1)
        ->and(app(ExpenseClaimService::class)->pendingCountFor($finance))->toBe($pendingBefore - 1);

    $this->actingAs($finance, 'sanctum')->postJson('/api/finance/expenses/'.$id.'/pay', [
        'completion_method' => 'vendor_payment',
        'amount' => (float) $claim->total_amount,
        'payment_mode' => 'cash',
        'paid_on' => '2026-12-18',
    ])->assertStatus(422);
    $this->actingAs($finance, 'sanctum')
        ->postJson('/api/finance/expenses/'.$id.'/reject', ['remarks' => 'Too late'])
        ->assertStatus(422);
    expect(ExpensePayment::query()->where('expense_claim_id', $id)->count())->toBe(1)
        ->and(ExpenseClaim::query()->findOrFail($id)->status)->not->toBe(ExpenseClaimStatus::Rejected);

    Livewire::actingAs($finance)
        ->test(ListExpenseClaims::class)
        ->set('activeTab', 'pending_payment')
        ->assertCanNotSeeTableRecords([$claim->fresh()])
        ->set('activeTab', 'paid')
        ->assertCanSeeTableRecords([$claim->fresh()])
        ->assertSee('Direct Paid to Vendor')
        ->assertDontSee('Pending With');
});

it('hides payment actions and refreshes the wallet after settlement', function () {
    $org = seedOrg();
    $org['centerA']->update(['primary_center_manager_id' => $org['centerManager']->id]);
    $coordinator = financeRejectCoordinator($org);
    $id = (int) test()->actingAs($org['userA'], 'sanctum')->post('/api/expenses', expensePayload())->assertCreated()->json('data.id');
    ExpenseClaim::query()->whereKey($id)->update(['payment_type' => 'wallet']);
    test()->actingAs($org['centerManager'], 'sanctum')->postJson('/api/manager/expenses/'.$id.'/approve', ['confirm_wallet_payment' => true])->assertOk();
    test()->actingAs($coordinator, 'sanctum')->postJson('/api/director/expenses/'.$id.'/approve')->assertOk();
    test()->actingAs($org['director'], 'sanctum')->postJson('/api/director/expenses/'.$id.'/approve')->assertOk();
    $finance = financeRejectUser($org, 'Refresh Wallet Finance');

    $this->actingAs($org['admin'], 'sanctum')->postJson('/api/wallets/fund-transfers', [
        'center_id' => $org['centerA']->id,
        'amount' => '1000.00',
        'payment_date' => '2026-12-10',
        'payment_mode' => 'bank_transfer',
        'payment_reference' => 'UTR-REFRESH-WALLET',
        'idempotency_key' => 'refresh-wallet-fund',
    ])->assertCreated();
    $funded = CenterWalletTransaction::query()->count();

    $this->actingAs($finance, 'web');
    Livewire::test(ViewExpenseClaim::class, ['record' => $id])
        ->assertSee('Complete Payment')
        ->assertSee('Reject')
        ->callAction('pay', [
            'completion_method' => 'wallet',
            'confirm_settlement' => true,
            'paid_on' => '2026-12-18',
        ])
        ->assertHasNoActionErrors()
        ->assertActionHidden('pay')
        ->assertActionHidden('rejectPayment')
        ->assertSee('Settled with Center Wallet')
        ->assertSee('Center Wallet')
        ->assertDispatched('refresh-sidebar');

    expect(ExpenseClaim::query()->findOrFail($id)->payment_status)->toBe(ExpensePaymentStatus::SettledViaWallet)
        ->and(ExpensePayment::query()->where('expense_claim_id', $id)->count())->toBe(0)
        ->and(CenterWalletTransaction::query()->where('expense_id', $id)->count())->toBe(1)
        ->and(CenterWalletTransaction::query()->count())->toBe($funded + 1);

    Livewire::actingAs($finance)
        ->test(ListExpenseClaims::class)
        ->set('activeTab', 'pending_payment')
        ->assertCanNotSeeTableRecords([ExpenseClaim::query()->findOrFail($id)])
        ->set('activeTab', 'paid')
        ->assertCanSeeTableRecords([ExpenseClaim::query()->findOrFail($id)])
        ->assertSee('Settled with Center Wallet')
        ->assertDontSee('Pending With');
});

it('hides payment actions and refreshes the rejected details after finance rejection', function () {
    $org = seedOrg();
    $org['centerA']->update(['primary_center_manager_id' => $org['centerManager']->id]);
    $coordinator = financeRejectCoordinator($org);
    $id = financeRejectPendingClaim($org, $coordinator);
    $finance = financeRejectUser($org, 'Refresh Reject Finance');
    $claim = ExpenseClaim::query()->findOrFail($id);

    $this->actingAs($finance, 'web');
    Livewire::test(ViewExpenseClaim::class, ['record' => $id])
        ->callAction('rejectPayment', ['remarks' => 'Invoice does not match'])
        ->assertHasNoActionErrors()
        ->assertActionHidden('pay')
        ->assertActionHidden('rejectPayment')
        ->assertSee('Rejected by Finance')
        ->assertSee('Invoice does not match')
        ->assertDispatched('refresh-sidebar');

    expect(ExpenseClaim::query()->findOrFail($id)->status)->toBe(ExpenseClaimStatus::Rejected)
        ->and(ExpensePayment::query()->where('expense_claim_id', $id)->count())->toBe(0)
        ->and(CenterWalletTransaction::query()->where('expense_id', $id)->count())->toBe(0);

    $this->actingAs($finance, 'sanctum')->postJson('/api/finance/expenses/'.$id.'/pay', [
        'completion_method' => 'vendor_payment',
        'amount' => (float) $claim->total_amount,
        'payment_mode' => 'cash',
        'paid_on' => '2026-12-18',
    ])->assertStatus(422);

    Livewire::actingAs($finance)
        ->test(ListExpenseClaims::class)
        ->set('activeTab', 'pending_payment')
        ->assertCanNotSeeTableRecords([$claim->fresh()])
        ->set('activeTab', 'rejected')
        ->assertCanSeeTableRecords([$claim->fresh()])
        ->assertSee('Rejected by Finance')
        ->assertDontSee('Pending With');
});
