<?php

use App\Enums\ExpenseClaimStatus;
use App\Enums\ExpenseClassification;
use App\Enums\UserRole;
use App\Models\AppNotification;
use App\Models\CenterBudget;
use App\Models\CenterBudgetReservation;
use App\Models\CenterBudgetSetting;
use App\Models\ExpenseClaim;
use App\Models\ExpenseItem;
use App\Models\ExpensePayment;
use App\Models\FundRaiseRequest;
use App\Models\User;
use App\Services\Budget\CenterBudgetCalculator;
use App\Services\Budget\CenterBudgetService;
use App\Services\Expenses\ExpenseInterestCalculator;
use App\Services\Expenses\IncomeAdjustmentService;
use App\Support\AttendanceCalendar;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

function budgetFinance(array $org): User
{
    $user = User::query()->create([
        'name' => 'Budget Finance',
        'email' => 'budget-finance-'.uniqid().'@test.local',
        'login_id' => 'budgetfin'.uniqid(),
        'password' => Hash::make('Finance@123'),
        'role' => UserRole::FinanceTeam->value,
        'is_active' => true,
        'must_change_password' => false,
    ]);
    $user->financeCenters()->attach($org['centerA']->id);

    return $user;
}

function activateCenterBudget(array $org, string $available = '0.00', string $principal = '0.00', string $accrued = '0.00'): void
{
    $service = app(CenterBudgetService::class);
    $service->saveOpeningBalance($org['admin'], [
        'center_id' => $org['centerA']->id,
        'opening_available_budget' => $available,
        'opening_principal' => $principal,
        'opening_accrued_interest' => $accrued,
        'opening_as_of' => '2026-12-01',
    ]);
    $service->verifyOpeningBalance($org['admin'], (int) $org['centerA']->id);
    $service->activateCenter($org['admin'], (int) $org['centerA']->id, 'Test activation');
    $service->enableEnforcement($org['admin'], true);
}

function budgetPaidClaim(array $org, string $number, string $amount, string $paidOn): ExpenseClaim
{
    $claim = ExpenseClaim::query()->create([
        'employee_id' => $org['empA']->id,
        'center_id' => $org['centerA']->id,
        'scheme_id' => $org['centerA']->scheme_id,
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
        'actual_paid_date' => $paidOn,
        'paid_date_verified_at' => now(),
    ]);
    ExpenseItem::query()->create([
        'expense_claim_id' => $claim->id,
        'expense_date' => $paidOn,
        'type' => 'office_expenses',
        'amount' => $amount,
        'description' => $number,
        'sort_order' => 0,
        'expense_classification' => ExpenseClassification::Operating,
    ]);
    ExpensePayment::query()->create([
        'expense_claim_id' => $claim->id,
        'center_id' => $org['centerA']->id,
        'amount' => $amount,
        'payment_mode' => 'cash',
        'paid_on' => $paidOn,
        'paid_at' => $paidOn.' 10:00:00',
        'paid_by_name' => 'Finance',
    ]);
    app(\App\Services\Budget\CenterBudgetReservationService::class)->utilize($claim->fresh(), $org['admin'], $paidOn);

    return $claim;
}

function raiseAndCredit(array $org, User $coordinator, User $finance, string $amount, string $date, string $utr): array
{
    $service = app(CenterBudgetService::class);
    $request = $service->requestFunds($org['centerManager'], [
        'center_id' => $org['centerA']->id,
        'amount' => $amount,
        'reason' => 'Operating requirement',
    ]);
    $service->coordinatorReview($coordinator, FundRaiseRequest::query()->findOrFail($request['id']), [
        'action' => 'submit',
        'recommended_amount' => $amount,
    ]);
    $service->directorDecide($org['director'], FundRaiseRequest::query()->findOrFail($request['id']), [
        'action' => 'approve',
        'approved_amount' => $amount,
    ]);
    $credit = $service->creditApprovedFund($finance, [
        'fund_raise_request_id' => $request['id'],
        'amount' => $amount,
        'credited_on' => $date,
        'utr' => $utr,
        'remarks' => 'Bank credit',
    ]);

    return [$request, $credit];
}

