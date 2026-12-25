import 'package:fieldtrack/core/auth/user_role.dart';
import 'package:fieldtrack/core/routing/route_permissions.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  test('asset modules stay available to authorised web and mobile roles', () {
    expect(RoutePermissions.canAccessPath('/assets', UserRole.centerManager), isTrue);
    expect(RoutePermissions.canAccessPath('/assets/register', UserRole.centerManager), isTrue);
    expect(RoutePermissions.canAccessPath('/assets/register/create', UserRole.centerManager), isTrue);
    expect(RoutePermissions.canAccessPath('/assets/register/create', UserRole.admin), isFalse);
    expect(RoutePermissions.canAccessPath('/assets/domain-lab', UserRole.centerCoordinator), isTrue);
    expect(RoutePermissions.canAccessPath('/assets/domain-lab', UserRole.financeTeam), isTrue);
    expect(RoutePermissions.canAccessPath('/assets/allocation', UserRole.director), isTrue);
    expect(RoutePermissions.canAccessPath('/assets/transfer', UserRole.centerCoordinator), isTrue);
    expect(RoutePermissions.canAccessPath('/assets/repair', UserRole.projectHead), isTrue);
    expect(RoutePermissions.canAccessPath('/assets/verification', UserRole.qaTeam), isTrue);
    expect(RoutePermissions.canAccessPath('/assets/reports', UserRole.financeTeam), isTrue);
    expect(RoutePermissions.canAccessPath('/assets', UserRole.employee), isTrue);
    expect(RoutePermissions.canAccessPath('/student-batches', UserRole.financeTeam), isFalse);
  });
}
