<?php

use App\Enums\UserRole;
use App\Models\ExpensePayment;
use App\Models\User;
use App\Services\Finance\CenterFinancialReportService;
use Illuminate\Support\Facades\Hash;

function expenseLedgerPdfText(string $pdf): string
{
    $text = '';
    if (! preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $pdf, $matches)) {
        return $text;
    }

    foreach ($matches[1] as $stream) {
        $decoded = @gzuncompress($stream);
        if ($decoded === false) {
            $decoded = @gzinflate($stream);
        }
        if (! is_string($decoded)) {
            $decoded = $stream;
        }
        if (preg_match_all('/\((?:\\\\.|[^\\\\)])*\)/s', $decoded, $parts)) {
            foreach ($parts[0] as $part) {
                $chunk = stripcslashes(substr($part, 1, -1));
                if (str_starts_with($chunk, "\xFE\xFF")) {
                    $chunk = mb_convert_encoding(substr($chunk, 2), 'UTF-8', 'UTF-16BE');
                } elseif (str_contains($chunk, "\x00")) {
                    $chunk = mb_convert_encoding($chunk, 'UTF-8', 'UTF-16BE');
                }
                $text .= $chunk.' ';
            }
        }
    }

    return $text;
}

function expenseLedgerRoleUser(string $role, array $centerIds): User
{
    $user = User::query()->create([
        'name' => $role,
        'email' => $role.'@ledger.test',
        'login_id' => $role.'-ledger',
        'password' => Hash::make('Ledger@123'),
        'role' => $role,
        'is_active' => true,
    ]);

    if ($role === UserRole::CenterCoordinator->value) {
        $user->coordinatedCenters()->attach($centerIds);
    }
    if ($role === UserRole::FinanceTeam->value && method_exists($user, 'financeCenters')) {
        $user->financeCenters()->attach($centerIds);
    }

    return $user;
}

it('exports the expenses ledger pdf with serial numbers and the requested column order', function () {
    $org = seedOrg();
    reportPaidClaim($org, 'LEDGER-PDF-1', '1200.00', '2026-12-10', 'operating');
    reportPaidClaim($org, 'LEDGER-PDF-2', '800.00', '2026-12-11', 'asset');
    ExpensePayment::query()->whereHas('claim', fn ($query) => $query->where('claim_number', 'LEDGER-PDF-1'))
        ->update(['payment_reference' => 'PAY-LEDGER-1']);
    ExpensePayment::query()->whereHas('claim', fn ($query) => $query->where('claim_number', 'LEDGER-PDF-2'))
        ->update(['payment_reference' => 'PAY-LEDGER-2']);

    $query = 'report=ledger&center_id='.$org['centerA']->id.'&period=all_time&download=1';
    $web = $this->actingAs($org['admin'])
        ->get('/admin/financial-reports/export.pdf?'.$query)
        ->assertOk();
    $mobile = $this->actingAs($org['admin'], 'sanctum')
        ->get('/api/financial-reports/pdf?'.$query)
        ->assertOk();

    expect($web->headers->get('content-type'))->toContain('pdf')
        ->and($mobile->headers->get('content-type'))->toContain('pdf')
        ->and(preg_replace('/\/(CreationDate|ModDate|ID).*/', '', $web->getContent()))
        ->toBe(preg_replace('/\/(CreationDate|ModDate|ID).*/', '', $mobile->getContent()));

    $text = expenseLedgerPdfText($web->getContent());
    $heading = strpos($text, 'EXPENSES LEDGER REPORT');
    $serial = strpos($text, 'Sr. No.');
    $paymentId = strpos($text, 'Payment ID', $serial ?: 0);
    $date = strpos($text, ' Date ', $paymentId ?: 0);
    $vendor = strpos($text, 'Vendor', $date ?: 0);
    $particulars = strpos($text, 'Particulars', $vendor ?: 0);
    $type = strpos($text, 'Type', $particulars ?: 0);
    $category = strpos($text, 'Category', $type ?: 0);
    $amount = strpos($text, 'Amount', $category ?: 0);
    $paymentDate = strpos($text, 'Payment Date', $amount ?: 0);
    $paymentMode = strpos($text, 'Payment Mode', $paymentDate ?: 0);
    $paymentStatus = strpos($text, 'Payment Status', $paymentMode ?: 0);

    expect($text)->toContain('EXPENSES LEDGER REPORT')
        ->and($text)->not->toContain('EXPENSE LEDGER REPORT')
        ->and($text)->not->toContain('Expense Date')
        ->and($text)->toContain('Asset Expenses')
        ->and($text)->toContain('Operating Expenses')
        ->and($text)->toContain('Total Expenses')
        ->and($text)->toContain('Grand Total')
        ->and($heading)->not->toBeFalse()
        ->and($serial)->toBeGreaterThan($heading)
        ->and($paymentId)->toBeGreaterThan($serial)
        ->and($date)->toBeGreaterThan($paymentId)
        ->and($vendor)->toBeGreaterThan($date)
        ->and($particulars)->toBeGreaterThan($vendor)
        ->and($type)->toBeGreaterThan($particulars)
        ->and($category)->toBeGreaterThan($type)
        ->and($amount)->toBeGreaterThan($category)
        ->and($paymentDate)->toBeGreaterThan($amount)
        ->and($paymentMode)->toBeGreaterThan($paymentDate)
        ->and($paymentStatus)->toBeGreaterThan($paymentMode);

    $document = app(CenterFinancialReportService::class)->expenseLedgerDocument($org['admin'], [
        'center_id' => $org['centerA']->id,
        'period' => 'all_time',
        'exclude_fund_interest' => true,
        'expense_type' => 'all',
    ]);

    expect($document['title'])->toBe('EXPENSE LEDGER REPORT')
        ->and($document['columns'])->toBe(['Payment ID', 'Expense Date', 'Particulars', 'Type', 'Category', 'Vendor', 'Amount', 'Payment Date', 'Payment Mode', 'Payment Status'])
        ->and($document['grand_total_raw'])->toBe('2000.00')
        ->and($document['rows'])->toHaveCount(2);
});