it('runs the fund request hierarchy and credits only after finance posting', function () {
    $org = seedOrg();
    $coordinator = expenseCoordinator($org, 'budget-coord');
    $finance = budgetFinance($org);
    activateCenterBudget($org);
    $service = app(CenterBudgetService::class);

    $request = $service->requestFunds($org['centerManager'], [
        'amount' => '500000.00',
        'reason' => 'Monthly operating funds',
        'idempotency_key' => 'req-1',
    ]);
    expect($request['status'])->toBe('pending_center_coordinator')
        ->and(app(CenterBudgetCalculator::class)->snapshot($org['centerA']->id)['available_budget'])->toBe('0.00');

    $again = $service->requestFunds($org['centerManager'], [
        'amount' => '500000.00',
        'reason' => 'Monthly operating funds',
        'idempotency_key' => 'req-1',
    ]);
    expect($again['id'])->toBe($request['id']);

    $service->coordinatorReview($coordinator, FundRaiseRequest::query()->findOrFail($request['id']), [
        'action' => 'submit',
        'recommended_amount' => '500000.00',
    ]);
    $approved = $service->directorDecide($org['director'], FundRaiseRequest::query()->findOrFail($request['id']), [
        'action' => 'approve',
        'approved_amount' => '500000.00',
    ]);
    expect($approved['status'])->toBe('approved_pending_budget_credit')
        ->and(app(CenterBudgetCalculator::class)->snapshot($org['centerA']->id)['outstanding_company_principal'])->toBe('0.00');

    expect(fn () => $service->creditApprovedFund($org['centerManager'], [
        'fund_raise_request_id' => $request['id'],
        'amount' => '500000.00',
        'credited_on' => '2026-12-02',
        'utr' => 'UTR-UNAUTH',
    ]))->toThrow(Symfony\Component\HttpKernel\Exception\HttpException::class);

    $credit = $service->creditApprovedFund($finance, [
        'fund_raise_request_id' => $request['id'],
        'amount' => '200000.00',
        'credited_on' => '2026-12-02',
        'utr' => 'UTR-PART-1',
        'idempotency_key' => 'credit-1',
    ]);
    $duplicate = $service->creditApprovedFund($finance, [
        'fund_raise_request_id' => $request['id'],
        'amount' => '200000.00',
        'credited_on' => '2026-12-02',
        'utr' => 'UTR-PART-1',
        'idempotency_key' => 'credit-1',
    ]);
    expect($duplicate['id'])->toBe($credit['id']);

    $service->creditApprovedFund($finance, [
        'fund_raise_request_id' => $request['id'],
        'amount' => '300000.00',
        'credited_on' => '2026-12-03',
        'utr' => 'UTR-PART-2',
    ]);
    expect(fn () => $service->creditApprovedFund($finance, [
        'fund_raise_request_id' => $request['id'],
        'amount' => '1.00',
        'credited_on' => '2026-12-04',
        'utr' => 'UTR-EXCESS',
    ]))->toThrow(ValidationException::class);

    $snapshot = app(CenterBudgetCalculator::class)->snapshot($org['centerA']->id, '2026-12-03');
    expect($snapshot['available_budget'])->toBe('500000.00')
        ->and($snapshot['outstanding_company_principal'])->toBe('500000.00')
        ->and($snapshot['current_monthly_interest'])->toBe('10000.00');
});

it('starts interest from the actual fund credit date and keeps lots separate', function () {
    $org = seedOrg();
    $coordinator = expenseCoordinator($org, 'budget-coord-int');
    $finance = budgetFinance($org);
    activateCenterBudget($org);
    raiseAndCredit($org, $coordinator, $finance, '500000.00', '2026-12-02', 'UTR-INT-1');
    $day0 = app(CenterBudgetCalculator::class)->snapshot($org['centerA']->id, '2026-12-02');
    $day1 = app(CenterBudgetCalculator::class)->snapshot($org['centerA']->id, '2026-12-03');
    expect($day0['total_accrued_interest'])->toBe('333.33')
        ->and($day1['total_accrued_interest'])->toBe('666.67');

    raiseAndCredit($org, $coordinator, $finance, '100000.00', '2026-12-10', 'UTR-INT-2');
    $later = app(CenterBudgetCalculator::class)->snapshot($org['centerA']->id, '2026-12-10');
    expect($later['outstanding_company_principal'])->toBe('600000.00')
        ->and($later['current_monthly_interest'])->toBe('12000.00');
});

