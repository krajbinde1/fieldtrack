<?php

use App\Enums\UserRole;
use App\Filament\Pages\PayrollPage;
use App\Models\Attendance;
use App\Models\AttendanceCorrectionRequest;
use App\Models\CenterWalletTransaction;
use App\Models\Employee;
use App\Models\FinalSettlement;
use App\Models\PayrollAuditLog;
use App\Models\PayrollPayment;
use App\Models\PayrollPaymentBatch;
use App\Models\PayrollRun;
use App\Models\SalaryAdvanceLedger;
use App\Models\User;
use App\Services\Payroll\PayrollAccess;
use App\Services\Payroll\PayrollCalculator;
use App\Services\Payroll\PayrollException;
use App\Services\Payroll\PayrollReportService;
use App\Services\Payroll\PayrollService;
use Livewire\Livewire;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;

function payrollInput(int $year, int $month, array $overrides = []): array
{
    $start = Carbon::create($year, $month, 1);
    $days = [];
    for ($date = $start->copy(); $date->lte($start->copy()->endOfMonth()); $date->addDay()) {
        $days[$date->toDateString()] = ['attendance' => 'Present'];
    }

    return array_merge([
        'year' => $year,
        'month' => $month,
        'today' => $start->copy()->addMonth()->toDateString(),
        'joining_date' => $start->toDateString(),
        'last_working_date' => null,
        'weekly_off_days' => [0],
        'holidays' => [],
        'structures' => [[
            'id' => 1,
            'effective_from' => $start->toDateString(),
            'monthly_gross' => '31000.00',
            'components' => [],
            'statutory_lines' => [],
            'structure_method' => 'simple',
        ]],
        'days' => $days,
        'incentive' => 0,
        'bonus' => 0,
        'additional' => 0,
        'other_deduction' => 0,
        'advance_available' => 0,
        'advance_scheduled' => 0,
    ], $overrides);
}

it('pays the full salary for 28, 29, 30 and 31 day months when every day is payable', function (int $year, int $month, int $days) {
    $result = app(PayrollCalculator::class)->calculate(payrollInput($year, $month));

    expect($result['calendar_days'])->toBe($days)
        ->and($result['earned_salary'])->toBe('31000.00')
        ->and($result['attendance_deduction'])->toBe('0.00')
        ->and($result['net_payable'])->toBe('31000.00');
})->with([
    '28 day month' => [2025, 2, 28],
    '29 day leap month' => [2024, 2, 29],
    '30 day month' => [2026, 4, 30],
    '31 day month' => [2026, 3, 31],
]);

it('deducts one absent day and keeps earned salary plus deduction equal to gross', function () {
    $input = payrollInput(2026, 3);
    $input['days']['2026-03-04']['attendance'] = 'Absent';
    $result = app(PayrollCalculator::class)->calculate($input);

    expect($result['absent_days'])->toBe(1)
        ->and(Money::add($result['earned_salary'], $result['attendance_deduction']))->toBe('31000.00')
        ->and(Money::compare($result['attendance_deduction'], '0') > 0)->toBeTrue();
});

it('counts a half day, paid leave, unpaid leave, weekly off and paid holiday once', function () {
    $input = payrollInput(2026, 3);
    $input['days']['2026-03-04'] = ['attendance' => 'Half Day'];
    $input['days']['2026-03-05'] = ['leave' => 'paid'];
    $input['days']['2026-03-06'] = ['leave' => 'unpaid'];
    $input['holidays']['2026-03-07'] = true;
    $input['days']['2026-03-07'] = ['attendance' => 'Present'];
    $result = app(PayrollCalculator::class)->calculate($input);

    expect($result['half_days'])->toBe(1)
        ->and($result['paid_leave_days'])->toBe(1)
        ->and($result['unpaid_leave_days'])->toBe(1)
        ->and($result['paid_holidays'])->toBe(1)
        ->and($result['weekly_offs'])->toBeGreaterThan(0)
        ->and(Money::add($result['earned_salary'], $result['attendance_deduction']))->toBe('31000.00');
});

