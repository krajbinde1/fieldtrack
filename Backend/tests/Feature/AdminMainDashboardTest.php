<?php

use App\Enums\AdmissionStatus;
use App\Enums\ExpenseClaimStatus;
use App\Enums\ExpensePaymentStatus;
use App\Enums\FieldActivityType;
use App\Filament\Widgets\AdminMainDashboardWidget;
use App\Filament\Widgets\DirectorAdminStatsWidget;
use App\Models\Admission;
use App\Models\Attendance;
use App\Models\CenterHoliday;
use App\Models\CenterWallet;
use App\Models\ExpenseClaim;
use App\Models\ExpenseItem;
use App\Models\FieldActivity;
use App\Models\PayrollEmployeeLine;
use App\Models\PayrollPayment;
use App\Models\PayrollRun;
use App\Services\AdminDashboardService;
use App\Support\AttendanceCalendar;
use Livewire\Livewire;

it('renders the redesigned main admin dashboard with live organization data', function () {
    $org = seedOrg();
    $today = AttendanceCalendar::today();

    Attendance::create([
        'employee_id' => $org['empA']->id,
        'attendance_date' => $today->toDateString(),
        'punch_in_time' => '09:00:00',
        'punch_out_time' => '18:00:00',
        'attendance_status' => 'Present',
        'approval_status' => 'Approved',
    ]);
    Admission::create([
        'scheme_id' => $org['projectA']->id,
        'center_id' => $org['centerA']->id,
        'employee_id' => $org['empA']->id,
        'first_name' => 'Active',
        'last_name' => 'Student',
        'full_name' => 'Active Student',
        'status' => AdmissionStatus::Confirmed,
        'confirmed_at' => now(),
    ]);
    FieldActivity::query()->create([
        'employee_id' => $org['empA']->id,
        'user_id' => $org['userA']->id,
        'center_id' => $org['centerA']->id,
        'scheme_id' => $org['projectA']->id,
        'activity_type' => FieldActivityType::VillageVisit,
        'activity_name' => 'Village Visit',
        'activity_at' => $today->copy()->setTime(11, 0),
        'photo_path' => 'field-activities/demo.jpg',
        'latitude' => 18.52,
        'longitude' => 73.85,
        'location' => 'Pune',
    ]);

    $this->actingAs($org['admin'])
        ->get('/admin')
        ->assertOk()
        ->assertSee('Welcome back, Administrator')
        ->assertSee('Organization Overview')
        ->assertSee('Total Centers')
        ->assertSee('Total Employees')
        ->assertSee('Active Students')
        ->assertSee("Today's Activity")
        ->assertSee("Today's Attendance")
        ->assertDontSee('Live CCTV Monitoring')
        ->assertDontSee('CCTV Monitoring')
        ->assertDontSee('Setup Pending')
        ->assertSee('Financial Overview')
        ->assertSee('Pending Actions')
        ->assertSee('Attendance Overview')
        ->assertSee('Present / Total')
        ->assertSee('Half Day')
        ->assertSee('Leave')
        ->assertSee('Pending')
        ->assertSee('Center Budget & Fund Management', false)
        ->assertSee('Monthly Income vs Expenses Trend')
        ->assertSee('Center-wise Performance')
        ->assertSee('Quick Actions')
        ->assertSee('Total Income')
        ->assertSee('Available Budget')
        ->assertSee('Outstanding Company Principal')
        ->assertSee('SkillNexus ERP')
        ->assertSee('Everything in One Ecosystem')
        ->assertSee('sn-admin-kpi-value', false)
        ->assertSee('min-height: 84px', false)
        ->assertSee('grid-template-columns: repeat(5, minmax(0, 1fr))', false)
        ->assertSee('overflow: visible', false)
        ->assertSee('Pending: 1')
        ->assertSee('has-exact', false)
        ->assertDontSee('Monthly Admissions')
        ->assertDontSee('Attendance Rate')
        ->assertDontSee('Present Today')
        ->assertDontSee('Absent Today')
        ->assertDontSee('Field Visits Today')
        ->assertDontSee(DirectorAdminStatsWidget::class, false);

    $overview = app(AdminDashboardService::class)->overview($org['admin'], []);
    $kpis = collect($overview['kpis'])->keyBy('key');

    expect($overview['kpis'])->toHaveCount(5)
        ->and(collect($overview['kpis'])->pluck('key')->all())->toBe(['centers', 'employees', 'students', 'attendance', 'activity'])
        ->and($kpis['centers']['value'])->toBe('2')
        ->and($kpis['employees']['value'])->toBe('2')
        ->and($kpis['students']['value'])->toBe('1')
        ->and($kpis['activity']['value'])->toBe('1')
        ->and($kpis['attendance']['value'])->toBe('1/2')
        ->and($kpis['attendance']['hint'])->toBe('Present: 1 | Absent: 0')
        ->and($kpis['attendance']['hint_extra'])->toBe('Pending: 1')
        ->and($overview['attendance']['pending'])->toBe(1)
        ->and($overview['attendance']['absent'])->toBe(0);
});

