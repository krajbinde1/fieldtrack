import 'package:fieldtrack/core/auth/user_role.dart';
import 'package:fieldtrack/core/routing/route_permissions.dart';
import 'package:fieldtrack/modules/dashboard/screens/dashboard_module_group_screen.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  test('Center Manager can open the existing inspection routes', () {
    expect(RoutePermissions.canAccessPath('/inspections', UserRole.centerManager), isTrue);
    expect(RoutePermissions.canAccessPath('/inspections/pre-training', UserRole.centerManager), isTrue);
    expect(RoutePermissions.canAccessPath('/inspections', UserRole.employee), isTrue);
  });

  test('Center Inspection stays visible when the dashboard marks the module available', () {
    expect(inspectionModuleVisible(const {'inspection_module_visible': true}), isTrue);
    expect(inspectionModuleVisible(const {}), isTrue);
    expect(inspectionModuleVisible(const {'inspection_module_visible': false}), isFalse);
  });

  test('Center Inspection group keeps the existing Pre-Training and Regular modules', () {
    expect(centerInspectionGroupLinks.map((link) => link.path), [
      '/inspections/pre-training',
      '/inspections?type=regular',
    ]);
  });
}
