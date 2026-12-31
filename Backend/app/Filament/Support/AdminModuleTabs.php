<?php

namespace App\Filament\Support;

use App\Filament\Pages\AccountDeletionRequests;
use App\Filament\Pages\AllTeamTasks;
use App\Filament\Pages\AppUpdateSettings;
use App\Filament\Pages\AssetAllocationPage;
use App\Filament\Pages\AssetDashboard;
use App\Filament\Pages\AssetRegisterPage;
use App\Filament\Pages\AssetRepairPage;
use App\Filament\Pages\AssetReportsPage;
use App\Filament\Pages\AssetStockVerificationPage;
use App\Filament\Pages\AssetTransferPage;
use App\Filament\Pages\AssignTask;
use App\Filament\Pages\BatchesPage;
use App\Filament\Pages\CenterWiseTasks;
use App\Filament\Pages\CentreInspectionDashboard;
use App\Filament\Pages\ComplianceScorecards;
use App\Filament\Pages\DeviceManagement;
use App\Filament\Pages\ExpenseFinancialReports;
use App\Filament\Pages\FinancePaymentReports;
use App\Filament\Pages\HolidayMaster;
use App\Filament\Pages\CenterBudgetManagement;
use App\Filament\Pages\IncomeInterestAdjustment;
use App\Filament\Pages\InspectionCorrectiveActions;
use App\Filament\Pages\InspectionHistory;
use App\Filament\Pages\InspectionReports;
use App\Filament\Pages\ManageCenterIncomes;
use App\Filament\Pages\MyTasks;
use App\Filament\Pages\PreTrainingReadinessDashboard;
use App\Filament\Pages\StudentAssessmentPage;
use App\Filament\Pages\StudentAttendancePage;
use App\Filament\Pages\StudentBatchDashboard;
use App\Filament\Pages\StudentEntitlementsPage;
use App\Filament\Pages\StudentOjtPage;
use App\Filament\Pages\StudentReportsPage;
use App\Filament\Pages\StudentsPage;
use App\Filament\Pages\TaskDashboard;
use App\Filament\Pages\TeamWiseTasks;
use App\Filament\Resources\ExpenseCategoryCatalogs\ExpenseCategoryCatalogResource;
use App\Filament\Resources\Vendors\VendorResource;
use App\Models\User;

final class AdminModuleTabs
{
    /**
     * @return list<array{label: string, url: string, active: bool}>
     */
    public static function current(): array
    {
        $user = auth()->user();
        if (! $user instanceof User || ! $user->isAdmin()) {
            return [];
        }

        $path = trim(request()->path(), '/');
        if ($path === 'admin/all-team-tasks' && request()->query('assignment') === 'assigned_by_me') {
            foreach (self::groups() as $group) {
                if (in_array('admin/tasks', $group['match'], true)) {
                    return self::visibleTabs($group['tabs'], $path);
                }
            }
        }

        foreach (self::groups() as $group) {
            if (self::pathMatches($path, $group['match']) && ! self::pathMatches($path, $group['exclude'] ?? [])) {
                return self::visibleTabs($group['tabs'], $path);
            }
        }

        return [];
    }

    /**
     * @param  list<string>  $patterns
     */
    public static function requestMatches(array $patterns): bool
    {
        return self::pathMatches(trim(request()->path(), '/'), $patterns);
    }

