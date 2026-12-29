<?php

use App\Enums\ExpenseClaimStatus;
use App\Enums\ExpenseClassification;
use App\Enums\UserRole;
use App\Enums\WalletEntryType;
use App\Enums\WalletTransactionType;
use App\Models\CenterWallet;
use App\Models\CenterWalletTransaction;
use App\Models\ExpenseClaim;
use App\Models\ExpenseItem;
use App\Models\ExpensePayment;
use App\Models\User;
use App\Services\Expenses\ExpenseInterestCalculator;
use App\Services\Expenses\ExpenseInterestReportService;
use App\Services\Expenses\ExpensePaidDateService;
use App\Services\Expenses\IncomeAdjustmentService;
use App\Support\AttendanceCalendar;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

function interestFinance(array $org, string $name = 'Interest Finance'): User
{
    $user = User::query()->create([
        'name' => $name,
        'email' => strtolower(str_replace(' ', '.', $name)).'@test.local',
        'login_id' => strtolower(str_replace(' ', '', $name)).uniqid(),
        'password' => Hash::make('Finance@123'),
        'role' => UserRole::FinanceTeam->value,
        'is_active' => true,
        'must_change_password' => false,
    ]);
    $user->financeCenters()->attach($org['centerA']->id);

    return $user;
}

function interestPaidClaim(array $org, string $number, string $amount, string $paidOn, bool $verified = false, string $center = 'centerA'): ExpenseClaim
{
    $centerModel = $org[$center];
    $claim = ExpenseClaim::query()->create([
        'employee_id' => $org['empA']->id,
        'center_id' => $centerModel->id,
        'scheme_id' => $centerModel->scheme_id,
        'created_by_user_id' => $org['userA']->id,
        'claim_number' => $number,
        'status' => ExpenseClaimStatus::Approved,
        'payment_status' => 'paid',
        'payment_type' => 'vendor_payment',
        'current_level' => 3,
        'total_amount' => $amount,
        'submitted_at' => now(),
        'final_approved_at' => now(),
        'expense_classification' => ExpenseClassification::Operating,
        'actual_paid_date' => $verified ? $paidOn : null,
        'paid_date_verified_at' => $verified ? now() : null,
    ]);
    ExpenseItem::query()->create([
        'expense_claim_id' => $claim->id,
        'expense_date' => $paidOn,
        'type' => 'office_expenses',
        'amount' => $amount,
        'description' => $number.' title',
        'sort_order' => 0,
        'expense_classification' => ExpenseClassification::Operating,
    ]);
    ExpensePayment::query()->create([
        'expense_claim_id' => $claim->id,
        'center_id' => $centerModel->id,
        'amount' => $amount,
        'payment_mode' => 'cash',
        'paid_on' => $paidOn,
        'paid_at' => $paidOn.' 10:00:00',
        'paid_by_name' => 'Finance',
    ]);

    return $claim->fresh(['payment', 'items']);
}

function interestWalletClaim(array $org, string $number, string $amount, string $paidOn): ExpenseClaim
{
    $wallet = CenterWallet::query()->firstOrCreate(
        ['center_id' => $org['centerA']->id],
        ['opening_balance' => '20000.00', 'balance' => '20000.00', 'low_balance_threshold' => '0.00', 'status' => 'active'],
    );
    $claim = ExpenseClaim::query()->create([
        'employee_id' => $org['empA']->id,
        'center_id' => $org['centerA']->id,
        'scheme_id' => $org['centerA']->scheme_id,
        'created_by_user_id' => $org['userA']->id,
        'claim_number' => $number,
        'status' => ExpenseClaimStatus::Approved,
        'payment_status' => 'settled_via_wallet',
        'payment_type' => 'wallet',
        'current_level' => 3,
        'total_amount' => $amount,
        'submitted_at' => now(),
        'final_approved_at' => now(),
        'expense_classification' => ExpenseClassification::Operating,
        'wallet_settled_at' => $paidOn.' 10:00:00',
        'actual_paid_date' => $paidOn,
        'paid_date_verified_at' => now(),
    ]);
    ExpenseItem::query()->create([
        'expense_claim_id' => $claim->id,
        'expense_date' => $paidOn,
        'type' => 'office_expenses',
        'amount' => $amount,
        'description' => $number.' title',
        'sort_order' => 0,
        'expense_classification' => ExpenseClassification::Operating,
    ]);
    $before = (string) $wallet->balance;
    $debit = CenterWalletTransaction::query()->create([
        'wallet_id' => $wallet->id,
        'center_id' => $org['centerA']->id,
        'transaction_number' => 'WT-'.$number,
        'transaction_date' => $paidOn,
        'transaction_type' => WalletTransactionType::ApprovedExpense,
        'entry_type' => WalletEntryType::Debit,
        'amount' => $amount,
        'balance_before' => $before,
        'balance_after' => $before,
        'particulars' => $number,
        'expense_id' => $claim->id,
        'created_by' => $org['admin']->id,
    ]);
    $claim->update(['wallet_transaction_id' => $debit->id]);

    return $claim->fresh(['items', 'walletTransaction']);
}

