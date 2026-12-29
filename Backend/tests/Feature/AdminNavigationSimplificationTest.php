<?php

use App\Filament\Pages\AccountDeletionRequests;
use App\Filament\Pages\AllTeamTasks;
use App\Filament\Pages\AppUpdateSettings;
use App\Filament\Pages\AssetAllocationPage;
use App\Filament\Pages\AssetDashboard;
use App\Filament\Pages\AssetRegisterPage;
use App\Filament\Pages\AssetReportsPage;
use App\Filament\Pages\BatchesPage;
use App\Filament\Pages\CentreInspectionDashboard;
use App\Filament\Pages\DeviceManagement;
use App\Filament\Pages\DomainLabEquipmentMasterPage;
use App\Filament\Pages\DomainLabEquipmentPage;
use App\Filament\Pages\ExpenseFinancialReports;
use App\Filament\Pages\ExpenseMasters;
use App\Filament\Pages\FinancePaymentReports;
use App\Filament\Pages\FinancialReports;
use App\Filament\Pages\HolidayMaster;
use App\Filament\Pages\IncomeInterestAdjustment;
use App\Filament\Pages\InspectionHistory;
use App\Filament\Pages\InspectionReports;
use App\Filament\Pages\MyTasks;
use App\Filament\Pages\StudentAssessmentPage;
use App\Filament\Pages\StudentOjtPage;
use App\Filament\Pages\StudentsPage;
use App\Filament\Pages\SystemSettings;
use App\Filament\Pages\TasksHub;
use App\Filament\Pages\TeamTasksHub;
use App\Filament\Pages\TrainingAssessmentPage;
use App\Filament\Resources\ExpenseCategoryCatalogs\ExpenseCategoryCatalogResource;
use App\Filament\Resources\Vendors\VendorResource;
use App\Filament\Support\AdminModuleTabs;
use App\Services\AdminDashboardService;
use App\Services\Expenses\IncomeAdjustmentService;
use Filament\Navigation\NavigationManager;

function adminReviewedNavLabels(): array
{
    app()->forgetInstance(NavigationManager::class);

    $labels = [];
    foreach (filament()->getNavigation() as $group) {
        foreach ($group->getItems() as $item) {
            $labels[] = $item->getLabel();
        }
    }

    return $labels;
}

it('shows the sixteen reviewed admin sidebar entries and hides merged items', function () {
    $org = seedOrg();

    $this->actingAs($org['admin'])->get('/admin')->assertOk();

    $labels = adminReviewedNavLabels();
    $reviewed = [
        'Asset Register',
        'Domain Lab Equipment',
        'Equipment Master',
        'Students',
        'Batches',
        'Training & Assessment',
        'Placement & Retention',
        'Centre Inspection',
        'Inspection Reports',
        'Tasks',
        'Team Tasks',
        'System Settings',
        'Expenses',
        'Income & Interest Adjustment',
        'Financial Reports',
        'Expense Masters',
    ];

    expect($labels)->toContain(...$reviewed)
        ->and(array_values(array_intersect($reviewed, $labels)))->toHaveCount(16)
        ->and($labels)->not->toContain('Asset Dashboard')
        ->and($labels)->not->toContain('Asset Allocation')
        ->and($labels)->not->toContain('Student Dashboard')
        ->and($labels)->not->toContain('My Tasks')
        ->and($labels)->not->toContain('Task Dashboard')
        ->and($labels)->not->toContain('Holiday Master')
        ->and($labels)->not->toContain('App Update Settings')
        ->and($labels)->not->toContain('Vendors')
        ->and($labels)->not->toContain('Payment Reports');
});

