<?php

use App\Enums\UserRole;
use App\Models\CenterWallet;
use App\Models\CenterWalletTransaction;
use App\Models\ExpenseClaim;
use App\Models\User;
use App\Services\Wallets\WalletService;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

function walletCoordinator(array $org): User
{
    $coordinator = User::query()->create([
        'name' => 'Wallet Coordinator',
        'email' => 'wallet-coord@test.local',
        'login_id' => 'wallet-coord',
        'password' => Hash::make('Coordinator@123'),
        'role' => UserRole::CenterCoordinator->value,
        'is_active' => true,
    ]);
    $coordinator->coordinatedCenters()->attach($org['centerA']->id);

    return $coordinator;
}

function walletManager(array $org, string $login, string $name): User
{
    $manager = User::query()->create([
        'name' => $name,
        'email' => $login.'@test.local',
        'login_id' => $login,
        'password' => Hash::make('CenterMgr@123'),
        'role' => UserRole::CenterManager->value,
        'is_active' => true,
    ]);
    $org['centerA']->centerManagers()->sync([$manager->id]);
    $org['centerA']->update(['primary_center_manager_id' => $manager->id]);

    return $manager;
}

function walletClaim(User $user, int $centerId, string $amount, string $paymentType, string $roleType): int
{
    $response = test()->actingAs($user, 'sanctum')->postJson('/api/expenses', [
        'action' => 'submit',
        'payment_type' => $paymentType,
        'center_id' => $centerId,
        'items' => [[
            'expense_date' => '2026-12-01',
            'type' => $roleType,
            'amount' => $amount,
            'description' => 'Wallet scenario '.$amount,
            ...(! in_array($roleType, ['food', 'hotel', 'travelling', 'other'], true)
                ? ['expense_classification' => 'operating']
                : []),
        ]],
    ])->assertCreated();

    return (int) $response->json('data.id');
}

function walletBalance(int $centerId): string
{
    return (string) CenterWallet::query()->where('center_id', $centerId)->value('balance');
}