it('does not treat an existing system payment date as a verified actual paid date', function () {
    $org = seedOrg();
    $claim = interestPaidClaim($org, 'EXP-INT-1', '500000.00', '2026-01-01');
    $statement = app(ExpenseInterestCalculator::class)->statement($claim, '2026-01-31');

    expect($statement['interest_status'])->toBe('paid_date_verification_pending')
        ->and($statement['accrued_interest'])->toBe('0.00')
        ->and($statement['unverified_principal'])->toBe('500000.00')
        ->and($claim->payment_status->value)->toBe('paid');
});

it('records an immutable paid date correction and calculates simple daily interest', function () {
    $org = seedOrg();
    $finance = interestFinance($org);
    $claim = interestPaidClaim($org, 'EXP-INT-2', '500000.00', '2026-01-01');

    app(ExpensePaidDateService::class)->update($finance, $claim, '2026-01-01', 'Bank statement confirmed the payment date.');
    $claim->refresh();
    $calculator = app(ExpenseInterestCalculator::class);

    expect($calculator->statement($claim, '2026-01-01')['accrued_interest'])->toBe('333.33')
        ->and($calculator->statement($claim, '2026-01-31')['accrued_interest'])->toBe('10333.33')
        ->and($calculator->statement($claim, '2026-04-11')['accrued_interest'])->not->toBe('0.00')
        ->and($claim->payment->paid_at?->toDateTimeString())->toStartWith('2026-01-01');

    $history = app(ExpensePaidDateService::class)->history($org['director'], $claim);
    expect($history)->toHaveCount(1)
        ->and($history[0]['reason'])->toBe('Bank statement confirmed the payment date.')
        ->and($history[0]['actual_paid_date'])->toBe('2026-01-01');
});

it('rejects a future paid date and unpaid interest', function () {
    $org = seedOrg();
    $finance = interestFinance($org, 'Future Finance');
    $claim = interestPaidClaim($org, 'EXP-INT-3', '1000.00', '2026-12-01');
    $future = AttendanceCalendar::today()->copy()->addDay()->toDateString();

    expect(fn () => app(ExpensePaidDateService::class)->update($finance, $claim, $future, 'Too late'))
        ->toThrow(Illuminate\Validation\ValidationException::class);

    $claim->update(['payment_status' => 'unpaid', 'status' => ExpenseClaimStatus::Approved]);
    expect(app(ExpenseInterestCalculator::class)->statement($claim->fresh())['interest_status'])->toBe('not_applicable');
});

