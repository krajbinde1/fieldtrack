<?php

use App\Enums\ExpensePaymentStatus;
use App\Enums\ExpensePaymentType;
use App\Filament\Resources\ExpenseClaims\Pages\ListExpenseClaims;
use App\Models\ExpenseClaim;
use App\Models\ExpensePayment;
use Livewire\Livewire;

it('shows a single finance status column on every finance expense tab', function () {
    $org = seedOrg();
    $org['centerA']->update(['primary_center_manager_id' => $org['centerManager']->id]);
    $coordinator = financeRejectCoordinator($org);
    $pendingId = financeRejectPendingClaim($org, $coordinator);
    $vendorId = financeRejectPendingClaim($org, $coordinator);
    $walletId = financeRejectPendingClaim($org, $coordinator);
    $rejectedId = financeRejectPendingClaim($org, $coordinator);
    $finance = financeRejectUser($org, 'List Status Finance');
    $pending = ExpenseClaim::query()->findOrFail($pendingId);
    $vendor = ExpenseClaim::query()->findOrFail($vendorId);
    $wallet = ExpenseClaim::query()->findOrFail($walletId);
    $rejected = ExpenseClaim::query()->findOrFail($rejectedId);

    $this->actingAs($org['admin'], 'sanctum')->postJson('/api/wallets/fund-transfers', [
        'center_id' => $org['centerA']->id,
        'amount' => '1000.00',
        'payment_date' => '2026-12-10',
        'payment_mode' => 'bank_transfer',
        'payment_reference' => 'UTR-LIST-STATUS',
        'idempotency_key' => 'list-status-wallet-fund',
    ])->assertCreated();

    $this->actingAs($finance, 'sanctum')->postJson('/api/finance/expenses/'.$vendorId.'/pay', [
        'completion_method' => 'vendor_payment',
        'amount' => (float) $vendor->total_amount,
        'payment_mode' => 'cash',
        'paid_on' => '2026-12-18',
    ])->assertOk();
    $this->actingAs($finance, 'sanctum')->postJson('/api/finance/expenses/'.$walletId.'/pay', [
        'completion_method' => 'wallet',
        'confirm_settlement' => true,
        'paid_on' => '2026-12-18',
    ])->assertOk();
    $this->actingAs($finance, 'sanctum')
        ->postJson('/api/finance/expenses/'.$rejectedId.'/reject', ['remarks' => 'Not payable'])
        ->assertOk();

    $vendor->refresh();
    $wallet->refresh();
    $rejected->refresh();

    expect($pending->financeListStatus())->toBe('Pending Payment')
        ->and($pending->financeListStatusColor())->toBe('warning')
        ->and($vendor->financeListStatus())->toBe('Direct Paid to Vendor')
        ->and($vendor->financeListStatusColor())->toBe('success')
        ->and($wallet->financeListStatus())->toBe('Settled with Center Wallet')
        ->and($wallet->financeListStatusColor())->toBe('success')
        ->and($rejected->financeListStatus())->toBe('Rejected by Finance')
        ->and($rejected->financeListStatusColor())->toBe('danger')
        ->and($vendor->displayStatus())->toBe('Paid')
        ->and($pending->displayStatus())->toBe('Approved – Pending Payment');

    $this->actingAs($finance, 'web');
    Livewire::actingAs($finance)
        ->test(ListExpenseClaims::class)
        ->assertCanSeeTableRecords([$pending])
        ->assertTableColumnVisible('status')
        ->assertTableColumnHidden('pending_with')
        ->assertTableColumnHidden('payment_status')
        ->assertTableColumnVisible('expense_classification')
        ->assertTableColumnVisible('payment_type')
        ->assertTableColumnVisible('vendor.name')
        ->assertSee('Pending Payment')
        ->assertDontSee('Pending With')
        ->assertDontSee('Approved – Pending Payment')
        ->set('activeTab', 'paid')
        ->assertCanSeeTableRecords([$vendor, $wallet])
        ->assertTableColumnHidden('pending_with')
        ->assertTableColumnHidden('payment_status')
        ->assertSee('Direct Paid to Vendor')
        ->assertSee('Settled with Center Wallet')
        ->set('activeTab', 'rejected')
        ->assertCanSeeTableRecords([$rejected])
        ->assertTableColumnHidden('pending_with')
        ->assertTableColumnHidden('payment_status')
        ->assertSee('Rejected by Finance')
        ->set('activeTab', 'history')
        ->assertCanSeeTableRecords([$vendor, $wallet])
        ->assertTableColumnHidden('pending_with')
        ->assertTableColumnHidden('payment_status')
        ->assertSee('Direct Paid to Vendor')
        ->assertSee('Settled with Center Wallet');
});

