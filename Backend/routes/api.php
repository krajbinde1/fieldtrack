<?php

use App\Http\Controllers\Api\AccountDeletionRequestController;
use App\Http\Controllers\Api\AdminEmployeeRouteController;
use App\Http\Controllers\Api\AdmissionLookupController;
use App\Http\Controllers\Api\AppNotificationController;
use App\Http\Controllers\Api\AppVersionController;
use App\Http\Controllers\Api\AttendanceController;
use App\Http\Controllers\Api\AttendanceRegisterController;
use App\Http\Controllers\Api\CenterBudgetController;
use App\Http\Controllers\Api\CenterFinancialReportController;
use App\Http\Controllers\Api\CenterWalletController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\DeviceTokenController;
use App\Http\Controllers\Api\Director\CenterFinancialController;
use App\Http\Controllers\Api\Director\CenterIncomeController;
use App\Http\Controllers\Api\Director\DirectorCenterController;
use App\Http\Controllers\Api\Director\DirectorRouteTrackingController;
use App\Http\Controllers\Api\EmployeeAdmissionController;
use App\Http\Controllers\Api\EmployeeAdmissionTargetController;
use App\Http\Controllers\Api\EmployeeAuthController;
use App\Http\Controllers\Api\MultipleAccountController;
use App\Http\Controllers\Api\EmployeeExpenseController;
use App\Http\Controllers\Api\EmployeeFieldActivityController;
use App\Http\Controllers\Api\EmployeeLeaveController;
use App\Http\Controllers\Api\EmployeeRoutePointController;
use App\Http\Controllers\Api\ExpenseApprovalController;
use App\Http\Controllers\Api\ExpenseFinancialSummaryController;
use App\Http\Controllers\Api\ExpenseInterestController;
use App\Http\Controllers\Api\InspectionController;
use App\Http\Controllers\Api\ExpenseCatalogController;
use App\Http\Controllers\Api\FinanceMobileController;
use App\Http\Controllers\Api\Manager\ManagerAdmissionTargetController;
use App\Http\Controllers\Api\Manager\ManagerEmployeeController;
use App\Http\Controllers\Api\Manager\ManagerRouteTrackingController;
use App\Http\Controllers\Api\Manager\ManagerTeamAttendanceController;
use App\Http\Controllers\Api\PayrollController;
use App\Http\Controllers\Api\ProfilePhotoController;
use App\Http\Controllers\Api\ProjectManager\ProjectFinancialController;
use App\Http\Controllers\Api\ProjectManager\ProjectManagerProjectController;
use App\Http\Controllers\Api\SupervisorAdmissionController;
use App\Http\Controllers\Api\SupervisorFieldActivityController;
use App\Http\Controllers\Api\SupervisorLeaveController;
use App\Http\Controllers\Api\TaskController;
use App\Http\Controllers\Api\VendorController;
use Illuminate\Support\Facades\Route;

Route::get('app-version', AppVersionController::class);
Route::post('login', [EmployeeAuthController::class, 'login']);

