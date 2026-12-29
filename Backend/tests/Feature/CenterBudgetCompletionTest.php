<?php

use App\Filament\Pages\CenterBudgetManagement;
use App\Models\CenterFundCredit;
use App\Models\FundRaiseRequest;
use App\Services\Budget\CenterBudgetAccess;
use App\Services\Budget\CenterBudgetCalculator;
use App\Services\Budget\CenterBudgetService;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

it('rejects a fund raise request at director review', function () {
    $org = seedOrg();
    $coordinator = expenseCoordinator($org, 'budget-coord-reject');
    activateCenterBudget($org);
    $service = app(CenterBudgetService::class);
    $request = $service->requestFunds($org['centerManager'], [
        'center_id' => $org['centerA']->id,
        'amount' => '1000.00',
        'reason' => 'Need funds',
    ]);
    $service->coordinatorReview($coordinator, FundRaiseRequest::query()->findOrFail($request['id']), [
        'action' => 'submit',
        'recommended_amount' => '1000.00',
    ]);
    $rejected = $service->directorDecide($org['director'], FundRaiseRequest::query()->findOrFail($request['id']), [
        'action' => 'reject',
        'remarks' => 'Not required',
    ]);
    expect($rejected['status'])->toBe('rejected')
        ->and($rejected['status_label'])->toBe('Rejected');
});

it('credits a director-authorized direct fund and blocks admin posting', function () {
    $org = seedOrg();
    $finance = budgetFinance($org);
    activateCenterBudget($org);
    $service = app(CenterBudgetService::class);

    expect(fn () => $service->authorizeDirectFund($org['admin'], [
        'center_id' => $org['centerA']->id,
        'amount' => '2500.00',
        'reason' => 'Admin bypass',
    ]))->toThrow(Symfony\Component\HttpKernel\Exception\HttpException::class);

    $authorization = $service->authorizeDirectFund($org['director'], [
        'center_id' => $org['centerA']->id,
        'amount' => '2500.00',
        'reason' => 'Emergency operating funds',
        'idempotency_key' => 'da-1',
    ]);
    expect($authorization['status'])->toBe('authorized');

    expect(fn () => $service->creditDirectFund($org['admin'], [
        'direct_fund_authorization_id' => $authorization['id'],
        'amount' => '2500.00',
        'credited_on' => '2026-12-08',
        'utr' => 'UTR-ADMIN',
        'payment_mode' => 'neft',
    ]))->toThrow(Symfony\Component\HttpKernel\Exception\HttpException::class);

    $credit = $service->creditFund($finance, [
        'direct_fund_authorization_id' => $authorization['id'],
        'amount' => '2500.00',
        'credited_on' => '2026-12-08',
        'utr' => 'UTR-DIRECT-1',
        'payment_mode' => 'neft',
        'idempotency_key' => 'direct-1',
    ]);
    $again = $service->creditFund($finance, [
        'direct_fund_authorization_id' => $authorization['id'],
        'amount' => '2500.00',
        'credited_on' => '2026-12-08',
        'utr' => 'UTR-DIRECT-1',
        'payment_mode' => 'neft',
        'idempotency_key' => 'direct-1',
    ]);
    expect($again['id'])->toBe($credit['id']);

    $snapshot = app(CenterBudgetCalculator::class)->snapshot($org['centerA']->id, '2026-12-08');
    expect($snapshot['available_budget'])->toBe('2500.00')
        ->and($snapshot['total_company_fund_credited'])->toBe('2500.00')
        ->and($snapshot['outstanding_company_principal'])->toBe('2500.00')
        ->and($snapshot['current_monthly_interest'])->toBe('50.00');
});

it('prevents duplicate UTR posting for the same center', function () {
    $org = seedOrg();
    $coordinator = expenseCoordinator($org, 'budget-coord-utr');
    $finance = budgetFinance($org);
    activateCenterBudget($org);
    raiseAndCredit($org, $coordinator, $finance, '1000.00', '2026-12-02', 'UTR-DUP-1');

    $request = app(CenterBudgetService::class)->requestFunds($org['centerManager'], [
        'center_id' => $org['centerA']->id,
        'amount' => '500.00',
        'reason' => 'Second request',
    ]);
    app(CenterBudgetService::class)->coordinatorReview($coordinator, FundRaiseRequest::query()->findOrFail($request['id']), [
        'action' => 'submit',
        'recommended_amount' => '500.00',
    ]);
    app(CenterBudgetService::class)->directorDecide($org['director'], FundRaiseRequest::query()->findOrFail($request['id']), [
        'action' => 'approve',
        'approved_amount' => '500.00',
    ]);

    expect(fn () => app(CenterBudgetService::class)->creditApprovedFund($finance, [
        'fund_raise_request_id' => $request['id'],
        'amount' => '500.00',
        'credited_on' => '2026-12-09',
        'utr' => 'UTR-DUP-1',
    ]))->toThrow(ValidationException::class);
    expect(CenterFundCredit::query()->where('utr', 'UTR-DUP-1')->count())->toBe(1);
});

