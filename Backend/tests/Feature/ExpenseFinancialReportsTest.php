<?php

use App\Enums\ExpenseClaimStatus;
use App\Enums\ExpenseClassification;
use App\Enums\ExpensePaymentStatus;
use App\Filament\Pages\ExpenseFinancialReports;
use App\Models\ExpenseCategoryCatalog;
use App\Models\ExpenseClaim;
use App\Models\ExpenseItem;
use App\Services\Expenses\ExpenseFinancialReportService;
use Livewire\Livewire;

function financialReportClaim(array $org, string $number, string $paymentStatus, float $amount, string $type, string $date): ExpenseClaim
{
    $claim = ExpenseClaim::query()->create([
        'employee_id' => $org['empA']->id,
        'center_id' => $org['centerA']->id,
        'scheme_id' => $org['centerA']->scheme_id,
        'created_by_user_id' => $org['userA']->id,
        'claim_number' => $number,
        'status' => ExpenseClaimStatus::Approved,
        'payment_status' => $paymentStatus,
        'current_level' => 3,
        'total_amount' => $amount,
        'submitted_at' => now(),
        'final_approved_at' => now(),
        'expense_classification' => ExpenseClassification::Operating,
    ]);

    ExpenseItem::query()->create([
        'expense_claim_id' => $claim->id,
        'expense_date' => $date,
        'type' => $type,
        'amount' => $amount,
        'description' => $number.' item',
        'sort_order' => 0,
        'expense_classification' => ExpenseClassification::Operating,
    ]);

    return $claim;
}

it('renders the styled expense financial report with summary cards and category choices', function () {
    $org = seedOrg();
    ExpenseCategoryCatalog::query()->updateOrCreate(
        ['code' => 'office_expenses'],
        [
            'label' => 'Office Expenses',
            'classification' => ExpenseClassification::Operating,
            'is_active' => true,
            'sort_order' => 1,
        ],
    );
    financialReportClaim($org, 'FR-PAID', ExpensePaymentStatus::Paid->value, 1500, 'office_expenses', '2026-06-10');
    financialReportClaim($org, 'FR-OPEN', ExpensePaymentStatus::Unpaid->value, 500, 'food', '2026-06-11');

    $html = $this->actingAs($org['admin'])
        ->get('/admin/expense-financial-reports')
        ->assertOk()
        ->assertSee('Total Original Expenses')
        ->assertSee('Paid Amount')
        ->assertSee('Pending Payment')
        ->assertSee('Total Accrued Interest')
        ->assertSee('Total Expenses Including Interest')
        ->assertSee('Total Expense Items')
        ->assertSee('Actual Paid Date')
        ->assertSee('Original Expense Amount')
        ->assertSee('Interest Status')
        ->assertSee('Apply Filters')
        ->assertSee('Reset Filters')
        ->assertSee('Office Expenses')
        ->assertSee('All Expenses')
        ->assertSee('Asset / Capital Expenses')
        ->assertSee('Revenue / Operating Expenses')
        ->assertDontSee('Vendor Outstanding')
        ->assertDontSee('Vendor Payment History')
        ->assertDontSee('Item-wise Expenses')
        ->assertDontSee('Classification')
        ->assertDontSee('Search categories')
        ->assertSee('sn-fin-report', false)
        ->assertSee('10-06-2026')
        ->getContent();

    expect($html)->toContain('₹1,500.00')->toContain('₹2,000.00');
});

it('summarizes filtered item amounts once and keeps center scope', function () {
    $org = seedOrg();
    financialReportClaim($org, 'FR-A1', ExpensePaymentStatus::Paid->value, 1000, 'food', '2026-06-10');
    financialReportClaim($org, 'FR-A2', ExpensePaymentStatus::Unpaid->value, 250, 'food', '2026-06-12');

    $other = ExpenseClaim::query()->create([
        'employee_id' => $org['empB']->id,
        'center_id' => $org['centerB']->id,
        'scheme_id' => $org['centerB']->scheme_id,
        'created_by_user_id' => $org['userA']->id,
        'claim_number' => 'FR-B1',
        'status' => ExpenseClaimStatus::Approved,
        'payment_status' => ExpensePaymentStatus::Paid,
        'current_level' => 3,
        'total_amount' => 800,
        'submitted_at' => now(),
        'final_approved_at' => now(),
    ]);
    ExpenseItem::query()->create([
        'expense_claim_id' => $other->id,
        'expense_date' => '2026-06-10',
        'type' => 'food',
        'amount' => 800,
        'description' => 'Other center',
        'sort_order' => 0,
    ]);

    $summary = app(ExpenseFinancialReportService::class)->summary($org['director'], 'item_wise', [
        'center_id' => $org['centerA']->id,
        'category' => 'food',
    ]);

    expect($summary['item_count'])->toBe(2)
        ->and($summary['total_expenses'])->toBe('₹1,250.00')
        ->and($summary['paid_amount'])->toBe('₹1,000.00')
        ->and($summary['pending_payment'])->toBe('₹250.00');

    $directorSummary = app(ExpenseFinancialReportService::class)->summary($org['director'], 'item_wise', []);
    expect($directorSummary['item_count'])->toBe(3);
});

