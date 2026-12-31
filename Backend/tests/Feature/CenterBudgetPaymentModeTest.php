<?php

use App\Filament\Pages\CenterBudgetManagement;
use App\Models\CenterFundCredit;
use App\Models\CenterIncome;
use App\Models\FundRaiseRequest;
use App\Models\User;
use App\Services\Budget\CenterBudgetService;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

function approveFundRequest(array $org, User $coordinator, string $amount): array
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

    return $request;
}

it('credits cash without a manual reference and stores a null utr', function () {
    $org = seedOrg();
    $coordinator = expenseCoordinator($org, 'budget-coord-cash');
    $finance = budgetFinance($org);
    activateCenterBudget($org);
    $request = approveFundRequest($org, $coordinator, '1500.00');

    $credit = app(CenterBudgetService::class)->creditApprovedFund($finance, [
        'fund_raise_request_id' => $request['id'],
        'amount' => '1500.00',
        'credited_on' => '2026-12-02',
        'payment_mode' => 'cash',
        'utr' => 'SHOULD-BE-IGNORED',
        'idempotency_key' => 'cash-credit-1',
    ]);

    $row = CenterFundCredit::query()->findOrFail($credit['id']);
    expect($row->utr)->toBeNull()
        ->and($row->payment_mode)->toBe('cash')
        ->and($row->reference)->toStartWith('FC-')
        ->and($credit['utr'])->toBeNull()
        ->and($credit['utr_display'])->toBe('-');
});

it('requires the matching reference for each non-cash payment mode', function (string $mode, ?string $reference, bool $ok) {
    $org = seedOrg();
    $coordinator = expenseCoordinator($org, 'budget-coord-'.$mode.($ok ? '-ok' : '-missing'));
    $finance = budgetFinance($org);
    activateCenterBudget($org);
    $request = approveFundRequest($org, $coordinator, '800.00');
    $payload = [
        'fund_raise_request_id' => $request['id'],
        'amount' => '800.00',
        'credited_on' => '2026-12-02',
        'payment_mode' => $mode,
        'utr' => $reference,
    ];

    if ($ok) {
        $credit = app(CenterBudgetService::class)->creditApprovedFund($finance, $payload);
        expect($credit['utr'])->toBe($reference)
            ->and($credit['payment_mode'])->toBe($mode)
            ->and($credit['utr_display'])->toBe($reference);
    } else {
        expect(fn () => app(CenterBudgetService::class)->creditApprovedFund($finance, $payload))
            ->toThrow(ValidationException::class);
    }
})->with([
    'neft' => ['neft', 'UTR-NEFT-1', true],
    'rtgs' => ['rtgs', 'UTR-RTGS-1', true],
    'imps' => ['imps', 'UTR-IMPS-1', true],
    'bank transfer' => ['bank_transfer', 'UTR-BANK-1', true],
    'upi' => ['upi', 'TXN-UPI-1', true],
    'cheque' => ['cheque', 'CHQ-1001', true],
    'neft missing' => ['neft', null, false],
    'upi missing' => ['upi', '', false],
    'cheque missing' => ['cheque', null, false],
]);

it('rejects a duplicate fund credit submission and a reused utr', function () {
    $org = seedOrg();
    $coordinator = expenseCoordinator($org, 'budget-coord-dup-mode');
    $finance = budgetFinance($org);
    activateCenterBudget($org);
    $first = approveFundRequest($org, $coordinator, '500.00');
    $second = approveFundRequest($org, $coordinator, '500.00');
    $service = app(CenterBudgetService::class);

    $credit = $service->creditApprovedFund($finance, [
        'fund_raise_request_id' => $first['id'],
        'amount' => '500.00',
        'credited_on' => '2026-12-02',
        'payment_mode' => 'neft',
        'utr' => 'UTR-DUP-MODE',
        'idempotency_key' => 'dup-mode-1',
    ]);
    $again = $service->creditApprovedFund($finance, [
        'fund_raise_request_id' => $first['id'],
        'amount' => '500.00',
        'credited_on' => '2026-12-02',
        'payment_mode' => 'neft',
        'utr' => 'UTR-DUP-MODE',
        'idempotency_key' => 'dup-mode-1',
    ]);

    expect($again['id'])->toBe($credit['id'])
        ->and(CenterFundCredit::query()->where('idempotency_key', 'dup-mode-1')->count())->toBe(1);

    expect(fn () => $service->creditApprovedFund($finance, [
        'fund_raise_request_id' => $second['id'],
        'amount' => '500.00',
        'credited_on' => '2026-12-03',
        'payment_mode' => 'neft',
        'utr' => 'UTR-DUP-MODE',
    ]))->toThrow(ValidationException::class);
});