it('does not classify unmarked employees as absent before attendance is finalized', function () {
    $org = seedOrg();

    $overview = app(AdminDashboardService::class)->overview($org['admin'], []);

    expect($overview['attendance']['present'])->toBe(0)
        ->and($overview['attendance']['absent'])->toBe(0)
        ->and($overview['attendance']['pending'])->toBe(2)
        ->and($overview['attendance']['label'])->toBe('0/2');
});

it('excludes holiday centers from today attendance eligibility', function () {
    $org = seedOrg();
    CenterHoliday::query()->create([
        'center_id' => $org['centerA']->id,
        'name' => 'Center Holiday',
        'holiday_date' => AttendanceCalendar::today()->toDateString(),
        'is_paid' => true,
        'is_active' => true,
    ]);

    $overview = app(AdminDashboardService::class)->overview($org['admin'], []);

    expect($overview['attendance']['eligible'])->toBe(1)
        ->and($overview['attendance']['pending'])->toBe(1);
});

it('filters dashboard metrics by project and keeps today activity on the current date', function () {
    $org = seedOrg();
    $today = AttendanceCalendar::today();
    FieldActivity::query()->create([
        'employee_id' => $org['empB']->id,
        'user_id' => $org['userA']->id,
        'center_id' => $org['centerB']->id,
        'scheme_id' => $org['projectB']->id,
        'activity_type' => FieldActivityType::Other,
        'activity_name' => 'Other Center Visit',
        'activity_at' => $today->copy()->setTime(10, 0),
        'photo_path' => 'field-activities/b.jpg',
        'latitude' => 19.07,
        'longitude' => 72.87,
        'location' => 'Mumbai',
    ]);

    $filtered = app(AdminDashboardService::class)->overview($org['admin'], [
        'project_id' => $org['projectA']->id,
        'month' => $today->month,
        'year' => $today->year,
    ]);
    $kpis = collect($filtered['kpis'])->keyBy('key');

    expect($kpis['centers']['value'])->toBe('1')
        ->and($kpis['employees']['value'])->toBe('1')
        ->and($kpis['activity']['value'])->toBe('0');
});

