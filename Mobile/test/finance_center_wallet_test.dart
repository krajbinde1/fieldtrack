import 'package:fieldtrack/core/auth/user_role.dart';
import 'package:fieldtrack/core/routing/route_permissions.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  test('finance team can open the shared center wallet routes', () {
    const finance = UserRole.financeTeam;
    const admin = UserRole.admin;
    const manager = UserRole.centerManager;

    expect(RoutePermissions.canAccessPath('/finance/wallets', finance), isTrue);
    expect(RoutePermissions.canAccessPath('/finance/wallets/1', finance), isTrue);
    expect(RoutePermissions.canAccessPath('/finance/wallets/1/transactions/9', finance), isTrue);
    expect(RoutePermissions.canAccessPath('/director/wallets', finance), isFalse);
    expect(RoutePermissions.canAccessPath('/director/wallets/add-funds', finance), isFalse);
    expect(RoutePermissions.canAccessPath('/finance/wallets', admin), isFalse);
    expect(RoutePermissions.canAccessPath('/manager/wallet', manager), isTrue);
  });
}