it('runs the center wallet acceptance scenario and keeps the ledger in balance', function () {
    $org = seedOrg();
    $coordinator = walletCoordinator($org);
    $manager = $org['centerManager'];
    $org['centerA']->update(['primary_center_manager_id' => $manager->id]);
    $centerId = (int) $org['centerA']->id;

    expect(CenterWallet::query()->where('center_id', $centerId)->count())->toBe(1);

    $this->actingAs($org['admin'], 'sanctum')->postJson('/api/wallets/fund-transfers', [
        'center_id' => $centerId,
        'amount' => '50000.00',
        'payment_date' => '2026-12-10',
        'payment_mode' => 'bank_transfer',
        'payment_reference' => 'UTR-50000',
        'remarks' => 'Initial petty cash',
        'idempotency_key' => 'scenario-50000',
    ])->assertCreated();

    $this->actingAs($org['admin'], 'sanctum')->postJson('/api/wallets/fund-transfers', [
        'center_id' => $centerId,
        'amount' => '50000.00',
        'payment_date' => '2026-12-10',
        'payment_mode' => 'bank_transfer',
        'payment_reference' => 'UTR-50000',
        'idempotency_key' => 'scenario-50000',
    ])->assertCreated();

    expect(walletBalance($centerId))->toBe('50000.00')
        ->and(CenterWalletTransaction::query()->where('center_id', $centerId)->count())->toBe(1);

    $first = walletClaim($manager, $centerId, '8000.00', 'wallet', 'office_expenses');
    expect(walletBalance($centerId))->toBe('50000.00');
    $summary = $this->actingAs($manager, 'sanctum')->getJson('/api/wallets/'.$centerId)->assertOk()->json('data');
    expect($summary['pending_expenses'])->toBe('8000.00')
        ->and($summary['available_balance'])->toBe('42000.00')
        ->and($summary['current_balance'])->toBe('50000.00');

    $this->actingAs($coordinator, 'sanctum')->postJson('/api/director/expenses/'.$first.'/approve', ['remarks' => 'Coordinator approved'])->assertOk();
    $this->actingAs($org['director'], 'sanctum')->postJson('/api/director/expenses/'.$first.'/approve', ['remarks' => 'Director approved'])->assertOk()
        ->assertJsonPath('data.payment_status', 'unpaid')
        ->assertJsonPath('data.status_label', 'Approved – Pending Payment');

    expect(walletBalance($centerId))->toBe('50000.00');
    $this->actingAs(financePayer($first), 'sanctum')->postJson('/api/director/expenses/'.$first.'/pay', [
        'amount' => '8000.00',
        'payment_mode' => 'cash',
        'paid_on' => '2026-12-11',
        'confirm_settlement' => true,
    ])->assertOk()
        ->assertJsonPath('data.payment_status', 'settled_via_wallet');

    expect(walletBalance($centerId))->toBe('42000.00');
    $this->actingAs($org['admin'], 'sanctum')->getJson('/api/director/expenses?status=pending_payment')->assertOk()
        ->assertJsonMissing(['id' => $first]);

    $second = walletClaim($manager, $centerId, '6000.00', 'wallet', 'office_expenses');
    $this->actingAs($coordinator, 'sanctum')->postJson('/api/director/expenses/'.$second.'/approve')->assertOk();
    $this->actingAs($org['director'], 'sanctum')->postJson('/api/director/expenses/'.$second.'/approve')->assertOk();
    $this->actingAs(financePayer($second), 'sanctum')->postJson('/api/director/expenses/'.$second.'/pay', [
        'amount' => '6000.00',
        'payment_mode' => 'cash',
        'paid_on' => '2026-12-11',
        'confirm_settlement' => true,
    ])->assertOk();
    expect(walletBalance($centerId))->toBe('36000.00');

    $rejected = walletClaim($manager, $centerId, '3000.00', 'wallet', 'office_expenses');
    $this->actingAs($coordinator, 'sanctum')->postJson('/api/director/expenses/'.$rejected.'/reject', ['remarks' => 'Not accepted'])->assertOk();
    expect(walletBalance($centerId))->toBe('36000.00')
        ->and(app(WalletService::class)->pendingAmount($centerId))->toBe('0.00');

    $this->actingAs($org['admin'], 'sanctum')->postJson('/api/wallets/fund-transfers', [
        'center_id' => $centerId,
        'amount' => '10000.00',
        'payment_date' => '2026-12-12',
        'payment_mode' => 'upi',
        'payment_reference' => 'UTR-10000',
        'idempotency_key' => 'scenario-10000',
    ])->assertCreated();
    expect(walletBalance($centerId))->toBe('46000.00');

    $returnId = $this->actingAs($manager, 'sanctum')->postJson('/api/wallets/fund-returns', [
        'center_id' => $centerId,
        'amount' => '5000.00',
        'return_date' => '2026-12-13',
        'payment_mode' => 'cash',
        'remarks' => 'Unused petty cash',
    ])->assertCreated()->json('data.id');
    expect(walletBalance($centerId))->toBe('46000.00');
    $this->actingAs($org['admin'], 'sanctum')->postJson('/api/wallets/fund-returns/'.$returnId.'/confirm')->assertOk();
    expect(walletBalance($centerId))->toBe('41000.00');

    $reimbursement = walletClaim($org['userA'], (int) $org['centerA']->id, '2000.00', 'reimbursement', 'food');
    $this->actingAs($manager, 'sanctum')->postJson('/api/manager/expenses/'.$reimbursement.'/approve')->assertOk();
    $this->actingAs($coordinator, 'sanctum')->postJson('/api/director/expenses/'.$reimbursement.'/approve')->assertOk();
    $this->actingAs($org['director'], 'sanctum')->postJson('/api/director/expenses/'.$reimbursement.'/approve')->assertOk()
        ->assertJsonPath('data.payment_status', 'unpaid');
    expect(walletBalance($centerId))->toBe('41000.00');
    $this->actingAs($org['admin'], 'sanctum')->getJson('/api/director/expenses?status=pending')->assertOk()
        ->assertJsonFragment(['id' => $reimbursement]);

    $replacement = walletManager($org, 'new-manager', 'New Manager');
    $this->actingAs($replacement, 'sanctum')->getJson('/api/wallets/'.$centerId)->assertOk()
        ->assertJsonPath('data.current_balance', '41000.00');
    $this->actingAs($manager, 'sanctum')->getJson('/api/wallets/'.$centerId)->assertForbidden();

    $ledger = $this->actingAs($replacement, 'sanctum')->getJson('/api/wallets/'.$centerId.'/ledger?from=2026-04-01&to=2027-03-31')->assertOk()->json('data');
    expect($ledger['total_credit'])->toBe('60000.00')
        ->and($ledger['total_debit'])->toBe('19000.00')
        ->and($ledger['closing_balance'])->toBe('41000.00')
        ->and($ledger['opening_balance'])->toBe('0.00');

    $this->actingAs($org['admin'], 'sanctum')->get('/api/wallets/'.$centerId.'/ledger.pdf?from=2026-04-01&to=2027-03-31')
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf');
    $this->actingAs($org['admin'], 'sanctum')->get('/api/wallets/'.$centerId.'/ledger.xlsx?from=2026-04-01&to=2027-03-31')
        ->assertOk();
});