it('applies report filters and keeps exports on the same query', function () {
    $org = seedOrg();
    financialReportClaim($org, 'FR-FOOD', ExpensePaymentStatus::Unpaid->value, 300, 'food', '2026-06-10');
    financialReportClaim($org, 'FR-HOTEL', ExpensePaymentStatus::Paid->value, 900, 'hotel', '2026-07-02');

    Livewire::actingAs($org['admin'])
        ->test(ExpenseFinancialReports::class)
        ->set('category', 'food')
        ->set('from', '2026-06-01')
        ->set('to', '2026-06-30')
        ->call('applyFilters')
        ->assertSee('FR-FOOD')
        ->assertDontSee('FR-HOTEL')
        ->assertSee('₹300.00');

    $this->actingAs($org['admin'])
        ->get('/admin/expense-financial-reports/export.xlsx?report=item_wise&category=food&from=2026-06-01&to=2026-06-30')
        ->assertOk();
});

it('excludes rejected expenses from reports, totals, and exports', function () {
    $org = seedOrg();
    financialReportClaim($org, 'FR-OPEN', ExpensePaymentStatus::Unpaid->value, 250, 'food', '2026-06-12');
    $rejected = financialReportClaim($org, 'FR-REJECTED', ExpensePaymentStatus::Unpaid->value, 400, 'food', '2026-06-13');
    $rejected->update([
        'status' => ExpenseClaimStatus::Rejected,
        'rejected_at' => now(),
        'rejection_remarks' => 'Director rejected',
    ]);
    $waiting = financialReportClaim($org, 'FR-WAITING', ExpensePaymentStatus::Unpaid->value, 175, 'food', '2026-06-14');
    $waiting->update(['status' => ExpenseClaimStatus::PendingDirector]);

    $legacy = ExpenseClaim::query()->create([
        'employee_id' => $org['empA']->id,
        'center_id' => $org['centerA']->id,
        'scheme_id' => $org['centerA']->scheme_id,
        'created_by_user_id' => $org['userA']->id,
        'claim_number' => 'FR-LEGACY',
        'status' => ExpenseClaimStatus::Approved,
        'payment_status' => ExpensePaymentStatus::Paid,
        'current_level' => 3,
        'total_amount' => 80,
        'submitted_at' => now(),
        'final_approved_at' => now(),
    ]);
    ExpenseItem::query()->create([
        'expense_claim_id' => $legacy->id,
        'expense_date' => '2026-06-15',
        'type' => 'food',
        'amount' => 80,
        'description' => 'Legacy unclassified',
        'sort_order' => 0,
    ]);

    $service = app(ExpenseFinancialReportService::class);
    $report = $service->build($org['admin'], 'item_wise', []);
    expect(collect($report['rows'])->pluck(0)->all())->toContain('FR-OPEN')
        ->and(collect($report['rows'])->pluck(0)->all())->toContain('FR-LEGACY')
        ->and(collect($report['rows'])->pluck(0)->all())->not->toContain('FR-REJECTED')
        ->and($report['title'])->toBe('All Expenses');

    $summary = $service->summary($org['admin'], 'item_wise', []);
    expect($summary['pending_payment'])->toBe('₹250.00')
        ->and($summary['paid_amount'])->toBe('₹80.00')
        ->and($summary['total_expenses'])->toBe('₹505.00')
        ->and($summary['item_count'])->toBe(3);

    $pendingOnly = $service->build($org['admin'], 'item_wise', ['payment_status' => ExpensePaymentStatus::Unpaid->value]);
    expect(collect($pendingOnly['rows'])->pluck(0)->all())->toBe(['FR-OPEN']);

    $asset = $service->build($org['admin'], 'asset_expenses', []);
    expect(collect($asset['rows'])->pluck(0)->all())->not->toContain('FR-OPEN');

    $this->actingAs($org['admin'])
        ->get('/admin/expense-financial-reports')
        ->assertOk()
        ->assertSee('FR-OPEN')
        ->assertSee('FR-LEGACY')
        ->assertDontSee('FR-REJECTED');

    $this->actingAs($org['admin'])
        ->get('/admin/expense-financial-reports/export.xlsx?report=item_wise')
        ->assertOk();
    $this->actingAs($org['admin'])
        ->get('/admin/expense-financial-reports/export.pdf?report=item_wise')
        ->assertOk();

    expect(ExpenseClaim::query()->where('claim_number', 'FR-REJECTED')->value('status'))->toBe(ExpenseClaimStatus::Rejected);
});

it('lets a center manager view assigned center expense financial reports', function () {
    $org = seedOrg();
    $org['centerA']->update(['primary_center_manager_id' => $org['centerManager']->id]);
    financialReportClaim($org, 'FR-CM-A', ExpensePaymentStatus::Unpaid->value, 300, 'food', '2026-06-10');

    $this->actingAs($org['centerManager'])
        ->get('/admin/expense-financial-reports?center_id='.$org['centerA']->id)
        ->assertOk()
        ->assertSee('FR-CM-A');

    $this->actingAs($org['centerManager'])
        ->get('/admin/expense-financial-reports?center_id='.$org['centerB']->id)
        ->assertForbidden();
});