Route::middleware(['auth:sanctum', 'mobile.session'])->group(function () {
    Route::post('logout', [EmployeeAuthController::class, 'logout']);
    Route::post('account-deletion-requests', [AccountDeletionRequestController::class, 'store']);
    Route::get('me', [EmployeeAuthController::class, 'me']);
    Route::get('account-switch', [MultipleAccountController::class, 'status']);
    Route::post('account-switch/add', [MultipleAccountController::class, 'add']);
    Route::post('account-switch/select', [MultipleAccountController::class, 'switchAccount']);
    Route::post('account-switch/remove', [MultipleAccountController::class, 'remove']);
    Route::post('account-switch/logout-all', [MultipleAccountController::class, 'logoutAll']);
    Route::post('change-password', [EmployeeAuthController::class, 'changePassword']);
    Route::get('profile-photo', [ProfilePhotoController::class, 'show']);
    Route::post('profile-photo', [ProfilePhotoController::class, 'store']);
    Route::delete('profile-photo', [ProfilePhotoController::class, 'destroy']);
    Route::get('dashboard', DashboardController::class);
    Route::middleware('role:center_manager,center_coordinator,director,finance_team,admin')->prefix('center-budget')->group(function () {
        Route::get('dashboard', [CenterBudgetController::class, 'dashboard']);
        Route::get('requests', [CenterBudgetController::class, 'requests']);
        Route::get('requests/{fundRaiseRequest}', [CenterBudgetController::class, 'showRequest'])->whereNumber('fundRaiseRequest');
        Route::get('credits', [CenterBudgetController::class, 'credits']);
        Route::get('credits/{centerFundCredit}', [CenterBudgetController::class, 'showCredit'])->whereNumber('centerFundCredit');
        Route::post('credits/{centerFundCredit}/acknowledge', [CenterBudgetController::class, 'acknowledgeCredit'])->whereNumber('centerFundCredit');
        Route::get('authorizations', [CenterBudgetController::class, 'authorizations']);
        Route::get('incomes', [CenterBudgetController::class, 'incomes']);
        Route::get('ledger', [CenterBudgetController::class, 'ledger']);
        Route::get('ledger.pdf', [CenterBudgetController::class, 'ledgerPdf']);
        Route::get('interest', [CenterBudgetController::class, 'interest']);
        Route::get('interest.pdf', [CenterBudgetController::class, 'interestPdf']);
        Route::get('reports', [CenterBudgetController::class, 'reports']);
        Route::get('reports/export', [CenterBudgetController::class, 'export']);
        Route::post('requests', [CenterBudgetController::class, 'storeRequest']);
        Route::post('requests/{fundRaiseRequest}/coordinator', [CenterBudgetController::class, 'coordinatorReview'])->whereNumber('fundRaiseRequest');
        Route::post('requests/{fundRaiseRequest}/director', [CenterBudgetController::class, 'directorDecide'])->whereNumber('fundRaiseRequest');
        Route::post('credits', [CenterBudgetController::class, 'storeCredit']);
        Route::post('authorizations', [CenterBudgetController::class, 'storeAuthorization']);
        Route::post('incomes', [CenterBudgetController::class, 'storeIncome']);
        Route::get('withdrawals', [CenterBudgetController::class, 'withdrawals']);
        Route::post('withdrawals', [CenterBudgetController::class, 'storeWithdrawal']);
        Route::post('withdrawals/{budgetWithdrawalRequest}/approve', [CenterBudgetController::class, 'approveWithdrawal'])->whereNumber('budgetWithdrawalRequest');
        Route::post('withdrawals/execute', [CenterBudgetController::class, 'executeWithdrawal']);
        Route::get('returns/preview', [CenterBudgetController::class, 'previewReturn']);
        Route::post('returns', [CenterBudgetController::class, 'storeReturn']);
        Route::get('returns/{centerBudgetWithdrawal}', [CenterBudgetController::class, 'showReturn'])->whereNumber('centerBudgetWithdrawal');
        Route::post('returns/{centerBudgetWithdrawal}/acknowledge', [CenterBudgetController::class, 'acknowledgeReturn'])->whereNumber('centerBudgetWithdrawal');
        Route::get('paid-expenses', [CenterBudgetController::class, 'paidExpenses']);
        Route::post('interest-settlements', [CenterBudgetController::class, 'settleInterest']);
        Route::get('reconciliation', [CenterBudgetController::class, 'reconciliation']);
        Route::post('opening-balances', [CenterBudgetController::class, 'saveOpening']);
        Route::post('opening-balances/verify', [CenterBudgetController::class, 'verifyOpening']);
        Route::post('opening-balances/activate', [CenterBudgetController::class, 'activate']);
        Route::post('reversals', [CenterBudgetController::class, 'requestReversal']);
        Route::post('reversals/{centerBudgetReversal}/authorize', [CenterBudgetController::class, 'authorizeReversal'])->whereNumber('centerBudgetReversal');
        Route::post('reversals/{centerBudgetReversal}/execute', [CenterBudgetController::class, 'executeReversal'])->whereNumber('centerBudgetReversal');
    });
    Route::get('expense-financial-summary', ExpenseFinancialSummaryController::class);
    Route::middleware('role:center_manager,center_coordinator,director,finance_team,admin')->prefix('financial-reports')->group(function () {
        Route::get('/', [CenterFinancialReportController::class, 'show']);
        Route::get('paid', [CenterFinancialReportController::class, 'paid']);
        Route::get('ledger', [CenterFinancialReportController::class, 'ledger']);
        Route::get('principal', [CenterFinancialReportController::class, 'principal']);
        Route::get('pdf', [CenterFinancialReportController::class, 'pdf']);
        Route::get('xlsx', [CenterFinancialReportController::class, 'excel']);
    });
    Route::get('notifications', [AppNotificationController::class, 'index']);
    Route::post('notifications/read-all', [AppNotificationController::class, 'markAllRead']);
    Route::post('notifications/dismiss-all', [AppNotificationController::class, 'dismissAll']);
    Route::post('notifications/{notification}/read', [AppNotificationController::class, 'markRead']);
    Route::get('notifications/{notification}/expense-approval-alert', [AppNotificationController::class, 'expenseApprovalAlert']);
    Route::post('notifications/{notification}/dismiss', [AppNotificationController::class, 'dismiss']);
    Route::post('device-tokens', [DeviceTokenController::class, 'store']);
    Route::delete('device-tokens', [DeviceTokenController::class, 'destroy']);
    Route::get('tasks', [TaskController::class, 'mine']);
    Route::get('tasks/assigned', [TaskController::class, 'assigned']);
    Route::get('tasks/team', [TaskController::class, 'team']);
    Route::get('tasks/scope', [TaskController::class, 'scope']);
    Route::get('tasks/dashboard', [TaskController::class, 'dashboard']);
    Route::get('tasks/centers', [TaskController::class, 'centers']);
    Route::get('tasks/centers/{center}', [TaskController::class, 'centerShow'])->whereNumber('center');
    Route::get('tasks/people', [TaskController::class, 'people']);
    Route::get('tasks/people/{user}', [TaskController::class, 'personShow'])->whereNumber('user');
    Route::get('tasks/form', [TaskController::class, 'form']);
    Route::get('tasks/roles', [TaskController::class, 'roles']);
    Route::get('tasks/assignees', [TaskController::class, 'assignees']);
    Route::post('tasks', [TaskController::class, 'store']);
    Route::get('tasks/{task}', [TaskController::class, 'show'])->whereNumber('task');
    Route::patch('tasks/{task}', [TaskController::class, 'update'])->whereNumber('task');
    Route::post('tasks/{task}/complete', [TaskController::class, 'complete'])->whereNumber('task');
    Route::post('tasks/{task}/reopen', [TaskController::class, 'reopen'])->whereNumber('task');
    Route::post('tasks/{task}/cancel', [TaskController::class, 'cancel'])->whereNumber('task');
    Route::post('tasks/{task}/steps', [TaskController::class, 'storeStep'])->whereNumber('task');
    Route::post('tasks/{task}/steps/reorder', [TaskController::class, 'reorderSteps'])->whereNumber('task');
    Route::patch('tasks/{task}/steps/{step}', [TaskController::class, 'updateStep'])->whereNumber('task')->whereNumber('step');
    Route::delete('tasks/{task}/steps/{step}', [TaskController::class, 'destroyStep'])->whereNumber('task')->whereNumber('step');

    Route::middleware('role:employee,center_manager')->group(function () {
        if (! app()->environment('production')) {
            Route::post('employee/attendance/reset-today', [AttendanceController::class, 'resetToday']);
        }
        Route::post('employee/route-points/batch', [EmployeeRoutePointController::class, 'storeBatch']);
        Route::post('employee/presence/heartbeat', [EmployeeRoutePointController::class, 'heartbeat']);
    });

    Route::middleware('role:center_manager')->prefix('manager')->group(function () {
        Route::get('centers', [DirectorCenterController::class, 'index']);
        Route::get('employees', [ManagerEmployeeController::class, 'index']);
        Route::post('employees', [ManagerEmployeeController::class, 'store']);
        Route::post('employees/{employee}/reset-password', [ManagerEmployeeController::class, 'resetPassword'])
            ->whereNumber('employee');
        Route::get('admission-targets', [ManagerAdmissionTargetController::class, 'index']);
        Route::post('admission-targets', [ManagerAdmissionTargetController::class, 'store']);
        Route::get('admission-targets/{admissionTarget}', [ManagerAdmissionTargetController::class, 'show'])
            ->whereNumber('admissionTarget');
        Route::get('admissions', [SupervisorAdmissionController::class, 'index']);
        Route::get('admissions/summary', [SupervisorAdmissionController::class, 'summary']);
        Route::get('admissions/{admission}', [SupervisorAdmissionController::class, 'show'])
            ->whereNumber('admission');
        Route::post('admissions/{admission}/confirm', [SupervisorAdmissionController::class, 'confirm'])
            ->whereNumber('admission');
        Route::post('admissions/{admission}/revert', [SupervisorAdmissionController::class, 'revert'])
            ->whereNumber('admission');
        Route::post('admissions/{admission}/reject', [SupervisorAdmissionController::class, 'reject'])
            ->whereNumber('admission');
        Route::get('admissions/{admission}/documents/{document}', [SupervisorAdmissionController::class, 'downloadDocument'])
            ->whereNumber('admission')
            ->whereNumber('document');
        Route::get('leaves', [SupervisorLeaveController::class, 'index']);
        Route::get('leaves/summary', [SupervisorLeaveController::class, 'summary']);
        Route::get('leaves/{leave}', [SupervisorLeaveController::class, 'show'])
            ->whereNumber('leave');
        Route::post('leaves/{leave}/approve', [SupervisorLeaveController::class, 'approve'])
            ->whereNumber('leave');
        Route::post('leaves/{leave}/reject', [SupervisorLeaveController::class, 'reject'])
            ->whereNumber('leave');
        Route::get('leaves/{leave}/document', [SupervisorLeaveController::class, 'downloadDocument'])
            ->whereNumber('leave');
        Route::get('team-attendance', [ManagerTeamAttendanceController::class, 'index']);
        Route::get('team-attendance/employees/{employee}', [ManagerTeamAttendanceController::class, 'employeeHistory'])
            ->whereNumber('employee');
        Route::get('team-attendance/{attendance}', [ManagerTeamAttendanceController::class, 'show'])
            ->whereNumber('attendance');
        Route::get('attendance-register', [AttendanceRegisterController::class, 'index']);
        Route::get('attendance-register/export', [AttendanceRegisterController::class, 'export']);
        Route::get('attendance-register/{attendance}', [AttendanceRegisterController::class, 'show'])
            ->whereNumber('attendance');
        Route::get('route-tracking', [ManagerRouteTrackingController::class, 'index']);
        Route::get('route-tracking/{attendance}', [ManagerRouteTrackingController::class, 'show'])
            ->whereNumber('attendance');
        Route::get('field-activities', [SupervisorFieldActivityController::class, 'index']);
        Route::get('field-activities/{fieldActivity}', [SupervisorFieldActivityController::class, 'show'])
            ->whereNumber('fieldActivity');
        Route::get('expenses', [ExpenseApprovalController::class, 'index']);
        Route::get('expenses/{expenseClaim}', [ExpenseApprovalController::class, 'show'])->whereNumber('expenseClaim');
        Route::get('expenses/{expenseClaim}/items/{item}/receipt', [ExpenseApprovalController::class, 'receipt'])
            ->whereNumber('expenseClaim')
            ->whereNumber('item');
        Route::get('expenses/{expenseClaim}/items/{item}/attachments/{attachment}', [ExpenseApprovalController::class, 'attachment'])
            ->whereNumber('expenseClaim')
            ->whereNumber('item')
            ->whereNumber('attachment');
        Route::post('expenses/{expenseClaim}/remind', [ExpenseApprovalController::class, 'remind'])->whereNumber('expenseClaim');
        Route::post('expenses/{expenseClaim}/approve', [ExpenseApprovalController::class, 'approve'])->whereNumber('expenseClaim');
        Route::post('expenses/{expenseClaim}/reject', [ExpenseApprovalController::class, 'reject'])->whereNumber('expenseClaim');
    });

    Route::middleware('role:admin,director,center_coordinator')->prefix('director')->group(function () {
        Route::get('centers', [DirectorCenterController::class, 'index']);
        Route::get('centers/{center}', [DirectorCenterController::class, 'show'])
            ->whereNumber('center');
        Route::get('centers/{center}/financial-overview', [CenterFinancialController::class, 'overview'])
            ->whereNumber('center');
        Route::get('centers/{center}/financial-transactions', [CenterFinancialController::class, 'transactions'])
            ->whereNumber('center');
        Route::get('centers/{center}/incomes', [CenterIncomeController::class, 'index'])
            ->whereNumber('center');
        Route::post('centers/{center}/incomes', [CenterIncomeController::class, 'store'])
            ->whereNumber('center');
        Route::post('centers/{center}/incomes/{income}/cancel', [CenterIncomeController::class, 'cancel'])
            ->whereNumber(['center', 'income']);
        Route::get('centers/{center}/incomes/{income}/documents/{document}', [CenterIncomeController::class, 'download'])
            ->whereNumber(['center', 'income'])
            ->where('document', '[0-9a-fA-F-]{36}');
        Route::get('employees', [ManagerEmployeeController::class, 'index']);
        Route::get('admission-targets', [ManagerAdmissionTargetController::class, 'index']);
        Route::get('admission-targets/{admissionTarget}', [ManagerAdmissionTargetController::class, 'show'])
            ->whereNumber('admissionTarget');
        Route::get('route-tracking', [DirectorRouteTrackingController::class, 'index']);
        Route::get('route-tracking/{attendance}', [DirectorRouteTrackingController::class, 'show']);
        Route::get('team-attendance', [ManagerTeamAttendanceController::class, 'index']);
        Route::get('team-attendance/employees/{employee}', [ManagerTeamAttendanceController::class, 'employeeHistory']);
        Route::get('team-attendance/{attendance}', [ManagerTeamAttendanceController::class, 'show']);
        Route::get('attendance-register', [AttendanceRegisterController::class, 'index']);
        Route::get('attendance-register/export', [AttendanceRegisterController::class, 'export']);
        Route::get('attendance-register/{attendance}', [AttendanceRegisterController::class, 'show'])
            ->whereNumber('attendance');
        Route::get('admissions', [SupervisorAdmissionController::class, 'index']);
        Route::get('admissions/summary', [SupervisorAdmissionController::class, 'summary']);
        Route::get('admissions/confirmed-by-center', [SupervisorAdmissionController::class, 'confirmedByCenter']);
        Route::get('admissions/{admission}', [SupervisorAdmissionController::class, 'show']);
        Route::get('admissions/{admission}/documents/{document}', [SupervisorAdmissionController::class, 'downloadDocument']);
        Route::get('leaves', [SupervisorLeaveController::class, 'index']);
        Route::get('leaves/summary', [SupervisorLeaveController::class, 'summary']);
        Route::get('leaves/{leave}', [SupervisorLeaveController::class, 'show']);
        Route::post('leaves/{leave}/approve', [SupervisorLeaveController::class, 'approve'])
            ->whereNumber('leave');
        Route::post('leaves/{leave}/reject', [SupervisorLeaveController::class, 'reject'])
            ->whereNumber('leave');
        Route::get('leaves/{leave}/document', [SupervisorLeaveController::class, 'downloadDocument']);
        Route::get('field-activities', [SupervisorFieldActivityController::class, 'index']);
        Route::get('field-activities/{fieldActivity}', [SupervisorFieldActivityController::class, 'show'])
            ->whereNumber('fieldActivity');
        Route::get('expenses', [ExpenseApprovalController::class, 'index']);
        Route::get('expenses/{expenseClaim}', [ExpenseApprovalController::class, 'show'])->whereNumber('expenseClaim');
        Route::get('expenses/{expenseClaim}/items/{item}/receipt', [ExpenseApprovalController::class, 'receipt'])
            ->whereNumber('expenseClaim')
            ->whereNumber('item');
        Route::get('expenses/{expenseClaim}/items/{item}/attachments/{attachment}', [ExpenseApprovalController::class, 'attachment'])
            ->whereNumber('expenseClaim')
            ->whereNumber('item')
            ->whereNumber('attachment');
        Route::post('expenses/{expenseClaim}/remind', [ExpenseApprovalController::class, 'remind'])->whereNumber('expenseClaim');
        Route::post('expenses/{expenseClaim}/approve', [ExpenseApprovalController::class, 'approve'])->whereNumber('expenseClaim');
        Route::post('expenses/{expenseClaim}/reject', [ExpenseApprovalController::class, 'reject'])->whereNumber('expenseClaim');
        Route::get('leaves/summary', [SupervisorLeaveController::class, 'summary']);
    });

    Route::middleware('role:project_head')->prefix('project-manager')->group(function () {
        Route::get('projects', [ProjectManagerProjectController::class, 'index']);
        Route::get('centers', [DirectorCenterController::class, 'index']);
        Route::get('centers/{center}', [DirectorCenterController::class, 'show'])->whereNumber('center');
        Route::get('centers/{center}/financial-overview', [CenterFinancialController::class, 'overview'])->whereNumber('center');
        Route::get('centers/{center}/financial-transactions', [CenterFinancialController::class, 'transactions'])->whereNumber('center');
        Route::get('projects/{scheme}/financial-overview', [ProjectFinancialController::class, 'overview'])->whereNumber('scheme');
        Route::get('employees', [ManagerEmployeeController::class, 'index']);
        Route::get('admission-targets', [ManagerAdmissionTargetController::class, 'index']);
        Route::get('route-tracking', [DirectorRouteTrackingController::class, 'index']);
        Route::get('route-tracking/{attendance}', [DirectorRouteTrackingController::class, 'show']);
        Route::get('team-attendance', [ManagerTeamAttendanceController::class, 'index']);
        Route::get('admissions', [SupervisorAdmissionController::class, 'index']);
        Route::get('admissions/summary', [SupervisorAdmissionController::class, 'summary']);
        Route::get('admissions/{admission}', [SupervisorAdmissionController::class, 'show'])->whereNumber('admission');
        Route::get('leaves', [SupervisorLeaveController::class, 'index']);
        Route::get('leaves/summary', [SupervisorLeaveController::class, 'summary']);
        Route::get('leaves/{leave}', [SupervisorLeaveController::class, 'show'])->whereNumber('leave');
        Route::get('leaves/{leave}/document', [SupervisorLeaveController::class, 'downloadDocument'])->whereNumber('leave');
        Route::get('field-activities', [SupervisorFieldActivityController::class, 'index']);
        Route::get('field-activities/{fieldActivity}', [SupervisorFieldActivityController::class, 'show'])->whereNumber('fieldActivity');
        Route::get('expenses', [ExpenseApprovalController::class, 'index']);
        Route::get('expenses/{expenseClaim}', [ExpenseApprovalController::class, 'show'])->whereNumber('expenseClaim');
        Route::post('expenses/{expenseClaim}/remind', [ExpenseApprovalController::class, 'remind'])->whereNumber('expenseClaim');
    });

    Route::middleware('role:finance_team')->prefix('finance')->group(function () {
        Route::get('dashboard', [FinanceMobileController::class, 'dashboard']);
        Route::get('expenses', [ExpenseApprovalController::class, 'index']);
        Route::get('expenses/{expenseClaim}', [ExpenseApprovalController::class, 'show'])->whereNumber('expenseClaim');
        Route::post('expenses/{expenseClaim}/remind', [ExpenseApprovalController::class, 'remind'])->whereNumber('expenseClaim');
        Route::get('expenses/{expenseClaim}/items/{item}/receipt', [ExpenseApprovalController::class, 'receipt'])
            ->whereNumber('expenseClaim')
            ->whereNumber('item');
        Route::get('expenses/{expenseClaim}/items/{item}/attachments/{attachment}', [ExpenseApprovalController::class, 'attachment'])
            ->whereNumber('expenseClaim')
            ->whereNumber('item')
            ->whereNumber('attachment');
    });

    Route::middleware('role:finance_team,admin')->prefix('finance')->group(function () {
        Route::post('expenses/{expenseClaim}/pay', [ExpenseApprovalController::class, 'pay'])->whereNumber('expenseClaim');
        Route::post('expenses/{expenseClaim}/reject', [ExpenseApprovalController::class, 'reject'])->whereNumber('expenseClaim');
    });

    Route::middleware('role:finance_team,admin,director,center_coordinator')->prefix('interest')->group(function () {
        Route::get('centers', [ExpenseInterestController::class, 'centers']);
        Route::get('summary', [ExpenseInterestController::class, 'summary']);
        Route::get('paid-dates', [ExpenseInterestController::class, 'paidDates']);
        Route::get('paid-dates/{expenseClaim}/history', [ExpenseInterestController::class, 'paidDateHistory'])->whereNumber('expenseClaim');
        Route::get('incomes', [ExpenseInterestController::class, 'incomes']);
        Route::get('eligible', [ExpenseInterestController::class, 'eligible']);
        Route::get('adjustments', [ExpenseInterestController::class, 'history']);
        Route::post('adjustments/preview', [ExpenseInterestController::class, 'preview']);
    });

    Route::middleware('role:finance_team,admin')->prefix('interest')->group(function () {
        Route::post('paid-dates/{expenseClaim}', [ExpenseInterestController::class, 'updatePaidDate'])->whereNumber('expenseClaim');
        Route::post('incomes', [ExpenseInterestController::class, 'storeIncome']);
        Route::post('adjustments', [ExpenseInterestController::class, 'confirm']);
        Route::post('reversals', [ExpenseInterestController::class, 'requestReversal']);
        Route::post('reversals/{reversal}/execute', [ExpenseInterestController::class, 'executeReversal'])->whereNumber('reversal');
    });

    Route::middleware('role:admin,director')->prefix('interest')->group(function () {
        Route::post('rates', [ExpenseInterestController::class, 'changeRate']);
        Route::post('reversals/{reversal}/authorize', [ExpenseInterestController::class, 'authorizeReversal'])->whereNumber('reversal');
    });

    Route::prefix('wallets')->group(function () {
        Route::middleware('role:employee,center_manager,center_coordinator,director,admin')->group(function () {
            Route::get('balance', [CenterWalletController::class, 'balance']);
        });

        Route::middleware('role:finance_team,center_manager,center_coordinator,director,admin,project_head')->group(function () {
            Route::get('summary', [CenterWalletController::class, 'summary']);
            Route::get('fund-transfers', [CenterWalletController::class, 'transfers']);
            Route::get('fund-returns', [CenterWalletController::class, 'returns']);
            Route::get('attachments/{kind}/{id}', [CenterWalletController::class, 'attachment'])->whereNumber('id');
            Route::get('{center}/transactions/{transaction}', [CenterWalletController::class, 'transaction'])->whereNumber('center')->whereNumber('transaction');
            Route::get('{center}/transactions', [CenterWalletController::class, 'transactions'])->whereNumber('center');
            Route::get('{center}/ledger.pdf', [CenterWalletController::class, 'ledgerPdf'])->whereNumber('center');
            Route::get('{center}/ledger.xlsx', [CenterWalletController::class, 'ledgerExcel'])->whereNumber('center');
            Route::get('{center}/ledger', [CenterWalletController::class, 'ledger'])->whereNumber('center');
            Route::get('{center}', [CenterWalletController::class, 'show'])->whereNumber('center');
            Route::get('/', [CenterWalletController::class, 'index']);
        });

        Route::middleware('role:admin')->group(function () {
            Route::post('fund-transfers', [CenterWalletController::class, 'storeTransfer']);
            Route::post('fund-returns/{fundReturn}/confirm', [CenterWalletController::class, 'confirmReturn'])->whereNumber('fundReturn');
            Route::post('fund-returns/{fundReturn}/reject', [CenterWalletController::class, 'rejectReturn'])->whereNumber('fundReturn');
            Route::post('reversals/{reversal}/execute', [CenterWalletController::class, 'executeReversal'])->whereNumber('reversal');
            Route::post('adjustments/{adjustment}/execute', [CenterWalletController::class, 'executeAdjustment'])->whereNumber('adjustment');
            Route::patch('{center}/threshold', [CenterWalletController::class, 'threshold'])->whereNumber('center');
        });

        Route::middleware('role:center_manager')->group(function () {
            Route::post('fund-returns', [CenterWalletController::class, 'storeReturn']);
        });

        Route::middleware('role:admin,director')->group(function () {
            Route::post('reversals', [CenterWalletController::class, 'storeReversal']);
            Route::post('adjustments', [CenterWalletController::class, 'storeAdjustment']);
        });

        Route::middleware('role:director')->group(function () {
            Route::post('reversals/{reversal}/authorize', [CenterWalletController::class, 'authorizeReversal'])->whereNumber('reversal');
            Route::post('adjustments/{adjustment}/authorize', [CenterWalletController::class, 'authorizeAdjustment'])->whereNumber('adjustment');
        });
    });
});

