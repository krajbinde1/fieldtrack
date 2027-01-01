<?php

use App\Http\Controllers\Api\CenterWalletController;
use App\Http\Controllers\Api\PayrollController;
use App\Http\Controllers\BrandAssetController;
use App\Http\Controllers\CenterBudgetReportController;
use App\Http\Controllers\CenterFinancialReportController;
use App\Http\Controllers\CenterFinancialReportsPdfController;
use App\Http\Controllers\CenterIncomeDocumentController;
use App\Http\Controllers\EmployeeRouteLiveController;
use App\Http\Controllers\ExpenseFinancialReportController;
use App\Http\Controllers\ExpenseReceiptController;
use App\Http\Controllers\InspectionReportController;
use App\Http\Controllers\LatestApkController;
use App\Http\Controllers\PayrollMonitorController;
use App\Http\Controllers\PayrollReportController;
use App\Http\Controllers\PrivacyController;
use App\Http\Controllers\PublicStorageController;
use App\Models\User;
use App\Services\AdminCenterContext;
use Filament\Http\Middleware\Authenticate as FilamentAuthenticate;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return redirect('/admin');
});

Route::get('/privacy', [PrivacyController::class, 'show'])->name('privacy.show');
Route::get('/privacy/account-deletion', [PrivacyController::class, 'deletionForm'])->name('privacy.deletion');
Route::post('/privacy/account-deletion', [PrivacyController::class, 'storeDeletion'])
    ->middleware('throttle:10,1')
    ->name('privacy.deletion.store');

Route::post('/admin/clear-center', function () {
    $user = auth()->user();
    abort_unless(
        $user instanceof User && app(AdminCenterContext::class)->participatesInCenterSelection($user),
        403,
    );
    app(AdminCenterContext::class)->forget();

    return redirect('/admin/centers');
})->middleware('auth')->name('admin.clear-center');

Route::get('/storage/{path}', PublicStorageController::class)
    ->where('path', '.*')
    ->name('public-storage');

Route::get('/apk/skillnexus-latest.apk', LatestApkController::class)
    ->name('apk.latest');
Route::get('/apk/paramfieldtrack-latest.apk', LatestApkController::class)
    ->name('apk.legacy');

Route::get('/brand/skillnexus-logo-sidebar.png', [BrandAssetController::class, 'sidebarLogo'])
    ->name('brand.sidebar-logo');
Route::get('/brand/skillnexus-mark-sidebar.png', [BrandAssetController::class, 'sidebarMark'])
    ->name('brand.sidebar-mark');

Route::middleware('auth')->group(function () {
    Route::get('/admin/employee-routes/tracking/overview', [EmployeeRouteLiveController::class, 'overview'])
        ->name('employee-routes.tracking.overview');
    Route::get('/admin/employee-routes/tracking/{attendance}', [EmployeeRouteLiveController::class, 'show'])
        ->whereNumber('attendance')
        ->name('employee-routes.tracking.show');
});

