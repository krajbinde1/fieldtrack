<?php

declare(strict_types=1);

use App\Enums\ExpenseClaimStatus;
use App\Enums\ExpenseClassification;
use App\Enums\UserRole;
use App\Models\Center;
use App\Models\CenterIncome;
use App\Models\CenterWalletTransaction;
use App\Models\Employee;
use App\Models\ExpenseClaim;
use App\Models\ExpenseItem;
use App\Models\ExpensePaidDateAudit;
use App\Models\ExpensePayment;
use App\Models\IncomeAdjustment;
use App\Models\IncomeAdjustmentLine;
use App\Models\Scheme;
use App\Models\User;
use App\Services\Expenses\ExpenseInterestCalculator;
use App\Support\Money;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;

$app = require __DIR__.'/bootstrap_mysql.php';

$engine = (string) Illuminate\Support\Facades\DB::selectOne('select @@default_storage_engine as engine')->engine;
$isolation = (string) (Illuminate\Support\Facades\DB::selectOne('select @@tx_isolation as isolation')->isolation ?? '');
$version = (string) Illuminate\Support\Facades\DB::selectOne('select version() as version')->version;

if (strcasecmp($engine, 'InnoDB') !== 0) {
    fwrite(STDERR, "Concurrency test requires InnoDB row locking. Found {$engine}.\n");
    exit(2);
}

Artisan::call('migrate:fresh', ['--force' => true]);

$scheme = Scheme::query()->create(['name' => 'Concurrency Project', 'code' => 'CP', 'is_active' => true]);
$center = Center::query()->create(['scheme_id' => $scheme->id, 'name' => 'Concurrency Center', 'code' => 'CC', 'is_active' => true]);
$employee = Employee::query()->create([
    'center_id' => $center->id,
    'full_name' => 'Concurrency Emp',
    'mobile' => '9000000091',
    'salary_type' => 'salaried',
    'status' => true,
]);
$employeeUser = User::query()->create([
    'employee_id' => $employee->id,
    'name' => 'Concurrency Emp',
    'email' => 'concurrency-emp@test.local',
    'login_id' => '9000000091',
    'password' => Hash::make('Employee@123'),
    'role' => UserRole::Employee->value,
    'is_active' => true,
]);

$financeA = concurrencyFinance('Finance A', 'finance-a', $center->id);
$financeB = concurrencyFinance('Finance B', 'finance-b', $center->id);

$workDir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'skillnexus-income-concurrency-'.getmypid();
if (! is_dir($workDir) && ! mkdir($workDir, 0777, true) && ! is_dir($workDir)) {
    fwrite(STDERR, "Unable to create work directory.\n");
    exit(2);
}

$report = [
    'database' => [
        'driver' => 'mysql',
        'server' => $version,
        'engine' => $engine,
        'isolation' => $isolation,
        'database' => 'skillnexus_income_concurrency',
        'host' => '127.0.0.1',
    ],
    'scenarios' => [],
];

$report['scenarios'][] = runScenario(
    'same-income-and-principal',
    $workDir,
    $financeA,
    $financeB,
    $center,
    $employee,
    $employeeUser,
    incomeAmount: '1000.00',
    claims: [
        ['number' => 'EXP-CON-1', 'amount' => '1000.00', 'paid_on' => '2026-01-01'],
    ],
    requests: [
        ['claim' => 'EXP-CON-1', 'amount' => '800.00', 'key' => 'conc-a-1'],
        ['claim' => 'EXP-CON-1', 'amount' => '800.00', 'key' => 'conc-a-2'],
    ],
    expectedAllocated: '800.00',
    expectedActive: ['EXP-CON-1' => '200.00'],
);

$report['scenarios'][] = runScenario(
    'same-income-two-expenses',
    $workDir,
    $financeA,
    $financeB,
    $center,
    $employee,
    $employeeUser,
    incomeAmount: '1000.00',
    claims: [
        ['number' => 'EXP-CON-2A', 'amount' => '1000.00', 'paid_on' => '2026-01-01'],
        ['number' => 'EXP-CON-2B', 'amount' => '1000.00', 'paid_on' => '2026-01-02'],
    ],
    requests: [
        ['claim' => 'EXP-CON-2A', 'amount' => '700.00', 'key' => 'conc-b-1'],
        ['claim' => 'EXP-CON-2B', 'amount' => '700.00', 'key' => 'conc-b-2'],
    ],
    expectedAllocated: '700.00',
    expectedActive: null,
);