it('prorates a mid-month joining, exit and salary revision without paying a full gross twice', function () {
    $joined = payrollInput(2026, 3, ['joining_date' => '2026-03-16']);
    $joinedResult = app(PayrollCalculator::class)->calculate($joined);
    expect($joinedResult['eligible_days'])->toBe(16)
        ->and(Money::compare($joinedResult['net_payable'], '31000.00') < 0)->toBeTrue();

    $exited = payrollInput(2026, 3, ['last_working_date' => '2026-03-10']);
    expect(app(PayrollCalculator::class)->calculate($exited)['eligible_days'])->toBe(10);

    $revised = payrollInput(2026, 3, [
        'structures' => [
            ['id' => 1, 'effective_from' => '2026-03-01', 'monthly_gross' => '20000.00', 'components' => [], 'statutory_lines' => [], 'structure_method' => 'simple'],
            ['id' => 2, 'effective_from' => '2026-03-16', 'monthly_gross' => '40000.00', 'components' => [], 'statutory_lines' => [], 'structure_method' => 'professional'],
        ],
    ]);
    $revision = app(PayrollCalculator::class)->calculate($revised);
    expect($revision['segments'])->toHaveCount(2)
        ->and(Money::compare($revision['net_payable'], '40000.00') < 0)->toBeTrue();
});

it('blocks a missing salary and keeps employer contributions out of net pay', function () {
    $missing = app(PayrollCalculator::class)->calculate(payrollInput(2026, 3, ['structures' => []]));
    expect($missing['missing_salary'])->toBeTrue()->and($missing['net_payable'])->toBe('0.00');

    $statutory = payrollInput(2026, 3);
    $statutory['structures'][0]['statutory_lines'] = [[
        'name' => 'Configured PF',
        'employee_monthly' => '1800.00',
        'employer_monthly' => '1800.00',
    ]];
    $result = app(PayrollCalculator::class)->calculate($statutory);
    expect($result['statutory_deduction'])->toBe('1800.00')
        ->and($result['employer_contribution'])->toBe('1800.00')
        ->and($result['net_payable'])->toBe('29200.00');
});

it('subtracts configured fixed deductions before statutory and advance recovery', function () {
    $input = payrollInput(2026, 3);
    $input['structures'][0]['fixed_deductions'] = [
        ['type' => 'Canteen', 'reason' => 'Monthly', 'amount' => '1000.00'],
    ];
    $result = app(PayrollCalculator::class)->calculate($input);

    expect($result['fixed_deductions'])->toBe('1000.00')
        ->and($result['net_payable'])->toBe('30000.00');
});

it('does not produce a negative salary when deductions exceed earnings', function () {
    $result = app(PayrollCalculator::class)->calculate(payrollInput(2026, 3, [
        'other_deduction' => '999999.00',
        'advance_available' => '5000.00',
        'advance_scheduled' => '5000.00',
    ]));

    expect($result['net_payable'])->toBe('0.00')
        ->and(Money::compare($result['other_deductions_unapplied'], '0') > 0)->toBeTrue()
        ->and(Money::compare($result['advance_unapplied'], '0') > 0)->toBeTrue();
});