it('uses approved expense items and payroll records for financial cards', function () {
    $org = seedOrg();
    $today = AttendanceCalendar::today();
    $claim = ExpenseClaim::query()->create([
        'employee_id' => $org['empA']->id,
        'center_id' => $org['centerA']->id,
        'scheme_id' => $org['projectA']->id,
        'created_by_user_id' => $org['userA']->id,
        'claim_number' => 'ADM-EXP-1',
        'status' => ExpenseClaimStatus::Approved,
        'payment_status' => ExpensePaymentStatus::Unpaid,
        'current_level' => 3,
        'total_amount' => 1500,
        'submitted_at' => now(),
        'final_approved_at' => now(),
    ]);
    ExpenseItem::query()->create([
        'expense_claim_id' => $claim->id,
        'expense_date' => $today->toDateString(),
        'type' => 'food',
        'amount' => 1500,
        'description' => 'Meals',
        'sort_order' => 0,
    ]);
    CenterWallet::query()->where('center_id', $org['centerA']->id)->update([
        'balance' => 2500,
    ]);
    $run = PayrollRun::query()->create([
        'center_id' => $org['centerA']->id,
        'year' => $today->year,
        'month' => $today->month,
        'status' => PayrollRun::APPROVED,
        'structure_method' => 'simple',
        'calendar_days' => 30,
        'settings_snapshot' => [],
    ]);
    PayrollEmployeeLine::query()->create([
        'payroll_run_id' => $run->id,
        'employee_id' => $org['empA']->id,
        'employee_name' => 'Emp A',
        'snapshot' => [],
        'net_payable' => 10000,
        'paid_amount' => 4000,
        'payment_status' => 'partial',
    ]);
    PayrollPayment::query()->create([
        'center_id' => $org['centerA']->id,
        'kind' => 'salary',
        'amount' => 4000,
        'payment_date' => $today->toDateString(),
        'payment_mode' => 'bank',
        'reference_number' => 'SAL-1',
        'idempotency_key' => 'sal-1',
        'recorded_by' => $org['admin']->id,
    ]);

    $finance = collect(app(AdminDashboardService::class)->overview($org['admin'], [])['finance'])->keyBy('label');

    expect($finance['Monthly Expenses']['raw'])->toBe(1500.0)
        ->and($finance['Pending Expense Payments']['raw'])->toBe(1500.0)
        ->and($finance['Total Center Wallet Balance']['raw'])->toBe(2500.0)
        ->and($finance['Monthly Net Payroll']['raw'])->toBe(10000.0)
        ->and($finance['Salary Paid']['raw'])->toBe(4000.0)
        ->and($finance['Pending Salary Payment']['raw'])->toBe(6000.0)
        ->and($finance['Monthly Expenses']['value'])->toBe('₹1.5K')
        ->and($finance['Monthly Expenses']['exact'])->toBe('₹1,500.00')
        ->and($finance['Pending Expense Payments']['value'])->toBe('₹1.5K')
        ->and($finance['Total Center Wallet Balance']['exact'])->toBe('₹2,500.00')
        ->and($finance['Monthly Net Payroll']['value'])->toBe('₹10K')
        ->and($finance['Salary Paid']['value'])->toBe('₹4K')
        ->and($finance['Pending Salary Payment']['value'])->toBe('₹6K');
});

it('removes CCTV monitoring from admin navigation, dashboard, and routes', function () {
    $org = seedOrg();

    $this->actingAs($org['admin'])
        ->get('/admin')
        ->assertOk()
        ->assertDontSee('Live CCTV Monitoring')
        ->assertDontSee('CCTV Monitoring')
        ->assertDontSee('Not Configured')
        ->assertDontSee('Setup Pending');

    $groupLabels = array_map(
        fn ($group) => $group->getLabel(),
        filament()->getNavigation(),
    );
    expect($groupLabels)->not->toContain('Monitoring');

    $this->actingAs($org['admin'])
        ->get('/admin/cctv-monitoring')
        ->assertNotFound();

    expect($this->actingAs($org['director'])->get('/admin/cctv-monitoring')->status())->toBeIn([302, 403, 404]);
    expect($this->actingAs($org['centerManager'])->get('/admin/cctv-monitoring')->status())->toBeIn([302, 403, 404]);
});

it('opens center-wise activity and attendance detail pages for admin only', function () {
    $org = seedOrg();

    $this->actingAs($org['admin'])->get('/admin/today-activity')->assertOk()->assertSee('Center A');
    $this->actingAs($org['admin'])->get('/admin/today-attendance')->assertOk()->assertSee('Present / Eligible');
    expect($this->actingAs($org['director'])->get('/admin/today-activity')->status())->toBeIn([302, 403]);
    expect($this->actingAs($org['director'])->get('/admin/today-attendance')->status())->toBeIn([302, 403]);
});

it('does not change the director dashboard widgets', function () {
    $org = seedOrg();

    $this->actingAs($org['director'])
        ->get('/admin')
        ->assertOk()
        ->assertSee('Director Dashboard')
        ->assertSee('Punched In Today')
        ->assertDontSee('Welcome back, Administrator')
        ->assertDontSee('Live CCTV Monitoring');
});

it('lets admin reset dashboard filters from the widget', function () {
    $org = seedOrg();

    Livewire::actingAs($org['admin'])
        ->test(AdminMainDashboardWidget::class)
        ->set('projectId', (string) $org['projectA']->id)
        ->set('search', 'Center A')
        ->call('resetFilters')
        ->assertSet('projectId', '')
        ->assertSet('search', '')
        ->assertSee('All Projects')
        ->assertSee('Reset Filters');
});
