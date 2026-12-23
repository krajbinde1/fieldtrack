<?php

use App\Enums\UserRole;
use App\Filament\Pages\PayrollPage;
use App\Filament\Pages\PayrollReports;
use App\Filament\Resources\Employees\Pages\CreateEmployee;
use App\Filament\Resources\Employees\Pages\EditEmployee;
use App\Filament\Resources\OrgUsers\Pages\CreateOrgUser;
use App\Filament\Resources\OrgUsers\Pages\EditOrgUser;
use App\Models\EmployeeBankDetail;
use App\Models\PayrollAuditLog;
use App\Models\PayrollRun;
use App\Models\User;
use App\Services\Payroll\BankAccountForm;
use App\Services\Payroll\PayrollException;
use App\Services\Payroll\PayrollMonitorService;
use App\Services\Payroll\PayrollService;
use App\Support\Money;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;

function monitorPayrollFixture(): array
{
    $org = seedOrg();
    $coordinator = User::create([
        'name' => 'Coordinator Monitor',
        'email' => 'coord-monitor@test.local',
        'login_id' => 'coordmonitor',
        'password' => Hash::make('Coord@123'),
        'role' => UserRole::CenterCoordinator->value,
        'is_active' => true,
    ]);
    $coordinator->coordinatedCenters()->attach($org['centerA']->id);
    $finance = User::create([
        'name' => 'Finance Monitor',
        'email' => 'finance-monitor@test.local',
        'login_id' => 'financemonitor',
        'password' => Hash::make('Finance@123'),
        'role' => UserRole::FinanceTeam->value,
        'is_active' => true,
    ]);
    $finance->financeCenters()->attach($org['centerA']->id);
    $org['empA']->update(['joining_date' => '2026-01-01', 'salary_type' => 'salaried']);
    $service = app(PayrollService::class);
    $service->saveSettings($org['admin'], [
        'center_id' => $org['centerA']->id,
        'structure_method' => 'simple',
        'weekly_off_days' => [0],
        'effective_from' => '2026-03-01',
        'employer_name' => 'Monitor Employer',
    ]);
    $service->saveSalary($org['director'], $org['empA'], [
        'monthly_gross' => '31000',
        'effective_from' => '2026-03-01',
        'revision_reason' => 'Initial salary',
    ]);
    seedEmployeeBank($org['admin'], $org['empA']);
    $run = $service->generate($org['centerManager'], $org['centerA']->id, 2026, 3);
    $service->submitRun($org['centerManager'], $run);
    $service->decideRun($coordinator, $run->fresh(), 'approve');
    $service->decideRun($org['director'], $run->fresh(), 'approve');
    $line = $run->fresh('lines')->lines->firstWhere('employee_id', $org['empA']->id);
    $service->payLine($finance, $line, [
        'amount' => $line->net_payable,
        'payment_mode' => 'neft',
        'reference_number' => 'UTR-MONITOR-1',
        'payment_date' => '2026-04-02',
    ]);

    return $org + compact('coordinator', 'finance', 'run', 'line', 'service');
}

it('shows admin payroll as a read-only monitoring dashboard', function () {
    $org = seedOrg();

    $this->actingAs($org['admin'])
        ->get('/admin/payroll')
        ->assertOk()
        ->assertSee('Payroll Monitoring')
        ->assertSee('Total Salaried Employees')
        ->assertSee('Total Net Salary')
        ->assertSee('Total Salary Paid')
        ->assertSee('Pending Salary Amount')
        ->assertSee('Outstanding Salary Advances')
        ->assertSee('Salary History')
        ->assertSee('Salary Slips')
        ->assertSee('Employee Salary Ledger')
        ->assertDontSee('Generate Salary')
        ->assertDontSee('Attendance Correction')
        ->assertDontSee('Salary Approvals')
        ->assertDontSee('Save bank details')
        ->assertDontSee('Record payment');

    Livewire::actingAs($org['admin'])
        ->test(PayrollPage::class)
        ->assertSet('section', 'dashboard')
        ->call('open', 'generate')
        ->assertSet('section', 'dashboard')
        ->call('generate')
        ->assertSet('error', 'Admin payroll is monitoring and reporting only.');

    $this->actingAs($org['admin']);
    expect(PayrollPage::canAccess())->toBeTrue();
    $this->get(PayrollReports::getUrl())->assertOk();
});