it('adjusts the exact example amounts and keeps interest on the remaining principal', function () {
    $org = seedOrg();
    $finance = interestFinance($org, 'Adjust Finance');
    $claims = [
        interestPaidClaim($org, 'EXP-A', '200000.00', '2026-01-01', true),
        interestPaidClaim($org, 'EXP-B', '100000.00', '2026-01-02', true),
        interestPaidClaim($org, 'EXP-C', '150000.00', '2026-01-03', true),
        interestPaidClaim($org, 'EXP-D', '50000.00', '2026-01-04', true),
    ];
    $service = app(IncomeAdjustmentService::class);
    $income = $service->recordIncome($finance, [
        'center_id' => $org['centerA']->id,
        'amount' => '315000.00',
        'income_date' => '2026-02-01',
        'source' => 'Fee collection',
        'reference' => 'UTR-315000',
        'remarks' => 'February receipt',
        'idempotency_key' => 'income-315000',
    ]);

    $service->confirm($finance, [
        'center_id' => $org['centerA']->id,
        'income_id' => $income['id'],
        'effective_date' => '2026-02-01',
        'mode' => 'manual',
        'idempotency_key' => 'adj-315000',
        'lines' => [
            ['expense_claim_id' => $claims[0]->id, 'amount' => '200000.00'],
            ['expense_claim_id' => $claims[1]->id, 'amount' => '100000.00'],
            ['expense_claim_id' => $claims[2]->id, 'amount' => '15000.00'],
        ],
    ]);

    $calculator = app(ExpenseInterestCalculator::class);
    $third = $calculator->statement($claims[2]->fresh(), '2026-02-01');
    $fourth = $calculator->statement($claims[3]->fresh(), '2026-02-01');
    $dashboard = $service->dashboard($org['director'], $org['centerA']->id, '2026-02-01');

    expect($third['adjusted_principal'])->toBe('15000.00')
        ->and($third['active_principal'])->toBe('135000.00')
        ->and($third['interest_status'])->toBe('partially_closed')
        ->and($fourth['active_principal'])->toBe('50000.00')
        ->and($dashboard['interest_active_principal'])->toBe('185000.00')
        ->and($dashboard['current_monthly_interest'])->toBe('3700.00')
        ->and($claims[0]->fresh()->payment_status->value)->toBe('paid')
        ->and(CenterWalletTransaction::query()->count())->toBe(0);
});

it('supports exact decimal and fifo partial allocation without executing until confirm', function () {
    $org = seedOrg();
    $finance = interestFinance($org, 'Fifo Finance');
    $older = interestPaidClaim($org, 'EXP-OLD', '100000.00', '2026-01-01', true);
    $newer = interestPaidClaim($org, 'EXP-NEW', '250000.00', '2026-01-05', true);
    $service = app(IncomeAdjustmentService::class);
    $income = $service->recordIncome($finance, [
        'center_id' => $org['centerA']->id,
        'amount' => '315125.50',
        'income_date' => '2026-02-01',
        'source' => 'Grant',
        'reference' => 'UTR-FIFO',
    ]);

    $preview = $service->preview($finance, [
        'center_id' => $org['centerA']->id,
        'income_id' => $income['id'],
        'effective_date' => '2026-02-01',
        'mode' => 'auto',
        'total_amount' => '300015.00',
    ]);

    expect($preview['lines'][0]['expense_claim_id'])->toBe($older->id)
        ->and($preview['lines'][0]['amount'])->toBe('100000.00')
        ->and($preview['lines'][1]['expense_claim_id'])->toBe($newer->id)
        ->and($preview['lines'][1]['amount'])->toBe('200015.00')
        ->and($older->fresh()->payment_status->value)->toBe('paid');

    $service->confirm($finance, [
        'center_id' => $org['centerA']->id,
        'income_id' => $income['id'],
        'effective_date' => '2026-02-01',
        'mode' => 'auto',
        'lines' => $preview['lines'],
        'idempotency_key' => 'fifo-1',
    ]);

    $again = $service->confirm($finance, [
        'center_id' => $org['centerA']->id,
        'income_id' => $income['id'],
        'effective_date' => '2026-02-01',
        'mode' => 'auto',
        'lines' => $preview['lines'],
        'idempotency_key' => 'fifo-1',
    ]);

    expect($again['total_amount'])->toBe('300015.00')
        ->and(app(ExpenseInterestCalculator::class)->statement($newer->fresh(), '2026-02-01')['active_principal'])->toBe('49985.00');

    $service->confirm($finance, [
        'center_id' => $org['centerA']->id,
        'income_id' => $income['id'],
        'effective_date' => '2026-02-10',
        'mode' => 'manual',
        'lines' => [['expense_claim_id' => $newer->id, 'amount' => '125.50']],
        'idempotency_key' => 'decimal-1',
    ]);

    expect(app(ExpenseInterestCalculator::class)->statement($newer->fresh(), '2026-02-10')['active_principal'])->toBe('49859.50');
});