it('blocks expenses without budget and reserves vendor and wallet expenses', function () {
    $org = seedOrg();
    $org['centerA']->update(['primary_center_manager_id' => $org['centerManager']->id]);
    $coordinator = expenseCoordinator($org, 'budget-coord-exp');
    $finance = budgetFinance($org);
    activateCenterBudget($org);

    $this->actingAs($org['userA'], 'sanctum')
        ->post('/api/expenses', expensePayload())
        ->assertStatus(422);

    raiseAndCredit($org, $coordinator, $finance, '1000.00', '2026-12-02', 'UTR-EXP-1');

    $created = $this->actingAs($org['userA'], 'sanctum')
        ->post('/api/expenses', expensePayload())
        ->assertCreated();
    $id = $created->json('data.id');
    expect(CenterBudgetReservation::query()->where('expense_claim_id', $id)->where('status', 'active')->value('amount'))->toBe('250.00')
        ->and(app(CenterBudgetCalculator::class)->snapshot($org['centerA']->id)['available_budget'])->toBe('750.00');

    $this->actingAs($org['centerManager'], 'sanctum')
        ->postJson('/api/manager/expenses/'.$id.'/approve', ['remarks' => 'Checked'])
        ->assertOk();
    expect(CenterBudgetReservation::query()->where('expense_claim_id', $id)->value('status'))->toBe('active');

    $this->actingAs($coordinator, 'sanctum')->postJson('/api/director/expenses/'.$id.'/approve')->assertOk();
    $this->actingAs($org['director'], 'sanctum')->postJson('/api/director/expenses/'.$id.'/approve')->assertOk();
    $this->actingAs($finance, 'sanctum')
        ->postJson('/api/director/expenses/'.$id.'/pay', [
            'amount' => 250,
            'payment_mode' => 'upi',
            'reference_number' => 'UPI-BUDGET',
            'paid_on' => '2026-12-05',
        ])
        ->assertOk();

    $afterPay = app(CenterBudgetCalculator::class)->snapshot($org['centerA']->id, '2026-12-05');
    expect($afterPay['available_budget'])->toBe('750.00')
        ->and($afterPay['reserved_budget'])->toBe('0.00')
        ->and($afterPay['total_paid_expenses'])->toBe('250.00')
        ->and($afterPay['outstanding_company_principal'])->toBe('1000.00');

    $this->actingAs($org['admin'], 'sanctum')->postJson('/api/wallets/fund-transfers', [
        'center_id' => $org['centerA']->id,
        'amount' => '500.00',
        'payment_date' => '2026-12-06',
        'payment_mode' => 'bank_transfer',
        'payment_reference' => 'UTR-WALLET-BUDGET',
        'remarks' => 'Wallet top-up',
        'idempotency_key' => 'wallet-budget-1',
    ])->assertCreated();
    $walletPayload = expensePayload(true, true);
    $walletPayload['items'] = json_encode([[
        'expense_date' => '2026-12-06',
        'type' => 'office_expenses',
        'amount' => 100,
        'description' => 'Wallet spend',
        'expense_classification' => 'operating',
    ]]);
    $wallet = $this->actingAs($org['centerManager'], 'sanctum')
        ->post('/api/expenses', $walletPayload)
        ->assertCreated();
    expect(CenterBudgetReservation::query()->where('expense_claim_id', $wallet->json('data.id'))->where('status', 'active')->exists())->toBeTrue();
});