Route::middleware(['auth:sanctum', 'mobile.session', 'role:finance_team,admin'])->prefix('director')->group(function () {
    Route::post('expenses/{expenseClaim}/pay', [ExpenseApprovalController::class, 'pay'])->whereNumber('expenseClaim');
});

Route::middleware(['auth:sanctum', 'mobile.session'])->prefix('payroll')->group(function () {
    Route::get('dashboard', [PayrollController::class, 'dashboard']);
    Route::get('settings', [PayrollController::class, 'dashboard']);
    Route::post('settings', [PayrollController::class, 'saveSettings']);
    Route::get('employees/{employee}/salary', [PayrollController::class, 'salary'])->whereNumber('employee');
    Route::post('employees/{employee}/salary', [PayrollController::class, 'saveSalary'])->whereNumber('employee');
    Route::get('employees/{employee}/bank', [PayrollController::class, 'bank'])->whereNumber('employee');
    Route::post('employees/{employee}/bank', [PayrollController::class, 'saveBank'])->whereNumber('employee');
    Route::get('holidays', [PayrollController::class, 'holidays']);
    Route::post('holidays', [PayrollController::class, 'saveHoliday']);
    Route::get('attendance', [PayrollController::class, 'attendanceDay']);
    Route::get('attendance-preview', [PayrollController::class, 'attendancePreview']);
    Route::get('tracking', [PayrollController::class, 'tracking']);
    Route::get('corrections/{correction}/evidence', [PayrollController::class, 'correctionEvidence'])->whereNumber('correction');
    Route::get('advances/{advance}/document', [PayrollController::class, 'advanceDocument'])->whereNumber('advance');
    Route::get('corrections', [PayrollController::class, 'corrections']);
    Route::post('corrections', [PayrollController::class, 'submitCorrection']);
    Route::post('corrections/{correction}/decide', [PayrollController::class, 'decideCorrection'])->whereNumber('correction');
    Route::post('runs', [PayrollController::class, 'generate']);
    Route::get('runs', [PayrollController::class, 'runs']);
    Route::get('runs/{run}', [PayrollController::class, 'showRun'])->whereNumber('run');
    Route::post('runs/{run}/submit', [PayrollController::class, 'submitRun'])->whereNumber('run');
    Route::post('runs/{run}/decide', [PayrollController::class, 'decideRun'])->whereNumber('run');
    Route::get('runs/{run}/sheet.pdf', [PayrollController::class, 'sheetPdf'])->whereNumber('run');
    Route::get('runs/{run}/sheet.xlsx', [PayrollController::class, 'sheetExcel'])->whereNumber('run');
    Route::post('lines/{line}/adjust', [PayrollController::class, 'adjust'])->whereNumber('line');
    Route::get('slips', [PayrollController::class, 'slips']);
    Route::get('slips/{line}/pdf', [PayrollController::class, 'slipPdf'])->whereNumber('line');
    Route::get('advances', [PayrollController::class, 'advances']);
    Route::post('advances', [PayrollController::class, 'requestAdvance']);
    Route::post('advances/{advance}/decide', [PayrollController::class, 'decideAdvance'])->whereNumber('advance');
    Route::get('ledger', [PayrollController::class, 'ledger']);
    Route::get('settlements', [PayrollController::class, 'settlements']);
    Route::post('settlements', [PayrollController::class, 'startSettlement']);
    Route::post('settlements/{settlement}/decide', [PayrollController::class, 'decideSettlement'])->whereNumber('settlement');
});

