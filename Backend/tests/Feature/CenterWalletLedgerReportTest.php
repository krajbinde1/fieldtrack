<?php

use App\Enums\ExpensePaymentType;
use App\Filament\Pages\CenterWalletLedger;
use App\Models\ExpenseClaim;
use App\Models\Vendor;
use App\Services\Expenses\ExpenseFinancialReportService;
use App\Services\Wallets\WalletService;

it('shows wallet ledger columns in the expense financial report sequence with linked expense data', function () {
    $org = seedOrg();
    $org['centerA']->update(['primary_center_manager_id' => $org['centerManager']->id]);
    $coordinator = walletCoordinator($org);
    $centerId = (int) $org['centerA']->id;

    $this->actingAs($org['admin'], 'sanctum')->postJson('/api/wallets/fund-transfers', [
        'center_id' => $centerId,
        'amount' => '5000.00',
        'payment_date' => '2026-12-10',
        'payment_mode' => 'bank_transfer',
        'payment_reference' => 'UTR-LEDGER-1',
        'remarks' => 'Ledger fund transfer',
        'idempotency_key' => 'ledger-fund-1',
    ])->assertCreated();

    $settledId = walletClaim($org['centerManager'], $centerId, '800.00', 'wallet', 'office_expenses');
    $this->actingAs($coordinator, 'sanctum')->postJson('/api/director/expenses/'.$settledId.'/approve')->assertOk();
    $this->actingAs($org['director'], 'sanctum')->postJson('/api/director/expenses/'.$settledId.'/approve')->assertOk();
    $this->actingAs(financePayer($settledId), 'sanctum')->postJson('/api/director/expenses/'.$settledId.'/pay', [
        'amount' => '800.00',
        'payment_mode' => 'cash',
        'paid_on' => '2026-12-11',
        'confirm_settlement' => true,
    ])->assertOk();

    $pendingId = walletClaim($org['centerManager'], $centerId, '300.00', 'wallet', 'office_expenses');
    $rejectedId = walletClaim($org['centerManager'], $centerId, '200.00', 'wallet', 'office_expenses');
    $this->actingAs($coordinator, 'sanctum')->postJson('/api/director/expenses/'.$rejectedId.'/reject', ['remarks' => 'Rejected'])->assertOk();

    $vendor = Vendor::query()->create(['name' => 'Ledger Vendor', 'is_active' => true]);
    $vendor->centers()->sync([$centerId]);
    $vendorId = (int) $this->actingAs($org['centerManager'], 'sanctum')
        ->post('/api/expenses', [
            'action' => 'submit',
            'center_id' => $centerId,
            'payment_type' => ExpensePaymentType::VendorPayment->value,
            'vendor_id' => $vendor->id,
            'items' => json_encode([[
                'expense_date' => '2026-12-01',
                'type' => 'office_expenses',
                'expense_classification' => 'operating',
                'amount' => '180.00',
                'description' => 'Vendor ledger expense',
            ]]),
        ])
        ->assertCreated()
        ->json('data.id');
    $this->actingAs($coordinator, 'sanctum')->postJson('/api/director/expenses/'.$vendorId.'/approve')->assertOk();
    $this->actingAs($org['director'], 'sanctum')->postJson('/api/director/expenses/'.$vendorId.'/approve')->assertOk();

    $claim = ExpenseClaim::query()->with(['items', 'center'])->findOrFail($settledId);
    $report = app(ExpenseFinancialReportService::class)->build($org['admin'], 'item_wise', [
        'center_id' => $centerId,
        'payment_status' => 'settled_via_wallet',
    ]);
    $reportRow = collect($report['rows'])->first(fn (array $row): bool => $row[0] === $claim->claimNumber());
    expect($report['columns'])->toBe(['Claim', 'Center', 'Expense Type', 'Category', 'Expense Date', 'Actual Paid Date', 'Original Expense Amount', 'Accrued Interest', 'Total Amount Including Interest', 'Interest Status', 'Description', 'Payment Type', 'Vendor', 'Payment Status', 'View Expense'])
        ->and($reportRow)->not->toBeNull();

    $ledger = app(WalletService::class)->ledger($org['admin'], $centerId, [
        'from' => '2026-04-01',
        'to' => '2027-03-31',
        'paginate' => false,
    ]);
    $rows = collect($ledger['rows']);
    $expenseRow = $rows->first(fn (array $row): bool => ($row['claim'] ?? '') === $claim->claimNumber());
    $transferRow = $rows->first(fn (array $row): bool => ($row['transaction_type'] ?? '') === 'petty_cash_fund_transfer');
    $debitClaims = $rows->filter(fn (array $row): bool => ($row['debit'] ?? '') !== '' && ($row['transaction_type'] ?? '') === 'approved_wallet_expense')
        ->pluck('claim');

    expect($expenseRow)->not->toBeNull()
        ->and($expenseRow['claim'])->toBe($reportRow[0])
        ->and($expenseRow['center'])->toBe($reportRow[1])
        ->and($expenseRow['expense_type'])->toBe($reportRow[2])
        ->and($expenseRow['category'])->toBe($reportRow[3])
        ->and($expenseRow['display_date'])->toBe($reportRow[4])
        ->and($expenseRow['debit'])->toBe('800.00')
        ->and($reportRow[6])->toBe('₹800.00')
        ->and($expenseRow['description'])->toBe($reportRow[10])
        ->and($expenseRow['debit'])->toBe('800.00')
        ->and($expenseRow['credit'])->toBe('')
        ->and($expenseRow['description'])->not->toContain('Approved Wallet Expense')
        ->and($transferRow['claim'])->toBe('UTR-LEDGER-1')
        ->and($transferRow['credit'])->toBe('5000.00')
        ->and($transferRow['description'])->toBe('Petty Cash Fund Transfer')
        ->and($transferRow['transaction_number'])->not->toBeEmpty()
        ->and($transferRow['posting_date'])->toBe('2026-12-10')
        ->and($debitClaims)->toContain($claim->claimNumber())
        ->and($debitClaims)->not->toContain(ExpenseClaim::query()->findOrFail($pendingId)->claimNumber())
        ->and($debitClaims)->not->toContain(ExpenseClaim::query()->findOrFail($rejectedId)->claimNumber())
        ->and($debitClaims)->not->toContain(ExpenseClaim::query()->findOrFail($vendorId)->claimNumber())
        ->and($ledger['total_credit'])->toBe('5000.00')
        ->and($ledger['total_debit'])->toBe('800.00')
        ->and($ledger['closing_balance'])->toBe('4200.00');

    $this->flushSession();
    $html = $this->actingAs($org['admin'], 'web')
        ->get(CenterWalletLedger::getUrl().'?center='.$centerId.'&from=2026-04-01&to=2027-03-31')
        ->assertOk()
        ->assertSeeInOrder(['Claim', 'Center', 'Expense Type', 'Category', 'Date', 'Description', 'Credit Amount (₹)', 'Debit Amount (₹)', 'Running Balance (₹)'])
        ->assertSee($claim->claimNumber())
        ->assertSee('Wallet scenario 800.00')
        ->assertSee('UTR-LEDGER-1')
        ->assertSee('Petty Cash Fund Transfer')
        ->assertSee($expenseRow['transaction_number'])
        ->assertDontSee('Approved Wallet Expense '.$claim->claimNumber())
        ->getContent();

    expect($html)->toContain('Opening')
        ->toContain('Closing');

    $print = $this->actingAs($org['admin'], 'web')
        ->get(route('admin.wallet-ledger.print', ['center' => $centerId, 'from' => '2026-04-01', 'to' => '2027-03-31']))
        ->assertOk()
        ->assertSeeInOrder(['Claim', 'Center', 'Expense Type', 'Category', 'Date', 'Description', 'Credit Amount (₹)', 'Debit Amount (₹)', 'Running Balance (₹)'])
        ->assertSee('Opening Balance')
        ->assertSee('Total Credit')
        ->assertSee('Total Debit')
        ->assertSee('Closing Balance')
        ->assertDontSee('Approved Wallet Expense')
        ->getContent();

    expect($print)->toContain($claim->claimNumber())
        ->toContain('Wallet scenario 800.00')
        ->toContain('UTR-LEDGER-1');

    preg_match('/<tr class="totals">(.*?)<\/tr>/s', $print, $totals);
    expect($totals[1] ?? '')->toContain('Closing Balance')
        ->and(substr_count($totals[1] ?? '', '<td'))->toBe(4)
        ->and(strpos($totals[1], '5,000.00'))->toBeLessThan(strpos($totals[1], '800.00'))
        ->and(strpos($totals[1], '800.00'))->toBeLessThan(strpos($totals[1], '4,200.00'));

    $this->actingAs($org['admin'], 'web')
        ->get(route('admin.wallet-ledger.pdf', ['center' => $centerId, 'from' => '2026-04-01', 'to' => '2027-03-31']))
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf');
});