it('runs the payroll approval, payment, advance and settlement workflow without touching the center wallet', function () {
    $org = seedOrg();
    $walletRows = CenterWalletTransaction::query()->count();
    $coordinator = User::create([
        'name' => 'Coordinator',
        'email' => 'coord@test.local',
        'login_id' => 'coord',
        'password' => Hash::make('Coord@123'),
        'role' => UserRole::CenterCoordinator->value,
        'is_active' => true,
    ]);
    $coordinator->coordinatedCenters()->attach($org['centerA']->id);
    $finance = User::create([
        'name' => 'Finance',
        'email' => 'finance-pay@test.local',
        'login_id' => 'financepay',
        'password' => Hash::make('Finance@123'),
        'role' => UserRole::FinanceTeam->value,
        'is_active' => true,
    ]);
    $finance->financeCenters()->attach($org['centerA']->id);
    $org['empA']->update(['joining_date' => '2026-01-01', 'designation' => 'Field Officer']);

    $service = app(PayrollService::class);
    $service->saveSettings($org['admin'], [
        'center_id' => $org['centerA']->id,
        'structure_method' => 'simple',
        'weekly_off_days' => [0],
        'effective_from' => '2026-03-01',
        'employer_name' => 'Param Rural Trust',
        'statutory_lines' => [],
    ]);
    expect(fn () => $service->saveSettings($org['admin'], [
        'center_id' => $org['centerA']->id,
        'structure_method' => 'simple',
        'effective_from' => '2026-04-01',
        'employer_name' => 'Param FieldTrack',
    ]))->toThrow(PayrollException::class);

    expect(fn () => $service->saveSalary($org['centerManager'], $org['empA'], [
        'monthly_gross' => '31000',
        'effective_from' => '2026-03-01',
    ]))->toThrow(PayrollException::class);

    $service->saveSalary($org['director'], $org['empA'], [
        'monthly_gross' => '31000',
        'effective_from' => '2026-03-01',
        'revision_reason' => 'Initial salary',
    ]);
    $start = Carbon::create(2026, 3, 1);
    for ($date = $start->copy(); $date->lte($start->copy()->endOfMonth()); $date->addDay()) {
        if ($date->isSunday()) {
            continue;
        }
        Attendance::query()->create([
            'employee_id' => $org['empA']->id,
            'attendance_date' => $date->toDateString(),
            'punch_in_time' => '09:00',
            'punch_out_time' => '18:00',
            'attendance_status' => 'Present',
        ]);
    }

    $run = $service->generate($org['centerManager'], $org['centerA']->id, 2026, 3);
    $line = $run->lines->firstWhere('employee_id', $org['empA']->id);
    expect($line->net_payable)->toBe('31000.00');
    $this->actingAs($org['centerManager'])
        ->get(route('admin.payroll.sheet.pdf', $run))
        ->assertOk();

    $service->submitCorrection($org['centerManager'], [
        'employee_id' => $org['empA']->id,
        'attendance_date' => '2026-03-04',
        'requested_status' => 'Half Day',
        'requested_punch_in' => '09:00',
        'requested_punch_out' => '13:00',
        'reason' => 'Punch was missed at site',
    ]);
    expect(fn () => $service->submitRun($org['centerManager'], $run->fresh()))->toThrow(PayrollException::class);

    $correction = $run->fresh();
    $pending = AttendanceCorrectionRequest::query()->first();
    expect(fn () => $service->decideCorrection($org['director'], $pending, 'approve'))->toThrow(PayrollException::class);
    $service->decideCorrection($coordinator, $pending, 'approve');
    expect(fn () => $service->decideCorrection($coordinator, $pending->fresh(), 'approve'))->toThrow(PayrollException::class);
    $service->decideCorrection($org['director'], $pending->fresh(), 'approve');

    $run = $service->generate($org['centerManager'], $org['centerA']->id, 2026, 3);
    $line = $run->lines->firstWhere('employee_id', $org['empA']->id);
    expect($line->snapshot['half_days'])->toBe(1)
        ->and(Money::compare($line->net_payable, '31000.00') < 0)->toBeTrue();

    $service->submitRun($org['centerManager'], $run);
    expect(fn () => $service->decideRun($org['director'], $run->fresh(), 'approve'))->toThrow(PayrollException::class);
    $service->decideRun($coordinator, $run->fresh(), 'approve');
    $service->decideRun($org['director'], $run->fresh(), 'approve');
    expect($run->fresh()->status)->toBe(PayrollRun::APPROVED);
    expect(fn () => $service->generate($org['centerManager'], $org['centerA']->id, 2026, 3))->toThrow(PayrollException::class);

    seedEmployeeBank($org['admin'], $org['empA']);
    $service->payLine($finance, $line->fresh(), [
        'amount' => $line->fresh()->net_payable,
        'payment_mode' => 'neft',
        'reference_number' => 'UTR123456',
        'payment_date' => '2026-04-02',
    ]);
    expect(fn () => $service->payLine($finance, $line->fresh(), [
        'amount' => '1.00',
        'payment_mode' => 'neft',
        'reference_number' => 'UTR123457',
        'payment_date' => '2026-04-02',
    ]))->toThrow(PayrollException::class);
    expect(CenterWalletTransaction::query()->count())->toBe($walletRows);

    $this->actingAs($org['userA'], 'sanctum')
        ->getJson('/api/payroll/slips')
        ->assertOk()
        ->assertJsonPath('data.0.id', $line->id);
    $this->actingAs($org['empB']->user ?? User::query()->where('login_id', '9000000002')->first(), 'sanctum')
        ->getJson('/api/payroll/slips/'.$line->id.'/pdf')
        ->assertForbidden();

    $advance = $service->requestAdvance($org['userA'], [
        'amount' => '2000',
        'reason' => 'Medical',
        'recovery_method' => 'full',
        'recovery_start' => '2026-05-01',
    ]);
    $service->decideAdvance($org['centerManager'], $advance, 'approve');
    $service->decideAdvance($coordinator, $advance->fresh(), 'approve');
    $service->decideAdvance($org['director'], $advance->fresh(), 'approve', ['approved_amount' => '2000']);
    $service->payAdvance($finance, $advance->fresh(), [
        'payment_mode' => 'neft',
        'reference_number' => 'ADV100',
        'payment_date' => '2026-04-03',
    ]);
    expect($service->advanceOutstanding($org['empA']->id))->toBe('2000.00');
    expect(CenterWalletTransaction::query()->count())->toBe($walletRows);

    $settlement = $service->startSettlement($org['centerManager'], [
        'employee_id' => $org['empA']->id,
        'last_working_date' => '2026-04-15',
        'exit_reason' => 'Resignation',
    ]);
    $service->decideSettlement($coordinator, $settlement, 'approve');
    $service->decideSettlement($org['director'], $settlement->fresh(), 'approve');
    $service->paySettlement($finance, $settlement->fresh(), [
        'payment_mode' => 'neft',
        'reference_number' => 'FNF100',
        'payment_date' => '2026-04-20',
    ]);
    expect($org['empA']->fresh()->status)->toBeFalse()
        ->and(FinalSettlement::query()->find($settlement->id)->status)->toBe(FinalSettlement::PAID)
        ->and(CenterWalletTransaction::query()->count())->toBe($walletRows);
});

