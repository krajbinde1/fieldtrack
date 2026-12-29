<?php

declare(strict_types=1);

use App\Enums\ExpenseClaimStatus;
use App\Enums\ExpenseClassification;
use App\Enums\UserRole;
use App\Models\Center;
use App\Models\CenterWalletTransaction;
use App\Models\Employee;
use App\Models\ExpenseApproval;
use App\Models\ExpenseClaim;
use App\Models\ExpenseItem;
use App\Models\ExpensePayment;
use App\Models\Scheme;
use App\Models\User;
use App\Services\Expenses\ExpenseInterestCalculator;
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

$scheme = Scheme::query()->create(['name' => 'Payment Race Project', 'code' => 'PR', 'is_active' => true]);
$center = Center::query()->create(['scheme_id' => $scheme->id, 'name' => 'Payment Race Center', 'code' => 'PRC', 'is_active' => true]);
$employee = Employee::query()->create([
    'center_id' => $center->id,
    'full_name' => 'Payment Race Emp',
    'mobile' => '9000000092',
    'salary_type' => 'salaried',
    'status' => true,
]);
$employeeUser = User::query()->create([
    'employee_id' => $employee->id,
    'name' => 'Payment Race Emp',
    'email' => 'payment-race-emp@test.local',
    'login_id' => '9000000092',
    'password' => Hash::make('Employee@123'),
    'role' => UserRole::Employee->value,
    'is_active' => true,
]);
$director = User::query()->create([
    'name' => 'Payment Race Director',
    'email' => 'payment-race-director@test.local',
    'login_id' => 'paymentracedirector',
    'password' => Hash::make('Director@123'),
    'role' => UserRole::Director->value,
    'is_active' => true,
]);
$financePay = paymentRaceFinance('Race Pay Finance', 'racepayfinance', $center->id);
$financeReject = paymentRaceFinance('Race Reject Finance', 'racerejectfinance', $center->id);

$workDir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'skillnexus-payment-rejection-'.getmypid();
if (! is_dir($workDir) && ! mkdir($workDir, 0777, true) && ! is_dir($workDir)) {
    fwrite(STDERR, "Unable to create work directory.\n");
    exit(2);
}

$claim = paymentRacePendingClaim($center, $employee, $employeeUser, $director, 'EXP-RACE-1');
$tokens = [
    'pay' => $financePay->createToken('payment-race-pay')->plainTextToken,
    'reject' => $financeReject->createToken('payment-race-reject')->plainTextToken,
];

$jobs = [
    'pay' => [
        'token' => $tokens['pay'],
        'path' => '/api/finance/expenses/'.$claim->id.'/pay',
        'payload' => [
            'completion_method' => 'vendor_payment',
            'amount' => 250,
            'payment_mode' => 'cash',
            'paid_on' => '2026-12-18',
        ],
    ],
    'reject' => [
        'token' => $tokens['reject'],
        'path' => '/api/finance/expenses/'.$claim->id.'/reject',
        'payload' => [
            'remarks' => 'Concurrent finance rejection',
        ],
    ],
];

$goFile = $workDir.DIRECTORY_SEPARATOR.'go';
@unlink($goFile);
$processes = [];
foreach ($jobs as $name => $job) {
    $jobFile = $workDir.DIRECTORY_SEPARATOR.$name.'-job.json';
    $readyFile = $workDir.DIRECTORY_SEPARATOR.$name.'-ready';
    $resultFile = $workDir.DIRECTORY_SEPARATOR.$name.'-result.json';
    @unlink($readyFile);
    @unlink($resultFile);
    file_put_contents($jobFile, json_encode($job));
    $cmd = [
        PHP_BINARY,
        __DIR__.DIRECTORY_SEPARATOR.'payment_rejection_worker.php',
        $jobFile,
        $readyFile,
        $goFile,
        $resultFile,
    ];
    $descriptors = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
    $proc = proc_open($cmd, $descriptors, $pipes, dirname(__DIR__, 2));
    if (! is_resource($proc)) {
        fwrite(STDERR, "Unable to start {$name} worker.\n");
        exit(2);
    }
    fclose($pipes[0]);
    $processes[$name] = ['proc' => $proc, 'pipes' => $pipes, 'ready' => $readyFile, 'result' => $resultFile];
}

$deadline = microtime(true) + 30;
foreach ($processes as $process) {
    while (! is_file($process['ready'])) {
        if (microtime(true) > $deadline) {
            fwrite(STDERR, "Worker did not reach the start barrier.\n");
            exit(2);
        }
        usleep(1000);
    }
}
file_put_contents($goFile, 'go');