Route::middleware(['auth:sanctum', 'role:finance_team'])->prefix('payroll')->group(function () {
    Route::post('lines/{line}/pay', [PayrollController::class, 'pay'])->whereNumber('line');
    Route::post('runs/{run}/pay', [PayrollController::class, 'payBulk'])->whereNumber('run');
    Route::get('runs/{run}/bank.xlsx', [PayrollController::class, 'bankExcel'])->whereNumber('run');
    Route::post('advances/{advance}/pay', [PayrollController::class, 'payAdvance'])->whereNumber('advance');
    Route::post('settlements/{settlement}/pay', [PayrollController::class, 'paySettlement'])->whereNumber('settlement');
});

Route::middleware(['auth:sanctum', 'role:employee,center_manager'])->prefix('attendance')->group(function () {
    Route::post('punch-in', [AttendanceController::class, 'punchIn']);
    Route::post('punch-out', [AttendanceController::class, 'punchOut']);
    Route::get('today', [AttendanceController::class, 'today']);
    Route::get('history', [AttendanceController::class, 'history']);
    Route::get('monthly-summary', [AttendanceController::class, 'monthlySummary']);
});

Route::middleware(['auth:sanctum', 'role:employee'])->prefix('admissions')->group(function () {
    Route::get('schemes', [AdmissionLookupController::class, 'schemes']);
    Route::get('districts', [AdmissionLookupController::class, 'districts']);
    Route::get('districts/{district}/talukas', [AdmissionLookupController::class, 'talukas']);
    Route::get('drafts', [EmployeeAdmissionController::class, 'drafts']);
    Route::post('drafts', [EmployeeAdmissionController::class, 'storeDraft']);
    Route::patch('drafts/{admission}', [EmployeeAdmissionController::class, 'updateDraft']);
    Route::delete('drafts/{admission}', [EmployeeAdmissionController::class, 'destroyDraft']);
    Route::get('submitted', [EmployeeAdmissionController::class, 'submitted']);
    Route::get('summary', [EmployeeAdmissionController::class, 'summary']);
    Route::get('targets/summary', [EmployeeAdmissionTargetController::class, 'summary']);
    Route::get('targets', [EmployeeAdmissionTargetController::class, 'index']);
    Route::post('{admission}/submit', [EmployeeAdmissionController::class, 'submit']);
    Route::post('{admission}/documents', [EmployeeAdmissionController::class, 'uploadDocument']);
    Route::delete('{admission}/documents/{document}', [EmployeeAdmissionController::class, 'removeDocument']);
    Route::get('{admission}/documents/{document}', [EmployeeAdmissionController::class, 'downloadDocument']);
    Route::get('{admission}', [EmployeeAdmissionController::class, 'show']);
});