$report['scenarios'][] = runScenario(
    'two-incomes-same-principal',
    $workDir,
    $financeA,
    $financeB,
    $center,
    $employee,
    $employeeUser,
    incomeAmount: '1000.00',
    claims: [
        ['number' => 'EXP-CON-3', 'amount' => '1000.00', 'paid_on' => '2026-01-01'],
    ],
    requests: [
        ['claim' => 'EXP-CON-3', 'amount' => '800.00', 'key' => 'conc-c-1', 'income' => 0],
        ['claim' => 'EXP-CON-3', 'amount' => '800.00', 'key' => 'conc-c-2', 'income' => 1],
    ],
    expectedAllocated: '800.00',
    expectedActive: ['EXP-CON-3' => '200.00'],
    incomeCount: 2,
);

$failed = array_values(array_filter($report['scenarios'], fn (array $scenario): bool => $scenario['passed'] !== true));
$report['passed'] = $failed === [];
$reportPath = $workDir.DIRECTORY_SEPARATOR.'report.json';
file_put_contents($reportPath, json_encode($report, JSON_PRETTY_PRINT));
echo json_encode($report, JSON_PRETTY_PRINT), PHP_EOL;
echo "Report: {$reportPath}\n";
exit($report['passed'] ? 0 : 1);

function concurrencyFinance(string $name, string $login, int $centerId): User
{
    $user = User::query()->create([
        'name' => $name,
        'email' => $login.'@test.local',
        'login_id' => $login,
        'password' => Hash::make('Finance@123'),
        'role' => UserRole::FinanceTeam->value,
        'is_active' => true,
        'must_change_password' => false,
    ]);
    $user->financeCenters()->attach($centerId);

    return $user;
}

/**
 * @param  list<array{number: string, amount: string, paid_on: string}>  $claims
 * @param  list<array{claim: string, amount: string, key: string, income?: int}>  $requests
 * @param  array<string, string>|null  $expectedActive
 * @return array<string, mixed>
 */
