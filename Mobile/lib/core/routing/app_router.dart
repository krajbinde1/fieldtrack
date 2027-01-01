import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import '../auth/user_role.dart';
import 'center_scope.dart';
import 'route_permissions.dart';
import '../../modules/admissions/screens/admission_hub_screen.dart';
import '../../modules/admissions/screens/admission_list_screen.dart';
import '../../modules/admissions/screens/admission_wizard_screen.dart';
import '../../modules/admissions/screens/employee_targets_screen.dart';
import '../../modules/admissions/screens/supervisor_admission_detail_screen.dart';
import '../../modules/admissions/screens/supervisor_admission_list_screen.dart';
import '../../modules/attendance/models/attendance.dart';
import '../../modules/attendance/screens/attendance_detail.dart';
import '../../modules/attendance/screens/attendance_history.dart';
import '../../modules/attendance/screens/attendance_home.dart';
import '../../modules/attendance/screens/punch_in_screen.dart';
import '../../modules/attendance/screens/punch_out_screen.dart';
import '../../modules/auth/providers/auth_controller.dart';
import '../../modules/auth/screens/change_password_screen.dart';
import '../../modules/auth/screens/login_screen.dart';
import '../../modules/profile/screens/account_deletion_screen.dart';
import '../../modules/auth/screens/splash_screen.dart';
import '../../modules/dashboard/screens/dashboard_module_group_screen.dart';
import '../../modules/dashboard/screens/role_dashboard_screen.dart';
import '../../modules/director/screens/center_financial_transactions_screen.dart';
import '../../modules/director/screens/center_income_screen.dart';
import '../../modules/director/screens/director_center_dashboard_screen.dart';
import '../../modules/director/screens/director_centers_screen.dart';
import '../../modules/director/screens/director_confirmed_admissions_screen.dart';
import '../../modules/director/screens/director_employees_screen.dart';
import '../../modules/director/screens/director_route_tracking_screen.dart';
import '../../modules/director/screens/director_today_attendance_screen.dart';
import '../../modules/expenses/screens/expense_dashboard_screen.dart';
import '../../modules/expenses/screens/expense_detail_screen.dart';
import '../../modules/expenses/screens/expense_financial_summary_screen.dart';
import '../../modules/expenses/screens/expense_form_screen.dart';
import '../../modules/expenses/screens/expense_queue_screen.dart';
import '../../modules/notifications/screens/notification_list_screen.dart';
import '../../modules/payroll/screens/payroll_advances_screen.dart';
import '../../modules/payroll/screens/payroll_approvals_screen.dart';
import '../../modules/payroll/screens/payroll_corrections_screen.dart';
import '../../modules/payroll/screens/payroll_generate_screen.dart';
import '../../modules/payroll/screens/payroll_history_screen.dart';
import '../../modules/payroll/screens/payroll_hub_screen.dart';
import '../../modules/payroll/screens/payroll_reports_screen.dart';
import '../../modules/payroll/screens/payroll_tracking_screen.dart';
import '../../modules/field_activities/screens/field_activity_detail_screen.dart';
import '../../modules/field_activities/screens/field_activity_form_screen.dart';
import '../../modules/field_activities/screens/field_activity_hub_screen.dart';
import '../../modules/field_activities/screens/field_activity_list_screen.dart';
import '../../modules/field_activities/screens/supervisor_field_activity_list_screen.dart';
import '../../modules/leaves/screens/leave_detail_screen.dart';
import '../../modules/leaves/screens/leave_form_screen.dart';
import '../../modules/leaves/screens/leave_hub_screen.dart';
import '../../modules/leaves/screens/leave_list_screen.dart';
import '../../modules/leaves/screens/leave_management_hub_screen.dart';
import '../../modules/leaves/screens/supervisor_leave_detail_screen.dart';
import '../../modules/leaves/screens/supervisor_leave_list_screen.dart';
import '../../modules/manager/screens/manager_admission_targets_screen.dart';
import '../../modules/manager/screens/manager_centers_screen.dart';
import '../../modules/manager/screens/manager_create_admission_target_screen.dart';
import '../../modules/manager/screens/manager_create_employee_screen.dart';
import '../../modules/manager/screens/manager_employees_screen.dart';
import '../../modules/manager/screens/manager_reports_screen.dart';
import '../../modules/manager/screens/manager_route_tracking_screen.dart';
import '../../modules/manager/screens/manager_team_attendance_screen.dart';
import '../../modules/profile/screens/profile_screen.dart';
import '../../modules/tasks/screens/assign_task_screen.dart';
import '../../modules/tasks/screens/center_wise_tasks_screen.dart';
import '../../modules/tasks/screens/task_details_screen.dart';
import '../../modules/tasks/screens/task_hub_screen.dart';
import '../../modules/tasks/screens/task_list_screen.dart';
import '../../modules/tasks/screens/team_wise_tasks_screen.dart';
import '../../modules/inspection/screens/inspection_conduct_screen.dart';
import '../../modules/inspection/screens/inspection_corrective_screen.dart';
import '../../modules/inspection/screens/inspection_history_screen.dart';
import '../../modules/inspection/screens/inspection_hub_screen.dart';
import '../../modules/inspection/screens/inspection_scorecard_screen.dart';
import '../../modules/student_batch/screens/batch_detail_screen.dart';
import '../../modules/student_batch/screens/student_batch_hub_screen.dart';
import '../../modules/student_batch/screens/student_batch_list_screen.dart';
import '../../modules/student_batch/screens/student_batch_records_screen.dart';
import '../../modules/student_batch/screens/student_profile_screen.dart';
import '../../modules/assets/screens/asset_domain_lab_screen.dart';
import '../../modules/assets/screens/asset_form_screen.dart';
import '../../modules/assets/screens/asset_hub_screen.dart';
import '../../modules/assets/screens/asset_masters_screen.dart';
import '../../modules/assets/screens/asset_records_screen.dart';
import '../../modules/assets/screens/asset_register_screen.dart';
import '../../modules/assets/screens/asset_reports_screen.dart';
import '../../modules/assets/screens/asset_scan_screen.dart';
import '../../modules/assets/screens/asset_verification_screen.dart';
import '../../modules/updates/screens/force_update_screen.dart';
import '../../modules/wallets/screens/add_funds_screen.dart';
import '../../modules/wallets/screens/fund_return_screen.dart';
import '../../modules/wallets/screens/fund_returns_screen.dart';
import '../../modules/wallets/screens/director_wallet_list_screen.dart';
import '../../modules/wallets/screens/wallet_list_screen.dart';
import '../../modules/wallets/screens/wallet_screen.dart';
import '../../modules/wallets/screens/wallet_transaction_screen.dart';
import '../../modules/budget/screens/center_budget_screen.dart';
import '../../modules/finance/screens/financial_reports_screen.dart';
import '../updates/app_update_controller.dart';