Route::middleware(['auth:sanctum', 'role:employee'])->prefix('field-activities')->group(function () {
    Route::get('types', [EmployeeFieldActivityController::class, 'types']);
    Route::get('/', [EmployeeFieldActivityController::class, 'index']);
    Route::post('/', [EmployeeFieldActivityController::class, 'store']);
    Route::get('{fieldActivity}', [EmployeeFieldActivityController::class, 'show'])
        ->whereNumber('fieldActivity');
});

Route::middleware(['auth:sanctum', 'mobile.session'])->group(function () {
    Route::get('expense-meta', [ExpenseCatalogController::class, 'meta']);
    Route::get('expense-categories', [ExpenseCatalogController::class, 'categories']);
});

Route::middleware(['auth:sanctum', 'mobile.session'])->prefix('vendors')->group(function () {
    Route::get('outstanding', [VendorController::class, 'outstanding'])
        ->middleware('role:finance_team,admin,director,center_manager,center_coordinator');
    Route::middleware('role:center_manager,admin')->group(function () {
        Route::get('/', [VendorController::class, 'index']);
        Route::post('/', [VendorController::class, 'store']);
    });
    Route::get('{vendor}', [VendorController::class, 'show'])
        ->whereNumber('vendor')
        ->middleware('role:finance_team,admin,director,center_manager,center_coordinator');
});