function runScenario(
    string $name,
    string $workDir,
    User $financeA,
    User $financeB,
    Center $center,
    Employee $employee,
    User $employeeUser,
    string $incomeAmount,
    array $claims,
    array $requests,
    string $expectedAllocated,
    ?array $expectedActive,
    int $incomeCount = 1,
): array {
    $createdClaims = [];
    foreach ($claims as $claim) {
        $createdClaims[$claim['number']] = concurrencyClaim($center, $employee, $employeeUser, $claim['number'].'-'.$name, $claim['amount'], $claim['paid_on']);
    }

    $incomes = [];
    for ($i = 0; $i < $incomeCount; $i++) {
        $incomes[] = CenterIncome::query()->create([
            'center_id' => $center->id,
            'amount' => $incomeAmount,
            'income_date' => '2026-02-01',
            'category' => 'Fee collection',
            'reference' => 'UTR-'.$name.'-'.$i,
            'description' => $name,
            'status' => 'verified',
            'created_by_user_id' => $financeA->id,
            'idempotency_key' => 'income-'.$name.'-'.$i,
        ]);
    }

    $walletBefore = CenterWalletTransaction::query()->count();
    $paidDateAuditsBefore = ExpensePaidDateAudit::query()->count();
    $paymentsBefore = ExpensePayment::query()->get(['id', 'amount', 'paid_on'])->map(fn ($row) => $row->toArray())->all();

    $tokens = [
        $financeA->createToken('concurrency-'.$name.'-a')->plainTextToken,
        $financeB->createToken('concurrency-'.$name.'-b')->plainTextToken,
    ];
    $actors = [$financeA, $financeB];

    $goFile = $workDir.DIRECTORY_SEPARATOR.$name.'-go';
    @unlink($goFile);
    $processes = [];
    foreach ($requests as $index => $request) {
        $claim = $createdClaims[$request['claim']];
        $income = $incomes[$request['income'] ?? 0];
        $jobFile = $workDir.DIRECTORY_SEPARATOR.$name.'-job-'.$index.'.json';
        $readyFile = $workDir.DIRECTORY_SEPARATOR.$name.'-ready-'.$index;
        $resultFile = $workDir.DIRECTORY_SEPARATOR.$name.'-result-'.$index.'.json';
        @unlink($readyFile);
        @unlink($resultFile);
        file_put_contents($jobFile, json_encode([
            'token' => $tokens[$index],
            'payload' => [
                'center_id' => $center->id,
                'income_id' => $income->id,
                'effective_date' => '2026-02-01',
                'mode' => 'manual',
                'idempotency_key' => $request['key'].'-'.$name,
                'lines' => [
                    ['expense_claim_id' => $claim->id, 'amount' => $request['amount']],
                ],
            ],
        ]));
        $cmd = [
            PHP_BINARY,
            __DIR__.DIRECTORY_SEPARATOR.'income_allocation_worker.php',
            $jobFile,
            $readyFile,
            $goFile,
            $resultFile,
        ];
        $descriptors = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
        $proc = proc_open($cmd, $descriptors, $pipes, dirname(__DIR__, 2));
        if (! is_resource($proc)) {
            throw new RuntimeException('Unable to start worker '.$index);
        }
        fclose($pipes[0]);
        $processes[] = ['proc' => $proc, 'pipes' => $pipes, 'ready' => $readyFile, 'result' => $resultFile];
    }

    $deadline = microtime(true) + 30;
    foreach ($processes as $process) {
        while (! is_file($process['ready'])) {
            if (microtime(true) > $deadline) {
                throw new RuntimeException('Worker did not reach the start barrier.');
            }
            usleep(1000);
        }
    }
    file_put_contents($goFile, 'go');

    $results = [];
    foreach ($processes as $process) {
        stream_get_contents($process['pipes'][1]);
        $stderr = stream_get_contents($process['pipes'][2]);
        fclose($process['pipes'][1]);
        fclose($process['pipes'][2]);
        $code = proc_close($process['proc']);
        $decoded = is_file($process['result']) ? json_decode((string) file_get_contents($process['result']), true) : null;
        $results[] = [
            'exit' => $code,
            'stderr' => $stderr,
            'result' => $decoded,
        ];
    }

    $successes = array_values(array_filter($results, fn (array $row): bool => ($row['result']['status'] ?? 0) === 201));
    $failures = array_values(array_filter($results, function (array $row): bool {
        $status = (int) ($row['result']['status'] ?? 0);
        $message = json_encode($row['result']['body'] ?? []);

        return $status === 422 && (str_contains($message, 'available unadjusted income') || str_contains($message, 'remaining expense principal'));
    }));
    $overlapped = false;
    if (count($results) === 2 && isset($results[0]['result']['started'], $results[1]['result']['started'], $results[0]['result']['finished'], $results[1]['result']['finished'])) {
        $overlapped = $results[0]['result']['started'] < $results[1]['result']['finished']
            && $results[1]['result']['started'] < $results[0]['result']['finished'];
    }

    $incomeIds = array_map(fn (CenterIncome $income): int => $income->id, $incomes);
    $allocated = '0.00';
    foreach (IncomeAdjustmentLine::query()->whereIn('center_income_id', $incomeIds)->get() as $line) {
        $allocated = Money::add($allocated, (string) $line->amount);
    }
    $adjustmentCount = IncomeAdjustment::query()->whereIn('id', IncomeAdjustmentLine::query()->whereIn('center_income_id', $incomeIds)->pluck('income_adjustment_id'))->count();
    $lineCount = IncomeAdjustmentLine::query()->whereIn('center_income_id', $incomeIds)->count();

    $calculator = app(ExpenseInterestCalculator::class);
    $statements = [];
    $interestOk = true;
    foreach ($createdClaims as $number => $claim) {
        $fresh = $claim->fresh(['payment', 'items']);
        $statement = $calculator->statement($fresh, '2026-02-10');
        $statements[$number] = [
            'original_paid_amount' => $statement['original_paid_amount'],
            'adjusted_principal' => $statement['adjusted_principal'],
            'active_principal' => $statement['active_principal'],
            'accrued_interest' => $statement['accrued_interest'],
            'interest_status' => $statement['interest_status'],
            'payment_status' => $fresh->payment_status?->value,
            'payment_amount' => (string) $fresh->payment?->amount,
            'paid_on' => $fresh->payment?->paid_on?->toDateString(),
        ];
        if ($expectedActive !== null && isset($expectedActive[$number])) {
            $interestOk = $interestOk && $statement['active_principal'] === $expectedActive[$number];
        }
        if (Money::compare($statement['adjusted_principal'], $statement['original_paid_amount']) > 0) {
            $interestOk = false;
        }
        $expectedInterest = independentInterest($statement['original_paid_amount'], $fresh->actual_paid_date?->toDateString() ?? '2026-01-01', '2026-02-10', $statement['adjustments']);
        $statements[$number]['independent_interest'] = $expectedInterest;
        if ($statement['accrued_interest'] !== $expectedInterest) {
            $interestOk = false;
        }
        if ($fresh->payment_status?->value !== 'paid' || (string) $fresh->payment?->amount !== (string) $claim->total_amount) {
            $interestOk = false;
        }
    }

    $passed = count($successes) === 1
        && count($failures) === 1
        && $overlapped
        && $allocated === $expectedAllocated
        && $adjustmentCount === 1
        && $lineCount === 1
        && CenterWalletTransaction::query()->count() === $walletBefore
        && ExpensePaidDateAudit::query()->count() === $paidDateAuditsBefore
        && $interestOk;

    foreach ($incomes as $income) {
        $used = '0.00';
        foreach (IncomeAdjustmentLine::query()->where('center_income_id', $income->id)->get() as $line) {
            $used = Money::add($used, (string) $line->amount);
        }
        if (Money::compare($used, (string) $income->amount) > 0) {
            $passed = false;
        }
    }

    return [
        'name' => $name,
        'passed' => $passed,
        'overlapped' => $overlapped,
        'successes' => count($successes),
        'failures' => count($failures),
        'allocated' => $allocated,
        'expected_allocated' => $expectedAllocated,
        'adjustment_count' => $adjustmentCount,
        'line_count' => $lineCount,
        'wallet_transactions_unchanged' => CenterWalletTransaction::query()->count() === $walletBefore,
        'paid_date_audits_unchanged' => ExpensePaidDateAudit::query()->count() === $paidDateAuditsBefore,
        'payments_unchanged' => ExpensePayment::query()->get(['id', 'amount', 'paid_on'])->map(fn ($row) => $row->toArray())->all() === $paymentsBefore,
        'actors' => array_map(fn (User $user): string => $user->login_id, $actors),
        'results' => $results,
        'statements' => $statements,
    ];
}