it('keeps operational payroll actions for center manager, coordinator, director and finance', function () {
    $org = seedOrg();
    $coordinator = User::create([
        'name' => 'Coordinator UI',
        'email' => 'coord-ui@test.local',
        'login_id' => 'coordui',
        'password' => Hash::make('Coord@123'),
        'role' => UserRole::CenterCoordinator->value,
        'is_active' => true,
    ]);
    $coordinator->coordinatedCenters()->attach($org['centerA']->id);
    $finance = User::create([
        'name' => 'Finance UI',
        'email' => 'finance-ui@test.local',
        'login_id' => 'financeui',
        'password' => Hash::make('Finance@123'),
        'role' => UserRole::FinanceTeam->value,
        'is_active' => true,
    ]);
    $finance->financeCenters()->attach($org['centerA']->id);

    Livewire::actingAs($org['centerManager'])->test(PayrollPage::class)->assertSee('Generate Salary');
    Livewire::actingAs($coordinator)->test(PayrollPage::class)->assertSee('Salary Approvals');
    Livewire::actingAs($org['director'])->test(PayrollPage::class)->assertSee('Salary Approvals');
    Livewire::actingAs($finance)->test(PayrollPage::class)->assertSee('Salary Payments');
});

it('calculates salary history, slips and ledger from stored payroll records', function () {
    $fx = monitorPayrollFixture();
    $line = $fx['line']->fresh();
    $monitor = app(PayrollMonitorService::class);
    $filters = [
        'center_id' => $fx['centerA']->id,
        'employee_id' => $fx['empA']->id,
        'month' => 3,
        'year' => 2026,
        'payment_status' => 'paid',
    ];

    $kpis = $monitor->kpis($fx['admin'], $filters);
    expect($kpis['total_salaried_employees'])->toBeGreaterThan(0)
        ->and($kpis['total_net_salary'])->toBe((string) $line->net_payable)
        ->and($kpis['total_salary_paid'])->toBe((string) $line->paid_amount)
        ->and($kpis['employees_paid_label'])->toBe('1 / 1');

    $history = $monitor->history($fx['admin'], $filters);
    expect($history)->toHaveCount(1)
        ->and($history[0]['employee_name'])->toBe('Emp A')
        ->and($history[0]['utr'])->toBe('UTR-MONITOR-1')
        ->and($history[0]['payment_status'])->toBe('paid');

    $slips = $monitor->slips($fx['admin'], $filters + ['payment_status' => 'all']);
    expect($slips)->toHaveCount(1);

    $ledger = $monitor->ledger($fx['admin'], [
        'employee_id' => $fx['empA']->id,
        'financial_year' => 2025,
        'month' => 0,
    ]);
    expect($ledger['rows'])->toHaveCount(1)
        ->and($ledger['rows'][0]['net_salary'])->toBe((string) $line->net_payable)
        ->and($ledger['rows'][0]['paid_amount'])->toBe((string) $line->paid_amount)
        ->and($ledger['closing'])->toBe(Money::sub($line->net_payable, $line->paid_amount));

    $this->actingAs($fx['admin'])->get(route('admin.payroll.slip.pdf', $line))->assertOk();
    $this->actingAs($fx['admin'])->get(route('admin.payroll.slip.view', $line))->assertOk()->assertSee('Payment status');
    $this->actingAs($fx['admin'])->get(route('admin.payroll.ledger.pdf', ['employee_id' => $fx['empA']->id, 'financial_year' => 2025]))->assertOk();
    $this->actingAs($fx['admin'])->get(route('admin.payroll.ledger.xlsx', ['employee_id' => $fx['empA']->id, 'financial_year' => 2025]))->assertOk();
});