it('applies cash and upi reference rules to income and withdrawals', function () {
    $org = seedOrg();
    $coordinator = expenseCoordinator($org, 'budget-coord-inc-wd');
    $finance = budgetFinance($org);
    activateCenterBudget($org);
    raiseAndCredit($org, $coordinator, $finance, '2000.00', '2026-12-02', 'UTR-INC-WD-1');
    $service = app(CenterBudgetService::class);

    $income = $service->recordIncome($finance, [
        'center_id' => $org['centerA']->id,
        'amount' => '100.00',
        'income_date' => '2026-12-03',
        'source' => 'Cash fee',
        'payment_mode' => 'cash',
        'reference' => 'IGNORE-ME',
    ]);
    expect($income['reference'])->toBeNull()
        ->and(CenterIncome::query()->findOrFail($income['id'])->payment_mode)->toBe('cash');

    expect(fn () => $service->recordIncome($finance, [
        'center_id' => $org['centerA']->id,
        'amount' => '50.00',
        'income_date' => '2026-12-03',
        'source' => 'UPI fee',
        'payment_mode' => 'upi',
    ]))->toThrow(ValidationException::class);

    $withdrawal = $service->requestWithdrawal($org['director'], [
        'center_id' => $org['centerA']->id,
        'amount' => '200.00',
        'reason' => 'Return cash surplus',
    ]);
    $executed = $service->executeWithdrawal($finance, [
        'budget_withdrawal_request_id' => $withdrawal['id'],
        'amount' => '200.00',
        'withdrawn_on' => '2026-12-04',
        'payment_mode' => 'cash',
    ]);
    expect($executed['utr'])->toBeNull()
        ->and($executed['utr_display'])->toBe('-')
        ->and($executed['payment_mode'])->toBe('cash');
});

it('keeps the fund credits screen loadable when select values are empty and hides cash references', function () {
    $org = seedOrg();
    $coordinator = expenseCoordinator($org, 'budget-coord-ui-mode');
    $finance = budgetFinance($org);
    activateCenterBudget($org);
    $request = approveFundRequest($org, $coordinator, '300.00');
    app(CenterBudgetService::class)->creditApprovedFund($finance, [
        'fund_raise_request_id' => $request['id'],
        'amount' => '300.00',
        'credited_on' => '2026-12-02',
        'payment_mode' => 'cash',
    ]);

    $this->actingAs($finance, 'web')
        ->get('/admin/center-budget?section=credits')
        ->assertOk()
        ->assertSee('Fund Credits')
        ->assertDontSee('Error while loading page');

    Livewire::actingAs($finance)
        ->test(CenterBudgetManagement::class)
        ->set('section', 'credits')
        ->set('centerId', '')
        ->call('openCreditForm')
        ->set('requestId', '')
        ->assertSee('+ Add Fund')
        ->assertSee('UTR Number')
        ->set('paymentMode', 'cash')
        ->assertDontSee('UTR Number')
        ->assertDontSee('Transaction ID')
        ->assertDontSee('Cheque Number')
        ->set('paymentMode', 'upi')
        ->assertSee('Transaction ID')
        ->assertSet('utr', '')
        ->set('paymentMode', 'cheque')
        ->assertSee('Cheque Number')
        ->assertSee('-');
});
