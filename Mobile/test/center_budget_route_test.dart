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
}