it('keeps the expenses ledger excel export on the existing columns', function () {
    $org = seedOrg();
    reportPaidClaim($org, 'LEDGER-XLS-1', '500.00', '2026-12-12');

    $response = $this->actingAs($org['admin'])
        ->get('/admin/financial-reports/export.xlsx?report=ledger&center_id='.$org['centerA']->id.'&period=all_time')
        ->assertOk();

    $path = $response->getFile()->getPathname();
    $zip = new ZipArchive;
    expect($zip->open($path))->toBeTrue();
    $strings = (string) $zip->getFromName('xl/sharedStrings.xml');
    $zip->close();

    expect($strings)->toContain('EXPENSE LEDGER REPORT')
        ->and($strings)->toContain('Expense Date')
        ->and($strings)->toContain('Payment ID')
        ->and($strings)->not->toContain('EXPENSES LEDGER REPORT')
        ->and($strings)->not->toContain('Sr. No.');
});

it('numbers expenses ledger pdf rows continuously across pages for authorized roles', function () {
    $org = seedOrg();
    for ($i = 1; $i <= 36; $i++) {
        reportPaidClaim($org, 'LEDGER-PAGE-'.$i, '100.00', '2026-12-'.str_pad((string) (($i % 28) + 1), 2, '0', STR_PAD_LEFT));
    }

    $coordinator = expenseLedgerRoleUser(UserRole::CenterCoordinator->value, [$org['centerA']->id]);
    $finance = expenseLedgerRoleUser(UserRole::FinanceTeam->value, [$org['centerA']->id]);

    $document = app(CenterFinancialReportService::class)->expenseLedgerDocument($org['director'], [
        'center_id' => $org['centerA']->id,
        'period' => 'all_time',
        'exclude_fund_interest' => true,
        'expense_type' => 'all',
    ]);
    $html = view('expenses.expense-ledger-report', array_merge($document, [
        'title' => 'EXPENSES LEDGER REPORT',
    ]))->render();

    expect($document['rows'])->toHaveCount(36)
        ->and($html)->toContain('EXPENSES LEDGER REPORT')
        ->and($html)->toContain('>1</td>')
        ->and($html)->toContain('>36</td>')
        ->and(substr_count($html, 'class="sr"'))->toBeGreaterThan(36);

    foreach ([$org['admin'], $org['director'], $org['centerManager'], $coordinator, $finance] as $user) {
        $this->actingAs($user)
            ->get('/admin/financial-reports/export.pdf?report=ledger&center_id='.$org['centerA']->id.'&period=all_time&download=1')
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }

    $this->actingAs($org['userA'], 'sanctum')
        ->get('/api/financial-reports/pdf?report=ledger&center_id='.$org['centerA']->id.'&download=1')
        ->assertForbidden();
});
