import 'package:fieldtrack/core/auth/user_role.dart';
import 'package:fieldtrack/core/routing/route_permissions.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  test('Center Budget routes follow role permissions', () {
    expect(RoutePermissions.canAccessPath('/center-budget', UserRole.centerManager), isTrue);
    expect(RoutePermissions.canAccessPath('/center-budget', UserRole.centerCoordinator), isTrue);
    expect(RoutePermissions.canAccessPath('/center-budget', UserRole.director), isTrue);
    expect(RoutePermissions.canAccessPath('/center-budget', UserRole.financeTeam), isTrue);
    expect(RoutePermissions.canAccessPath('/center-budget', UserRole.employee), isFalse);
  });

  test('Financial Reports routes are available to director and center manager', () {
    expect(RoutePermissions.canAccessPath('/financial-reports', UserRole.director), isTrue);
    expect(RoutePermissions.canAccessPath('/financial-reports', UserRole.centerManager), isTrue);
    expect(RoutePermissions.canAccessPath('/financial-reports', UserRole.employee), isFalse);
  });
}