Route::middleware(['auth:sanctum', 'role:employee,center_manager'])->prefix('expenses')->group(function () {
    Route::get('/', [EmployeeExpenseController::class, 'index']);
    Route::post('/', [EmployeeExpenseController::class, 'store']);
    Route::get('self-travel', [EmployeeExpenseController::class, 'selfTravel']);
    Route::post('receipts', [EmployeeExpenseController::class, 'storeReceipt']);
    Route::delete('receipts/{token}', [EmployeeExpenseController::class, 'destroyReceipt']);
    Route::patch('{expenseClaim}', [EmployeeExpenseController::class, 'update'])->whereNumber('expenseClaim');
    Route::post('{expenseClaim}/submit', [EmployeeExpenseController::class, 'submit'])->whereNumber('expenseClaim');
    Route::get('{expenseClaim}/items/{item}/receipt', [EmployeeExpenseController::class, 'receipt'])
        ->whereNumber('expenseClaim')
        ->whereNumber('item');
    Route::get('{expenseClaim}/items/{item}/attachments/{attachment}', [EmployeeExpenseController::class, 'attachment'])
        ->whereNumber('expenseClaim')
        ->whereNumber('item')
        ->whereNumber('attachment');
    Route::post('{expenseClaim}/remind', [EmployeeExpenseController::class, 'remind'])->whereNumber('expenseClaim');
    Route::get('{expenseClaim}', [EmployeeExpenseController::class, 'show'])->whereNumber('expenseClaim');
});