it('blocks wallet allocation, unauthorized centers, and a second finance payment', function () {
    $org = seedOrg();
    $coordinator = walletCoordinator($org);
    $manager = $org['centerManager'];
    $centerId = (int) $org['centerA']->id;
    $org['centerA']->update(['primary_center_manager_id' => $manager->id]);

    $this->actingAs($org['director'], 'sanctum')->postJson('/api/wallets/fund-transfers', [
        'center_id' => $centerId,
        'amount' => '1000',
        'payment_date' => '2026-12-10',
        'payment_mode' => 'cash',
    ])->assertForbidden();

    $this->actingAs($org['admin'], 'sanctum')->postJson('/api/wallets/fund-transfers', [
        'center_id' => $centerId,
        'amount' => '10000',
        'payment_date' => '2026-12-10',
        'payment_mode' => 'cash',
        'idempotency_key' => 'ten-thousand',
    ])->assertCreated();

    $this->actingAs($manager, 'sanctum')->postJson('/api/expenses', [
        'action' => 'submit',
        'payment_type' => 'wallet',
        'center_id' => $centerId,
        'items' => [[
            'expense_date' => '2026-12-01',
            'type' => 'office_expenses',
            'amount' => '10001',
            'description' => 'Too much',
        ]],
    ])->assertStatus(422);

    $claim = walletClaim($manager, $centerId, '4000.00', 'wallet', 'office_expenses');
    $this->actingAs($coordinator, 'sanctum')->postJson('/api/director/expenses/'.$claim.'/approve')->assertOk();

    $adjustment = $this->actingAs($org['admin'], 'sanctum')->postJson('/api/wallets/adjustments', [
        'center_id' => $centerId,
        'entry_type' => 'debit',
        'amount' => '7000.00',
        'transaction_date' => '2026-12-11',
        'reason' => 'Correct an excess cash count',
    ])->assertCreated()->json('data.id');
    $this->actingAs($org['director'], 'sanctum')->postJson('/api/wallets/adjustments/'.$adjustment.'/authorize')->assertOk();
    $this->actingAs($org['admin'], 'sanctum')->postJson('/api/wallets/adjustments/'.$adjustment.'/execute')->assertOk();

    $this->actingAs($org['director'], 'sanctum')->postJson('/api/director/expenses/'.$claim.'/approve')
        ->assertOk();
    $stored = ExpenseClaim::query()->findOrFail($claim);
    expect($stored->status->value)->toBe('approved')
        ->and($stored->wallet_transaction_id)->toBeNull()
        ->and(CenterWalletTransaction::query()->where('expense_id', $claim)->count())->toBe(0);

    $this->actingAs($manager, 'sanctum')->getJson('/api/wallets/'.$org['centerB']->id)->assertForbidden();
    $this->actingAs(financePayer($claim), 'sanctum')->postJson('/api/director/expenses/'.$claim.'/pay', [
        'amount' => '4000',
        'payment_mode' => 'cash',
        'paid_on' => '2026-12-12',
        'confirm_settlement' => true,
    ])->assertStatus(422);
});