it('preserves earlier interest after a later partial closure', function () {
    $org = seedOrg();
    $finance = interestFinance($org, 'Partial Finance');
    $claim = interestPaidClaim($org, 'EXP-PART', '500000.00', '2026-01-01', true);
    $service = app(IncomeAdjustmentService::class);
    $income = $service->recordIncome($finance, [
        'center_id' => $org['centerA']->id,
        'amount' => '300000.00',
        'income_date' => '2026-02-01',
        'source' => 'Fees',
        'reference' => 'UTR-PART',
    ]);
    $before = app(ExpenseInterestCalculator::class)->statement($claim, '2026-01-31')['accrued_interest'];
    $service->confirm($finance, [
        'center_id' => $org['centerA']->id,
        'income_id' => $income['id'],
        'effective_date' => '2026-02-01',
        'mode' => 'manual',
        'lines' => [['expense_claim_id' => $claim->id, 'amount' => '300000.00']],
    ]);
    $after = app(ExpenseInterestCalculator::class)->statement($claim->fresh(), '2026-02-01');

    expect($before)->toBe('10333.33')
        ->and($after['accrued_interest'])->toBe('10466.67')
        ->and($after['active_principal'])->toBe('200000.00');
});

it('prevents over allocation duplicate income cross center access and unauthorized users', function () {
    $org = seedOrg();
    $finance = interestFinance($org, 'Guard Finance');
    $claim = interestPaidClaim($org, 'EXP-GUARD', '1000.00', '2026-01-01', true);
    $other = interestPaidClaim($org, 'EXP-OTHER', '1000.00', '2026-01-01', true, 'centerB');
    $service = app(IncomeAdjustmentService::class);
    $payload = [
        'center_id' => $org['centerA']->id,
        'amount' => '400.00',
        'income_date' => '2026-02-01',
        'source' => 'Fees',
        'reference' => 'UTR-DUP',
    ];
    $income = $service->recordIncome($finance, $payload);

    expect(fn () => $service->recordIncome($finance, $payload))->toThrow(Illuminate\Validation\ValidationException::class);
    expect(fn () => $service->confirm($finance, [
        'center_id' => $org['centerA']->id,
        'income_id' => $income['id'],
        'effective_date' => '2026-02-01',
        'lines' => [['expense_claim_id' => $claim->id, 'amount' => '500.00']],
    ]))->toThrow(Illuminate\Validation\ValidationException::class);
    expect(fn () => $service->confirm($finance, [
        'center_id' => $org['centerA']->id,
        'income_id' => $income['id'],
        'effective_date' => '2026-02-01',
        'lines' => [['expense_claim_id' => $other->id, 'amount' => '100.00']],
    ]))->toThrow(Illuminate\Validation\ValidationException::class);

    $this->actingAs($org['userA'], 'sanctum')->getJson('/api/interest/summary')->assertForbidden();
    $this->actingAs($finance, 'sanctum')->getJson('/api/interest/summary?center_id='.$org['centerA']->id)->assertOk();
});