function concurrencyClaim(Center $center, Employee $employee, User $employeeUser, string $number, string $amount, string $paidOn): ExpenseClaim
{
    $claim = ExpenseClaim::query()->create([
        'employee_id' => $employee->id,
        'center_id' => $center->id,
        'scheme_id' => $center->scheme_id,
        'created_by_user_id' => $employeeUser->id,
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
        'description' => $number.' title',
        'sort_order' => 0,
        'expense_classification' => ExpenseClassification::Operating,
    ]);
    ExpensePayment::query()->create([
        'expense_claim_id' => $claim->id,
        'center_id' => $center->id,
        'amount' => $amount,
        'payment_mode' => 'cash',
        'paid_on' => $paidOn,
        'paid_at' => $paidOn.' 10:00:00',
        'paid_by_name' => 'Finance',
    ]);

    return $claim->fresh(['payment', 'items']);
}

/**
 * @param  list<array<string, mixed>>  $lines
 */
function independentInterest(string $principal, string $paidDate, string $asOf, array $lines): string
{
    $start = new DateTimeImmutable($paidDate);
    $end = new DateTimeImmutable($asOf);
    $active = Money::minor($principal);
    $numerator = 0;
    for ($day = $start; $day <= $end; $day = $day->modify('+1 day')) {
        $key = $day->format('Y-m-d');
        foreach ($lines as $line) {
            if (($line['effective_date'] ?? null) === $key && empty($line['reversed_on'])) {
                $active -= Money::minor((string) $line['amount']);
                if ($active < 0) {
                    $active = 0;
                }
            }
        }
        $numerator += $active * 200;
    }
    $denominator = 100 * 100 * 30;

    return Money::fromMinor(intdiv($numerator + intdiv($denominator, 2), $denominator));
}
