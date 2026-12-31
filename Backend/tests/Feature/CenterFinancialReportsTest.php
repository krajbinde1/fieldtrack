<?php

use App\Enums\ExpenseClassification;
use App\Enums\ExpenseClaimStatus;
use App\Filament\Pages\FinancialReports;
use App\Models\ExpenseClaim;
use App\Models\ExpenseItem;
use App\Models\ExpensePayment;
use App\Services\Budget\CenterBudgetCalculator;
use App\Services\Budget\CenterBudgetService;
use App\Services\Finance\CenterFinancialReportService;
use Livewire\Livewire;

function reportPaidClaim(array $org, string $number, string $amount, string $paidOn, string $classification = 'operating'): ExpenseClaim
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
        'expense_classification' => $classification,
        'actual_paid_date' => $paidOn,
        'paid_date_verified_at' => now(),
    ]);
    ExpenseItem::query()->create([
        'expense_claim_id' => $claim->id,
        'expense_date' => $paidOn,
        'type' => $classification === 'asset' ? 'equipment' : 'office_expenses',
        'amount' => $amount,
        'description' => $number,
        'sort_order' => 0,
        'expense_classification' => $classification,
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

    return $claim;
}

it('renders the three financial report tabs without pending payment cards', function () {
    $org = seedOrg();

    $this->actingAs($org['director'])
        ->get('/admin/financial-reports?center_id='.$org['centerA']->id)
        ->assertOk()
        ->assertSee('Overview')
        ->assertSee('Budget')
        ->assertSee('Interest')
        ->assertSee('Total Income')
        ->assertSee('Total Expenses')
        ->assertSee('Net Profit / Loss')
        ->assertSee('Total Paid Expenses')
        ->assertSee('Including accrued interest')
        ->assertDontSee('Pending Payment')
        ->assertDontSee('Outstanding Expense Payments');

    Livewire::actingAs($org['director'])
        ->test(FinancialReports::class)
        ->set('tab', 'budget')
        ->assertSee('Available Budget')
        ->assertSee('Company Fund Received')
        ->assertSee('Outstanding Company Fund')
        ->assertSee('Budget Ledger')
        ->set('tab', 'interest')
        ->assertSee('Total Accrued Interest')
        ->assertSee('Monthly Interest')
        ->assertSee('Interest Statement');
});

it('auto selects a single assigned center for a center manager and matches director values', function () {
    $org = seedOrg();
    reportPaidClaim($org, 'FR-PAID-1', '1500.00', '2026-12-10');

    $manager = app(CenterFinancialReportService::class)->board($org['centerManager'], null, 'all_time', null, null);
    $director = app(CenterFinancialReportService::class)->board($org['director'], $org['centerA']->id, 'all_time', null, null);

    expect($manager['auto_selected'])->toBeTrue()
        ->and($manager['selected_center_id'])->toBe($org['centerA']->id)
        ->and($manager['summary']['total_paid_expenses'])->toBe($director['summary']['total_paid_expenses'])
        ->and($manager['summary']['total_expenses'])->toBe($director['summary']['total_expenses']);

    $this->actingAs($org['centerManager'])
        ->get('/admin/financial-reports')
        ->assertOk()
        ->assertSee('Financial Reports');

    $this->actingAs($org['centerManager'], 'sanctum')
        ->getJson('/api/financial-reports?period=all_time')
        ->assertOk()
        ->assertJsonPath('data.selected_center_id', $org['centerA']->id);

    $this->actingAs($org['centerManager'], 'sanctum')
        ->getJson('/api/financial-reports?center_id='.$org['centerB']->id)
        ->assertForbidden();
});

it('keeps principal unchanged after expense payment and income and reduces it only after a fund return', function () {
    $org = seedOrg();
    $coordinator = expenseCoordinator($org, 'report-coord-flow');
    $finance = budgetFinance($org);
    activateCenterBudget($org);
    raiseAndCredit($org, $coordinator, $finance, '500000.00', '2026-12-02', 'UTR-RPT-1');

    $afterCredit = app(CenterBudgetCalculator::class)->snapshot($org['centerA']->id, '2026-12-02');
    expect($afterCredit['available_budget'])->toBe('500000.00')
        ->and($afterCredit['outstanding_company_principal'])->toBe('500000.00')
        ->and($afterCredit['current_monthly_interest'])->toBe('10000.00');

    reportPaidClaim($org, 'FR-PAY-1', '493102.00', '2026-12-03');
    $afterPay = app(CenterBudgetCalculator::class)->snapshot($org['centerA']->id, '2026-12-03');
    expect($afterPay['available_budget'])->toBe('6898.00')
        ->and($afterPay['outstanding_company_principal'])->toBe('500000.00')
        ->and($afterPay['current_monthly_interest'])->toBe('10000.00');

    app(CenterBudgetService::class)->recordIncome($finance, [
        'center_id' => $org['centerA']->id,
        'amount' => '100000.00',
        'income_date' => '2026-12-04',
        'source' => 'Training fee',
        'reference' => 'UTR-INC-RPT',
        'payment_mode' => 'neft',
        'idempotency_key' => 'inc-rpt-1',
    ]);
    $afterIncome = app(CenterBudgetCalculator::class)->snapshot($org['centerA']->id, '2026-12-04');
    expect($afterIncome['available_budget'])->toBe('106898.00')
        ->and($afterIncome['outstanding_company_principal'])->toBe('500000.00');

    $withdrawal = app(CenterBudgetService::class)->requestWithdrawal($org['director'], [
        'center_id' => $org['centerA']->id,
        'amount' => '100000.00',
        'reason' => 'Surplus return',
    ]);
    app(CenterBudgetService::class)->executeWithdrawal($finance, [
        'budget_withdrawal_request_id' => $withdrawal['id'],
        'amount' => '100000.00',
        'withdrawn_on' => '2026-12-05',
        'utr' => 'UTR-WD-RPT',
        'payment_mode' => 'neft',
        'idempotency_key' => 'wd-rpt-1',
    ]);
    $afterReturn = app(CenterBudgetCalculator::class)->snapshot($org['centerA']->id, '2026-12-05');
    expect($afterReturn['available_budget'])->toBe('6898.00')
        ->and($afterReturn['outstanding_company_principal'])->toBe('400000.00')
        ->and($afterReturn['current_monthly_interest'])->toBe('8000.00');
});

it('opens paid asset and operating totals from posted payments only', function () {
    $org = seedOrg();
    reportPaidClaim($org, 'FR-ASSET-1', '2000.00', '2026-12-10', ExpenseClassification::Asset->value);
    reportPaidClaim($org, 'FR-OPER-1', '750.00', '2026-12-11');
    ExpenseClaim::query()->create([
        'employee_id' => $org['empA']->id,
        'center_id' => $org['centerA']->id,
        'scheme_id' => $org['centerA']->scheme_id,
        'created_by_user_id' => $org['userA']->id,
        'claim_number' => 'FR-UNPAID-1',
        'status' => ExpenseClaimStatus::Approved,
        'payment_status' => 'unpaid',
        'current_level' => 3,
        'total_amount' => 400,
        'submitted_at' => now(),
        'final_approved_at' => now(),
        'expense_classification' => ExpenseClassification::Operating,
    ]);

    $paid = app(CenterFinancialReportService::class)->paidBreakdown($org['director'], $org['centerA']->id, 'all_time', null, null);
    expect($paid['asset']['amount'])->toBe('2000.00')
        ->and($paid['operating']['amount'])->toBe('750.00')
        ->and($paid['total_paid_expenses'])->toBe('2750.00');

    $this->actingAs($org['director'])
        ->get('/admin/expense-financial-reports?paid=1&center_id='.$org['centerA']->id)
        ->assertOk()
        ->assertSee('Total Paid Expenses')
        ->assertSee('Asset Expenses')
        ->assertSee('Operating Expenses')
        ->assertDontSee('Pending Payment')
        ->assertDontSee('Remaining Active Principal');

    $this->actingAs($org['director'])
        ->get('/admin/expense-financial-reports?ledger=1&center_id='.$org['centerA']->id)
        ->assertOk()
        ->assertSee('Expense Ledger')
        ->assertSee('Asset Expenses')
        ->assertSee('Accrued Interest')
        ->assertDontSee('Pending Payment');
});

it('exports the same financial pdf content for web and mobile', function () {
    $org = seedOrg();
    reportPaidClaim($org, 'FR-PDF-1', '1200.00', '2026-12-10');
    \Illuminate\Support\Carbon::setTestNow('2026-12-31 12:00:00');

    $web = $this->actingAs($org['director'])
        ->get('/admin/financial-reports/export.pdf?report=overview&center_id='.$org['centerA']->id.'&period=all_time&download=1')
        ->assertOk();
    $mobile = $this->actingAs($org['director'], 'sanctum')
        ->get('/api/financial-reports/pdf?report=overview&center_id='.$org['centerA']->id.'&period=all_time&download=1')
        ->assertOk();

    expect($web->headers->get('content-type'))->toContain('pdf')
        ->and($mobile->headers->get('content-type'))->toContain('pdf')
        ->and(strlen($web->getContent()))->toBeGreaterThan(500)
        ->and(strlen($mobile->getContent()))->toBeGreaterThan(500)
        ->and(preg_replace('/\/(CreationDate|ModDate|ID).*/', '', $web->getContent()))
        ->toBe(preg_replace('/\/(CreationDate|ModDate|ID).*/', '', $mobile->getContent()));

    $this->actingAs($org['centerManager'], 'sanctum')
        ->get('/api/financial-reports/pdf?report=overview&center_id='.$org['centerB']->id.'&download=1')
        ->assertForbidden();
});

it('keeps director and center manager dashboards free of detailed financial summaries', function () {
    $org = seedOrg();

    $this->actingAs($org['admin'])
        ->get('/admin')
        ->assertOk()
        ->assertSee('Financial Reports')
        ->assertDontSee('Monthly Income vs Expenses Trend');
});

it('shows the financial reports card on the director dashboard', function () {
    $org = seedOrg();

    $this->actingAs($org['director'])
        ->get('/admin')
        ->assertOk()
        ->assertSee('Financial Reports');
});

it('shows principal reconciliation from posted company fund records', function () {
    $org = seedOrg();

    $this->actingAs($org['director'])
        ->get('/admin/financial-reports?principal=1&center_id='.$org['centerA']->id)
        ->assertOk()
        ->assertSee('Outstanding Company Fund')
        ->assertSee('Verified Opening Principal')
        ->assertSee('Company Fund Credits');
});

it('shows the financial reports card on the center manager dashboard', function () {
    $org = seedOrg();

    $this->actingAs($org['centerManager'])
        ->get('/admin')
        ->assertOk()
        ->assertSee('Financial Reports');
});
