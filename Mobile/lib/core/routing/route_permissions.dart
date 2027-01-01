import '../../modules/dashboard/screens/dashboard_module_group_screen.dart';
import '../auth/user_role.dart';

class RoutePermissions {
  const RoutePermissions._();

  static bool canAccessPath(String path, UserRole role) {
    if (path.startsWith('/profile') ||
        path.startsWith('/change-password') ||
        path.startsWith('/account-deletion')) {
      return true;
    }

    if (path == '/dashboard' ||
        path == '/splash' ||
        path == '/login' ||
        path == '/update-required') {
      return true;
    }

    if (path == dashboardModuleGroupPath) {
      return role.isDirector ||
          role.isAdmin ||
          role.isCenterCoordinator ||
          role.isCenterManager ||
          role.isQaTeam ||
          role.isProjectHead ||
          role.isEmployee ||
          role.isFinanceTeam;
    }

    if (path.startsWith('/attendance')) {
      return role.canAccessOwnAttendance();
    }

    if (path.startsWith('/expenses')) {
      return role.isEmployee || role.isCenterManager;
    }

    if (path.startsWith('/notifications')) {
      return true;
    }

    if (path.startsWith('/payroll')) {
      return role.isEmployee ||
          role.isCenterManager ||
          role.isCenterCoordinator ||
          role.isProjectHead ||
          role.isDirector ||
          role.isAdmin;
    }

    if (path.startsWith('/admissions') || path.startsWith('/leaves')) {
      return role.isEmployee;
    }

    if (path.startsWith('/field-activities')) {
      return role.isEmployee;
    }

    if (path.startsWith('/manager')) {
      return role.isCenterManager;
    }

    if (path.startsWith('/project-manager')) {
      return role.canAccessProjectManagerRoutes();
    }

    if (path == '/leave-management' || path.startsWith('/leave-management/')) {
      return role.isDirector ||
          role.isAdmin ||
          role.isCenterCoordinator ||
          role.isProjectHead ||
          role.isCenterManager;
    }

    if (path.startsWith('/director')) {
      return role.canAccessDirectorRoutes();
    }

    if (path.startsWith('/center-budget')) {
      return role.isCenterManager ||
          role.isCenterCoordinator ||
          role.isDirector ||
          role.isAdmin ||
          role.isFinanceTeam;
    }

    if (path.startsWith('/finance')) {
      return role.isFinanceTeam;
    }

    if (path.startsWith('/financial-reports') || path.startsWith('/expense-financial-summary')) {
      return role.isAdmin ||
          role.isDirector ||
          role.isCenterCoordinator ||
          role.isFinanceTeam ||
          role.isCenterManager;
    }

    if (path == '/assets/register/create') {
      return role.isCenterManager;
    }

    if (path == '/assets' || path.startsWith('/assets/')) {
      return role.isAdmin ||
          role.isDirector ||
          role.isProjectHead ||
          role.isCenterCoordinator ||
          role.isCenterManager ||
          role.isEmployee ||
          role.isFinanceTeam ||
          role.isQaTeam;
    }

    if (role.isFinanceTeam) {
      return false;
    }

    if (path == '/student-batches' || path.startsWith('/student-batches/')) {
      return role.isAdmin ||
          role.isDirector ||
          role.isProjectHead ||
          role.isCenterCoordinator ||
          role.isCenterManager ||
          role.isEmployee;
    }

    if (path == '/assets' || path.startsWith('/assets/')) {
      return role.isAdmin ||
          role.isDirector ||
          role.isProjectHead ||
          role.isCenterCoordinator ||
          role.isCenterManager ||
          role.isEmployee ||
          role.isFinanceTeam ||
          role.isQaTeam;
    }

    if (path == '/inspections' || path.startsWith('/inspections/')) {
      return role.isAdmin ||
          role.isDirector ||
          role.isProjectHead ||
          role.isCenterCoordinator ||
          role.isCenterManager ||
          role.isQaTeam ||
          role.isEmployee;
    }

    if (path == '/tasks' || path.startsWith('/tasks/')) {
      final assigning = path.startsWith('/tasks/assign');
      final monitoring = path.startsWith('/tasks/centers') ||
          path.startsWith('/tasks/people') ||
          path.startsWith('/tasks/dashboard');
      if (assigning) {
        return role.isDirector ||
            role.isProjectHead ||
            role.isCenterCoordinator ||
            role.isCenterManager;
      }
      if (monitoring) {
        return role.isAdmin ||
            role.isDirector ||
            role.isProjectHead ||
            role.isCenterCoordinator ||
            role.isCenterManager;
      }
      return role.isEmployee ||
          role.isCenterManager ||
          role.isCenterCoordinator ||
          role.isProjectHead ||
          role.isDirector ||
          role.isAdmin;
    }

    return true;
  }
}