it('records bulk salary payments, reopening and reversals without deleting the original payment', function () {
    $org = seedOrg();
    $coordinator = User::create([
        'name' => 'Coordinator Two',
        'email' => 'coord2@test.local',
        'login_id' => 'coord2',
        'password' => Hash::make('Coord@123'),
        'role' => UserRole::CenterCoordinator->value,
        'is_active' => true,
    ]);
    $coordinator->coordinatedCenters()->attach($org['centerA']->id);
    $finance = User::create([
        'name' => 'Finance Two',
        'email' => 'finance2@test.local',
        'login_id' => 'finance2',
        'password' => Hash::make('Finance@123'),
        'role' => UserRole::FinanceTeam->value,
        'is_active' => true,
    ]);
    $finance->financeCenters()->attach($org['centerA']->id);
    $empC = Employee::create([
        'center_id' => $org['centerA']->id,
        'full_name' => 'Emp C',
        'mobile' => '9000000003',
        'status' => true,
        'joining_date' => '2026-01-01',
    ]);
    $org['empA']->update(['joining_date' => '2026-01-01']);
    $service = app(PayrollService::class);
    $service->saveSettings($org['admin'], [
        'center_id' => $org['centerA']->id,
        'structure_method' => 'simple',
        'weekly_off_days' => [0],
        'effective_from' => '2026-04-01',
        'employer_name' => 'Demonstration Employer',
    ]);
    foreach ([$org['empA'], $empC] as $employee) {
        seedEmployeeBank($org['admin'], $employee);
        $service->saveSalary($org['director'], $employee, [
            'monthly_gross' => '31000',
            'effective_from' => '2026-04-01',
            'revision_reason' => 'Initial salary',
        ]);
        Attendance::query()->create([
            'employee_id' => $employee->id,
            'attendance_date' => '2026-04-01',
            'punch_in_time' => '09:00',
            'punch_out_time' => '18:00',
            'attendance_status' => 'Present',
        ]);
    }
    $approve = function (PayrollRun $run) use ($service, $org, $coordinator): PayrollRun {
        $service->submitRun($org['centerManager'], $run);
        $service->decideRun($coordinator, $run->fresh(), 'approve');
        $service->decideRun($org['director'], $run->fresh(), 'approve');

        return $run->fresh('lines');
    };
    $run = $approve($service->generate($org['centerManager'], $org['centerA']->id, 2026, 4));
    $ids = $run->lines->pluck('id')->all();
    $references = [];
    foreach ($ids as $id) {
        $references[$id] = 'UTR-'.$id;
    }
    $batch = $service->payBulk($finance, $run, [
        'line_ids' => $ids,
        'payment_mode' => 'neft',
        'payment_date' => '2026-05-02',
        'batch_reference' => 'BATCH-1',
        'references' => $references,
    ]);
    expect($batch)->toBeInstanceOf(PayrollPaymentBatch::class)
        ->and(PayrollPayment::query()->where('batch_id', $batch->id)->count())->toBe(2)
        ->and($run->fresh()->status)->toBe(PayrollRun::PAID);
    expect(fn () => $service->payBulk($finance, $run->fresh(), [
        'line_ids' => $ids,
        'payment_mode' => 'neft',
        'payment_date' => '2026-05-03',
        'batch_reference' => 'BATCH-2',
        'references' => $references,
    ]))->toThrow(PayrollException::class);
    expect(fn () => $service->reopen($org['director'], $run->fresh(), 'Need a correction'))->toThrow(PayrollException::class);

    $payment = PayrollPayment::query()->where('kind', 'salary')->first();
    $originalCount = PayrollPayment::query()->count();
    $request = $service->requestReversal($finance, ['payment_id' => $payment->id, 'reason' => 'Wrong UTR']);
    expect(fn () => $service->requestReversal($finance, ['payment_id' => $payment->id, 'reason' => 'Again']))->toThrow(PayrollException::class);
    $authorization = $service->authorizeReversal($org['director'], ['request_id' => $request->id]);
    $service->executeReversal($finance, $authorization);
    $line = $payment->line()->first();
    expect(PayrollPayment::query()->whereKey($payment->id)->exists())->toBeTrue()
        ->and(PayrollPayment::query()->count())->toBe($originalCount + 1)
        ->and($line->payment_status)->toBe('unpaid')
        ->and(SalaryAdvanceLedger::query()->where('type', 'reversal')->exists())->toBeTrue()
        ->and(PayrollAuditLog::query()->where('action', 'reversal_executed')->exists())->toBeTrue();

    $may = $approve($service->generate($org['centerManager'], $org['centerA']->id, 2026, 5));
    $reopened = $service->reopen($org['director'], $may, 'Attendance was incomplete');
    $history = PayrollAuditLog::query()->where('action', 'payroll_reopened')->latest('id')->first();
    expect($reopened->status)->toBe(PayrollRun::DRAFT)
        ->and($history->previous_value['lines'] ?? [])->not->toBeEmpty()
        ->and($history->reason)->toBe('Attendance was incomplete');

    $managerEmployee = Employee::create([
        'center_id' => $org['centerA']->id,
        'full_name' => 'Center Manager',
        'mobile' => '9000000099',
        'status' => true,
    ]);
    $org['centerManager']->update(['employee_id' => $managerEmployee->id]);
    expect(fn () => $service->submitCorrection($org['centerManager'], [
        'employee_id' => $managerEmployee->id,
        'attendance_date' => '2026-04-02',
        'requested_status' => 'Present',
        'requested_punch_in' => '09:00',
        'requested_punch_out' => '18:00',
        'reason' => 'Own attendance',
    ]))->toThrow(PayrollException::class);
    $own = $service->submitCorrection($coordinator, [
        'employee_id' => $managerEmployee->id,
        'attendance_date' => '2026-04-02',
        'requested_status' => 'Present',
        'requested_punch_in' => '09:00',
        'requested_punch_out' => '18:00',
        'reason' => 'Coordinator starts the manager correction',
    ]);
    expect($own->status)->toBe('pending_director');
    $this->actingAs($org['centerManager'], 'sanctum')
        ->getJson('/api/payroll/attendance?employee_id='.$org['empA']->id.'&attendance_date=2026-04-01')
        ->assertOk()
        ->assertJsonPath('data.original_status', 'Present');
    $this->actingAs($org['centerManager'], 'sanctum')
        ->postJson('/api/payroll/corrections', [
            'employee_id' => $org['empA']->id,
            'attendance_date' => '2026-04-02',
            'requested_status' => 'Half Day',
            'requested_punch_in' => '09:00',
            'requested_punch_out' => '13:00',
            'reason' => 'Left the site at noon',
        ])->assertOk();
    expect(AttendanceCorrectionRequest::query()->where('employee_id', $org['empA']->id)->value('requested_punch_out'))->toBe('13:00');
});