    /**
     * @return list<array{match: list<string>, tabs: list<array<string, mixed>>}>
     */
    private static function groups(): array
    {
        return [
            [
                'match' => [
                    'admin/assets',
                    'admin/assets/register',
                    'admin/assets/register/create',
                    'admin/assets/qr',
                    'admin/assets/qr-bulk',
                    'admin/assets/allocation',
                    'admin/assets/transfer',
                    'admin/assets/repair',
                    'admin/assets/verification',
                    'admin/assets/reports',
                ],
                'exclude' => [
                    'admin/assets/domain-lab',
                    'admin/assets/equipment-master',
                ],
                'tabs' => [
                    self::tab('Register', AssetRegisterPage::getUrl(), ['admin/assets/register', 'admin/assets/register/create', 'admin/assets/qr', 'admin/assets/qr-bulk'], AssetRegisterPage::canAccess()),
                    self::tab('Summary', AssetDashboard::getUrl(), ['admin/assets'], AssetDashboard::canAccess()),
                    self::tab('Allocation', AssetAllocationPage::getUrl(), ['admin/assets/allocation'], AssetAllocationPage::canAccess()),
                    self::tab('Transfer', AssetTransferPage::getUrl(), ['admin/assets/transfer'], AssetTransferPage::canAccess()),
                    self::tab('Repair & Maintenance', AssetRepairPage::getUrl(), ['admin/assets/repair'], AssetRepairPage::canAccess()),
                    self::tab('Stock Verification', AssetStockVerificationPage::getUrl(), ['admin/assets/verification'], AssetStockVerificationPage::canAccess()),
                    self::tab('Reports and Export', AssetReportsPage::getUrl(), ['admin/assets/reports'], AssetReportsPage::canAccess()),
                ],
            ],
            [
                'match' => [
                    'admin/student-batches',
                    'admin/student-batches/students',
                    'admin/student-batches/student-profile',
                    'admin/student-batches/entitlements',
                    'admin/student-batches/reports',
                ],
                'exclude' => [
                    'admin/student-batches/batches',
                    'admin/student-batches/batch-detail',
                    'admin/student-batches/attendance',
                    'admin/student-batches/training-assessment',
                    'admin/student-batches/ojt',
                    'admin/student-batches/assessment',
                    'admin/student-batches/placement',
                ],
                'tabs' => [
                    self::tab('Students', StudentsPage::getUrl(), ['admin/student-batches/students', 'admin/student-batches/student-profile'], StudentsPage::canAccess()),
                    self::tab('Summary', StudentBatchDashboard::getUrl(), ['admin/student-batches'], StudentBatchDashboard::canAccess()),
                    self::tab('Entitlements', StudentEntitlementsPage::getUrl(), ['admin/student-batches/entitlements'], StudentEntitlementsPage::canAccess()),
                    self::tab('Reports', StudentReportsPage::getUrl(), ['admin/student-batches/reports'], StudentReportsPage::canAccess()),
                ],
            ],
            [
                'match' => [
                    'admin/student-batches/batches',
                    'admin/student-batches/batch-detail',
                    'admin/student-batches/attendance',
                ],
                'tabs' => [
                    self::tab('Batches', BatchesPage::getUrl(), ['admin/student-batches/batches', 'admin/student-batches/batch-detail'], BatchesPage::canAccess()),
                    self::tab('Attendance', StudentAttendancePage::getUrl(), ['admin/student-batches/attendance'], StudentAttendancePage::canAccess()),
                    self::tab('Entitlements', StudentEntitlementsPage::getUrl(), ['admin/student-batches/entitlements'], StudentEntitlementsPage::canAccess()),
                ],
            ],
            [
                'match' => [
                    'admin/student-batches/training-assessment',
                    'admin/student-batches/ojt',
                    'admin/student-batches/assessment',
                ],
                'tabs' => [
                    self::tab('On-the-Job Training', StudentOjtPage::getUrl(), ['admin/student-batches/ojt', 'admin/student-batches/training-assessment'], StudentOjtPage::canAccess()),
                    self::tab('Assessment', StudentAssessmentPage::getUrl(), ['admin/student-batches/assessment'], StudentAssessmentPage::canAccess()),
                    self::tab('Certification', StudentAssessmentPage::getUrl(), ['admin/student-batches/assessment'], StudentAssessmentPage::canAccess()),
                ],
            ],
            [
                'match' => [
                    'admin/centre-inspection/reports',
                    'admin/centre-inspection/scorecards',
                    'admin/centre-inspection/corrective-actions',
                ],
                'tabs' => [
                    self::tab('Inspection Reports', InspectionReports::getUrl(), ['admin/centre-inspection/reports'], InspectionReports::canAccess()),
                    self::tab('Compliance Scorecards', ComplianceScorecards::getUrl(), ['admin/centre-inspection/scorecards'], ComplianceScorecards::canAccess()),
                    self::tab('Corrective Actions', InspectionCorrectiveActions::getUrl(), ['admin/centre-inspection/corrective-actions'], InspectionCorrectiveActions::canAccess()),
                ],
            ],
            [
                'match' => [
                    'admin/centre-inspection',
                    'admin/centre-inspection/pre-training',
                    'admin/centre-inspection/history',
                    'admin/centre-inspection/checklist-a',
                    'admin/centre-inspection/checklist-b',
                ],
                'tabs' => [
                    self::tab('Regular Centre Inspection', CentreInspectionDashboard::getUrl(), ['admin/centre-inspection', 'admin/centre-inspection/checklist-a', 'admin/centre-inspection/checklist-b'], CentreInspectionDashboard::canAccess()),
                    self::tab('Pre-Training Readiness (PER)', PreTrainingReadinessDashboard::getUrl(), ['admin/centre-inspection/pre-training'], PreTrainingReadinessDashboard::canAccess()),
                    self::tab('Inspection History', InspectionHistory::getUrl(), ['admin/centre-inspection/history'], InspectionHistory::canAccess()),
                ],
            ],
            [
                'match' => [
                    'admin/tasks',
                    'admin/task-dashboard',
                    'admin/my-tasks',
                    'admin/assign-task',
                    'admin/assigned-tasks',
                    'admin/task-details',
                ],
                'tabs' => [
                    self::tab('My Tasks', MyTasks::getUrl(), ['admin/my-tasks', 'admin/tasks', 'admin/task-dashboard', 'admin/task-details'], MyTasks::canAccess()),
                    self::tab('Assign Task', AssignTask::getUrl(), ['admin/assign-task'], AssignTask::canAccess()),
                    self::tab('Assigned by Me', AllTeamTasks::getUrl(['assignment' => 'assigned_by_me']), ['admin/assigned-tasks', 'admin/all-team-tasks'], AllTeamTasks::canAccess(), ['assignment' => 'assigned_by_me']),
                ],
            ],
            [
                'match' => [
                    'admin/team-tasks',
                    'admin/all-team-tasks',
                    'admin/center-wise-tasks',
                    'admin/team-wise-tasks',
                ],
                'tabs' => [
                    self::tab('All Team Tasks', AllTeamTasks::getUrl(), ['admin/all-team-tasks', 'admin/team-tasks'], AllTeamTasks::canAccess()),
                    self::tab('Center-wise Tasks', CenterWiseTasks::getUrl(), ['admin/center-wise-tasks'], CenterWiseTasks::canAccess()),
                    self::tab('Team-wise Tasks', TeamWiseTasks::getUrl(), ['admin/team-wise-tasks'], TeamWiseTasks::canAccess()),
                ],
            ],
            [
                'match' => [
                    'admin/system-settings',
                    'admin/app-update-settings',
                    'admin/device-management',
                    'admin/holiday-master',
                    'admin/account-deletion-requests',
                ],
                'tabs' => [
                    self::tab('App Update Settings', AppUpdateSettings::getUrl(), ['admin/app-update-settings', 'admin/system-settings'], AppUpdateSettings::canAccess()),
                    self::tab('Device Management', DeviceManagement::getUrl(), ['admin/device-management'], DeviceManagement::canAccess()),
                    self::tab('Holiday Master', HolidayMaster::getUrl(), ['admin/holiday-master'], HolidayMaster::canAccess()),
                    self::tab('Account Deletion Requests', AccountDeletionRequests::getUrl(), ['admin/account-deletion-requests'], AccountDeletionRequests::canAccess()),
                ],
            ],
            [
                'match' => ['admin/center-budget', 'admin/income-interest-adjustment'],
                'tabs' => [
                    self::tab('Budget Dashboard', CenterBudgetManagement::getUrl(['section' => 'dashboard']), ['admin/center-budget'], CenterBudgetManagement::canAccess(), ['section' => 'dashboard']),
                    self::tab('Fund Raise Requests', CenterBudgetManagement::getUrl(['section' => 'requests']), ['admin/center-budget'], CenterBudgetManagement::canAccess(), ['section' => 'requests']),
                    self::tab('Fund Credits', CenterBudgetManagement::getUrl(['section' => 'credits']), ['admin/center-budget'], CenterBudgetManagement::canAccess(), ['section' => 'credits']),
                    self::tab('Income Received', CenterBudgetManagement::getUrl(['section' => 'income']), ['admin/center-budget'], CenterBudgetManagement::canAccess(), ['section' => 'income']),
                    self::tab('Budget Withdrawal', CenterBudgetManagement::getUrl(['section' => 'withdrawals']), ['admin/center-budget'], CenterBudgetManagement::canAccess(), ['section' => 'withdrawals']),
                    self::tab('Budget Ledger', CenterBudgetManagement::getUrl(['section' => 'ledger']), ['admin/center-budget'], CenterBudgetManagement::canAccess(), ['section' => 'ledger']),
                    self::tab('Interest Statement', CenterBudgetManagement::getUrl(['section' => 'interest']), ['admin/center-budget'], CenterBudgetManagement::canAccess(), ['section' => 'interest']),
                    self::tab('Financial Reports', CenterBudgetManagement::getUrl(['section' => 'reports']), ['admin/center-budget'], CenterBudgetManagement::canAccess(), ['section' => 'reports']),
                ],
            ],
            [
                'match' => [
                    'admin/financial-reports',
                    'admin/expense-financial-reports',
                    'admin/payment-reports',
                    'admin/center-incomes',
                ],
                'tabs' => [
                    self::tab('Financial Reports', \App\Filament\Pages\FinancialReports::getUrl(), ['admin/financial-reports'], \App\Filament\Pages\FinancialReports::canAccess()),
                    self::tab('Expense Reports', ExpenseFinancialReports::getUrl(), ['admin/expense-financial-reports'], ExpenseFinancialReports::canAccess()),
                    self::tab('Payment Reports', FinancePaymentReports::getUrl(), ['admin/payment-reports'], FinancePaymentReports::canAccess()),
                    self::tab('Interest Reports', ExpenseFinancialReports::getUrl(['report' => 'interest']), ['admin/expense-financial-reports'], ExpenseFinancialReports::canAccess(), ['report' => 'interest']),
                    self::tab('Income Reports', ManageCenterIncomes::getUrl(), ['admin/center-incomes'], ManageCenterIncomes::canAccess()),
                ],
            ],
            [
                'match' => [
                    'admin/expense-masters',
                    'admin/vendors',
                    'admin/expense-category-catalogs',
                ],
                'tabs' => [
                    self::tab('Vendors', VendorResource::getUrl(), ['admin/vendors', 'admin/expense-masters'], VendorResource::canAccess()),
                    self::tab('Expense Categories', ExpenseCategoryCatalogResource::getUrl(), ['admin/expense-category-catalogs'], ExpenseCategoryCatalogResource::canAccess()),
                ],
            ],
        ];
    }