it('keeps a legacy expense on the reimbursement path and reverses a posted entry once', function () {
    $org = seedOrg();
    $coordinator = walletCoordinator($org);
    $manager = $org['centerManager'];
    $centerId = (int) $org['centerA']->id;
    $this->actingAs($org['admin'], 'sanctum')->postJson('/api/wallets/fund-transfers', [
        'center_id' => $centerId,
        'amount' => '2000',
        'payment_date' => '2026-12-02',
        'payment_mode' => 'cash',
        'idempotency_key' => 'legacy-fund',
    ])->assertCreated();

    $legacy = walletClaim($org['userA'], $centerId, '100.00', 'reimbursement', 'food');
    ExpenseClaim::query()->whereKey($legacy)->update([
        'payment_type' => null,
        'wallet_settlement_status' => null,
    ]);
    $this->actingAs($manager, 'sanctum')->postJson('/api/manager/expenses/'.$legacy.'/approve')->assertOk();
    $this->actingAs($coordinator, 'sanctum')->postJson('/api/director/expenses/'.$legacy.'/approve')->assertOk();
    $this->actingAs($org['director'], 'sanctum')->postJson('/api/director/expenses/'.$legacy.'/approve')->assertOk()
        ->assertJsonPath('data.payment_status', 'unpaid');
    expect(walletBalance($centerId))->toBe('2000.00')
        ->and(CenterWalletTransaction::query()->where('expense_id', $legacy)->exists())->toBeFalse();

    $transactionId = CenterWalletTransaction::query()->where('center_id', $centerId)->value('id');
    $reversal = $this->actingAs($org['director'], 'sanctum')->postJson('/api/wallets/reversals', [
        'transaction_id' => $transactionId,
        'reason' => 'Transfer was recorded against the wrong narration',
    ])->assertCreated()->json('data.id');
    $this->actingAs($org['admin'], 'sanctum')->postJson('/api/wallets/reversals/'.$reversal.'/execute')->assertOk();
    expect(walletBalance($centerId))->toBe('0.00');
    $this->actingAs($org['director'], 'sanctum')->postJson('/api/wallets/reversals', [
        'transaction_id' => $transactionId,
        'reason' => 'Again',
    ])->assertStatus(422);

    $service = app(WalletService::class);
    $claim = ExpenseClaim::query()->findOrFail($legacy);
    expect(fn () => $service->settleExpense($org['director'], $claim))->toThrow(ValidationException::class);
});

it('calculates a ledger opening balance from transactions before the selected dates', function () {
    $org = seedOrg();
    $centerId = (int) $org['centerA']->id;
    $this->actingAs($org['admin'], 'sanctum')->postJson('/api/wallets/fund-transfers', [
        'center_id' => $centerId,
        'amount' => '1500',
        'payment_date' => '2026-12-01',
        'payment_mode' => 'cash',
        'idempotency_key' => 'opening-a',
    ])->assertCreated();
    $this->actingAs($org['admin'], 'sanctum')->postJson('/api/wallets/fund-transfers', [
        'center_id' => $centerId,
        'amount' => '250',
        'payment_date' => '2026-12-15',
        'payment_mode' => 'cash',
        'payment_reference' => 'LATER',
        'idempotency_key' => 'opening-b',
    ])->assertCreated();

    $ledger = $this->actingAs($org['director'], 'sanctum')
        ->getJson('/api/wallets/'.$centerId.'/ledger?from=2026-12-10&to=2026-12-31')
        ->assertOk()
        ->json('data');

    expect($ledger['opening_balance'])->toBe('1500.00')
        ->and($ledger['total_credit'])->toBe('250.00')
        ->and($ledger['closing_balance'])->toBe('1750.00');
});

it('lists authorized center wallet balances for a director', function () {
    $org = seedOrg();
    $org['director']->directedCenters()->syncWithoutDetaching([$org['centerA']->id, $org['centerB']->id]);

    $this->actingAs($org['admin'], 'sanctum')->postJson('/api/wallets/fund-transfers', [
        'center_id' => $org['centerA']->id,
        'amount' => '1000',
        'payment_date' => '2026-12-01',
        'payment_mode' => 'bank_transfer',
        'idempotency_key' => 'director-list-a',
    ])->assertCreated();

    $response = $this->actingAs($org['director'], 'sanctum')
        ->getJson('/api/wallets')
        ->assertOk()
        ->assertJsonPath('success', true);

    $wallets = collect($response->json('data.wallets'));
    expect($wallets)->toHaveCount(2);
    $centerA = $wallets->firstWhere('center_id', $org['centerA']->id);
    expect($centerA)->not->toBeNull()
        ->and($centerA['current_balance'])->toBe('1000.00');
    $centerB = $wallets->firstWhere('center_id', $org['centerB']->id);
    expect($centerB)->not->toBeNull()
        ->and($centerB['current_balance'])->toBe('0.00');

    $this->actingAs($org['director'], 'sanctum')
        ->getJson('/api/wallets/'.$org['centerB']->id)
        ->assertOk();
});
