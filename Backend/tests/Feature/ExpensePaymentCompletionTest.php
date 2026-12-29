<?php

use App\Enums\ExpensePaymentStatus;
use App\Enums\ExpensePaymentType;
use App\Enums\UserRole;
use App\Filament\Pages\ExpensePaymentReconciliation;
use App\Models\CenterWalletTransaction;
use App\Models\ExpenseClaim;
use App\Models\ExpensePayment;
use App\Models\User;
use App\Models\Vendor;
use App\Services\Expenses\ExpenseApprovalTimeline;
use App\Services\Expenses\ExpenseClaimService;
use App\Services\Expenses\ExpensePaymentReconciliation as ReconciliationService;
use Illuminate\Support\Facades\Hash;

function completionCoordinator(array $org): User
{
    $coordinator = User::query()->create([
        'name' => 'Completion Coordinator',
        'email' => 'completion-coord@test.local',
        'login_id' => 'completion-coord',
        'password' => Hash::make('Coordinator@123'),
        'role' => UserRole::CenterCoordinator->value,
        'is_active' => true,
    ]);
    $coordinator->coordinatedCenters()->attach($org['centerA']->id);

    return $coordinator;
}

function completionFinance(array $org, string $name = 'Completion Finance'): User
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

function fundCompletionWallet(array $org, string $amount = '10000.00', string $key = 'completion-fund'): void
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

function approvedSuggestedClaim(array $org, User $coordinator, string $paymentType, string $amount = '250.00'): int
{
    $id = walletClaim($org['centerManager'], (int) $org['centerA']->id, $amount, $paymentType, 'office_expenses');
    test()->actingAs($coordinator, 'sanctum')->postJson('/api/director/expenses/'.$id.'/approve', ['remarks' => 'Coordinator ok'])->assertOk();
    test()->actingAs($org['director'], 'sanctum')->postJson('/api/director/expenses/'.$id.'/approve', ['remarks' => 'Director ok'])->assertOk()
        ->assertJsonPath('data.status', 'approved')
        ->assertJsonPath('data.payment_status', 'unpaid');

    return $id;
}

it('lets finance pay a wallet-suggested pending expense directly to the vendor without a wallet debit', function () {
    $org = seedOrg();
    $org['centerA']->update(['primary_center_manager_id' => $org['centerManager']->id]);
    $coordinator = completionCoordinator($org);
    fundCompletionWallet($org, '2000.00', 'vendor-choice');
    $id = approvedSuggestedClaim($org, $coordinator, 'wallet', '250.00');
    $finance = completionFinance($org, 'Vendor Choice Finance');
    $approvals = ExpenseClaim::query()->findOrFail($id)->approvals()->count();

    $shown = $this->actingAs($finance, 'sanctum')->getJson('/api/finance/expenses/'.$id)->assertOk()->json('data');
    expect($shown['can_pay'])->toBeTrue()
        ->and($shown['settlement_action'])->toBe('complete')
        ->and(collect($shown['payment_options'])->pluck('value')->all())->toBe(['vendor_payment', 'wallet'])
        ->and(collect($shown['timeline']['stages'])->firstWhere('key', 'payment')['title'])->toBe('Payment');

    $this->actingAs($finance, 'sanctum')->postJson('/api/finance/expenses/'.$id.'/pay', [
        'completion_method' => 'vendor_payment',
        'amount' => 250,
        'payment_mode' => 'upi',
        'reference_number' => 'UTR-VENDOR-CHOICE',
        'paid_on' => '2026-12-18',
        'remarks' => 'Paid vendor directly',
    ])->assertOk()
        ->assertJsonPath('data.payment_status', 'paid')
        ->assertJsonPath('data.payment_type', 'vendor_payment')
        ->assertJsonPath('data.actual_payment_type', 'vendor_payment');

    expect(walletBalance((int) $org['centerA']->id))->toBe('2000.00')
        ->and(CenterWalletTransaction::query()->where('expense_id', $id)->count())->toBe(0)
        ->and(ExpensePayment::query()->where('expense_claim_id', $id)->count())->toBe(1)
        ->and(ExpenseClaim::query()->findOrFail($id)->approvals()->count())->toBe($approvals);

    $stage = collect($this->actingAs($org['director'], 'sanctum')->getJson('/api/director/expenses/'.$id)->assertOk()->json('data.timeline.stages'))
        ->firstWhere('key', 'payment');
    expect($stage['title'])->toBe('Direct Paid to Vendor')
        ->and($stage['status_label'])->toBe('Paid')
        ->and($stage['detail'])->toContain('UTR-VENDOR-CHOICE');
});