Route::middleware(['auth:sanctum', 'role:employee'])->prefix('leaves')->group(function () {
    Route::get('/', [EmployeeLeaveController::class, 'index']);
    Route::post('/', [EmployeeLeaveController::class, 'store']);
    Route::get('{leave}/document', [EmployeeLeaveController::class, 'downloadDocument']);
    Route::post('{leave}/document', [EmployeeLeaveController::class, 'uploadDocument']);
    Route::delete('{leave}/document', [EmployeeLeaveController::class, 'removeDocument']);
    Route::get('{leave}', [EmployeeLeaveController::class, 'show']);
    Route::patch('{leave}', [EmployeeLeaveController::class, 'update']);
    Route::delete('{leave}', [EmployeeLeaveController::class, 'destroy']);
});

Route::middleware(['auth:sanctum', 'role:admin,director,center_manager'])->prefix('admin')->group(function () {
    Route::get('employee-routes/{attendance}', [AdminEmployeeRouteController::class, 'show']);
});

Route::middleware(['auth:sanctum', 'mobile.session'])->prefix('student-batches')->group(function () {
    Route::get('dashboard', [\App\Http\Controllers\Api\StudentBatchController::class, 'dashboard']);
    Route::get('students', [\App\Http\Controllers\Api\StudentBatchController::class, 'students']);
    Route::get('attendance', [\App\Http\Controllers\Api\StudentBatchController::class, 'attendanceIndex']);
    Route::get('entitlements', [\App\Http\Controllers\Api\StudentBatchController::class, 'entitlementIndex']);
    Route::get('ojt', [\App\Http\Controllers\Api\StudentBatchController::class, 'ojtIndex']);
    Route::get('assessments', [\App\Http\Controllers\Api\StudentBatchController::class, 'assessmentIndex']);
    Route::get('placements', [\App\Http\Controllers\Api\StudentBatchController::class, 'placementIndex']);
    Route::get('students/{admission}', [\App\Http\Controllers\Api\StudentBatchController::class, 'profile'])->whereNumber('admission');
    Route::post('students/{admission}', [\App\Http\Controllers\Api\StudentBatchController::class, 'updateProfile'])->whereNumber('admission');
    Route::post('students/{admission}/documents', [\App\Http\Controllers\Api\StudentBatchController::class, 'verifyDocument'])->whereNumber('admission');
    Route::get('batches', [\App\Http\Controllers\Api\StudentBatchController::class, 'batches']);
    Route::post('batches', [\App\Http\Controllers\Api\StudentBatchController::class, 'storeBatch']);
    Route::get('batches/{batch}', [\App\Http\Controllers\Api\StudentBatchController::class, 'batch'])->whereNumber('batch');
    Route::post('batches/{batch}/students', [\App\Http\Controllers\Api\StudentBatchController::class, 'assign'])->whereNumber('batch');
    Route::post('batches/{batch}/stage', [\App\Http\Controllers\Api\StudentBatchController::class, 'stage'])->whereNumber('batch');
    Route::post('batches/{batch}/students/{admission}/status', [\App\Http\Controllers\Api\StudentBatchController::class, 'studentStatus'])->whereNumber('batch')->whereNumber('admission');
    Route::post('attendance', [\App\Http\Controllers\Api\StudentBatchController::class, 'attendance']);
    Route::post('entitlements', [\App\Http\Controllers\Api\StudentBatchController::class, 'entitlements']);
    Route::post('ojt', [\App\Http\Controllers\Api\StudentBatchController::class, 'ojt']);
    Route::post('assessments', [\App\Http\Controllers\Api\StudentBatchController::class, 'assessment']);
    Route::post('certifications', [\App\Http\Controllers\Api\StudentBatchController::class, 'certification']);
    Route::post('placements', [\App\Http\Controllers\Api\StudentBatchController::class, 'placement']);
    Route::post('retention', [\App\Http\Controllers\Api\StudentBatchController::class, 'retention']);
    Route::get('export', [\App\Http\Controllers\Api\StudentBatchController::class, 'export']);
});