it('repays an advance after an authorized reversal and keeps the first payment when it has not been reversed', function () {
    $org = seedOrg();
    $coordinator = User::create([
        'name' => 'Advance Coordinator',
        'email' => 'advance-coord@test.local',
        'login_id' => 'advancecoord',
        'password' => Hash::make('Coord@123'),
        'role' => UserRole::CenterCoordinator->value,
        'is_active' => true,
    ]);
    $coordinator->coordinatedCenters()->attach($org['centerA']->id);
    $finance = User::create([
        'name' => 'Advance Finance',
        'email' => 'advance-finance@test.local',
        'login_id' => 'advancefinance',
        'password' => Hash::make('Finance@123'),
        'role' => UserRole::FinanceTeam->value,
        'is_active' => true,
    ]);
    $finance->financeCenters()->attach($org['centerA']->id);
    $service = app(PayrollService::class);
    $setting = $service->saveSettings($org['admin'], [
        'center_id' => $org['centerA']->id,
        'structure_method' => 'simple',
        'weekly_off_days' => [0],
        'effective_from' => '2026-06-01',
        'employer_name' => 'Param Rural Trust',
        'employer_address' => 'Village Road, Pune',
        'employer_contact' => '020-4000-1000',
        'employer_registration' => 'REG-100',
        'statutory_lines' => [[
            'name' => 'Configured PF',
            'employee_monthly' => '100',
            'employer_monthly' => '100',
        ]],
    ]);
    expect($setting->employer_address)->toBe('Village Road, Pune')
        ->and($setting->employer_registration)->toBe('REG-100');

    $run = $service->generate($org['centerManager'], $org['centerA']->id, 2026, 6);
    expect($run->settings_snapshot['employer_name'])->toBe('Param Rural Trust')
        ->and($run->settings_snapshot['employer_address'])->toBe('Village Road, Pune')
        ->and($run->status)->toBe(PayrollRun::SALARY_CALCULATED);
    $this->actingAs($org['admin'])->get(route('admin.payroll.slip.pdf', $run->lines->first()))->assertOk();

    $service->saveSettings($org['admin'], [
        'center_id' => $org['centerA']->id,
        'structure_method' => 'simple',
        'weekly_off_days' => [0],
        'effective_from' => '2026-06-01',
        'employer_name' => 'Updated Rural Trust',
        'employer_address' => 'New Address',
    ]);
    expect($run->fresh()->settings_snapshot['employer_name'])->toBe('Param Rural Trust')
        ->and($run->fresh()->settings_snapshot['employer_address'])->toBe('Village Road, Pune');

    $advance = $service->requestAdvance($org['userA'], [
        'amount' => '1500',
        'reason' => 'Medical',
        'recovery_method' => 'full',
        'recovery_start' => '2026-07-01',
    ]);
    $service->decideAdvance($org['centerManager'], $advance, 'approve');
    $service->decideAdvance($coordinator, $advance->fresh(), 'approve');
    $service->decideAdvance($org['director'], $advance->fresh(), 'approve', ['approved_amount' => '1500']);
    $payment = $service->payAdvance($finance, $advance->fresh(), [
        'payment_mode' => 'neft',
        'reference_number' => 'ADV-LOCK',
        'payment_date' => '2026-06-10',
    ]);
    expect(fn () => $service->payAdvance($finance, $advance->fresh(), [
        'payment_mode' => 'neft',
        'reference_number' => 'ADV-DUP',
        'payment_date' => '2026-06-11',
    ]))->toThrow(PayrollException::class);
    $advance->fresh()->update(['status' => \App\Models\SalaryAdvanceRequest::APPROVED]);
    expect(fn () => $service->payAdvance($finance, $advance->fresh(), [
        'payment_mode' => 'neft',
        'reference_number' => 'ADV-DUP-KEY',
        'payment_date' => '2026-06-11',
    ]))->toThrow(PayrollException::class, 'This payment was already recorded.');

    $request = $service->requestReversal($finance, ['payment_id' => $payment->id, 'reason' => 'Paid to the wrong account']);
    $authorization = $service->authorizeReversal($org['director'], ['request_id' => $request->id]);
    $service->executeReversal($finance, $authorization);
    $repaid = $service->payAdvance($finance, $advance->fresh(), [
        'payment_mode' => 'cash',
        'reference_number' => 'ADV-REPAY',
        'payment_date' => '2026-06-12',
    ]);

    expect($repaid->id)->not->toBe($payment->id)
        ->and(PayrollPayment::query()->whereKey($payment->id)->exists())->toBeTrue()
        ->and(PayrollPayment::query()->where('salary_advance_request_id', $advance->id)->where('kind', 'advance')->count())->toBe(2)
        ->and($repaid->idempotency_key)->toBe('advance:'.$advance->id);

    $report = app(PayrollReportService::class)->build($org['admin'], 'statutory_pf', [
        'center_id' => $org['centerA']->id,
        'month' => 6,
        'year' => 2026,
    ]);
    expect($report['title'])->toBe('Configured PF')
        ->and($report['note'])->toContain('not an automatic legal compliance');
    expect(fn () => app(PayrollReportService::class)->build($coordinator, 'salary_register', [
        'center_id' => $org['centerB']->id,
    ]))->toThrow(PayrollException::class);
    $this->actingAs($org['admin'])->get(route('admin.payroll.report.pdf', [
        'type' => 'salary_register',
        'center_id' => $org['centerA']->id,
        'month' => 6,
        'year' => 2026,
    ]))->assertOk();
});