it('requires director authorization before a reversal restores principal', function () {
    $org = seedOrg();
    $finance = interestFinance($org, 'Reverse Finance');
    $claim = interestPaidClaim($org, 'EXP-REV', '1000.00', '2026-01-01', true);
    $service = app(IncomeAdjustmentService::class);
    $income = $service->recordIncome($finance, [
        'center_id' => $org['centerA']->id,
        'amount' => '1000.00',
        'income_date' => '2026-02-01',
        'source' => 'Fees',
        'reference' => 'UTR-REV',
    ]);
    $saved = $service->confirm($finance, [
        'center_id' => $org['centerA']->id,
        'income_id' => $income['id'],
        'effective_date' => '2026-02-01',
        'lines' => [['expense_claim_id' => $claim->id, 'amount' => '1000.00']],
    ]);
    $lineId = $saved['lines'][0]['id'];
    $reversal = $service->requestReversal($finance, $lineId, '2026-02-05', 'Wrong expense');

    expect(fn () => $service->executeReversal($finance, $reversal['id']))->toThrow(Illuminate\Validation\ValidationException::class);
    $service->authorizeReversal($org['director'], $reversal['id']);
    $service->executeReversal($finance, $reversal['id']);

    expect(app(ExpenseInterestCalculator::class)->statement($claim->fresh(), '2026-02-05')['active_principal'])->toBe('1000.00')
        ->and(fn () => $service->requestReversal($finance, $lineId, '2026-02-06', 'Again'))->toThrow(Illuminate\Validation\ValidationException::class);
});

it('blocks a paid date correction that falls after an adjustment and applies a later rate prospectively', function () {
    $org = seedOrg();
    $finance = interestFinance($org, 'Rate Finance');
    $claim = interestPaidClaim($org, 'EXP-RATE', '300000.00', '2026-01-01', true);
    $service = app(IncomeAdjustmentService::class);
    $income = $service->recordIncome($finance, [
        'center_id' => $org['centerA']->id,
        'amount' => '100000.00',
        'income_date' => '2026-02-01',
        'source' => 'Fees',
        'reference' => 'UTR-RATE',
    ]);
    $service->confirm($finance, [
        'center_id' => $org['centerA']->id,
        'income_id' => $income['id'],
        'effective_date' => '2026-02-01',
        'lines' => [['expense_claim_id' => $claim->id, 'amount' => '100000.00']],
    ]);

    expect(fn () => app(ExpensePaidDateService::class)->update($finance, $claim->fresh(), '2026-02-02', 'Later than adjustment'))
        ->toThrow(Illuminate\Validation\ValidationException::class);

    $before = app(ExpenseInterestCalculator::class)->statement($claim->fresh(), '2026-01-31')['accrued_interest'];
    $service->changeRate($org['director'], '3.00', AttendanceCalendar::today()->toDateString(), 'Board approved a higher rate.');
    $afterSameDay = app(ExpenseInterestCalculator::class)->statement($claim->fresh(), '2026-01-31')['accrued_interest'];

    expect($afterSameDay)->toBe($before);
});

it('shows interest only to finance on the expense api and keeps historical reports as of a date', function () {
    $org = seedOrg();
    $finance = interestFinance($org, 'Api Finance');
    $claim = interestPaidClaim($org, 'EXP-API', '1500.00', '2026-01-01', true);

    $this->actingAs($finance, 'sanctum')
        ->getJson('/api/finance/expenses/'.$claim->id)
        ->assertOk()
        ->assertJsonPath('data.interest.interest_status', 'interest_active')
        ->assertJsonPath('data.payment_status', 'paid');

    $report = app(App\Services\Expenses\ExpenseInterestReportService::class)->build($finance, [
        'center_id' => $org['centerA']->id,
        'as_of' => '2026-01-01',
    ]);
    expect($report['columns'])->toContain('Accrued Interest')
        ->and($report['rows'])->not->toBeEmpty();
});

it('exports the interest report as pdf and excel', function () {
    $org = seedOrg();
    interestPaidClaim($org, 'EXP-EXPORT', '1500.00', '2026-01-01', true);

    $this->actingAs($org['admin'])
        ->get('/admin/expense-financial-reports/export.pdf?report=interest&as_of=2026-01-01')
        ->assertOk();
    $this->actingAs($org['admin'])
        ->get('/admin/expense-financial-reports/export.xlsx?report=interest&as_of=2026-01-01')
        ->assertOk();
    $this->actingAs($org['admin'])
        ->get('/admin/income-interest-adjustment')
        ->assertOk()
        ->assertSee('Income Receipts')
        ->assertSee('Paid Date Verification');
    $this->actingAs($org['admin'])
        ->get('/admin/expense-financial-reports')
        ->assertOk()
        ->assertSee('Income From');
});