$results = [];
foreach ($processes as $name => $process) {
    stream_get_contents($process['pipes'][1]);
    $stderr = stream_get_contents($process['pipes'][2]);
    fclose($process['pipes'][1]);
    fclose($process['pipes'][2]);
    $code = proc_close($process['proc']);
    $decoded = is_file($process['result']) ? json_decode((string) file_get_contents($process['result']), true) : null;
    $results[$name] = [
        'exit' => $code,
        'stderr' => $stderr,
        'result' => $decoded,
    ];
}

$fresh = $claim->fresh(['payment', 'approvals']);
$payOk = (int) ($results['pay']['result']['status'] ?? 0) === 200;
$rejectOk = (int) ($results['reject']['result']['status'] ?? 0) === 200;
$payFailed = in_array((int) ($results['pay']['result']['status'] ?? 0), [403, 422], true);
$rejectFailed = in_array((int) ($results['reject']['result']['status'] ?? 0), [403, 422], true);
$overlapped = isset($results['pay']['result']['started'], $results['reject']['result']['started'], $results['pay']['result']['finished'], $results['reject']['result']['finished'])
    && $results['pay']['result']['started'] < $results['reject']['result']['finished']
    && $results['reject']['result']['started'] < $results['pay']['result']['finished'];

$paid = $fresh->payment_status?->value === 'paid';
$rejected = $fresh->status === ExpenseClaimStatus::Rejected;
$paymentCount = ExpensePayment::query()->where('expense_claim_id', $fresh->id)->count();
$walletCount = CenterWalletTransaction::query()->where('expense_id', $fresh->id)->count();
$interestPaid = app(ExpenseInterestCalculator::class)->isPaid($fresh);

$exclusive = ($payOk xor $rejectOk) && (($payOk && $payFailed === false && $rejectFailed) || ($rejectOk && $rejectFailed === false && $payFailed));
$accountingOk = $paid
    ? ($paymentCount === 1 && ! $rejected && $walletCount === 0 && $interestPaid)
    : ($rejected && $paymentCount === 0 && $walletCount === 0 && ! $interestPaid && $fresh->payment_status?->value === 'unpaid');

$report = [
    'database' => [
        'driver' => 'mysql',
        'server' => $version,
        'engine' => $engine,
        'isolation' => $isolation,
        'database' => 'skillnexus_income_concurrency',
        'host' => '127.0.0.1',
    ],
    'passed' => $exclusive && $accountingOk && $overlapped,
    'overlapped' => $overlapped,
    'exclusive' => $exclusive,
    'accounting_ok' => $accountingOk,
    'claim' => [
        'id' => $fresh->id,
        'status' => $fresh->status?->value,
        'payment_status' => $fresh->payment_status?->value,
        'payment_count' => $paymentCount,
        'wallet_count' => $walletCount,
        'interest_paid' => $interestPaid,
    ],
    'results' => $results,
];

$reportPath = $workDir.DIRECTORY_SEPARATOR.'report.json';
file_put_contents($reportPath, json_encode($report, JSON_PRETTY_PRINT));
echo json_encode($report, JSON_PRETTY_PRINT), PHP_EOL;
echo "Report: {$reportPath}\n";
exit($report['passed'] ? 0 : 1);

function paymentRaceFinance(string $name, string $login, int $centerId): User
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

function paymentRacePendingClaim(Center $center, Employee $employee, User $employeeUser, User $director, string $number): ExpenseClaim
{
    $claim = ExpenseClaim::query()->create([
        'employee_id' => $employee->id,
        'center_id' => $center->id,
        'scheme_id' => $center->scheme_id,
        'created_by_user_id' => $employeeUser->id,
        'claim_number' => $number,
        'status' => ExpenseClaimStatus::Approved,
        'payment_status' => 'unpaid',
        'payment_type' => 'vendor_payment',
        'current_level' => 3,
        'total_amount' => '250.00',
        'submitted_at' => now(),
        'final_approved_at' => now(),
        'expense_classification' => ExpenseClassification::Operating,
        'required_director_user_ids' => [$director->id],
    ]);
    ExpenseItem::query()->create([
        'expense_claim_id' => $claim->id,
        'expense_date' => '2026-12-14',
        'type' => 'food',
        'amount' => '250.00',
        'description' => $number.' title',
        'sort_order' => 0,
    ]);
    foreach ([
        [1, $employeeUser, 'Center Manager'],
        [2, $employeeUser, 'Center Coordinator'],
        [3, $director, 'Director'],
    ] as [$level, $user, $role]) {
        ExpenseApproval::query()->create([
            'expense_claim_id' => $claim->id,
            'level' => $level,
            'action' => 'approved',
            'user_id' => $level === 3 ? $director->id : $user->id,
            'approver_name' => $level === 3 ? $director->name : $role,
            'role' => $role,
        ]);
    }

    return $claim->fresh(['approvals', 'items']);
}
