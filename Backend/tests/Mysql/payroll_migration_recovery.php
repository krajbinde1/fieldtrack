<?php

/**
 * Local MariaDB/MySQL recovery check for the payroll migration.
 * Creates only databases named skillnexus_hotfix_* on 127.0.0.1.
 * Does not connect to production and does not call migrate:fresh, migrate:reset, or migrate:rollback.
 */

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$host = '127.0.0.1';
$port = 3306;
$user = 'root';
$password = '';
$failures = [];

function check(bool $condition, string $message): void
{
    global $failures;

    if ($condition) {
        echo "OK  {$message}\n";

        return;
    }

    $failures[] = $message;
    echo "FAIL  {$message}\n";
}

function recreateDatabase(PDO $pdo, string $name): void
{
    if (! str_starts_with($name, 'skillnexus_hotfix_')) {
        throw new RuntimeException("Refusing to recreate database [{$name}].");
    }

    $pdo->exec('DROP DATABASE IF EXISTS `'.$name.'`');
    $pdo->exec('CREATE DATABASE `'.$name.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
}

function useDatabase(string $name): void
{
    config([
        'database.default' => 'mysql',
        'database.connections.mysql.host' => '127.0.0.1',
        'database.connections.mysql.port' => '3306',
        'database.connections.mysql.database' => $name,
        'database.connections.mysql.username' => 'root',
        'database.connections.mysql.password' => '',
        'database.connections.mysql.unix_socket' => '',
    ]);
    DB::purge('mysql');
    DB::setDefaultConnection('mysql');
    DB::reconnect('mysql');
}

function migrationFiles(): array
{
    $files = glob(database_path('migrations/*.php')) ?: [];
    sort($files, SORT_STRING);

    return $files;
}

function runMigration(string $path): void
{
    $code = Artisan::call('migrate', [
        '--force' => true,
        '--path' => 'database/migrations/'.basename($path),
        '--no-interaction' => true,
    ]);
    $output = trim(Artisan::output());

    if ($code !== 0) {
        throw new RuntimeException($output === '' ? "Migration failed: {$path}" : $output);
    }
}

function runFiles(array $files): void
{
    foreach ($files as $file) {
        runMigration($file);
    }
}

function rowCounts(): array
{
    $counts = [];
    foreach (Schema::getTableListing(DB::getDatabaseName(), false) as $table) {
        $name = is_array($table) ? ($table['name'] ?? '') : (string) $table;
        if ($name === '' || $name === 'migrations') {
            continue;
        }
        $counts[$name] = (int) DB::table($name)->count();
    }
    ksort($counts);

    return $counts;
}

function longIdentifiers(): array
{
    $database = DB::getDatabaseName();
    $rows = DB::select(
        'select table_name as table_name, index_name as identifier, char_length(index_name) as length_chars
         from information_schema.statistics
         where table_schema = ? and char_length(index_name) > 64
         group by table_name, index_name
         union
         select table_name, constraint_name, char_length(constraint_name)
         from information_schema.table_constraints
         where table_schema = ? and char_length(constraint_name) > 64
         union
         select table_name, column_name, char_length(column_name)
         from information_schema.columns
         where table_schema = ? and char_length(column_name) > 64',
        [$database, $database, $database]
    );

    return array_map(static fn ($row) => "{$row->table_name}.{$row->identifier} ({$row->length_chars})", $rows);
}

$server = new PDO(
    "mysql:host={$host};port={$port}",
    $user,
    $password,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
);
$version = (string) $server->query('SELECT VERSION()')->fetchColumn();
echo "Server {$version} on {$host}\n";

recreateDatabase($server, 'skillnexus_hotfix_probe');
useDatabase('skillnexus_hotfix_probe');
DB::statement('create table hotfix_long_name_probe (id bigint unsigned primary key, employee_id bigint unsigned, attendance_date date, status varchar(40))');
$longNameRejected = false;
try {
    DB::statement('create index attendance_correction_requests_employee_id_attendance_date_status_index on hotfix_long_name_probe (employee_id, attendance_date, status)');
} catch (Throwable $exception) {
    $longNameRejected = str_contains($exception->getMessage(), '1059')
        || str_contains($exception->getMessage(), 'too long');
}
check($longNameRejected, 'MariaDB rejects the 70-character generated index name');
check(strlen('attendance_correction_requests_employee_id_attendance_date_status_index') > 64, 'failing index name exceeds 64 characters');
check(strlen('acr_emp_date_status_idx') <= 64, 'replacement index name is within 64 characters');

$files = migrationFiles();
$payrollFile = database_path('migrations/2026_12_17_180000_create_payroll_tables.php');
$futureDeletionFile = database_path('migrations/2026_12_17_231500_extend_account_deletion_requests.php');
$beforePayroll = array_values(array_filter(
    $files,
    static fn (string $file) => basename($file) < '2026_12_17_180000_create_payroll_tables.php'
));
$productionAfter = array_values(array_filter(
    $files,
    static fn (string $file) => basename($file) > '2026_12_17_180000_create_payroll_tables.php'
        && basename($file) !== '2026_12_17_231500_extend_account_deletion_requests.php'
));

echo "\nPartial installation\n";
recreateDatabase($server, 'skillnexus_hotfix_partial');
useDatabase('skillnexus_hotfix_partial');
runFiles($beforePayroll);

Schema::table('employees', function (Blueprint $table): void {
    $table->date('last_working_date')->nullable()->after('joining_date');
});

Schema::create('center_payroll_settings', function (Blueprint $table): void {
    $table->id();
    $table->foreignId('center_id')->constrained()->restrictOnDelete();
    $table->string('structure_method', 32);
    $table->string('calculation_method', 40)->default('actual_calendar_days');
    $table->json('weekly_off_days');
    $table->date('effective_from');
    $table->string('employer_name');
    $table->string('logo_path')->nullable();
    $table->json('statutory_lines')->nullable();
    $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
    $table->timestamps();
    $table->unique(['center_id', 'effective_from']);
});

Schema::create('employee_salary_structures', function (Blueprint $table): void {
    $table->id();
    $table->foreignId('employee_id')->constrained()->restrictOnDelete();
    $table->foreignId('center_id')->constrained()->restrictOnDelete();
    $table->string('structure_method', 32);
    $table->decimal('monthly_gross', 14, 2);
    $table->json('components')->nullable();
    $table->json('statutory_lines')->nullable();
    $table->date('effective_from');
    $table->string('revision_reason')->nullable();
    $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
    $table->timestamps();
    $table->unique(['employee_id', 'effective_from']);
});

Schema::create('employee_bank_details', function (Blueprint $table): void {
    $table->id();
    $table->foreignId('employee_id')->constrained()->restrictOnDelete();
    $table->string('account_holder_name');
    $table->string('bank_name');
    $table->string('account_number');
    $table->string('ifsc_code', 11);
    $table->string('branch_name');
    $table->boolean('is_current')->default(true);
    $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
    $table->timestamps();
    $table->index(['employee_id', 'is_current']);
});

Schema::create('center_holidays', function (Blueprint $table): void {
    $table->id();
    $table->foreignId('center_id')->constrained()->restrictOnDelete();
    $table->string('name');
    $table->date('holiday_date');
    $table->boolean('is_paid')->default(true);
    $table->boolean('is_active')->default(true);
    $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
    $table->timestamps();
    $table->unique(['center_id', 'holiday_date']);
});

Schema::create('attendance_correction_requests', function (Blueprint $table): void {
    $table->id();
    $table->foreignId('employee_id')->constrained()->restrictOnDelete();
    $table->foreignId('center_id')->constrained()->restrictOnDelete();
    $table->date('attendance_date');
    $table->string('original_status')->nullable();
    $table->string('original_punch_in', 8)->nullable();
    $table->string('original_punch_out', 8)->nullable();
    $table->string('requested_status');
    $table->string('requested_punch_in', 8)->nullable();
    $table->string('requested_punch_out', 8)->nullable();
    $table->text('reason');
    $table->string('evidence_path')->nullable();
    $table->string('status', 40);
    $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
    $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
    $table->timestamp('decided_at')->nullable();
    $table->text('rejection_reason')->nullable();
    $table->timestamps();
});

$schemeTable = Schema::hasTable('schemes') ? 'schemes' : 'projects';
$schemeId = DB::table($schemeTable)->insertGetId([
    'name' => 'Hotfix Sentinel Scheme',
    'code' => 'HFS',
    'is_active' => 1,
    'created_at' => now(),
    'updated_at' => now(),
]);
$centerParent = Schema::hasColumn('centers', 'scheme_id') ? 'scheme_id' : 'project_id';
$centerId = DB::table('centers')->insertGetId([
    $centerParent => $schemeId,
    'name' => 'Hotfix Sentinel Center',
    'code' => 'HFC',
    'is_active' => 1,
    'created_at' => now(),
    'updated_at' => now(),
]);
$employeeId = DB::table('employees')->insertGetId([
    'employee_code' => 'HFS-1',
    'center_id' => $centerId,
    'full_name' => 'Hotfix Sentinel',
    'mobile' => '9000000099',
    'joining_date' => '2024-01-01',
    'last_working_date' => '2026-12-01',
    'status' => 1,
    'created_at' => now(),
    'updated_at' => now(),
]);
DB::table('attendances')->insert([
    'employee_id' => $employeeId,
    'attendance_date' => '2026-12-01',
    'attendance_status' => 'Present',
    'approval_status' => 'Pending',
    'created_at' => now(),
    'updated_at' => now(),
]);
DB::table('center_payroll_settings')->insert([
    'center_id' => $centerId,
    'structure_method' => 'gross',
    'calculation_method' => 'actual_calendar_days',
    'weekly_off_days' => json_encode(['sunday']),
    'effective_from' => '2026-04-01',
    'employer_name' => 'Sentinel Employer',
    'created_at' => now(),
    'updated_at' => now(),
]);
DB::table('center_holidays')->insert([
    'center_id' => $centerId,
    'name' => 'Sentinel Holiday',
    'holiday_date' => '2026-12-25',
    'created_at' => now(),
    'updated_at' => now(),
]);
$correctionId = DB::table('attendance_correction_requests')->insertGetId([
    'employee_id' => $employeeId,
    'center_id' => $centerId,
    'attendance_date' => '2026-12-01',
    'requested_status' => 'Present',
    'reason' => 'Sentinel correction',
    'status' => 'pending',
    'created_at' => now(),
    'updated_at' => now(),
]);

$before = rowCounts();
check(! Schema::hasColumn('center_payroll_settings', 'notes'), 'partial payroll settings table is missing the notes column');
check(! Schema::hasIndex('attendance_correction_requests', ['employee_id', 'attendance_date', 'status']), 'partial correction table has no composite index');
check(! DB::table('migrations')->where('migration', '2026_12_17_180000_create_payroll_tables')->exists(), 'failed payroll migration is not recorded');

runMigration($payrollFile);
runFiles($productionAfter);

$after = rowCounts();
foreach ($before as $table => $count) {
    $later = $after[$table] ?? 0;
    check($later >= $count, "row count preserved for {$table} ({$count} -> {$later})");
}

check(DB::table('employees')->where('id', $employeeId)->value('full_name') === 'Hotfix Sentinel', 'employee name preserved');
check((string) DB::table('employees')->where('id', $employeeId)->value('last_working_date') === '2026-12-01', 'employee last working date preserved');
check(DB::table('attendances')->where('employee_id', $employeeId)->count() === 1, 'attendance row preserved');
check(DB::table('center_payroll_settings')->where('employer_name', 'Sentinel Employer')->count() === 1, 'payroll settings row preserved');
check(Schema::hasColumn('center_payroll_settings', 'notes'), 'missing notes column was added');
check(Schema::hasColumn('center_payroll_settings', 'employer_address'), 'employer branding column was added');
check(DB::table('center_holidays')->where('name', 'Sentinel Holiday')->count() === 1, 'holiday row preserved');
check(DB::table('attendance_correction_requests')->where('id', $correctionId)->value('reason') === 'Sentinel correction', 'correction request preserved');
check(Schema::hasIndex('attendance_correction_requests', 'acr_emp_date_status_idx'), 'short correction index exists');
check(! Schema::hasIndex('attendance_correction_requests', 'attendance_correction_requests_employee_id_attendance_date_status_index'), 'long correction index was not created');
check(Schema::hasTable('payroll_runs'), 'payroll runs table created during recovery');
check(Schema::hasTable('payroll_audit_logs'), 'payroll audit table created during recovery');
check(DB::table('migrations')->where('migration', '2026_12_17_180000_create_payroll_tables')->exists(), 'payroll migration recorded after recovery');
check(longIdentifiers() === [], 'partial database has no identifier longer than 64 characters: '.implode(', ', longIdentifiers()));

echo "\nFresh installation\n";
recreateDatabase($server, 'skillnexus_hotfix_fresh');
useDatabase('skillnexus_hotfix_fresh');
runFiles($beforePayroll);
runMigration($payrollFile);
runFiles($productionAfter);

check(Schema::hasIndex('attendance_correction_requests', 'acr_emp_date_status_idx'), 'fresh install creates the short correction index');
check(Schema::hasTable('payroll_payments'), 'fresh install creates payroll payments');
check(Schema::hasColumn('employees', 'last_working_date'), 'fresh install adds last working date');
check(Schema::hasColumn('device_tokens', 'firebase_project_id'), 'fresh install adds the firebase project column');
check(Schema::hasTable('account_deletion_requests'), 'fresh install creates account deletion requests');
check(longIdentifiers() === [], 'fresh database has no identifier longer than 64 characters: '.implode(', ', longIdentifiers()));

$payrollMigration = require $payrollFile;
$rollbackBlocked = false;
try {
    $payrollMigration->down();
} catch (RuntimeException $exception) {
    $rollbackBlocked = str_contains($exception->getMessage(), 'disabled');
}
check($rollbackBlocked, 'payroll rollback is refused');
check(Schema::hasTable('payroll_runs'), 'refused rollback leaves payroll tables in place');

if (is_file($futureDeletionFile)) {
    echo "\nUncommitted account-deletion extension\n";
    runMigration($futureDeletionFile);
    check(Schema::hasTable('account_deletion_request_events'), 'future deletion events table can be created');
    check(longIdentifiers() === [], 'future deletion migration adds no identifier longer than 64 characters: '.implode(', ', longIdentifiers()));
}

echo "\n";
if ($failures !== []) {
    echo count($failures)." check(s) failed.\n";
    exit(1);
}

echo "All MySQL recovery checks passed.\n";
exit(0);