it('lets finance settle a vendor-suggested pending expense from the center wallet', function () {
    $org = seedOrg();
    $org['centerA']->update(['primary_center_manager_id' => $org['centerManager']->id]);
    $coordinator = completionCoordinator($org);
    fundCompletionWallet($org, '2000.00', 'wallet-choice');
    $vendor = Vendor::query()->create(['name' => 'Choice Vendor', 'is_active' => true]);
    $vendor->centers()->sync([(int) $org['centerA']->id]);
    $id = (int) $this->actingAs($org['centerManager'], 'sanctum')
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
                'description' => 'Vendor choice expense',
            ]]),
        ])
        ->assertCreated()
        ->json('data.id');
    $this->actingAs($coordinator, 'sanctum')->postJson('/api/director/expenses/'.$id.'/approve')->assertOk();
    $this->actingAs($org['director'], 'sanctum')->postJson('/api/director/expenses/'.$id.'/approve')->assertOk();

    $finance = completionFinance($org, 'Wallet Choice Finance');
    $this->actingAs($finance, 'sanctum')->postJson('/api/finance/expenses/'.$id.'/pay', [
        'completion_method' => 'wallet',
        'confirm_settlement' => true,
        'paid_on' => '2026-12-18',
        'remarks' => 'Settled from wallet',
    ])->assertOk()
        ->assertJsonPath('data.payment_status', 'settled_via_wallet')
        ->assertJsonPath('data.payment_type', 'wallet')
        ->assertJsonPath('data.actual_payment_type', 'wallet');

    expect(walletBalance((int) $org['centerA']->id))->toBe('1820.00')
        ->and(CenterWalletTransaction::query()->where('expense_id', $id)->count())->toBe(1)
        ->and(ExpensePayment::query()->where('expense_claim_id', $id)->exists())->toBeFalse();

    $stage = collect($this->actingAs($finance, 'sanctum')->getJson('/api/finance/expenses/'.$id)->assertOk()->json('data.timeline.stages'))
        ->firstWhere('key', 'payment');
    expect($stage['title'])->toBe('Settled with Center Wallet')
        ->and($stage['status_label'])->toBe('Paid');
});

it('keeps existing director approvals when finance chooses a different payment method', function () {
    $org = seedOrg();
    $org['centerA']->update(['primary_center_manager_id' => $org['centerManager']->id]);
    $coordinator = completionCoordinator($org);
    fundCompletionWallet($org, '1500.00', 'legacy-pending');
    $id = approvedSuggestedClaim($org, $coordinator, 'wallet', '120.00');
    ExpenseClaim::query()->whereKey($id)->update([
        'payment_type' => ExpensePaymentType::Wallet,
        'wallet_settlement_status' => 'pending',
        'payment_status' => ExpensePaymentStatus::Unpaid,
    ]);
    $before = ExpenseClaim::query()->findOrFail($id)->approvals()->get(['level', 'action', 'user_id'])->toArray();

    $finance = completionFinance($org, 'Legacy Finance');
    $this->actingAs($finance, 'sanctum')->getJson('/api/finance/expenses?status=pending')->assertOk()
        ->assertJsonFragment(['id' => $id, 'payment_status' => 'unpaid']);
    $this->actingAs($finance, 'sanctum')->postJson('/api/finance/expenses/'.$id.'/pay', [
        'completion_method' => 'vendor_payment',
        'amount' => 120,
        'payment_mode' => 'cash',
        'paid_on' => '2026-12-18',
    ])->assertOk();

    expect(ExpenseClaim::query()->findOrFail($id)->approvals()->get(['level', 'action', 'user_id'])->toArray())->toBe($before)
        ->and(walletBalance((int) $org['centerA']->id))->toBe('1500.00');
});