Route::middleware(FilamentAuthenticate::class)->group(function () {
    Route::get('/admin/expense-claims/{expenseClaim}/items/{item}/receipt', [ExpenseReceiptController::class, 'preview'])
        ->whereNumber('expenseClaim')
        ->whereNumber('item')
        ->name('admin.expense-receipts.preview');
    Route::get('/admin/center-wallets/{center}/ledger.pdf', [CenterWalletController::class, 'ledgerPdf'])
        ->whereNumber('center')
        ->name('admin.wallet-ledger.pdf');
    Route::get('/admin/center-wallets/{center}/ledger.xlsx', [CenterWalletController::class, 'ledgerExcel'])
        ->whereNumber('center')
        ->name('admin.wallet-ledger.xlsx');
    Route::get('/admin/center-wallets/{center}/ledger/print', [CenterWalletController::class, 'printLedger'])
        ->whereNumber('center')
        ->name('admin.wallet-ledger.print');
    Route::get('/admin/center-wallets/attachments/{kind}/{id}', [CenterWalletController::class, 'attachment'])
        ->whereNumber('id')
        ->name('admin.wallet-attachment');
    Route::get('/admin/payroll/runs/{run}/sheet.pdf', [PayrollController::class, 'sheetPdf'])->whereNumber('run')->name('admin.payroll.sheet.pdf');
    Route::get('/admin/payroll/runs/{run}/sheet.xlsx', [PayrollController::class, 'sheetExcel'])->whereNumber('run')->name('admin.payroll.sheet.xlsx');
    Route::get('/admin/payroll/runs/{run}/bank.xlsx', [PayrollController::class, 'bankExcel'])->whereNumber('run')->name('admin.payroll.bank.xlsx');
    Route::get('/admin/payroll/slips/{line}/pdf', [PayrollController::class, 'slipPdf'])->whereNumber('line')->name('admin.payroll.slip.pdf');
    Route::get('/admin/payroll/slips/{line}', [PayrollMonitorController::class, 'slipView'])->whereNumber('line')->name('admin.payroll.slip.view');
    Route::get('/admin/payroll/ledger.pdf', [PayrollMonitorController::class, 'ledgerPdf'])->name('admin.payroll.ledger.pdf');
    Route::get('/admin/payroll/ledger.xlsx', [PayrollMonitorController::class, 'ledgerExcel'])->name('admin.payroll.ledger.xlsx');
    Route::get('/admin/payroll/reports/export.pdf', [PayrollReportController::class, 'pdf'])->name('admin.payroll.report.pdf');
    Route::get('/admin/payroll/reports/export.xlsx', [PayrollReportController::class, 'excel'])->name('admin.payroll.report.xlsx');
    Route::get('/admin/expense-financial-reports/export.pdf', [ExpenseFinancialReportController::class, 'pdf'])->name('admin.expense-financial.report.pdf');
    Route::get('/admin/expense-financial-reports/export.xlsx', [ExpenseFinancialReportController::class, 'excel'])->name('admin.expense-financial.report.xlsx');
    Route::get('/admin/center-financial-overview/export.pdf', [CenterFinancialReportController::class, 'pdf'])->name('admin.center-financial.report.pdf');
    Route::get('/admin/center-financial-overview/export.xlsx', [CenterFinancialReportController::class, 'excel'])->name('admin.center-financial.report.xlsx');
    Route::get('/admin/center-budget/reports/export.pdf', [CenterBudgetReportController::class, 'pdf'])->name('admin.center-budget.report.pdf');
    Route::get('/admin/center-budget/reports/export.xlsx', [CenterBudgetReportController::class, 'excel'])->name('admin.center-budget.report.xlsx');
    Route::get('/admin/center-budget/ledger/export.pdf', [CenterBudgetReportController::class, 'ledgerPdf'])->name('admin.center-budget.ledger.pdf');
    Route::get('/admin/center-budget/ledger/export.xlsx', [CenterBudgetReportController::class, 'ledgerExcel'])->name('admin.center-budget.ledger.xlsx');
    Route::get('/admin/center-budget/interest/export.pdf', [CenterBudgetReportController::class, 'interestPdf'])->name('admin.center-budget.interest.pdf');
    Route::get('/admin/financial-reports/export.pdf', [CenterFinancialReportsPdfController::class, 'pdf'])->name('admin.financial-reports.pdf');
    Route::get('/admin/financial-reports/export.xlsx', [CenterFinancialReportsPdfController::class, 'excel'])->name('admin.financial-reports.xlsx');
    Route::get('/admin/payroll/settings/{setting}/logo', [PayrollReportController::class, 'logo'])->whereNumber('setting')->name('admin.payroll.logo');
    Route::get('/admin/expense-claims/{expenseClaim}/items/{item}/receipt/download', [ExpenseReceiptController::class, 'download'])
        ->whereNumber('expenseClaim')
        ->whereNumber('item')
        ->name('admin.expense-receipts.download');
    Route::get('/admin/expense-claims/{expenseClaim}/items/{item}/attachments/{attachment}', [ExpenseReceiptController::class, 'previewAttachment'])
        ->whereNumber('expenseClaim')
        ->whereNumber('item')
        ->whereNumber('attachment')
        ->name('admin.expense-attachments.preview');
    Route::get('/admin/expense-claims/{expenseClaim}/items/{item}/attachments/{attachment}/download', [ExpenseReceiptController::class, 'downloadAttachment'])
        ->whereNumber('expenseClaim')
        ->whereNumber('item')
        ->whereNumber('attachment')
        ->name('admin.expense-attachments.download');
    Route::get('/admin/center-incomes/{income}/documents/{document}', [CenterIncomeDocumentController::class, 'preview'])
        ->whereNumber('income')
        ->where('document', '[0-9a-fA-F-]{36}')
        ->name('admin.center-income-documents.preview');
    Route::get('/admin/center-incomes/{income}/documents/{document}/download', [CenterIncomeDocumentController::class, 'download'])
        ->whereNumber('income')
        ->where('document', '[0-9a-fA-F-]{36}')
        ->name('admin.center-income-documents.download');
    Route::get('/admin/centre-inspection/{inspection}/pdf', [InspectionReportController::class, 'pdf'])
        ->whereNumber('inspection')
        ->name('admin.inspection.pdf');
    Route::get('/admin/centre-inspection/start/{center}', [\App\Http\Controllers\InspectionAdminController::class, 'startForm'])
        ->whereNumber('center')
        ->name('admin.inspection.start');
    Route::post('/admin/centre-inspection/start/{center}', [\App\Http\Controllers\InspectionAdminController::class, 'start'])
        ->whereNumber('center')
        ->name('admin.inspection.start.store');
    Route::get('/admin/centre-inspection/scorecard/{inspection}', [\App\Http\Controllers\InspectionAdminController::class, 'scorecard'])
        ->whereNumber('inspection')
        ->name('admin.inspection.scorecard');
    Route::get('/admin/centre-inspection/conduct/{inspection}', [\App\Http\Controllers\InspectionAdminController::class, 'conduct'])
        ->whereNumber('inspection')
        ->name('admin.inspection.conduct');
    Route::post('/admin/centre-inspection/conduct/{inspection}/answers', [\App\Http\Controllers\InspectionAdminController::class, 'saveAnswer'])
        ->whereNumber('inspection')
        ->name('admin.inspection.answer');
    Route::post('/admin/centre-inspection/conduct/{inspection}/section', [\App\Http\Controllers\InspectionAdminController::class, 'saveSection'])
        ->whereNumber('inspection')
        ->name('admin.inspection.section');
    Route::post('/admin/centre-inspection/conduct/{inspection}/evidence', [\App\Http\Controllers\InspectionAdminController::class, 'storeEvidence'])
        ->whereNumber('inspection')
        ->name('admin.inspection.evidence.store');
    Route::post('/admin/centre-inspection/conduct/{inspection}/evidence/{evidence}/delete', [\App\Http\Controllers\InspectionAdminController::class, 'deleteEvidence'])
        ->whereNumber('inspection')
        ->whereNumber('evidence')
        ->name('admin.inspection.evidence.delete');
    Route::get('/admin/centre-inspection/{inspection}/evidence/{evidence}', [\App\Http\Controllers\InspectionAdminController::class, 'downloadEvidence'])
        ->whereNumber('inspection')
        ->whereNumber('evidence')
        ->name('admin.inspection.evidence.download');
    Route::post('/admin/centre-inspection/conduct/{inspection}/submit', [\App\Http\Controllers\InspectionAdminController::class, 'submit'])
        ->whereNumber('inspection')
        ->name('admin.inspection.submit');
    Route::post('/admin/centre-inspection/{inspection}/qa-verify', [\App\Http\Controllers\InspectionAdminController::class, 'qaVerify'])
        ->whereNumber('inspection')
        ->name('admin.inspection.qa-verify');
    Route::post('/admin/centre-inspection/{inspection}/return', [\App\Http\Controllers\InspectionAdminController::class, 'returnForCorrection'])
        ->whereNumber('inspection')
        ->name('admin.inspection.return');
    Route::post('/admin/centre-inspection/{inspection}/finalize', [\App\Http\Controllers\InspectionAdminController::class, 'finalize'])
        ->whereNumber('inspection')
        ->name('admin.inspection.finalize');
    Route::post('/admin/centre-inspection/conduct/{inspection}/documents', [\App\Http\Controllers\InspectionAdminController::class, 'saveDocument'])
        ->whereNumber('inspection')
        ->name('admin.inspection.document');
    Route::post('/admin/centre-inspection/conduct/{inspection}/documents/{verification}/upload', [\App\Http\Controllers\InspectionAdminController::class, 'uploadDocument'])
        ->whereNumber('inspection')
        ->whereNumber('verification')
        ->name('admin.inspection.document.upload');
    Route::get('/admin/centre-inspection/{inspection}/documents/{verification}', [\App\Http\Controllers\InspectionAdminController::class, 'downloadDocument'])
        ->whereNumber('inspection')
        ->whereNumber('verification')
        ->name('admin.inspection.document.download');
    Route::post('/admin/centre-inspection/corrective-actions/{action}/rectify', [\App\Http\Controllers\InspectionAdminController::class, 'rectify'])
        ->whereNumber('action')
        ->name('admin.inspection.rectify');
    Route::post('/admin/centre-inspection/corrective-actions/{action}/review', [\App\Http\Controllers\InspectionAdminController::class, 'review'])
        ->whereNumber('action')
        ->name('admin.inspection.review');
});
