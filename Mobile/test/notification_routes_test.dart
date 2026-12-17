import 'package:fieldtrack/core/push/notification_routes.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  test('allows existing mobile routes and rejects web admin urls', () {
    expect(NotificationRoutes.sanitize('/payroll/slips'), '/payroll/slips');
    expect(NotificationRoutes.sanitize('/manager/wallet?center_id=4'), '/manager/wallet?center_id=4');
    expect(NotificationRoutes.sanitize('/expenses/12'), '/expenses/12');
    expect(NotificationRoutes.sanitize('/tasks'), '/tasks');
    expect(NotificationRoutes.sanitize('/attendance'), '/attendance');
    expect(NotificationRoutes.sanitize('/leaves/3'), '/leaves/3');
    expect(NotificationRoutes.sanitize('/admissions/targets'), '/admissions/targets');
    expect(NotificationRoutes.sanitize('/payroll/corrections'), '/payroll/corrections');
    expect(NotificationRoutes.sanitize('/payroll/advances'), '/payroll/advances');
    expect(NotificationRoutes.sanitize('/payroll/settlements'), '/payroll/settlements');
    expect(NotificationRoutes.sanitize('/admin/expense-claims/4'), isNull);
    expect(NotificationRoutes.sanitize('https://example.test'), isNull);
    expect(NotificationRoutes.sanitize('/unknown'), isNull);
  });
}