it('filters payroll employees by center assignment and rejects mismatched saves', function () {
    $org = seedOrg();
    $shared = Employee::create([
        'center_id' => $org['centerA']->id,
        'full_name' => 'Shared Multi',
        'mobile' => '9000000099',
        'status' => true,
    ]);
    $shared->assignedCenters()->attach($org['centerB']->id);

    $access = app(PayrollAccess::class);
    $centerAEmployees = $access->employeesForCenter($org['admin'], $org['centerA']->id)->pluck('id')->all();
    $centerBEmployees = $access->employeesForCenter($org['admin'], $org['centerB']->id)->pluck('id')->all();

    expect($centerAEmployees)->toContain($org['empA']->id, $shared->id)
        ->not->toContain($org['empB']->id)
        ->and($centerBEmployees)->toContain($org['empB']->id, $shared->id)
        ->not->toContain($org['empA']->id);

    Livewire::actingAs($org['admin'])
        ->test(PayrollPage::class)
        ->set('employeeId', $org['empA']->id)
        ->set('centerId', $org['centerB']->id)
        ->assertSet('employeeId', null);

    $coordinator = User::create([
        'name' => 'Coordinator Center A',
        'email' => 'coord-a@test.local',
        'login_id' => 'coorda',
        'password' => Hash::make('Coord@123'),
        'role' => UserRole::CenterCoordinator->value,
        'is_active' => true,
    ]);
    $coordinator->coordinatedCenters()->attach($org['centerA']->id);

    expect(fn () => $access->employeesForCenter($coordinator, $org['centerB']->id))
        ->toThrow(PayrollException::class, 'You cannot access payroll for this center.');

    $service = app(PayrollService::class);
    $service->saveSettings($org['admin'], [
        'center_id' => $org['centerB']->id,
        'structure_method' => 'simple',
        'weekly_off_days' => [0],
        'effective_from' => '2026-03-01',
        'employer_name' => 'Center B Trust',
        'statutory_lines' => [],
    ]);

    expect(fn () => $service->saveSalary($org['director'], $org['empB'], [
        'center_id' => $org['centerA']->id,
        'monthly_gross' => '31000',
        'effective_from' => '2026-03-01',
        'revision_reason' => 'Tampered center',
    ]))->toThrow(PayrollException::class, 'not assigned to the selected center');

    expect(fn () => app(PayrollReportService::class)->build($org['admin'], 'salary_register', [
        'center_id' => $org['centerA']->id,
        'employee_id' => $org['empB']->id,
    ]))->toThrow(PayrollException::class, 'not assigned to the selected center');
});