it('blocks wallet settlement when the balance is insufficient and refuses a second payment', function () {
    $org = seedOrg();
    $org['centerA']->update(['primary_center_manager_id' => $org['centerManager']->id]);
    $coordinator = completionCoordinator($org);
    fundCompletionWallet($org, '100.00', 'low-choice');
    $id = (int) $this->actingAs($org['userA'], 'sanctum')->post('/api/expenses', expensePayload())->assertCreated()->json('data.id');
    $this->actingAs($org['centerManager'], 'sanctum')->postJson('/api/manager/expenses/'.$id.'/approve')->assertOk();
    $this->actingAs($coordinator, 'sanctum')->postJson('/api/director/expenses/'.$id.'/approve')->assertOk();
    $this->actingAs($org['director'], 'sanctum')->postJson('/api/director/expenses/'.$id.'/approve')->assertOk();
    $finance = completionFinance($org, 'Low Choice Finance');

    $this->actingAs($finance, 'sanctum')->postJson('/api/finance/expenses/'.$id.'/pay', [
        'completion_method' => 'wallet',
        'confirm_settlement' => true,
        'paid_on' => '2026-12-18',
    ])->assertStatus(422);
    expect(ExpenseClaim::query()->findOrFail($id)->payment_status)->toBe(ExpensePaymentStatus::Unpaid)
        ->and(CenterWalletTransaction::query()->where('expense_id', $id)->count())->toBe(0);

    $this->actingAs($finance, 'sanctum')->postJson('/api/finance/expenses/'.$id.'/pay', [
        'completion_method' => 'vendor_payment',
        'amount' => 250,
        'payment_mode' => 'cash',
        'paid_on' => '2026-12-18',
    ])->assertOk();
    $this->actingAs($finance, 'sanctum')->postJson('/api/finance/expenses/'.$id.'/pay', [
        'completion_method' => 'wallet',
        'confirm_settlement' => true,
        'paid_on' => '2026-12-18',
    ])->assertStatus(422);
    expect(ExpensePayment::query()->where('expense_claim_id', $id)->count())->toBe(1)
        ->and(CenterWalletTransaction::query()->where('expense_id', $id)->count())->toBe(0);
});

it('shows the same payment timeline to creator manager coordinator director finance and admin', function () {
    $org = seedOrg();
    $org['centerA']->update(['primary_center_manager_id' => $org['centerManager']->id]);
    $coordinator = completionCoordinator($org);
    $id = (int) $this->actingAs($org['userA'], 'sanctum')->post('/api/expenses', expensePayload())->assertCreated()->json('data.id');
    $this->actingAs($org['centerManager'], 'sanctum')->postJson('/api/manager/expenses/'.$id.'/approve')->assertOk();
    $this->actingAs($coordinator, 'sanctum')->postJson('/api/director/expenses/'.$id.'/approve')->assertOk();
    $this->actingAs($org['director'], 'sanctum')->postJson('/api/director/expenses/'.$id.'/approve')->assertOk();
    $finance = completionFinance($org, 'Timeline Finance');
    $this->actingAs($finance, 'sanctum')->postJson('/api/finance/expenses/'.$id.'/pay', [
        'completion_method' => 'vendor_payment',
        'amount' => 250,
        'payment_mode' => 'upi',
        'reference_number' => 'UTR-TIMELINE',
        'paid_on' => '2026-12-18',
    ])->assertOk();

    $employee = $this->actingAs($org['userA'], 'sanctum')->getJson('/api/expenses/'.$id)->assertOk()->json('data.timeline');
    expect($this->actingAs($org['centerManager'], 'sanctum')->getJson('/api/manager/expenses/'.$id)->assertOk()->json('data.timeline'))->toEqual($employee)
        ->and($this->actingAs($coordinator, 'sanctum')->getJson('/api/director/expenses/'.$id)->assertOk()->json('data.timeline'))->toEqual($employee)
        ->and($this->actingAs($org['director'], 'sanctum')->getJson('/api/director/expenses/'.$id)->assertOk()->json('data.timeline'))->toEqual($employee)
        ->and($this->actingAs($finance, 'sanctum')->getJson('/api/finance/expenses/'.$id)->assertOk()->json('data.timeline'))->toEqual($employee)
        ->and($this->actingAs($org['admin'], 'sanctum')->getJson('/api/director/expenses/'.$id)->assertOk()->json('data.timeline'))->toEqual($employee);
    expect(collect($employee['stages'])->firstWhere('key', 'payment')['title'])->toBe('Direct Paid to Vendor');
});