it('releases reservation on rejection and recalculates on amount change', function () {
    $org = seedOrg();
    $org['centerA']->update(['primary_center_manager_id' => $org['centerManager']->id]);
    $coordinator = expenseCoordinator($org, 'budget-coord-rel');
    $finance = budgetFinance($org);
    activateCenterBudget($org);
    raiseAndCredit($org, $coordinator, $finance, '1000.00', '2026-12-02', 'UTR-REL-1');

    $id = $this->actingAs($org['userA'], 'sanctum')->post('/api/expenses', expensePayload())->json('data.id');
    $this->actingAs($org['centerManager'], 'sanctum')
        ->postJson('/api/manager/expenses/'.$id.'/reject', ['remarks' => 'No'])
        ->assertOk();
    expect(CenterBudgetReservation::query()->where('expense_claim_id', $id)->value('status'))->toBe('released')
        ->and(app(CenterBudgetCalculator::class)->snapshot($org['centerA']->id)['available_budget'])->toBe('1000.00');

    $id2 = $this->actingAs($org['userA'], 'sanctum')->post('/api/expenses', expensePayload())->json('data.id');
    app(\App\Services\Expenses\ExpenseClaimService::class)->save(
        $org['userA'],
        [[
            'expense_date' => '2026-11-20',
            'type' => 'food',
            'amount' => 400,
            'description' => 'Updated lunch',
            'expense_classification' => 'operating',
        ]],
        [UploadedFile::fake()->image('receipt.jpg')],
        false,
        ExpenseClaim::query()->findOrFail($id2),
    );
    expect(CenterBudgetReservation::query()->where('expense_claim_id', $id2)->value('amount'))->toBe('400.00');
});

it('records income without changing principal or interest and executes withdrawals', function () {
    $org = seedOrg();
    $coordinator = expenseCoordinator($org, 'budget-coord-inc');
    $finance = budgetFinance($org);
    activateCenterBudget($org);
    raiseAndCredit($org, $coordinator, $finance, '500000.00', '2026-12-02', 'UTR-SEC-1');
    budgetPaidClaim($org, 'EXP-SEC-1', '400000.00', '2026-12-03');
    $afterExpense = app(CenterBudgetCalculator::class)->snapshot($org['centerA']->id, '2026-12-03');
    expect($afterExpense['available_budget'])->toBe('100000.00')
        ->and($afterExpense['outstanding_company_principal'])->toBe('500000.00')
        ->and($afterExpense['current_monthly_interest'])->toBe('10000.00');

    app(CenterBudgetService::class)->recordIncome($finance, [
        'center_id' => $org['centerA']->id,
        'amount' => '700000.00',
        'income_date' => '2026-12-04',
        'source' => 'Training fee',
        'reference' => 'UTR-INC-1',
        'idempotency_key' => 'inc-1',
    ]);
    $afterIncome = app(CenterBudgetCalculator::class)->snapshot($org['centerA']->id, '2026-12-04');
    expect($afterIncome['available_budget'])->toBe('800000.00')
        ->and($afterIncome['outstanding_company_principal'])->toBe('500000.00')
        ->and($afterIncome['current_monthly_interest'])->toBe('10000.00');

    $withdrawal = app(CenterBudgetService::class)->requestWithdrawal($org['director'], [
        'center_id' => $org['centerA']->id,
        'amount' => '300000.00',
        'reason' => 'Surplus return',
    ]);
    expect(app(CenterBudgetCalculator::class)->snapshot($org['centerA']->id, '2026-12-05')['outstanding_company_principal'])->toBe('500000.00');
    app(CenterBudgetService::class)->executeWithdrawal($finance, [
        'budget_withdrawal_request_id' => $withdrawal['id'],
        'amount' => '300000.00',
        'withdrawn_on' => '2026-12-05',
        'utr' => 'UTR-WD-1',
        'idempotency_key' => 'wd-1',
    ]);
    $afterFirst = app(CenterBudgetCalculator::class)->snapshot($org['centerA']->id, '2026-12-05');
    expect($afterFirst['available_budget'])->toBe('500000.00')
        ->and($afterFirst['outstanding_company_principal'])->toBe('200000.00')
        ->and($afterFirst['current_monthly_interest'])->toBe('4000.00');

    $second = app(CenterBudgetService::class)->requestWithdrawal($org['director'], [
        'center_id' => $org['centerA']->id,
        'amount' => '200000.00',
        'reason' => 'Full principal repayment',
    ]);
    app(CenterBudgetService::class)->executeWithdrawal($finance, [
        'budget_withdrawal_request_id' => $second['id'],
        'amount' => '200000.00',
        'withdrawn_on' => '2026-12-06',
        'utr' => 'UTR-WD-2',
    ]);
    $final = app(CenterBudgetCalculator::class)->snapshot($org['centerA']->id, '2026-12-06');
    expect($final['available_budget'])->toBe('300000.00')
        ->and($final['outstanding_company_principal'])->toBe('0.00')
        ->and($final['current_monthly_interest'])->toBe('0.00')
        ->and($final['total_accrued_interest'])->not->toBe('0.00');
});