it('derives the finance list status from the completed payment method', function () {
    $org = seedOrg();
    $org['centerA']->update(['primary_center_manager_id' => $org['centerManager']->id]);
    $coordinator = financeRejectCoordinator($org);
    $requestedWalletId = financeRejectPendingClaim($org, $coordinator);
    $requestedVendorId = financeRejectPendingClaim($org, $coordinator);
    ExpenseClaim::query()->whereKey($requestedWalletId)->update(['payment_type' => 'wallet']);
    $finance = financeRejectUser($org, 'Completed Method Finance');
    $requestedWallet = ExpenseClaim::query()->findOrFail($requestedWalletId);
    $requestedVendor = ExpenseClaim::query()->findOrFail($requestedVendorId);

    $this->actingAs($org['admin'], 'sanctum')->postJson('/api/wallets/fund-transfers', [
        'center_id' => $org['centerA']->id,
        'amount' => '1000.00',
        'payment_date' => '2026-12-10',
        'payment_mode' => 'bank_transfer',
        'payment_reference' => 'UTR-LIST-METHOD',
        'idempotency_key' => 'list-method-wallet-fund',
    ])->assertCreated();

    $this->actingAs($finance, 'sanctum')->postJson('/api/finance/expenses/'.$requestedWalletId.'/pay', [
        'completion_method' => 'vendor_payment',
        'amount' => (float) $requestedWallet->total_amount,
        'payment_mode' => 'cash',
        'paid_on' => '2026-12-18',
    ])->assertOk();
    $this->actingAs($finance, 'sanctum')->postJson('/api/finance/expenses/'.$requestedVendorId.'/pay', [
        'completion_method' => 'wallet',
        'confirm_settlement' => true,
        'paid_on' => '2026-12-18',
    ])->assertOk();

    $requestedWallet->refresh();
    $requestedVendor->refresh();

    expect($requestedWallet->payment_status)->toBe(ExpensePaymentStatus::Paid)
        ->and($requestedWallet->verifiedPaymentMethod())->toBe(ExpensePaymentType::VendorPayment->value)
        ->and($requestedWallet->financeListStatus())->toBe('Direct Paid to Vendor')
        ->and($requestedVendor->payment_status)->toBe(ExpensePaymentStatus::SettledViaWallet)
        ->and($requestedVendor->verifiedPaymentMethod())->toBe(ExpensePaymentType::Wallet->value)
        ->and($requestedVendor->financeListStatus())->toBe('Settled with Center Wallet')
        ->and(ExpensePayment::query()->where('expense_claim_id', $requestedWalletId)->count())->toBe(1);

    $this->actingAs($finance, 'web');
    Livewire::actingAs($finance)
        ->test(ListExpenseClaims::class)
        ->set('activeTab', 'paid')
        ->assertCanSeeTableRecords([$requestedWallet, $requestedVendor])
        ->assertSee('Direct Paid to Vendor')
        ->assertSee('Settled with Center Wallet');
});

it('keeps pending with and payment columns on non-finance expense lists', function () {
    $org = seedOrg();
    $org['centerA']->update(['primary_center_manager_id' => $org['centerManager']->id]);
    $coordinator = financeRejectCoordinator($org);
    $id = financeRejectPendingClaim($org, $coordinator);
    $claim = ExpenseClaim::query()->findOrFail($id);

    $this->actingAs($org['admin'], 'web');
    Livewire::actingAs($org['admin'])
        ->test(ListExpenseClaims::class)
        ->set('activeTab', 'pending')
        ->assertCanSeeTableRecords([$claim])
        ->assertTableColumnVisible('pending_with')
        ->assertTableColumnVisible('payment_status')
        ->assertSee('Pending With')
        ->assertSee('Approved – Pending Payment');

    $this->actingAs($org['centerManager'], 'web');
    Livewire::actingAs($org['centerManager'])
        ->test(ListExpenseClaims::class)
        ->set('activeTab', 'approved')
        ->assertCanSeeTableRecords([$claim])
        ->assertTableColumnVisible('pending_with')
        ->assertTableColumnVisible('payment_status')
        ->assertSee('Pending With')
        ->assertSee('Approved – Pending Payment');
});
