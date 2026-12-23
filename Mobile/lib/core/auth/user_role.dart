enum UserRole {
  employee('employee'),
  centerManager('center_manager'),
  qaTeam('qa_team'),
  centerCoordinator('center_coordinator'),
  projectHead('project_head'),
  director('director'),
  financeTeam('finance_team'),
  admin('admin');

  const UserRole(this.value);
  final String value;

  static UserRole fromValue(String? value) {
    return UserRole.values.firstWhere(
      (role) => role.value == value,
      orElse: () => UserRole.employee,
    );
  }

  String get label => switch (this) {
        UserRole.employee => 'Employee',
        UserRole.centerManager => 'Center Manager',
        UserRole.qaTeam => 'QA Team',
        UserRole.centerCoordinator => 'Center Coordinator',
        UserRole.projectHead => 'Project Manager',
        UserRole.director => 'Director',
        UserRole.financeTeam => 'Finance Team',
        UserRole.admin => 'Admin',
      };

  bool get isEmployee => this == UserRole.employee;
  bool get isCenterManager => this == UserRole.centerManager;
  bool get isQaTeam => this == UserRole.qaTeam;
  bool get isCenterCoordinator => this == UserRole.centerCoordinator;
  bool get isProjectHead => this == UserRole.projectHead;
  bool get isDirector => this == UserRole.director;
  bool get isFinanceTeam => this == UserRole.financeTeam;
  bool get isAdmin => this == UserRole.admin;
  bool get isManager => isCenterManager;
  bool get canInspect => isCenterManager || isQaTeam;

  bool canAccessEmployeeWorkflow() => isEmployee;
  bool canAccessOwnAttendance() => isEmployee || isCenterManager;
  bool canAccessManagerRoutes() => isCenterManager;
  bool canAccessDirectorRoutes() =>
      isAdmin || isDirector || isCenterCoordinator;

  bool canAccessProjectManagerRoutes() => isProjectHead;
}