it('protects reserved budget and surplus principal rules', function () {
    $org = seedOrg();
    $org['centerA']->update(['primary_center_manager_id' => $org['centerManager']->id]);
    $coordinator = expenseCoordinator($org, 'budget-coord-wd');
    $finance = budgetFinance($org);
    activateCenterBudget($org);
    raiseAndCredit($org, $coordinator, $finance, '1000.00', '2026-12-02', 'UTR-WD-P');
    $this->actingAs($org['userA'], 'sanctum')->post('/api/expenses', expensePayload())->assertCreated();

    expect(fn () => app(CenterBudgetService::class)->requestWithdrawal($org['director'], [
        'center_id' => $org['centerA']->id,
        'amount' => '800.00',
        'reason' => 'Too much',
    ]))->toThrow(ValidationException::class);

    $ok = app(CenterBudgetService::class)->requestWithdrawal($org['director'], [
        'center_id' => $org['centerA']->id,
        'amount' => '750.00',
        'reason' => 'Unreserved only',
    ]);
    $executed = app(CenterBudgetService::class)->executeWithdrawal($finance, [
        'budget_withdrawal_request_id' => $ok['id'],
        'amount' => '750.00',
        'withdrawn_on' => '2026-12-04',
        'utr' => 'UTR-WD-P2',
    ]);
    expect($executed['principal_repaid'])->toBe('750.00')
        ->and($executed['surplus_returned'])->toBe('0.00');

    app(CenterBudgetService::class)->recordIncome($finance, [
        'center_id' => $org['centerA']->id,
        'amount' => '500.00',
        'income_date' => '2026-12-05',
        'source' => 'Fee',
        'reference' => 'UTR-INC-SUR',
    ]);
    $surplusReq = app(CenterBudgetService::class)->requestWithdrawal($org['director'], [
        'center_id' => $org['centerA']->id,
        'amount' => '400.00',
        'reason' => 'Surplus over principal',
    ]);
    $surplus = app(CenterBudgetService::class)->executeWithdrawal($finance, [
        'budget_withdrawal_request_id' => $surplusReq['id'],
        'amount' => '400.00',
        'withdrawn_on' => '2026-12-06',
        'utr' => 'UTR-WD-SUR',
    ]);
    expect($surplus['principal_repaid'])->toBe('250.00')
        ->and($surplus['surplus_returned'])->toBe('150.00')
        ->and(app(CenterBudgetCalculator::class)->snapshot($org['centerA']->id, '2026-12-06')['outstanding_company_principal'])->toBe('0.00');
});

it('carries budget forward, isolates centers, and keeps opening balances unverified by default', function () {
    $org = seedOrg();
    $coordinator = expenseCoordinator($org, 'budget-coord-cf');
    $finance = budgetFinance($org);
    activateCenterBudget($org, '100.00', '50.00', '10.00');
    raiseAndCredit($org, $coordinator, $finance, '200.00', '2026-12-15', 'UTR-CF-1');
    $jan = app(CenterBudgetCalculator::class)->snapshot($org['centerA']->id, '2027-01-15');
    expect($jan['available_budget'])->toBe('300.00')
        ->and($jan['outstanding_company_principal'])->toBe('250.00')
        ->and(CenterBudget::query()->where('center_id', $org['centerB']->id)->exists())->toBeFalse()
        ->and(CenterBudgetSetting::current()->budget_enforcement_enabled)->toBeTrue();

    $this->actingAs($org['centerManager'], 'sanctum')
        ->getJson('/api/center-budget/dashboard?center_id='.$org['centerB']->id)
        ->assertForbidden();
    $this->actingAs($org['userA'], 'sanctum')
        ->getJson('/api/center-budget/dashboard')
        ->assertForbidden();
});

