import 'package:flutter/material.dart';
import '../../../core/auth/user_role.dart';
import '../../auth/providers/auth_controller.dart';
import 'employee_dashboard_screen.dart';
import 'supervisor_dashboard_screen.dart';
import '../../director/screens/director_dashboard_screen.dart';
import '../../project_manager/screens/project_manager_dashboard_screen.dart';
import '../../finance/screens/finance_dashboard_screen.dart';

class RoleDashboardScreen extends StatelessWidget {
  const RoleDashboardScreen({super.key, required this.auth});
  final AuthController auth;

  @override
  Widget build(BuildContext context) {
    return ListenableBuilder(
      listenable: auth,
      builder: (context, _) {
        return switch (auth.userRole) {
          UserRole.employee => EmployeeDashboardScreen(auth: auth),
          UserRole.centerManager || UserRole.qaTeam => SupervisorDashboardScreen(auth: auth),
          UserRole.projectHead => ProjectManagerDashboardScreen(auth: auth),
          UserRole.financeTeam => FinanceDashboardScreen(auth: auth),
          UserRole.centerCoordinator ||
          UserRole.director ||
          UserRole.admin =>
            DirectorDashboardScreen(auth: auth),
        };
      },
    );
  }
}
