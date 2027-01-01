/// Mobile routes that a push notification is allowed to open.
class NotificationRoutes {
  const NotificationRoutes._();

  static const allowedPrefixes = <String>[
    '/expenses',
    '/manager/expenses',
    '/director/expenses',
    '/finance/expenses',
    '/project-manager/expenses',
    '/manager/wallet',
    '/director/wallets',
    '/tasks',
    '/attendance',
    '/manager/team-attendance',
    '/director/team-attendance',
    '/manager/route-tracking',
    '/director/route-tracking',
    '/leaves',
    '/manager/leaves',
    '/director/leaves',
    '/admissions',
    '/manager/admissions',
    '/director/admissions',
    '/payroll',
    '/notifications',
    '/center-budget',
    '/financial-reports',
  ];

  static String? sanitize(String? raw) {
    if (raw == null) return null;
    final route = raw.trim();
    if (!route.startsWith('/') || route.startsWith('//') || route.startsWith('/admin')) {
      return null;
    }
    final path = route.split('?').first;
    final allowed = allowedPrefixes.any(
      (prefix) => path == prefix || path.startsWith('$prefix/'),
    );
    if (!allowed) return null;
    return route;
  }
}