it('disables new expense-wise interest and adjustments after cutover while preserving history', function () {
    $org = seedOrg();
    $finance = budgetFinance($org);
    $historical = budgetPaidClaim($org, 'EXP-HIST', '100000.00', '2026-01-01');
    $historicalStatement = app(ExpenseInterestCalculator::class)->statement($historical, '2026-01-31');
    expect($historicalStatement['accrued_interest'])->not->toBe('0.00');

    $newClaim = budgetPaidClaim($org, 'EXP-NEW', '100000.00', AttendanceCalendar::today()->toDateString());
    expect(app(ExpenseInterestCalculator::class)->statement($newClaim)['accrued_interest'])->toBe('0.00');

    expect(fn () => app(IncomeAdjustmentService::class)->confirm($finance, [
        'center_id' => $org['centerA']->id,
        'income_id' => 1,
        'effective_date' => AttendanceCalendar::today()->toDateString(),
        'lines' => [['expense_claim_id' => $historical->id, 'amount' => '10.00']],
    ]))->toThrow(ValidationException::class);
});

it('reconciles ledgers, reports, notifications, reversals, and the web dashboard', function () {
    $org = seedOrg();
    $coordinator = expenseCoordinator($org, 'budget-coord-led');
    $finance = budgetFinance($org);
    activateCenterBudget($org);
    [$request] = raiseAndCredit($org, $coordinator, $finance, '500000.00', '2026-12-02', 'UTR-LED-1');
    $service = app(CenterBudgetService::class);
    $ledger = $service->ledger($finance, (int) $org['centerA']->id);
    $interest = $service->interestStatement($finance, (int) $org['centerA']->id, '2026-12-02');
    expect($ledger['entries'])->not->toBeEmpty()
        ->and($ledger['entries'][array_key_last($ledger['entries'])]['running_balance'])->toBe('500000.00')
        ->and($interest['summary']['outstanding_company_principal'])->toBe('500000.00');

    $report = app(\App\Services\Budget\CenterBudgetReportService::class)->report($finance, [
        'center_id' => $org['centerA']->id,
        'to' => '2026-12-02',
    ]);
    expect($report['rows'][0]['closing_available_budget'])->toBe('500000.00');

    expect(AppNotification::query()->where('type', 'budget_credited')->count())->toBeGreaterThan(0);
    $before = AppNotification::query()->where('type', 'budget_credited')->count();
    $service->dashboard($finance, (int) $org['centerA']->id);
    expect(AppNotification::query()->where('type', 'budget_credited')->count())->toBe($before);

    $creditId = \App\Models\CenterFundCredit::query()->where('utr', 'UTR-LED-1')->value('id');
    $reversal = $service->requestReversal($finance, [
        'center_id' => $org['centerA']->id,
        'source_type' => \App\Models\CenterFundCredit::class,
        'source_id' => $creditId,
        'reason' => 'Posted in error',
    ]);
    $service->authorizeReversal($org['director'], \App\Models\CenterBudgetReversal::query()->findOrFail($reversal['id']));
    $service->executeReversal($finance, \App\Models\CenterBudgetReversal::query()->findOrFail($reversal['id']));
    expect(app(CenterBudgetCalculator::class)->snapshot($org['centerA']->id)['available_budget'])->toBe('0.00')
        ->and(app(CenterBudgetCalculator::class)->snapshot($org['centerA']->id)['outstanding_company_principal'])->toBe('0.00');

    $recon = $service->reconciliation($org['admin'], (int) $org['centerA']->id);
    expect($recon['centers'][0]['opening_status'])->toBe('verified')
        ->and($recon['enforcement_enabled'])->toBeTrue();

    $this->actingAs($org['admin'], 'web')
        ->get('/admin/center-budget')
        ->assertOk()
        ->assertSee('Available Budget')
        ->assertSee('Outstanding Company Fund');
});

it('does not enforce budget until a center is activated', function () {
    $org = seedOrg();
    $org['centerA']->update(['primary_center_manager_id' => $org['centerManager']->id]);
    expenseCoordinator($org, 'budget-coord-off');
    $this->actingAs($org['userA'], 'sanctum')
        ->post('/api/expenses', expensePayload())
        ->assertCreated();
});