    /**
     * @param  list<string>  $prefixes
     * @param  array<string, string>  $query
     * @return array{label: string, url: string, prefixes: list<string>, visible: bool, query: array<string, string>}
     */
    private static function tab(string $label, string $url, array $prefixes, bool $visible, array $query = []): array
    {
        return [
            'label' => $label,
            'url' => $url,
            'prefixes' => $prefixes,
            'visible' => $visible,
            'query' => $query,
        ];
    }

    /**
     * @param  list<array{label: string, url: string, prefixes: list<string>, visible: bool, query: array<string, string>}>  $tabs
     * @return list<array{label: string, url: string, active: bool}>
     */
    private static function visibleTabs(array $tabs, string $path): array
    {
        $visible = [];
        foreach ($tabs as $tab) {
            if (! $tab['visible']) {
                continue;
            }
            $active = self::pathMatches($path, $tab['prefixes']);
            if ($active && $tab['query'] !== []) {
                foreach ($tab['query'] as $key => $value) {
                    $current = (string) request()->query($key, $key === 'section' ? 'dashboard' : '');
                    if ($current !== (string) $value) {
                        $active = false;
                    }
                }
            } elseif ($active && $path === 'admin/expense-financial-reports' && request()->query('report') === 'interest' && $tab['label'] === 'Expense Reports') {
                $active = false;
            }
            $visible[] = [
                'label' => $tab['label'],
                'url' => $tab['url'],
                'active' => $active,
            ];
        }

        if ($visible !== [] && ! collect($visible)->contains(fn (array $tab): bool => $tab['active'])) {
            $visible[0]['active'] = true;
        }

        return $visible;
    }

    /**
     * @param  list<string>  $patterns
     */
    private static function pathMatches(string $path, array $patterns): bool
    {
        foreach ($patterns as $pattern) {
            if ($path === $pattern || str_starts_with($path, $pattern.'/')) {
                return true;
            }
        }

        return false;
    }
}
