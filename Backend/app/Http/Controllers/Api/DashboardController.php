<?php

namespace App\Http\Controllers\Api;

use App\Enums\AdmissionStatus;
use App\Enums\LeaveStatus;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\Attendance;
use App\Services\DirectorWorkforceService;
use App\Services\Expenses\ExpenseClaimService;
use App\Services\Wallets\WalletService;
use App\Services\OrganizationAccessService;
use App\Support\AttendanceCalendar;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __invoke(Request $request, OrganizationAccessService $access, DirectorWorkforceService $workforce): JsonResponse
    {
        $user = $request->user();
        $centerId = $access->requestedCenterId($request);
        $today = AttendanceCalendar::today()->toDateString();
        $employeeQuery = $access->employeeQuery($user)->where('status', true);
        if ($centerId !== null) {
            $employeeQuery->where('center_id', $centerId);
        }
        $employeeIds = (clone $employeeQuery)->pluck('id');
        $directorOrgDashboard = $user->isAdminOrDirector() && $centerId === null;
        $coordinatorDashboard = $user->isCenterCoordinator();
        $projectHeadDashboard = $user->isProjectHead();
        $workforceSummary = ($directorOrgDashboard || $coordinatorDashboard || $projectHeadDashboard)
            ? $workforce->summarize($user, ($coordinatorDashboard || $projectHeadDashboard) ? $centerId : null)
            : null;

        $punchedIn = $workforceSummary['punched_in_today'] ?? Attendance::query()
            ->whereIn('employee_id', $employeeIds)
            ->whereDate('attendance_date', $today)
            ->whereNotNull('punch_in_time')
            ->count();

        $activeRoutes = Attendance::query()
            ->whereIn('employee_id', $employeeIds)
            ->whereDate('attendance_date', $today)
            ->whereNotNull('punch_in_time')
            ->whereNull('punch_out_time')
            ->count();

        $punchedOut = Attendance::query()
            ->whereIn('employee_id', $employeeIds)
            ->whereDate('attendance_date', $today)
            ->whereNotNull('punch_out_time')
            ->count();

        $admissionCounts = $access->admissionStatusCounts($user, $centerId);
        $fieldActivityQuery = $access->fieldActivityQuery($user);
        if ($centerId !== null) {
            $fieldActivityQuery->where('center_id', $centerId);
        }
        $leaveQuery = $access->leaveQuery($user)->where('status', LeaveStatus::Pending->value);
        $targetQuery = $access->admissionTargetQuery($user)->whereNull('parent_id');
        $centerQuery = $access->centerQuery($user);
        if ($centerId !== null) {
            $leaveQuery->where('center_id', $centerId);
            $targetQuery->where('center_id', $centerId);
            $centerQuery->where('id', $centerId);
        }

        $centerPayload = null;
        if ($centerId !== null) {
            $center = $access->assertCanViewCenter($user, $centerId)
                ->loadMissing(['scheme:id,name', 'centerManagers:id,name']);
            $managerName = $center->centerManagers
                ->pluck('name')
                ->filter(fn ($name) => filled($name) && ! str_contains((string) $name, '@'))
                ->values()
                ->join(', ');
            $centerPayload = [
                'id' => $center->id,
                'name' => $center->name,
                'scheme_name' => $center->scheme?->name,
                'project_name' => $center->scheme?->name,
                'center_manager_name' => $managerName !== '' ? $managerName : null,
                'is_active' => (bool) $center->is_active,
            ];
        }

        return response()->json([
            'success' => true,
            'data' => [
                'role' => $user->role,
                'role_label' => $user->roleEnum()->label(),
                'schemes' => $access->schemeQuery($user)->count(),
                'projects' => $access->schemeQuery($user)->count(),
                'centers' => $centerQuery->count(),
                'active_centers' => (clone $centerQuery)->where('is_active', true)->count(),
                'employees' => $workforceSummary['total'] ?? $employeeIds->count(),
                'today' => $today,
                'punched_in_today' => $punchedIn,
                'punched_out_today' => $workforceSummary['punched_out_today'] ?? $punchedOut,
                'active_routes' => $activeRoutes,
                'not_punched_in_today' => $workforceSummary['not_punched_in_today']
                    ?? max(0, $employeeIds->count() - $punchedIn),
                'admissions' => $admissionCounts['submitted'],
                'admission_counts' => $admissionCounts,
                'confirmed_admissions' => $admissionCounts['confirmed'],
                'pending_leaves' => $leaveQuery->count(),
                'pending_expenses' => app(ExpenseClaimService::class)->pendingCountFor($user),
                'interest_summary' => ($user->isDirector() || $user->isAdmin() || $user->isCenterCoordinator())
                    ? app(\App\Services\Expenses\IncomeAdjustmentService::class)->dashboard($user, $centerId)
                    : null,
                'center_budget' => ($user->isCenterManager() || $user->isCenterCoordinator() || $user->isDirector() || $user->isAdmin() || $user->isFinanceTeam())
                    ? app(\App\Services\Budget\CenterBudgetService::class)->dashboard($user, $centerId)
                    : null,
                'expense_financial_summary' => ($user->isDirector() || $user->isAdmin() || $user->isCenterCoordinator() || $user->isFinanceTeam())
                    ? app(\App\Services\Expenses\ExpenseFinancialReportService::class)->summary($user, 'item_wise', array_filter([
                        'center_id' => $centerId,
                    ]))
                    : null,
                'my_pending_expenses' => $user->isCenterManager()
                    ? app(ExpenseClaimService::class)->ownPendingCount($user)
                    : 0,
                'field_activities_today' => (clone $fieldActivityQuery)
                    ->whereDate('activity_at', $today)
                    ->count(),
                'pending_project_head_leaves' => (clone $leaveQuery)->count(),
                'pending_tasks' => \App\Models\Task::query()
                    ->where('assignee_user_id', $user->id)
                    ->where('status', 'pending')
                    ->count(),
                'target_achievement' => $this->targetAchievementPercent($access, $user, $centerId),
                'admission_targets' => $targetQuery->count(),
                'center' => $centerPayload,
                'inspection_module_visible' => app(\App\Services\Inspection\InspectionAccessService::class)
                    ->hasEligibleCenters($user, $centerId),
            ] + ($user->isCenterManager() || $user->isProjectHead()
                ? []
                : ['wallet' => app(WalletService::class)->dashboard($user, $centerId)]),
        ]);
    }

    private function targetAchievementPercent(OrganizationAccessService $access, User $user, ?int $centerId): ?float
    {
        $targetQuery = $access->admissionTargetQuery($user)->whereNull('parent_id');
        if ($centerId !== null) {
            $targetQuery->where('center_id', $centerId);
        }
        $targetTotal = (int) $targetQuery->sum('target_count');
        if ($targetTotal <= 0) {
            return null;
        }

        $admissionQuery = $access->admissionQuery($user)
            ->where('status', AdmissionStatus::Confirmed->value);
        if ($centerId !== null) {
            $admissionQuery->where('center_id', $centerId);
        }

        $confirmed = (int) $admissionQuery->count();

        return round(min(100, ($confirmed / $targetTotal) * 100), 1);
    }
}