it('adds interest columns, excludes unverified paid dates from interest, and keeps grand totals across pages', function () {
    $org = seedOrg();
    $paid = financialReportClaim($org, 'FR-INT-PAID', ExpensePaymentStatus::Paid->value, 500000, 'food', '2026-01-01');
    $paid->update([
        'actual_paid_date' => '2026-01-01',
        'paid_date_verified_at' => now(),
    ]);
    $unverified = financialReportClaim($org, 'FR-INT-UNVERIFIED', ExpensePaymentStatus::Paid->value, 1000, 'food', '2026-01-02');
    $unpaid = financialReportClaim($org, 'FR-INT-UNPAID', ExpensePaymentStatus::Unpaid->value, 250, 'food', '2026-01-03');
    $rejected = financialReportClaim($org, 'FR-INT-REJECTED', ExpensePaymentStatus::Paid->value, 900, 'food', '2026-01-04');
    $rejected->update(['status' => ExpenseClaimStatus::Rejected, 'rejected_at' => now()]);

    $service = app(ExpenseFinancialReportService::class);
    $report = $service->build($org['admin'], 'item_wise', ['as_of' => '2026-01-31']);
    $summary = $service->summary($org['admin'], 'item_wise', ['as_of' => '2026-01-31']);

    expect($report['columns'])->toContain('Actual Paid Date')
        ->and($report['columns'])->toContain('Original Expense Amount')
        ->and($report['columns'])->toContain('Accrued Interest')
        ->and($report['columns'])->toContain('Total Amount Including Interest')
        ->and($report['columns'])->toContain('Interest Status')
        ->and(collect($report['rows'])->pluck(0)->all())->not->toContain('FR-INT-REJECTED')
        ->and($report['totals'][5])->toBe('Grand Total')
        ->and($summary['total_original_expenses'])->toBe('₹5,01,250.00')
        ->and($summary['paid_amount'])->toBe('₹5,01,000.00')
        ->and($summary['pending_payment'])->toBe('₹250.00')
        ->and($summary['total_accrued_interest'])->toBe('₹10,333.33')
        ->and($summary['total_expenses_including_interest'])->toBe('₹5,11,583.33')
        ->and($summary['paid_date_verification_pending_amount'])->toBe('₹1,000.00');

    $unverifiedRow = collect($report['rows'])->first(fn (array $row): bool => $row[0] === 'FR-INT-UNVERIFIED');
    $unpaidRow = collect($report['rows'])->first(fn (array $row): bool => $row[0] === 'FR-INT-UNPAID');
    expect($unverifiedRow[5])->toBe('Paid Date Verification Pending')
        ->and($unverifiedRow[7])->toBe('₹0.00')
        ->and($unpaidRow[7])->toBe('₹0.00')
        ->and($unpaidRow[9])->toBe('Not applicable');

    Livewire::actingAs($org['admin'])
        ->test(ExpenseFinancialReports::class)
        ->set('asOf', '2026-01-31')
        ->set('perPage', 1)
        ->call('applyFilters')
        ->assertSee('Grand Total')
        ->assertSee('₹5,01,250.00')
        ->assertSee('₹10,333.33')
        ->assertSee('₹5,11,583.33');
});

it('lets a coordinator view assigned center financial reports and blocks other centers', function () {
    $org = seedOrg();
    financialReportClaim($org, 'FR-COORD-A', ExpensePaymentStatus::Unpaid->value, 300, 'food', '2026-06-10');
    $coordinator = \App\Models\User::query()->create([
        'name' => 'Report Coord',
        'email' => 'report-coord@test.local',
        'login_id' => 'reportcoord',
        'password' => \Illuminate\Support\Facades\Hash::make('Coordinator@123'),
        'role' => 'center_coordinator',
        'is_active' => true,
    ]);
    $coordinator->coordinatedCenters()->attach($org['centerA']->id);

    $this->actingAs($coordinator)
        ->get('/admin/expense-financial-reports?center_id='.$org['centerA']->id)
        ->assertOk()
        ->assertSee('FR-COORD-A');

    $this->actingAs($coordinator)
        ->get('/admin/expense-financial-reports?center_id='.$org['centerB']->id)
        ->assertForbidden();

    $this->actingAs($coordinator, 'sanctum')
        ->getJson('/api/expense-financial-summary?center_id='.$org['centerB']->id)
        ->assertForbidden();

    $this->actingAs($coordinator, 'sanctum')
        ->getJson('/api/expense-financial-summary?center_id='.$org['centerA']->id)
        ->assertOk()
        ->assertJsonPath('data.summary.total_original_expenses', '₹300.00');

    $this->actingAs($coordinator, 'sanctum')
        ->postJson('/api/interest/incomes', [
            'center_id' => $org['centerA']->id,
            'amount' => '100.00',
            'income_date' => '2026-06-10',
            'source' => 'Fees',
        ])
        ->assertForbidden();
});