it('runs monthly payroll through finance payment and filters employees by the payroll month', function () {
    $org = seedOrg();
    $coordinator = User::create([
        'name' => 'Coordinator Flow',
        'email' => 'coord-flow@test.local',
        'login_id' => 'coordflow',
        'password' => Hash::make('Coord@123'),
        'role' => UserRole::CenterCoordinator->value,
        'is_active' => true,
    ]);
    $coordinator->coordinatedCenters()->attach($org['centerA']->id);
    $finance = User::create([
        'name' => 'Finance Flow',
        'email' => 'finance-flow@test.local',
        'login_id' => 'financeflow',
        'password' => Hash::make('Finance@123'),
        'role' => UserRole::FinanceTeam->value,
        'is_active' => true,
    ]);
    $finance->financeCenters()->attach($org['centerA']->id);
    $otherFinance = User::create([
        'name' => 'Finance Other',
        'email' => 'finance-other@test.local',
        'login_id' => 'financeother',
        'password' => Hash::make('Finance@123'),
        'role' => UserRole::FinanceTeam->value,
        'is_active' => true,
    ]);
    $otherFinance->financeCenters()->attach($org['centerB']->id);
    $shared = Employee::create([
        'center_id' => $org['centerB']->id,
        'full_name' => 'Shared Employee',
        'mobile' => '9000000091',
        'status' => true,
        'joining_date' => '2026-01-01',
    ]);
    $shared->assignedCenters()->syncWithoutDetaching([$org['centerA']->id]);
    $leaver = Employee::create([
        'center_id' => $org['centerA']->id,
        'full_name' => 'March Leaver',
        'mobile' => '9000000092',
        'status' => false,
        'joining_date' => '2026-01-01',
        'last_working_date' => '2026-03-15',
    ]);
    $lateJoiner = Employee::create([
        'center_id' => $org['centerA']->id,
        'full_name' => 'April Joiner',
        'mobile' => '9000000093',
        'status' => true,
        'joining_date' => '2026-04-01',
    ]);
    $org['empA']->update(['joining_date' => '2026-01-01', 'status' => true]);
    $service = app(PayrollService::class);
    $service->saveSettings($org['admin'], [
        'center_id' => $org['centerA']->id,
        'structure_method' => 'simple',
        'weekly_off_days' => [0],
        'effective_from' => '2026-03-01',
        'employer_name' => 'Flow Employer',
    ]);
    foreach ([$org['empA'], $leaver, $lateJoiner] as $employee) {
        $service->saveSalary($org['director'], $employee, [
            'center_id' => $employee->center_id,
            'monthly_gross' => '31000',
            'effective_from' => '2026-03-01',
            'revision_reason' => 'Initial salary',
        ]);
    }

    $prepared = $service->preparePeriod($org['centerManager'], $org['centerA']->id, 2026, 3);
    expect($prepared->status)->toBe(PayrollRun::ATTENDANCE_PENDING);
    expect(fn () => $service->calculateSalaries($org['centerManager'], $prepared))->toThrow(PayrollException::class);
    $service->verifyAttendance($org['centerManager'], $prepared->fresh(), 'Attendance checked');
    $run = $service->calculateSalaries($org['centerManager'], $prepared->fresh());
    $names = $run->lines->pluck('employee_name');
    expect($names)->toContain('Emp A')
        ->and($names)->toContain('March Leaver')
        ->and($names)->not->toContain('April Joiner')
        ->and($names)->not->toContain('Shared Employee');
    expect($service->preparePeriod($org['centerManager'], $org['centerA']->id, 2026, 3)->id)->toBe($prepared->id);

    expect(fn () => $service->decideRun($finance, $run, 'approve'))->toThrow(PayrollException::class);
    expect(fn () => $service->payLine($finance, $run->lines->first(), [
        'amount' => '100.00',
        'payment_mode' => 'neft',
        'reference_number' => 'EARLY',
        'payment_date' => '2026-04-02',
    ]))->toThrow(PayrollException::class);

    $service->decideRun($coordinator, $service->submitRun($org['centerManager'], $run), 'return', 'Check the leaver');
    expect($run->fresh()->status)->toBe(PayrollRun::RETURNED);
    expect(fn () => $service->calculateSalaries($org['centerManager'], $run->fresh()))->toThrow(PayrollException::class);
    $service->verifyAttendance($org['centerManager'], $run->fresh(), 'Corrected');
    $run = $service->calculateSalaries($org['centerManager'], $run->fresh());
    $service->submitRun($org['centerManager'], $run);
    $service->decideRun($coordinator, $run->fresh(), 'approve');
    $service->decideRun($org['director'], $run->fresh(), 'approve');
    expect($run->fresh()->status)->toBe(PayrollRun::APPROVED)
        ->and($run->fresh()->locked())->toBeTrue();
    expect(fn () => $service->payLine($otherFinance, $run->lines->first(), [
        'amount' => $run->lines->first()->net_payable,
        'payment_mode' => 'neft',
        'reference_number' => 'WRONG-CENTER',
        'payment_date' => '2026-04-02',
    ]))->toThrow(PayrollException::class);

    foreach ($run->fresh('lines')->lines as $line) {
        if (! in_array($line->payment_status, ['unpaid', 'partial'], true)) {
            continue;
        }
        if ($line->employee) {
            seedEmployeeBank($org['admin'], $line->employee);
        }
        $service->payLine($finance, $line, [
            'amount' => $line->net_payable,
            'payment_mode' => 'neft',
            'reference_number' => 'PAY-'.$line->id,
            'payment_date' => '2026-04-02',
        ]);
    }
    expect($run->fresh()->status)->toBe(PayrollRun::PAID);
    expect(fn () => $service->decideRun($org['director'], $run->fresh(), 'approve'))->toThrow(PayrollException::class);

    $active = app(PayrollAccess::class)->employeesForCenter($org['admin'], $org['centerA']->id, 50, 'active');
    $former = app(PayrollAccess::class)->employeesForCenter($org['admin'], $org['centerA']->id, 50, 'former');
    expect($active->pluck('full_name'))->not->toContain('March Leaver')
        ->and($former->pluck('full_name'))->toContain('March Leaver');
});