Route::middleware(['auth:sanctum', 'mobile.session'])->prefix('assets')->group(function () {
    Route::get('dashboard', [\App\Http\Controllers\Api\AssetController::class, 'dashboard']);
    Route::get('categories', [\App\Http\Controllers\Api\AssetController::class, 'categories']);
    Route::post('categories/{category}', [\App\Http\Controllers\Api\AssetController::class, 'updateCategory'])->whereNumber('category');
    Route::get('locations', [\App\Http\Controllers\Api\AssetController::class, 'locations']);
    Route::post('locations', [\App\Http\Controllers\Api\AssetController::class, 'storeLocation']);
    Route::get('expense-claims', [\App\Http\Controllers\Api\AssetController::class, 'expenseClaims']);
    Route::get('equipment-masters', [\App\Http\Controllers\Api\AssetController::class, 'equipmentMasters']);
    Route::post('equipment-masters', [\App\Http\Controllers\Api\AssetController::class, 'storeEquipmentMaster']);
    Route::post('equipment-masters/import', [\App\Http\Controllers\Api\AssetController::class, 'importEquipmentMasters']);
    Route::post('equipment-masters/{equipment}', [\App\Http\Controllers\Api\AssetController::class, 'updateEquipmentMaster'])->whereNumber('equipment');
    Route::get('job-roles', [\App\Http\Controllers\Api\AssetController::class, 'jobRoles']);
    Route::get('domain-lab/approved', [\App\Http\Controllers\Api\AssetController::class, 'approvedEquipment']);
    Route::get('domain-lab', [\App\Http\Controllers\Api\AssetController::class, 'domainLabIndex']);
    Route::post('domain-lab', [\App\Http\Controllers\Api\AssetController::class, 'storeDomainLab']);
    Route::post('domain-lab/{asset}', [\App\Http\Controllers\Api\AssetController::class, 'updateDomainLab'])->whereNumber('asset');
    Route::get('/', [\App\Http\Controllers\Api\AssetController::class, 'index']);
    Route::post('/', [\App\Http\Controllers\Api\AssetController::class, 'store']);
    Route::get('scan', [\App\Http\Controllers\Api\AssetController::class, 'scan']);
    Route::get('alerts', [\App\Http\Controllers\Api\AssetController::class, 'alerts']);
    Route::get('export', [\App\Http\Controllers\Api\AssetController::class, 'export']);
    Route::get('allocations', [\App\Http\Controllers\Api\AssetController::class, 'allocationIndex']);
    Route::get('transfers', [\App\Http\Controllers\Api\AssetController::class, 'transferIndex']);
    Route::get('repairs', [\App\Http\Controllers\Api\AssetController::class, 'repairIndex']);
    Route::get('verifications', [\App\Http\Controllers\Api\AssetController::class, 'verificationIndex']);
    Route::post('allocate', [\App\Http\Controllers\Api\AssetController::class, 'allocate']);
    Route::post('disposals/{disposal}/approve', [\App\Http\Controllers\Api\AssetController::class, 'approveDisposal'])->whereNumber('disposal');
    Route::post('allocations/{allocation}/return', [\App\Http\Controllers\Api\AssetController::class, 'returnAllocation'])->whereNumber('allocation');
    Route::post('transfers', [\App\Http\Controllers\Api\AssetController::class, 'transfer']);
    Route::post('transfers/{transfer}/review', [\App\Http\Controllers\Api\AssetController::class, 'reviewTransfer'])->whereNumber('transfer');
    Route::post('transfers/{transfer}/dispatch', [\App\Http\Controllers\Api\AssetController::class, 'dispatchTransfer'])->whereNumber('transfer');
    Route::post('transfers/{transfer}/receive', [\App\Http\Controllers\Api\AssetController::class, 'receiveTransfer'])->whereNumber('transfer');
    Route::post('transfers/{transfer}/cancel', [\App\Http\Controllers\Api\AssetController::class, 'cancelTransfer'])->whereNumber('transfer');
    Route::post('repairs', [\App\Http\Controllers\Api\AssetController::class, 'repair']);
    Route::post('repairs/{repair}', [\App\Http\Controllers\Api\AssetController::class, 'advanceRepair'])->whereNumber('repair');
    Route::post('verifications', [\App\Http\Controllers\Api\AssetController::class, 'verify']);
    Route::post('categories', [\App\Http\Controllers\Api\AssetController::class, 'category']);
    Route::post('types', [\App\Http\Controllers\Api\AssetController::class, 'type']);
    Route::get('{asset}', [\App\Http\Controllers\Api\AssetController::class, 'show'])->whereNumber('asset');
    Route::post('{asset}/dispose', [\App\Http\Controllers\Api\AssetController::class, 'dispose'])->whereNumber('asset');
});

Route::middleware(['auth:sanctum', 'mobile.session'])->prefix('inspections')->group(function () {
    Route::get('dashboard', [InspectionController::class, 'dashboard']);
    Route::get('catalog', [InspectionController::class, 'catalog']);
    Route::get('history', [InspectionController::class, 'history']);
    Route::get('corrective-actions', [InspectionController::class, 'correctiveActions']);
    Route::get('centres/{center}', [InspectionController::class, 'centre'])->whereNumber('center');
    Route::post('centres/{center}/batches', [InspectionController::class, 'storeBatch'])->whereNumber('center');
    Route::post('centres/{center}/stage', [InspectionController::class, 'changeCentreStage'])->whereNumber('center');
    Route::post('/', [InspectionController::class, 'start']);
    Route::get('{inspection}', [InspectionController::class, 'show'])->whereNumber('inspection');
    Route::post('{inspection}/answers', [InspectionController::class, 'saveAnswer'])->whereNumber('inspection');
    Route::post('{inspection}/submit', [InspectionController::class, 'submit'])->whereNumber('inspection');
    Route::post('{inspection}/qa-verify', [InspectionController::class, 'qaVerify'])->whereNumber('inspection');
    Route::post('{inspection}/return', [InspectionController::class, 'returnInspection'])->whereNumber('inspection');
    Route::post('{inspection}/finalize', [InspectionController::class, 'finalize'])->whereNumber('inspection');
    Route::post('{inspection}/evidence', [InspectionController::class, 'evidence'])->whereNumber('inspection');
    Route::get('{inspection}/evidence/{evidence}', [InspectionController::class, 'downloadEvidence'])->whereNumber('inspection')->whereNumber('evidence');
    Route::delete('{inspection}/evidence/{evidence}', [InspectionController::class, 'deleteEvidence'])->whereNumber('inspection')->whereNumber('evidence');
    Route::get('{inspection}/pdf', [InspectionController::class, 'pdf'])->whereNumber('inspection');
    Route::post('{inspection}/documents', [InspectionController::class, 'saveDocument'])->whereNumber('inspection');
    Route::post('{inspection}/documents/{verification}/upload', [InspectionController::class, 'uploadDocument'])->whereNumber('inspection')->whereNumber('verification');
    Route::get('{inspection}/documents/{verification}', [InspectionController::class, 'downloadDocument'])->whereNumber('inspection')->whereNumber('verification');
    Route::post('corrective-actions/{action}/rectify', [InspectionController::class, 'submitRectification'])->whereNumber('action');
    Route::post('corrective-actions/{action}/review', [InspectionController::class, 'reviewCorrectiveAction'])->whereNumber('action');
});