it('keeps merged admin routes reachable and redirects hub pages to existing screens', function () {
    $org = seedOrg();

    $this->actingAs($org['admin'])->get(AssetDashboard::getUrl())->assertOk();
    $this->actingAs($org['admin'])->get(AssetAllocationPage::getUrl())->assertOk();
    $this->actingAs($org['admin'])->get(AssetReportsPage::getUrl())->assertOk();
    $this->actingAs($org['admin'])->get(AssetRegisterPage::getUrl())->assertOk()->assertSee('Total assets')->assertSee('Allocation');
    $this->actingAs($org['admin'])->get(DomainLabEquipmentPage::getUrl())
        ->assertOk()
        ->assertSee('Domain Lab Equipment')
        ->assertDontSee('Reports and Export');
    $this->actingAs($org['admin'])->get(BatchesPage::getUrl())
        ->assertOk()
        ->assertSee('Attendance')
        ->assertDontSee('On-the-Job Training');
    $this->actingAs($org['admin'])->get(DomainLabEquipmentMasterPage::getUrl())->assertOk();
    $this->actingAs($org['admin'])->get(StudentsPage::getUrl())->assertOk()->assertSee('Total students')->assertSee('Active students');
    $this->actingAs($org['admin'])->get(BatchesPage::getUrl())->assertOk();
    $this->actingAs($org['admin'])->get(TrainingAssessmentPage::getUrl())->assertRedirect(StudentOjtPage::getUrl());
    $this->actingAs($org['admin'])->get(StudentOjtPage::getUrl())->assertOk()->assertSee('On-the-Job Training');
    $this->actingAs($org['admin'])->get(StudentAssessmentPage::getUrl())->assertOk();
    $this->actingAs($org['admin'])->get(CentreInspectionDashboard::getUrl())->assertOk()->assertSee('Pre-Training Readiness')->assertSee('Regular Centre Inspection');
    $this->actingAs($org['admin'])->get(InspectionHistory::getUrl())->assertOk();
    $this->actingAs($org['admin'])->get(InspectionReports::getUrl())->assertOk();
    $this->actingAs($org['admin'])->get(TasksHub::getUrl())->assertRedirect(MyTasks::getUrl());
    $this->actingAs($org['admin'])->get(MyTasks::getUrl())->assertOk()->assertSee('My Tasks')->assertSee('Open')->assertSee('Overdue')->assertSee('Completed');
    $this->actingAs($org['admin'])->get(TeamTasksHub::getUrl())->assertRedirect(AllTeamTasks::getUrl());
    $this->actingAs($org['admin'])->get(AllTeamTasks::getUrl())->assertOk()->assertSee('All Team Tasks');
    $this->actingAs($org['admin'])->get(AllTeamTasks::getUrl(['assignment' => 'assigned_by_me']))->assertOk();
    $this->actingAs($org['admin'])->get(SystemSettings::getUrl())->assertRedirect(AppUpdateSettings::getUrl());
    $this->actingAs($org['admin'])->get(AppUpdateSettings::getUrl())->assertOk()->assertSee('App Update Settings');
    $this->actingAs($org['admin'])->get(DeviceManagement::getUrl())->assertOk();
    $this->actingAs($org['admin'])->get(HolidayMaster::getUrl())->assertOk();
    $this->actingAs($org['admin'])->get(AccountDeletionRequests::getUrl())->assertOk();
    $this->actingAs($org['admin'])->get(IncomeInterestAdjustment::getUrl(['section' => 'adjust']))->assertOk()->assertSee('Income Receipts');
    $this->actingAs($org['admin'])->get(FinancialReports::getUrl())->assertRedirect(ExpenseFinancialReports::getUrl());
    $this->actingAs($org['admin'])->get(ExpenseFinancialReports::getUrl().'?report=interest')->assertOk();
    $this->actingAs($org['admin'])->get(FinancePaymentReports::getUrl())->assertOk();
    $this->actingAs($org['admin'])->get(ExpenseMasters::getUrl())->assertRedirect(VendorResource::getUrl());
    $this->actingAs($org['admin'])->get(VendorResource::getUrl())->assertOk()->assertSee('Vendors');
    $this->actingAs($org['admin'])->get(ExpenseCategoryCatalogResource::getUrl())->assertOk();
});

it('shows admin module tabs only to administrators', function () {
    $org = seedOrg();

    $this->actingAs($org['admin'])->get(AssetRegisterPage::getUrl())
        ->assertOk()
        ->assertSee('Allocation')
        ->assertSee('Transfer')
        ->assertSee('Repair & Maintenance')
        ->assertSee('Stock Verification')
        ->assertSee('Reports and Export');

    $directorRegister = $this->actingAs($org['director'])->get(AssetRegisterPage::getUrl());
    expect($directorRegister->status())->toBeIn([200, 302]);
    if ($directorRegister->status() === 200) {
        $directorRegister->assertDontSee('Reports and Export');
    }

    $this->actingAs($org['admin']);
    expect(AdminModuleTabs::current())->toBeArray();
});

it('keeps equipment master admin only and preserves other role navigation', function () {
    $org = seedOrg();

    expect($this->actingAs($org['admin'])->get(DomainLabEquipmentMasterPage::getUrl())->status())->toBe(200);
    expect($this->actingAs($org['director'])->get(DomainLabEquipmentMasterPage::getUrl())->status())->toBeIn([302, 403]);
    expect($this->actingAs($org['centerManager'])->get(DomainLabEquipmentMasterPage::getUrl())->status())->toBeIn([302, 403]);

    $this->flushSession();
    $this->actingAs($org['director'])->get('/admin')->assertOk();
    expect(adminReviewedNavLabels())->toContain('Asset Dashboard')
        ->and(adminReviewedNavLabels())->toContain('Student Dashboard')
        ->and(adminReviewedNavLabels())->toContain('My Tasks')
        ->and(adminReviewedNavLabels())->not->toContain('System Settings');
});

it('keeps dashboard interest totals aligned with the income adjustment service', function () {
    $org = seedOrg();

    $overview = app(AdminDashboardService::class)->overview($org['admin'], []);
    $service = app(IncomeAdjustmentService::class)->dashboard($org['admin']);

    expect($overview['interest']['total_paid_expenses'])->toBe($service['total_paid_expenses'])
        ->and($overview['interest']['total_income_received'])->toBe($service['total_income_received'])
        ->and($overview['interest']['total_accrued_interest'])->toBe($service['total_accrued_interest'])
        ->and($overview['interest']['interest_active_principal'])->toBe($service['interest_active_principal'])
        ->and($overview['interest']['net_outstanding_including_interest'])->toBe($service['net_outstanding_including_interest'])
        ->and($overview['interest']['as_of'])->toBe($service['as_of'])
        ->and($overview['trend']['income_values'])->toHaveCount(6)
        ->and($overview['trend']['expense_values'])->toHaveCount(6);
});

it('does not apply a historical month filter to today attendance', function () {
    $org = seedOrg();

    $current = app(AdminDashboardService::class)->overview($org['admin'], []);
    $historical = app(AdminDashboardService::class)->overview($org['admin'], [
        'month' => 1,
        'year' => 2025,
    ]);

    expect($historical['attendance']['label'])->toBe($current['attendance']['label'])
        ->and($historical['kpis'][3]['key'])->toBe('attendance')
        ->and($historical['kpis'][4]['key'])->toBe('activity');
});