GoRouter createRouter(
  AuthController auth,
  AppUpdateController updates, {
  GlobalKey<NavigatorState>? navigatorKey,
}) =>
    GoRouter(
      navigatorKey: navigatorKey,
      initialLocation: '/dashboard',
      refreshListenable: Listenable.merge([auth, updates]),
      redirect: (_, state) {
        final location = state.matchedLocation;
        if (updates.shouldShowUpdate) {
          return location == '/update-required' ? null : '/update-required';
        }
        if (auth.initializing || updates.checking || auth.needsStartupRetry) {
          return location == '/splash' ? null : '/splash';
        }
        if (!auth.authenticated) return location == '/login' ? null : '/login';
        if (auth.mustChangePassword) {
          return location == '/change-password' ? null : '/change-password';
        }
        if (location == '/login' ||
            location == '/splash' ||
            location == '/update-required') {
          return '/dashboard';
        }

        final role = UserRole.fromValue(auth.session?.user.role);
        if (!RoutePermissions.canAccessPath(location, role)) {
          return '/dashboard';
        }
        return null;
      },
      routes: [
        GoRoute(
          path: '/splash',
          builder: (_, _) => SplashScreen(auth: auth, updates: updates),
        ),
        GoRoute(
          path: '/update-required',
          builder: (_, _) => ForceUpdateScreen(updates: updates),
        ),
        GoRoute(
          path: '/login',
          builder: (_, _) => LoginScreen(auth: auth),
        ),
        GoRoute(
          path: '/change-password',
          builder: (_, _) => ChangePasswordScreen(auth: auth),
        ),
        GoRoute(
          path: '/dashboard',
          builder: (_, _) => RoleDashboardScreen(auth: auth),
        ),
        GoRoute(
          path: dashboardModuleGroupPath,
          builder: (_, state) {
            final extra = state.extra;
            final args = extra is DashboardModuleGroupArgs
                ? extra
                : const DashboardModuleGroupArgs(title: 'Modules', links: []);
            return DashboardModuleGroupScreen(
              title: args.title,
              links: args.links,
            );
          },
        ),
        GoRoute(
          path: '/profile',
          builder: (_, _) => ProfileScreen(auth: auth),
          routes: [
            GoRoute(
              path: 'account-deletion',
              builder: (_, _) => AccountDeletionScreen(auth: auth),
            ),
          ],
        ),
        GoRoute(
          path: '/notifications',
          builder: (_, _) => const NotificationListScreen(),
        ),
        GoRoute(
          path: '/finance/expenses',
          builder: (_, _) => ExpenseQueueScreen(
            auth: auth,
            apiPrefix: '/finance/expenses',
            detailPrefix: '/finance/expenses',
            audience: ExpenseAudience.finance,
          ),
        ),
        GoRoute(
          path: '/finance/expenses/:id',
          builder: (_, state) => ExpenseDetailScreen(
            auth: auth,
            claimId: int.parse(state.pathParameters['id']!),
            apiPrefix: '/finance/expenses',
            canDecide: false,
            canPay: auth.userRole.isFinanceTeam,
            openPayment: state.uri.queryParameters['pay'] == '1',
          ),
        ),
        GoRoute(
          path: '/center-budget',
          builder: (_, state) => CenterBudgetScreen(
            auth: auth,
            centerId: int.tryParse(state.uri.queryParameters['center_id'] ?? ''),
            creditId: int.tryParse(state.uri.queryParameters['credit_id'] ?? ''),
            returnId: int.tryParse(state.uri.queryParameters['return_id'] ?? ''),
          ),
        ),
        GoRoute(
          path: '/finance/interest',
          builder: (_, _) => CenterBudgetScreen(auth: auth),
        ),
        GoRoute(
          path: '/director/interest',
          builder: (_, _) => CenterBudgetScreen(auth: auth),
        ),
        GoRoute(
          path: '/financial-reports',
          builder: (_, state) {
            final qp = state.uri.queryParameters;
            return FinancialReportsScreen(
              auth: auth,
              centerId: int.tryParse(qp['center_id'] ?? ''),
              creditId: int.tryParse(qp['credit_id'] ?? ''),
              returnId: int.tryParse(qp['return_id'] ?? ''),
              tab: qp['tab'] ?? 'overview',
              period: qp['period'],
              from: qp['from'],
              to: qp['to'],
              fromList: qp['from_list'] == '1',
            );
          },
          routes: [
            GoRoute(
              path: 'center/:centerId',
              builder: (_, state) {
                final qp = state.uri.queryParameters;
                return FinancialReportsScreen(
                  auth: auth,
                  centerId: int.tryParse(state.pathParameters['centerId'] ?? ''),
                  creditId: int.tryParse(qp['credit_id'] ?? ''),
                  returnId: int.tryParse(qp['return_id'] ?? ''),
                  tab: qp['tab'] ?? 'overview',
                  period: qp['period'],
                  from: qp['from'],
                  to: qp['to'],
                  fromList: true,
                );
              },
            ),
          ],
        ),
        GoRoute(
          path: '/expense-financial-summary',
          builder: (_, state) {
            final qp = state.uri.queryParameters;
            return ExpenseFinancialSummaryScreen(
              auth: auth,
              centerId: int.tryParse(qp['center_id'] ?? ''),
              schemeId: int.tryParse(qp['scheme_id'] ?? ''),
              from: qp['from'],
              to: qp['to'],
              asOf: qp['as_of'],
            );
          },
        ),
        GoRoute(
          path: '/finance/wallets',
          builder: (_, _) => WalletListScreen(auth: auth),
        ),
        GoRoute(
          path: '/finance/wallets/:centerId/transactions/:transactionId',
          builder: (_, state) => WalletTransactionScreen(
            auth: auth,
            centerId: int.parse(state.pathParameters['centerId']!),
            transactionId: int.parse(state.pathParameters['transactionId']!),
          ),
        ),
        GoRoute(
          path: '/finance/wallets/:centerId',
          builder: (_, state) => WalletScreen(
            auth: auth,
            centerId: int.parse(state.pathParameters['centerId']!),
          ),
        ),
        GoRoute(
          path: '/expenses',
          builder: (_, state) => ExpenseDashboardScreen(
            auth: auth,
            centerId: int.tryParse(state.uri.queryParameters['center_id'] ?? ''),
          ),
        ),
        GoRoute(
          path: '/expenses/new',
          builder: (_, state) => ExpenseFormScreen(
            centerId: int.tryParse(state.uri.queryParameters['center_id'] ?? ''),
            centerManager: auth.userRole.isCenterManager,
          ),
        ),
        GoRoute(
          path: '/expenses/:id/edit',
          builder: (_, state) => ExpenseFormScreen(
            claimId: int.parse(state.pathParameters['id']!),
            centerManager: auth.userRole.isCenterManager,
          ),
        ),
        GoRoute(
          path: '/expenses/:id',
          builder: (_, state) => ExpenseDetailScreen(
            auth: auth,
            claimId: int.parse(state.pathParameters['id']!),
          ),
        ),
        GoRoute(
          path: '/attendance',
          builder: (_, _) => const AttendanceHome(),
        ),
        GoRoute(
          path: '/attendance/punch-in',
          builder: (_, _) => const PunchInScreen(),
        ),
        GoRoute(
          path: '/attendance/punch-out',
          builder: (_, _) => const PunchOutScreen(),
        ),
        GoRoute(
          path: '/attendance/history',
          builder: (_, _) => const AttendanceHistory(),
        ),
        GoRoute(
          path: '/attendance/detail',
          builder: (_, state) => AttendanceDetail(
            attendance: state.extra as Attendance,
          ),
        ),
        GoRoute(
          path: '/admissions',
          builder: (_, _) => const AdmissionHubScreen(),
        ),
        GoRoute(
          path: '/admissions/new',
          builder: (_, _) => const AdmissionWizardScreen(),
        ),
        GoRoute(
          path: '/admissions/list',
          builder: (_, state) => AdmissionListScreen(
            initialStatus: state.uri.queryParameters['status'] ?? '',
          ),
        ),
        GoRoute(
          path: '/admissions/drafts',
          builder: (_, _) => const AdmissionListScreen(initialStatus: 'draft'),
        ),
        GoRoute(
          path: '/admissions/submitted',
          builder: (_, _) =>
              const AdmissionListScreen(initialStatus: 'submitted'),
        ),
        GoRoute(
          path: '/admissions/targets',
          builder: (_, _) => const EmployeeTargetsScreen(),
        ),
        GoRoute(
          path: '/admissions/:id',
          builder: (_, state) => AdmissionWizardScreen(
            admissionId: int.parse(state.pathParameters['id']!),
          ),
        ),
        GoRoute(
          path: '/leaves',
          builder: (_, _) => const LeaveHubScreen(),
        ),
        GoRoute(
          path: '/leaves/apply',
          builder: (_, _) => const LeaveFormScreen(),
        ),
        GoRoute(
          path: '/leaves/mine',
          builder: (_, _) => const LeaveListScreen(),
        ),
        GoRoute(
          path: '/leaves/:id/edit',
          builder: (_, state) => LeaveFormScreen(
            leaveId: int.parse(state.pathParameters['id']!),
          ),
        ),
        GoRoute(
          path: '/leaves/:id',
          builder: (_, state) => LeaveDetailScreen(
            leaveId: int.parse(state.pathParameters['id']!),
          ),
        ),
        GoRoute(
          path: '/field-activities',
          builder: (_, _) => const FieldActivityHubScreen(),
        ),
        GoRoute(
          path: '/field-activities/new',
          builder: (_, _) => const FieldActivityFormScreen(),
        ),
        GoRoute(
          path: '/field-activities/mine',
          builder: (_, _) => const FieldActivityListScreen(),
        ),
        GoRoute(
          path: '/field-activities/:id',
          builder: (_, state) => FieldActivityDetailScreen(
            activityId: int.parse(state.pathParameters['id']!),
          ),
        ),
        GoRoute(
          path: '/manager/team-attendance',
          builder: (_, state) => ManagerTeamAttendanceScreen(
            auth: auth,
            statusFilter: state.uri.queryParameters['status'],
            centerId: parseCenterId(state.uri.queryParameters['center_id']),
          ),
        ),
        GoRoute(
          path: '/manager/team-attendance/:id',
          builder: (_, state) => ManagerTeamAttendanceDetailScreen(
            auth: auth,
            attendanceId: int.parse(state.pathParameters['id']!),
          ),
        ),
        GoRoute(
          path: '/manager/route-tracking',
          builder: (_, state) => ManagerRouteTrackingScreen(
            auth: auth,
            centerId: parseCenterId(state.uri.queryParameters['center_id']),
            filter: state.uri.queryParameters['filter'] ??
                (state.uri.queryParameters['active'] == '1' ? 'active' : 'today'),
          ),
        ),
        GoRoute(
          path: '/manager/route-tracking/:id',
          builder: (_, state) => ManagerRouteMapScreen(
            auth: auth,
            attendanceId: int.parse(state.pathParameters['id']!),
          ),
        ),
        GoRoute(
          path: '/manager/employees/create',
          builder: (_, _) => ManagerCreateEmployeeScreen(auth: auth),
        ),
        GoRoute(
          path: '/manager/employees',
          builder: (_, state) => ManagerEmployeesScreen(
            auth: auth,
            centerId: parseCenterId(state.uri.queryParameters['center_id']),
          ),
        ),
        GoRoute(
          path: '/manager/centers',
          builder: (_, _) => ManagerCentersScreen(auth: auth),
        ),
        GoRoute(
          path: '/manager/admissions',
          builder: (_, state) => SupervisorAdmissionListScreen(
            auth: auth,
            apiPrefix: 'manager',
            initialStatus: state.uri.queryParameters['status'] ?? 'submitted',
            centerId: parseCenterId(state.uri.queryParameters['center_id']),
          ),
        ),
        GoRoute(
          path: '/manager/admissions/:id',
          builder: (_, state) => SupervisorAdmissionDetailScreen(
            auth: auth,
            apiPrefix: 'manager',
            admissionId: int.parse(state.pathParameters['id']!),
          ),
        ),
        GoRoute(
          path: '/manager/admission-targets/create',
          builder: (_, _) => ManagerCreateAdmissionTargetScreen(auth: auth),
        ),
        GoRoute(
          path: '/manager/admission-targets',
          builder: (_, state) => ManagerAdmissionTargetsScreen(
            auth: auth,
            centerId: parseCenterId(state.uri.queryParameters['center_id']),
          ),
        ),
        GoRoute(
          path: '/manager/reports',
          builder: (_, state) => ManagerReportsScreen(
            auth: auth,
            centerId: parseCenterId(state.uri.queryParameters['center_id']),
          ),
        ),
        GoRoute(
          path: '/manager/wallet/return',
          builder: (_, state) {
            final centerId = parseCenterId(state.uri.queryParameters['center_id']);
            if (centerId == null) return WalletListScreen(auth: auth);
            return FundReturnScreen(auth: auth, centerId: centerId);
          },
        ),
        GoRoute(
          path: '/manager/wallet/transactions/:transactionId',
          builder: (_, state) => WalletTransactionScreen(
            auth: auth,
            centerId: parseCenterId(state.uri.queryParameters['center_id']) ?? 0,
            transactionId: int.parse(state.pathParameters['transactionId']!),
          ),
        ),
        GoRoute(
          path: '/manager/wallet',
          builder: (_, state) {
            final centerId = parseCenterId(state.uri.queryParameters['center_id']);
            if (centerId == null) return WalletListScreen(auth: auth);
            return WalletScreen(
              auth: auth,
              centerId: centerId,
              download: state.uri.queryParameters['download'],
            );
          },
        ),
        GoRoute(
          path: '/manager/expenses',
          builder: (_, state) => ExpenseQueueScreen(
            auth: auth,
            apiPrefix: '/manager/expenses',
            detailPrefix: '/manager/expenses',
            showMine: true,
            audience: ExpenseAudience.team,
            centerId: int.tryParse(state.uri.queryParameters['center_id'] ?? ''),
          ),
        ),
        GoRoute(
          path: '/manager/expenses/:id',
          builder: (_, state) => ExpenseDetailScreen(
            auth: auth,
            claimId: int.parse(state.pathParameters['id']!),
            apiPrefix: '/manager/expenses',
            canDecide: true,
          ),
        ),
        GoRoute(
          path: '/manager/leaves',
          builder: (_, state) => SupervisorLeaveListScreen(
            auth: auth,
            apiPrefix: 'manager',
            statusFilter: state.uri.queryParameters['status'],
            centerId: parseCenterId(state.uri.queryParameters['center_id']),
          ),
        ),
        GoRoute(
          path: '/manager/leaves/:id',
          builder: (_, state) => SupervisorLeaveDetailScreen(
            auth: auth,
            apiPrefix: 'manager',
            leaveId: int.parse(state.pathParameters['id']!),
          ),
        ),
        GoRoute(
          path: '/manager/field-activities',
          builder: (_, state) => SupervisorFieldActivityListScreen(
            auth: auth,
            apiPrefix: 'manager',
            initialPeriod: state.uri.queryParameters['period'] ?? 'today',
            centerId: parseCenterId(state.uri.queryParameters['center_id']),
          ),
        ),
        GoRoute(
          path: '/manager/field-activities/:id',
          builder: (_, state) => FieldActivityDetailScreen(
            activityId: int.parse(state.pathParameters['id']!),
            apiPrefix: 'manager',
          ),
        ),
        GoRoute(
          path: '/director/team-attendance',
          builder: (_, state) => DirectorTodayAttendanceScreen(
            auth: auth,
            centerId: parseCenterId(state.uri.queryParameters['center_id']),
          ),
        ),
        GoRoute(
          path: '/director/team-attendance/:id',
          builder: (_, state) => ManagerTeamAttendanceDetailScreen(
            auth: auth,
            attendanceId: int.parse(state.pathParameters['id']!),
            apiPrefix: 'director',
          ),
        ),
        GoRoute(
          path: '/director/route-tracking',
          builder: (_, state) => DirectorRouteTrackingScreen(
            auth: auth,
            title: 'Employee Routes',
            centerId: parseCenterId(state.uri.queryParameters['center_id']),
            filter: state.uri.queryParameters['filter'] ??
                (state.uri.queryParameters['active'] == '1' ? 'active' : 'today'),
          ),
        ),
        GoRoute(
          path: '/director/route-tracking/:id',
          builder: (_, state) => DirectorRouteMapScreen(
            auth: auth,
            attendanceId: int.parse(state.pathParameters['id']!),
          ),
        ),
        GoRoute(
          path: '/director/admissions',
          builder: (_, state) {
            final centerId = parseCenterId(state.uri.queryParameters['center_id']);
            final extra = state.extra;
            final extraMap = extra is Map ? Map<String, dynamic>.from(extra) : null;
            if (centerId != null) {
              return DirectorConfirmedAdmissionsListScreen(
                auth: auth,
                centerId: centerId,
                centerName: extraMap?['center_name']?.toString(),
                schemeId: int.tryParse('${extraMap?['scheme_id'] ?? ''}'),
              );
            }
            return DirectorConfirmedAdmissionsSummaryScreen(auth: auth);
          },
        ),
        GoRoute(
          path: '/director/admissions/:id',
          builder: (_, state) => SupervisorAdmissionDetailScreen(
            auth: auth,
            apiPrefix: 'director',
            admissionId: int.parse(state.pathParameters['id']!),
          ),
        ),
        GoRoute(
          path: '/director/wallets/add-funds',
          builder: (_, state) => AddFundsScreen(
            auth: auth,
            centerId: parseCenterId(state.uri.queryParameters['center_id']),
          ),
        ),
        GoRoute(
          path: '/director/wallets/returns',
          builder: (_, _) => FundReturnsScreen(auth: auth),
        ),
        GoRoute(
          path: '/director/wallets/:centerId/transactions/:transactionId',
          builder: (_, state) => WalletTransactionScreen(
            auth: auth,
            centerId: int.parse(state.pathParameters['centerId']!),
            transactionId: int.parse(state.pathParameters['transactionId']!),
          ),
        ),
        GoRoute(
          path: '/director/wallets/:centerId',
          builder: (_, state) {
            if (auth.userRole.isDirector) {
              return DirectorWalletListScreen(auth: auth);
            }
            return WalletScreen(
              auth: auth,
              centerId: int.parse(state.pathParameters['centerId']!),
            );
          },
        ),
        GoRoute(
          path: '/director/wallets',
          builder: (_, _) {
            if (auth.userRole.isDirector) {
              return DirectorWalletListScreen(auth: auth);
            }
            return WalletListScreen(auth: auth);
          },
        ),
        GoRoute(
          path: '/director/expenses',
          builder: (_, state) => ExpenseQueueScreen(
            auth: auth,
            apiPrefix: '/director/expenses',
            detailPrefix: '/director/expenses',
            audience: auth.userRole.isAdmin
                ? ExpenseAudience.admin
                : auth.userRole.isDirector
                    ? ExpenseAudience.director
                    : ExpenseAudience.coordinator,
          ),
        ),
        GoRoute(
          path: '/director/expenses/:id',
          builder: (_, state) => ExpenseDetailScreen(
            auth: auth,
            claimId: int.parse(state.pathParameters['id']!),
            apiPrefix: '/director/expenses',
            canDecide: true,
            canPay: auth.userRole.isAdmin,
            openPayment: state.uri.queryParameters['pay'] == '1',
          ),
        ),
        GoRoute(
          path: '/leave-management',
          builder: (_, _) => LeaveManagementHubScreen(auth: auth),
        ),
        GoRoute(
          path: '/director/leaves',
          builder: (_, state) => SupervisorLeaveListScreen(
            auth: auth,
            apiPrefix: 'director',
            title: 'Leave Management',
            statusFilter: state.uri.queryParameters['status'],
          ),
        ),
        GoRoute(
          path: '/director/leaves/:id',
          builder: (_, state) => SupervisorLeaveDetailScreen(
            auth: auth,
            apiPrefix: 'director',
            leaveId: int.parse(state.pathParameters['id']!),
          ),
        ),
        GoRoute(
          path: '/director/field-activities',
          builder: (_, state) => SupervisorFieldActivityListScreen(
            auth: auth,
            apiPrefix: 'director',
            centerId: parseCenterId(state.uri.queryParameters['center_id']),
            initialPeriod: state.uri.queryParameters['period'] ?? 'today',
          ),
        ),
        GoRoute(
          path: '/director/field-activities/:id',
          builder: (_, state) => FieldActivityDetailScreen(
            activityId: int.parse(state.pathParameters['id']!),
            apiPrefix: 'director',
          ),
        ),
        GoRoute(
          path: '/director/centers',
          builder: (_, _) => DirectorCentersScreen(auth: auth),
        ),
        GoRoute(
          path: '/director/centers/:id',
          builder: (_, state) {
            final extra = state.extra;
            return DirectorCenterDashboardScreen(
              auth: auth,
              centerId: int.parse(state.pathParameters['id']!),
              initialCenter: extra is Map
                  ? Map<String, dynamic>.from(extra)
                  : null,
            );
          },
          routes: [
            GoRoute(
              path: 'financial/:type',
              builder: (_, state) {
                final qp = state.uri.queryParameters;
                final extra = state.extra;
                return CenterFinancialTransactionsScreen(
                  auth: auth,
                  centerId: int.parse(state.pathParameters['id']!),
                  type: state.pathParameters['type'] ?? 'income',
                  period: qp['period'] ?? 'financial_year',
                  from: qp['from'],
                  to: qp['to'],
                  title: extra is String ? extra : null,
                );
              },
            ),
            GoRoute(
              path: 'incomes',
              builder: (_, state) => CenterIncomeScreen(
                auth: auth,
                centerId: int.parse(state.pathParameters['id']!),
              ),
            ),
          ],
        ),
        GoRoute(
          path: '/project-manager/route-tracking',
          builder: (_, state) => ManagerRouteTrackingScreen(
            auth: auth,
            prefix: 'project-manager',
            centerId: parseCenterId(state.uri.queryParameters['center_id']),
            filter: state.uri.queryParameters['filter'] ??
                (state.uri.queryParameters['active'] == '1' ? 'active' : 'today'),
          ),
        ),
        GoRoute(
          path: '/project-manager/route-tracking/:id',
          builder: (_, state) => ManagerRouteMapScreen(
            auth: auth,
            attendanceId: int.parse(state.pathParameters['id']!),
            prefix: 'project-manager',
          ),
        ),
        GoRoute(
          path: '/project-manager/centers',
          builder: (_, _) => DirectorCentersScreen(
            auth: auth,
            apiPrefix: 'project-manager',
            centerDashboardPath: '/project-manager/centers',
          ),
        ),
        GoRoute(
          path: '/project-manager/centers/:id',
          builder: (_, state) {
            final extra = state.extra;
            return DirectorCenterDashboardScreen(
              auth: auth,
              centerId: int.parse(state.pathParameters['id']!),
              initialCenter: extra is Map
                  ? Map<String, dynamic>.from(extra)
                  : null,
              apiPrefix: 'project-manager',
            );
          },
        ),
        GoRoute(
          path: '/project-manager/leaves',
          builder: (_, state) => SupervisorLeaveListScreen(
            auth: auth,
            apiPrefix: 'project-manager',
            title: 'Leave Management',
            statusFilter: state.uri.queryParameters['status'],
          ),
        ),
        GoRoute(
          path: '/project-manager/leaves/:id',
          builder: (_, state) => SupervisorLeaveDetailScreen(
            auth: auth,
            apiPrefix: 'project-manager',
            leaveId: int.parse(state.pathParameters['id']!),
          ),
        ),
        GoRoute(
          path: '/project-manager/expenses',
          builder: (_, _) => ExpenseQueueScreen(
            auth: auth,
            apiPrefix: '/project-manager/expenses',
            detailPrefix: '/project-manager/expenses',
            audience: ExpenseAudience.director,
          ),
        ),
        GoRoute(
          path: '/project-manager/expenses/:id',
          builder: (_, state) => ExpenseDetailScreen(
            auth: auth,
            claimId: int.parse(state.pathParameters['id']!),
            apiPrefix: '/project-manager/expenses',
            canDecide: false,
          ),
        ),
        GoRoute(
          path: '/director/employees',
          builder: (_, state) => DirectorEmployeesScreen(
            auth: auth,
            centerId: parseCenterId(state.uri.queryParameters['center_id']),
          ),
        ),
        GoRoute(
          path: '/director/admission-targets',
          builder: (_, state) => ManagerAdmissionTargetsScreen(
            auth: auth,
            apiPrefix: 'director',
            centerId: parseCenterId(state.uri.queryParameters['center_id']),
          ),
        ),
        GoRoute(
          path: '/payroll',
          builder: (_, _) => const PayrollHubScreen(),
        ),
        GoRoute(
          path: '/payroll/slips',
          builder: (_, _) => const PayrollSlipsScreen(),
        ),
        GoRoute(
          path: '/payroll/advance-request',
          builder: (_, _) => const PayrollAdvancesScreen(startWithRequest: true),
        ),
        GoRoute(
          path: '/payroll/advances',
          builder: (_, _) => const PayrollAdvancesScreen(),
        ),
        GoRoute(
          path: '/payroll/corrections',
          builder: (_, _) => const PayrollCorrectionsScreen(),
        ),
        GoRoute(
          path: '/payroll/generate',
          builder: (_, _) => const PayrollGenerateScreen(),
        ),
        GoRoute(
          path: '/payroll/approvals',
          builder: (_, _) => const PayrollApprovalsScreen(),
        ),
        GoRoute(
          path: '/payroll/runs/:id',
          builder: (_, state) => PayrollRunDetailScreen(
            runId: int.tryParse(state.pathParameters['id'] ?? '') ?? 0,
          ),
        ),
        GoRoute(
          path: '/payroll/tracking',
          builder: (_, _) => const PayrollTrackingScreen(),
        ),
        GoRoute(
          path: '/payroll/history',
          builder: (_, _) => const PayrollHistoryScreen(),
        ),
        GoRoute(
          path: '/payroll/reports',
          builder: (_, _) => const PayrollReportsScreen(),
        ),
        // Full & Final Settlement is web-only now; keep old notification links working.
        GoRoute(
          path: '/payroll/settlements',
          redirect: (_, _) => '/payroll',
        ),
        GoRoute(
          path: '/tasks/assign',
          builder: (_, _) => const AssignTaskScreen(),
        ),
        GoRoute(
          path: '/tasks/assigned',
          builder: (_, state) => TaskListScreen(
            mine: false,
            title: 'Assigned Tasks',
            initialStatus: state.uri.queryParameters['status'] ?? 'all',
            initialAssignment: state.uri.queryParameters['assignment'] ?? 'all',
          ),
        ),
        GoRoute(
          path: '/tasks/mine',
          builder: (_, _) => const TaskListScreen(mine: true),
        ),
        GoRoute(
          path: '/tasks/team',
          builder: (_, state) => TaskListScreen(
            mine: false,
            initialStatus: state.uri.queryParameters['status'] ?? 'all',
            initialAssignment: state.uri.queryParameters['assignment'] ?? 'all',
          ),
        ),
        GoRoute(
          path: '/tasks/centers',
          builder: (_, _) => const CenterWiseTasksScreen(),
        ),
        GoRoute(
          path: '/tasks/centers/:id',
          builder: (_, state) => CenterWiseTasksScreen(
            centerId: int.tryParse(state.pathParameters['id'] ?? ''),
          ),
        ),
        GoRoute(
          path: '/tasks/people',
          builder: (_, _) => const TeamWiseTasksScreen(),
        ),
        GoRoute(
          path: '/tasks/people/:id',
          builder: (_, state) => TeamWiseTasksScreen(
            userId: int.tryParse(state.pathParameters['id'] ?? ''),
          ),
        ),
        GoRoute(
          path: '/tasks/:id',
          builder: (_, state) => TaskDetailsScreen(
            taskId: int.tryParse(state.pathParameters['id'] ?? '') ?? 0,
          ),
        ),
        GoRoute(
          path: '/tasks',
          builder: (_, _) => TaskHubScreen(auth: auth),
        ),
        GoRoute(
          path: '/student-batches',
          builder: (_, _) => StudentBatchHubScreen(auth: auth),
        ),
        GoRoute(
          path: '/student-batches/students',
          builder: (_, _) => StudentBatchListScreen(auth: auth, title: 'Students', endpoint: '/student-batches/students', kind: 'student'),
        ),
        GoRoute(
          path: '/student-batches/batches',
          builder: (_, _) => StudentBatchListScreen(auth: auth, title: 'Batches', endpoint: '/student-batches/batches', kind: 'batch'),
        ),
        GoRoute(
          path: '/student-batches/students/:id',
          builder: (_, state) => StudentProfileScreen(auth: auth, admissionId: int.tryParse(state.pathParameters['id'] ?? '') ?? 0),
        ),
        GoRoute(
          path: '/student-batches/batches/:id',
          builder: (_, state) => BatchDetailScreen(auth: auth, batchId: int.tryParse(state.pathParameters['id'] ?? '') ?? 0),
        ),
        GoRoute(
          path: '/student-batches/attendance',
          builder: (_, _) => StudentBatchRecordsScreen(auth: auth, title: 'Student Attendance', endpoint: '/student-batches/attendance', note: 'Student attendance is separate from employee attendance. Internally recorded attendance is labelled Internal. Official biometric systems are not replaced.'),
        ),
        GoRoute(
          path: '/student-batches/entitlements',
          builder: (_, _) => StudentBatchRecordsScreen(auth: auth, title: 'Student Entitlements', endpoint: '/student-batches/entitlements', note: 'Select Batch, Entitlement and Students, then confirm distribution. Tablet distribution uses Asset Allocation.'),
        ),
        GoRoute(
          path: '/student-batches/ojt',
          builder: (_, _) => StudentBatchRecordsScreen(auth: auth, title: 'On-the-Job Training', endpoint: '/student-batches/ojt', note: 'OJT records follow verified course conditions and the approved schedule.'),
        ),
        GoRoute(
          path: '/student-batches/assessment',
          builder: (_, _) => StudentBatchRecordsScreen(auth: auth, title: 'Assessment & Certification', endpoint: '/student-batches/assessments', note: 'Assessment and reassessment history is retained. Training completion does not automatically mark a student certified.'),
        ),
        GoRoute(
          path: '/student-batches/placement',
          builder: (_, _) => StudentBatchRecordsScreen(auth: auth, title: 'Placement & Retention', endpoint: '/student-batches/placements', note: 'Employment and retention history is maintained against verified project rules.'),
        ),
        GoRoute(
          path: '/student-batches/reports',
          builder: (_, _) => StudentBatchRecordsScreen(auth: auth, title: 'Student Reports', endpoint: '/student-batches/students', note: 'Centre-wise, batch-wise, attendance, entitlement, OJT, assessment, certification, placement, retention, dropout and pending document reports respect assigned-centre permissions.'),
        ),
        GoRoute(
          path: '/assets',
          builder: (_, _) => AssetHubScreen(auth: auth),
        ),
        GoRoute(
          path: '/assets/register',
          builder: (_, _) => AssetRegisterScreen(auth: auth),
        ),
        GoRoute(
          path: '/assets/register/create',
          builder: (_, state) => AssetFormScreen(auth: auth, initialKind: state.uri.queryParameters['kind']),
        ),
        GoRoute(
          path: '/assets/domain-lab',
          builder: (_, _) => AssetDomainLabScreen(auth: auth),
        ),
        GoRoute(
          path: '/assets/masters',
          builder: (_, _) => AssetMastersScreen(auth: auth),
        ),
        GoRoute(
          path: '/assets/allocation',
          builder: (_, _) => AssetRecordsScreen(auth: auth, title: 'Asset Allocation', endpoint: '/assets/allocations', note: 'Assets can be allocated to a student or employee. An individually tracked asset cannot have two active allocations.'),
        ),
        GoRoute(
          path: '/assets/transfer',
          builder: (_, _) => AssetRecordsScreen(auth: auth, title: 'Asset Transfer', endpoint: '/assets/transfers', note: 'Transfer workflow: request, approval, dispatch, in transit and destination receipt.'),
        ),
        GoRoute(
          path: '/assets/repair',
          builder: (_, _) => AssetRecordsScreen(auth: auth, title: 'Repair & Maintenance', endpoint: '/assets/repairs', note: 'Repair expenses use the existing Expenses approval workflow.'),
        ),
        GoRoute(
          path: '/assets/verification',
          builder: (_, _) => AssetVerificationScreen(auth: auth),
        ),
        GoRoute(
          path: '/assets/scan',
          builder: (_, state) => AssetScanScreen(auth: auth, initialToken: state.uri.queryParameters['token']),
        ),
        GoRoute(
          path: '/assets/reports',
          builder: (_, _) => AssetReportsScreen(auth: auth),
        ),
        GoRoute(
          path: '/inspections/pre-training',
          builder: (_, _) => const DashboardModuleGroupScreen(
            title: 'Pre-Training Readiness',
            links: preTrainingInspectionLinks,
          ),
        ),
        GoRoute(
          path: '/inspections',
          redirect: (_, state) => state.uri.queryParameters['type'] == 'pre_training' ? '/inspections/pre-training' : null,
          builder: (_, state) => InspectionHubScreen(
            auth: auth,
            inspectionType: state.uri.queryParameters['type'] ?? 'regular',
          ),
        ),
        GoRoute(
          path: '/inspections/history',
          builder: (_, state) => InspectionHistoryScreen(
            auth: auth,
            centerId: int.tryParse(state.uri.queryParameters['center_id'] ?? ''),
          ),
        ),
        GoRoute(
          path: '/inspections/corrective-actions',
          builder: (_, state) => InspectionCorrectiveScreen(
            auth: auth,
            centerId: int.tryParse(state.uri.queryParameters['center_id'] ?? ''),
          ),
        ),
        GoRoute(
          path: '/inspections/centres/:id',
          builder: (_, state) => InspectionCentreScreen(
            auth: auth,
            centerId: int.tryParse(state.pathParameters['id'] ?? '') ?? 0,
            inspectionType: state.uri.queryParameters['type'] ?? 'regular',
          ),
        ),
        GoRoute(
          path: '/inspections/:id/scorecard',
          builder: (_, state) => InspectionScorecardScreen(
            auth: auth,
            inspectionId: int.tryParse(state.pathParameters['id'] ?? '') ?? 0,
          ),
        ),
        GoRoute(
          path: '/inspections/:id',
          builder: (_, state) => InspectionConductScreen(
            auth: auth,
            inspectionId: int.tryParse(state.pathParameters['id'] ?? '') ?? 0,
          ),
        ),
        GoRoute(
          path: '/director/reports',
          builder: (_, state) => ManagerReportsScreen(
            auth: auth,
            pathPrefix: '/director',
            centerId: parseCenterId(state.uri.queryParameters['center_id']),
          ),
        ),
      ],
    );