it('applies multiple income receipts and adjustment dates to one expense', function () {
    $org = seedOrg();
    $finance = interestFinance($org, 'Multi Finance');
    $claim = interestPaidClaim($org, 'EXP-MULTI', '100000.00', '2026-01-01', true);
    $service = app(IncomeAdjustmentService::class);
    $first = $service->recordIncome($finance, [
        'center_id' => $org['centerA']->id,
        'amount' => '40000.00',
        'income_date' => '2026-02-01',
        'source' => 'Fees',
        'reference' => 'UTR-MULTI-1',
    ]);
    $second = $service->recordIncome($finance, [
        'center_id' => $org['centerA']->id,
        'amount' => '60000.00',
        'income_date' => '2026-02-10',
        'source' => 'Grant',
        'reference' => 'UTR-MULTI-2',
    ]);
    $service->confirm($finance, [
        'center_id' => $org['centerA']->id,
        'income_id' => $first['id'],
        'effective_date' => '2026-02-01',
        'lines' => [['expense_claim_id' => $claim->id, 'amount' => '40000.00']],
    ]);
    $partial = app(ExpenseInterestCalculator::class)->statement($claim->fresh(), '2026-02-09');
    $service->confirm($finance, [
        'center_id' => $org['centerA']->id,
        'income_id' => $second['id'],
        'effective_date' => '2026-02-10',
        'lines' => [['expense_claim_id' => $claim->id, 'amount' => '60000.00']],
    ]);
    $closed = app(ExpenseInterestCalculator::class)->statement($claim->fresh(), '2026-02-10');
    $later = app(ExpenseInterestCalculator::class)->statement($claim->fresh(), '2026-03-01');

    expect($partial['interest_status'])->toBe('partially_closed')
        ->and($partial['active_principal'])->toBe('60000.00')
        ->and($closed['interest_status'])->toBe('interest_closed')
        ->and($closed['active_principal'])->toBe('0.00')
        ->and($closed['closure_date'])->toBe('2026-02-10')
        ->and($later['accrued_interest'])->toBe($closed['accrued_interest'])
        ->and($claim->fresh()->payment_status->value)->toBe('paid');
});

it('keeps wallet balances unchanged and accrues interest on wallet settlements', function () {
    $org = seedOrg();
    $finance = interestFinance($org, 'Wallet Finance');
    $claim = interestWalletClaim($org, 'EXP-WALLET', '1500.00', '2026-01-01');
    $wallet = CenterWallet::query()->where('center_id', $org['centerA']->id)->first();
    $balance = (string) $wallet->balance;
    $count = CenterWalletTransaction::query()->count();
    $service = app(IncomeAdjustmentService::class);
    $income = $service->recordIncome($finance, [
        'center_id' => $org['centerA']->id,
        'amount' => '1500.00',
        'income_date' => '2026-02-01',
        'source' => 'Fees',
        'reference' => 'UTR-WALLET',
    ]);
    $service->confirm($finance, [
        'center_id' => $org['centerA']->id,
        'income_id' => $income['id'],
        'effective_date' => '2026-02-01',
        'lines' => [['expense_claim_id' => $claim->id, 'amount' => '1500.00']],
    ]);

    expect(app(ExpenseInterestCalculator::class)->statement($claim->fresh(), '2026-01-31')['accrued_interest'])->not->toBe('0.00')
        ->and(app(ExpenseInterestCalculator::class)->statement($claim->fresh(), '2026-02-01')['interest_status'])->toBe('interest_closed')
        ->and($claim->fresh()->payment_status->value)->toBe('settled_via_wallet')
        ->and((string) $wallet->fresh()->balance)->toBe($balance)
        ->and(CenterWalletTransaction::query()->count())->toBe($count);
});