it('saves bank details from admin and center manager user forms without duplicating rows', function () {
    $org = seedOrg();
    $payload = [
        'account_holder_name' => 'Emp A',
        'bank_name' => 'State Bank',
        'account_number' => '9988776655',
        'confirm_account_number' => '9988776655',
        'ifsc_code' => 'SBIN0001234',
        'branch_name' => 'Pune',
        'account_type' => 'savings',
    ];

    app(BankAccountForm::class)->apply($org['admin'], $org['empA'], $payload, 'salaried');
    app(BankAccountForm::class)->apply($org['centerManager'], $org['empA']->fresh(), $payload, 'salaried');
    expect(EmployeeBankDetail::query()->where('employee_id', $org['empA']->id)->count())->toBe(1)
        ->and(EmployeeBankDetail::query()->where('employee_id', $org['empA']->id)->where('is_current', true)->value('bank_name'))->toBe('State Bank')
        ->and(PayrollAuditLog::query()->where('action', 'bank_details_saved')->exists())->toBeTrue();

    $org['empA']->update(['full_name' => 'Emp A Updated']);
    app(BankAccountForm::class)->apply($org['admin'], $org['empA']->fresh(), [
        'account_holder_name' => '',
        'bank_name' => '',
        'account_number' => '',
        'confirm_account_number' => '',
        'ifsc_code' => '',
        'branch_name' => '',
    ], 'salaried');
    expect(EmployeeBankDetail::query()->where('employee_id', $org['empA']->id)->where('is_current', true)->value('account_number'))->toBe('9988776655');

    Livewire::actingAs($org['admin'])
        ->test(CreateOrgUser::class)
        ->set('data.salary_type', 'salaried')
        ->assertSee('Bank Account Information')
        ->assertSee('Account Holder Name')
        ->assertSee('Confirm Account Number')
        ->assertSee('IFSC Code');

    Livewire::actingAs($org['centerManager'])
        ->test(CreateEmployee::class)
        ->set('data.salary_type', 'salaried')
        ->assertSee('Bank Account Information');

    Livewire::actingAs($org['admin'])
        ->test(EditOrgUser::class, ['record' => $org['centerManager']->id])
        ->assertOk();

    Livewire::actingAs($org['centerManager'])
        ->test(EditEmployee::class, ['record' => $org['empA']->id])
        ->assertSee('Bank Account Information')
        ->assertSet('data.bank_account_number', '9988776655')
        ->assertSet('data.bank_ifsc', 'SBIN0001234');
});

it('rejects mismatched account confirmation and invalid ifsc and blocks bank payment without valid details', function () {
    $fx = monitorPayrollFixture();
    $org = $fx;
    expect(fn () => app(PayrollService::class)->saveBank($org['admin'], $org['empA'], [
        'account_holder_name' => 'Emp A',
        'bank_name' => 'State Bank',
        'account_number' => '9988776655',
        'confirm_account_number' => '0000000000',
        'ifsc_code' => 'SBIN0001234',
        'branch_name' => 'Pune',
    ]))->toThrow(PayrollException::class, 'must match');

    expect(fn () => app(PayrollService::class)->saveBank($org['admin'], $org['empA'], [
        'account_holder_name' => 'Emp A',
        'bank_name' => 'State Bank',
        'account_number' => '9988776655',
        'confirm_account_number' => '9988776655',
        'ifsc_code' => 'INVALID',
        'branch_name' => 'Pune',
    ]))->toThrow(PayrollException::class, 'IFSC');

    EmployeeBankDetail::query()->where('employee_id', $fx['empA']->id)->update(['is_current' => false]);
    $unpaid = $fx['service']->generate($fx['centerManager'], $fx['centerA']->id, 2026, 4);
    $fx['service']->submitRun($fx['centerManager'], $unpaid);
    $fx['service']->decideRun($fx['coordinator'], $unpaid->fresh(), 'approve');
    $fx['service']->decideRun($fx['director'], $unpaid->fresh(), 'approve');
    $line = $unpaid->fresh('lines')->lines->first();
    expect(fn () => $fx['service']->payLine($fx['finance'], $line, [
        'amount' => $line->net_payable,
        'payment_mode' => 'neft',
        'reference_number' => 'UTR-NOBANK',
        'payment_date' => '2026-05-02',
    ]))->toThrow(PayrollException::class, 'bank details');
});

it('does not let a coordinator open another center payroll ledger export', function () {
    $fx = monitorPayrollFixture();
    $this->actingAs($fx['coordinator'])
        ->get(route('admin.payroll.ledger.pdf', ['employee_id' => $fx['empB']->id, 'year' => 2026]))
        ->assertStatus(422);
});