it('keeps income off principal and reduces principal only after repayment', function () {
    $org = seedOrg();
    $coordinator = expenseCoordinator($org, 'budget-coord-prin');
    $finance = budgetFinance($org);
    activateCenterBudget($org);
    raiseAndCredit($org, $coordinator, $finance, '1000000.00', '2026-12-02', 'UTR-PRIN-1');
    app(CenterBudgetService::class)->recordIncome($finance, [
        'center_id' => $org['centerA']->id,
        'amount' => '300000.00',
        'income_date' => '2026-12-03',
        'source' => 'Training fee',
        'reference' => 'UTR-PRIN-INC',
    ]);
    $afterIncome = app(CenterBudgetCalculator::class)->snapshot($org['centerA']->id, '2026-12-03');
    expect($afterIncome['available_budget'])->toBe('1300000.00')
        ->and($afterIncome['outstanding_company_principal'])->toBe('1000000.00')
        ->and($afterIncome['current_monthly_interest'])->toBe('20000.00');

    $withdrawal = app(CenterBudgetService::class)->requestWithdrawal($org['director'], [
        'center_id' => $org['centerA']->id,
        'amount' => '400000.00',
        'reason' => 'Return surplus principal',
    ]);
    app(CenterBudgetService::class)->executeWithdrawal($finance, [
        'budget_withdrawal_request_id' => $withdrawal['id'],
        'amount' => '400000.00',
        'withdrawn_on' => '2026-12-04',
        'utr' => 'UTR-PRIN-WD',
    ]);
    $afterRepayment = app(CenterBudgetCalculator::class)->snapshot($org['centerA']->id, '2026-12-04');
    expect($afterRepayment['outstanding_company_principal'])->toBe('600000.00')
        ->and($afterRepayment['current_monthly_interest'])->toBe('12000.00');
});

it('enforces role isolation and renders the styled finance credit screen', function () {
    $org = seedOrg();
    $finance = budgetFinance($org);
    activateCenterBudget($org);
    $access = app(CenterBudgetAccess::class);

    expect($access->canCredit($org['admin']))->toBeFalse()
        ->and($access->canApprove($org['admin']))->toBeFalse()
        ->and($access->canCredit($finance))->toBeTrue()
        ->and($access->canAuthorizeDirectFund($org['director']))->toBeTrue();

    $this->actingAs($finance, 'sanctum')
        ->getJson('/api/center-budget/dashboard?center_id='.$org['centerB']->id)
        ->assertForbidden();

    $this->actingAs($finance, 'web')
        ->get('/admin/center-budget?section=credits')
        ->assertOk()
        ->assertSee('+ Add Fund')
        ->assertSee('ft-budget-card', false)
        ->assertSee('ft-budget-button', false);

    Livewire::actingAs($finance)
        ->test(CenterBudgetManagement::class)
        ->set('section', 'credits')
        ->assertSee('+ Add Fund')
        ->assertSee('Fund Credits');
});

it('renders the styled admin budget dashboard without finance posting controls', function () {
    $org = seedOrg();
    activateCenterBudget($org);

    $this->actingAs($org['admin'], 'web')
        ->get('/admin/center-budget')
        ->assertOk()
        ->assertSee('Available Budget')
        ->assertSee('ft-budget-grid', false)
        ->assertDontSee('+ Add Fund');
});

it('exports financial reports and interest statements for authorized users', function () {
    $org = seedOrg();
    $coordinator = expenseCoordinator($org, 'budget-coord-rpt');
    $finance = budgetFinance($org);
    activateCenterBudget($org);
    raiseAndCredit($org, $coordinator, $finance, '500000.00', '2026-12-02', 'UTR-RPT-1');

    $statement = app(CenterBudgetService::class)->interestStatement($finance, (int) $org['centerA']->id, '2026-12-02', '2026-12-01');
    expect($statement['statement']['closing_principal'])->toBe('500000.00')
        ->and($statement['statement']['fund_credits'])->toBe('500000.00')
        ->and($statement['statement']['interest_rate'])->toBe('2.00');

    $this->actingAs($finance, 'web')
        ->get('/admin/center-budget/reports/export.xlsx?center_id='.$org['centerA']->id)
        ->assertOk();
    $this->actingAs($org['admin'], 'web')
        ->get('/admin/center-budget/reports/export.pdf')
        ->assertOk();
    $this->actingAs($finance, 'sanctum')
        ->getJson('/api/center-budget/reports?center_id='.$org['centerA']->id)
        ->assertOk()
        ->assertJsonPath('data.rows.0.closing_available_budget', '500000.00');
});