it('stores a supporting document, filters income by date, and keeps unlimited accrual', function () {
    Storage::fake('local');
    $org = seedOrg();
    $finance = interestFinance($org, 'Doc Finance');
    $claim = interestPaidClaim($org, 'EXP-DOC', '500000.00', '2026-01-01', true);
    $service = app(IncomeAdjustmentService::class);
    $income = $service->recordIncome($finance, [
        'center_id' => $org['centerA']->id,
        'amount' => '250.50',
        'income_date' => '2026-02-01',
        'source' => 'Fees',
        'reference' => 'UTR-DOC',
    ], [UploadedFile::fake()->create('receipt.pdf', 20, 'application/pdf')]);
    $service->recordIncome($finance, [
        'center_id' => $org['centerA']->id,
        'amount' => '100.00',
        'income_date' => '2026-03-01',
        'source' => 'Grant',
        'reference' => 'UTR-DOC-2',
    ]);

    $filtered = $service->incomeSummary($finance, $org['centerA']->id, '2026-03-01', '2026-02-01', '2026-02-01');
    $report = app(ExpenseInterestReportService::class)->build($finance, [
        'center_id' => $org['centerA']->id,
        'as_of' => '2026-03-01',
        'income_from' => '2026-02-01',
        'income_to' => '2026-02-01',
    ]);
    $long = app(ExpenseInterestCalculator::class)->statement($claim, '2026-06-01');
    $month = app(ExpenseInterestCalculator::class)->statement($claim, '2026-01-31');

    expect($income['documents'])->not->toBeEmpty()
        ->and($filtered['total_income_received'])->toBe('250.50')
        ->and($report['summary']['unallocated_income'])->toBe('₹250.50')
        ->and($long['accrued_interest'])->not->toBe($month['accrued_interest'])
        ->and($long['interest_status'])->toBe('interest_active');
});

it('shows adjustment timeline events only to authorized financial users', function () {
    $org = seedOrg();
    $finance = interestFinance($org, 'Timeline Finance');
    $claim = interestPaidClaim($org, 'EXP-TIME', '1000.00', '2026-01-01', true);
    $service = app(IncomeAdjustmentService::class);
    $income = $service->recordIncome($finance, [
        'center_id' => $org['centerA']->id,
        'amount' => '400.00',
        'income_date' => '2026-02-01',
        'source' => 'Fees',
        'reference' => 'UTR-TIME',
    ]);
    $service->confirm($finance, [
        'center_id' => $org['centerA']->id,
        'income_id' => $income['id'],
        'effective_date' => '2026-02-01',
        'lines' => [['expense_claim_id' => $claim->id, 'amount' => '400.00']],
    ]);

    $financeTimeline = $this->actingAs($finance, 'sanctum')
        ->getJson('/api/finance/expenses/'.$claim->id)
        ->assertOk()
        ->json('data.timeline.stages');
    $employee = $this->actingAs($org['userA'], 'sanctum')
        ->getJson('/api/expenses/'.$claim->id)
        ->assertOk();

    expect(collect($financeTimeline)->pluck('title'))->toContain('Partial Interest Closure')
        ->and($employee->json('data.interest'))->toBeNull()
        ->and(collect($employee->json('data.timeline.stages'))->pluck('title'))->not->toContain('Partial Interest Closure');
});

it('returns director dashboard and paid date history for authorized viewers', function () {
    $org = seedOrg();
    $finance = interestFinance($org, 'History Finance');
    $claim = interestPaidClaim($org, 'EXP-HIST', '2000.00', '2026-01-01');
    app(ExpensePaidDateService::class)->update($finance, $claim, '2026-01-02', 'Bank advice confirmed the date.');

    $this->actingAs($org['director'], 'sanctum')
        ->getJson('/api/dashboard')
        ->assertOk()
        ->assertJsonPath('data.interest_summary.centers.0.center_name', 'Center A');
    $this->actingAs($org['director'], 'sanctum')
        ->getJson('/api/interest/paid-dates/'.$claim->id.'/history')
        ->assertOk()
        ->assertJsonPath('data.0.reason', 'Bank advice confirmed the date.');
    $this->actingAs($org['userA'], 'sanctum')
        ->getJson('/api/interest/paid-dates/'.$claim->id.'/history')
        ->assertForbidden();
});