it('blocks a second expense that would reuse reserved budget and rejects excess withdrawals', function () {
    $org = seedOrg();
    $org['centerA']->update(['primary_center_manager_id' => $org['centerManager']->id]);
    $coordinator = expenseCoordinator($org, 'budget-coord-conc');
    $finance = budgetFinance($org);
    activateCenterBudget($org);
    raiseAndCredit($org, $coordinator, $finance, '300.00', '2026-12-02', 'UTR-CONC-1');

    $this->actingAs($org['userA'], 'sanctum')->post('/api/expenses', expensePayload())->assertCreated();
    $this->actingAs($org['userA'], 'sanctum')->post('/api/expenses', expensePayload())->assertStatus(422);
    expect(app(CenterBudgetCalculator::class)->snapshot($org['centerA']->id)['available_budget'])->toBe('50.00');

    expect(fn () => app(CenterBudgetService::class)->requestWithdrawal($org['director'], [
        'center_id' => $org['centerA']->id,
        'amount' => '80.00',
        'reason' => 'Exceeds unreserved budget',
    ]))->toThrow(ValidationException::class);

    $this->actingAs($finance, 'sanctum')
        ->postJson('/api/center-budget/credits', [
            'fund_raise_request_id' => 999999,
            'amount' => '10.00',
            'credited_on' => '2026-12-03',
            'utr' => 'UTR-MISSING',
        ])
        ->assertNotFound();
});

it('keeps dashboard, ledger, and report balances aligned after the mandatory example', function () {
    $org = seedOrg();
    $coordinator = expenseCoordinator($org, 'budget-coord-align');
    $finance = budgetFinance($org);
    activateCenterBudget($org);
    raiseAndCredit($org, $coordinator, $finance, '500000.00', '2026-12-02', 'UTR-ALIGN-1');
    budgetPaidClaim($org, 'EXP-ALIGN-1', '400000.00', '2026-12-03');
    app(CenterBudgetService::class)->recordIncome($finance, [
        'center_id' => $org['centerA']->id,
        'amount' => '700000.00',
        'income_date' => '2026-12-04',
        'source' => 'Training fee',
        'reference' => 'UTR-ALIGN-INC',
    ]);
    $first = app(CenterBudgetService::class)->requestWithdrawal($org['director'], [
        'center_id' => $org['centerA']->id,
        'amount' => '300000.00',
        'reason' => 'Partial repayment',
    ]);
    app(CenterBudgetService::class)->executeWithdrawal($finance, [
        'budget_withdrawal_request_id' => $first['id'],
        'amount' => '300000.00',
        'withdrawn_on' => '2026-12-05',
        'utr' => 'UTR-ALIGN-WD1',
    ]);
    $second = app(CenterBudgetService::class)->requestWithdrawal($org['director'], [
        'center_id' => $org['centerA']->id,
        'amount' => '200000.00',
        'reason' => 'Full repayment',
    ]);
    app(CenterBudgetService::class)->executeWithdrawal($finance, [
        'budget_withdrawal_request_id' => $second['id'],
        'amount' => '200000.00',
        'withdrawn_on' => '2026-12-06',
        'utr' => 'UTR-ALIGN-WD2',
    ]);

    $snapshot = app(CenterBudgetCalculator::class)->snapshot($org['centerA']->id, '2026-12-06');
    $dashboard = $this->actingAs($finance, 'sanctum')
        ->getJson('/api/center-budget/dashboard?center_id='.$org['centerA']->id.'&as_of=2026-12-06')
        ->assertOk()
        ->json('data.summary');
    $ledger = app(CenterBudgetService::class)->ledger($finance, (int) $org['centerA']->id, null, '2026-12-06');
    $report = app(\App\Services\Budget\CenterBudgetReportService::class)->report($finance, [
        'center_id' => $org['centerA']->id,
        'to' => '2026-12-06',
    ]);

    expect($snapshot['available_budget'])->toBe('300000.00')
        ->and($snapshot['outstanding_company_principal'])->toBe('0.00')
        ->and($dashboard['available_budget'])->toBe($snapshot['available_budget'])
        ->and($ledger['entries'][array_key_last($ledger['entries'])]['running_balance'])->toBe('300000.00')
        ->and($report['rows'][0]['closing_available_budget'])->toBe('300000.00')
        ->and($report['rows'][0]['outstanding_principal'])->toBe('0.00');

    $this->actingAs($org['admin'], 'web')
        ->get('/admin/center-budget?section=ledger')
        ->assertOk()
        ->assertSee('Budget Ledger')
        ->assertSee('Debit')
        ->assertSee('Credit')
        ->assertSee('Running Balance');
});