it('writes a read-only reconciliation report and leaves historical payments unchanged', function () {
    $org = seedOrg();
    $org['centerA']->update(['primary_center_manager_id' => $org['centerManager']->id]);
    $coordinator = completionCoordinator($org);
    fundCompletionWallet($org, '500.00', 'recon-fund');
    $id = approvedSuggestedClaim($org, $coordinator, 'wallet', '90.00');
    $before = ExpenseClaim::query()->findOrFail($id)->only(['status', 'payment_status', 'payment_type', 'total_amount']);

    $report = app(ReconciliationService::class)->report($org['admin']);
    expect($report['pending_eligible'])->toBeGreaterThan(0)
        ->and(collect($report['pending'])->pluck('id'))->toContain($id)
        ->and(ExpenseClaim::query()->findOrFail($id)->only(['status', 'payment_status', 'payment_type', 'total_amount']))->toBe($before);

    $this->actingAs($org['admin'], 'web')->get(ExpensePaymentReconciliation::getUrl())->assertOk()
        ->assertSee('Read-only audit')
        ->assertSee(ExpenseClaim::query()->findOrFail($id)->claim_number);
});

it('lets admin complete payment and keeps rejected expenses out of pending payments', function () {
    $org = seedOrg();
    $org['centerA']->update(['primary_center_manager_id' => $org['centerManager']->id]);
    $coordinator = completionCoordinator($org);
    $id = (int) $this->actingAs($org['userA'], 'sanctum')->post('/api/expenses', expensePayload())->assertCreated()->json('data.id');
    $this->actingAs($org['centerManager'], 'sanctum')->postJson('/api/manager/expenses/'.$id.'/approve')->assertOk();
    $this->actingAs($coordinator, 'sanctum')->postJson('/api/director/expenses/'.$id.'/approve')->assertOk();
    $this->actingAs($org['director'], 'sanctum')->postJson('/api/director/expenses/'.$id.'/approve')->assertOk();
    $this->actingAs($org['admin'], 'sanctum')->postJson('/api/director/expenses/'.$id.'/pay', [
        'completion_method' => 'vendor_payment',
        'amount' => 250,
        'payment_mode' => 'cash',
        'paid_on' => '2026-12-18',
    ])->assertOk()->assertJsonPath('data.payment_status', 'paid');

    $rejected = (int) $this->actingAs($org['userA'], 'sanctum')->post('/api/expenses', expensePayload())->assertCreated()->json('data.id');
    $this->actingAs($org['centerManager'], 'sanctum')->postJson('/api/manager/expenses/'.$rejected.'/approve')->assertOk();
    $this->actingAs($coordinator, 'sanctum')->postJson('/api/director/expenses/'.$rejected.'/approve')->assertOk();
    $this->actingAs($org['director'], 'sanctum')->postJson('/api/director/expenses/'.$rejected.'/reject', ['remarks' => 'No'])->assertOk();

    $finance = completionFinance($org, 'Reject List Finance');
    $this->actingAs($finance, 'sanctum')->getJson('/api/finance/expenses?status=pending')->assertOk()
        ->assertJsonMissing(['id' => $rejected]);
    expect(app(ExpenseClaimService::class)->canRecordPayment($finance, ExpenseClaim::query()->findOrFail($rejected)))->toBeFalse();
});
