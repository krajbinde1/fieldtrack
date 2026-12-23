import 'package:fieldtrack/core/auth/user_role.dart';
import 'package:fieldtrack/core/design/app_theme.dart';
import 'package:fieldtrack/core/widgets/dashboard/dashboard_module_card.dart';
import 'package:fieldtrack/modules/director/screens/director_dashboard_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

const _data = {
  'employees': 12,
  'punched_in_today': 5,
  'active_centers': 3,
  'pending_leaves': 1,
  'pending_expenses': 2,
  'confirmed_admissions': 4,
};

Future<List<DashboardModuleCard>> _pump(WidgetTester tester, UserRole role, double width) async {
  await tester.binding.setSurfaceSize(Size(width, 1600));
  addTearDown(() => tester.binding.setSurfaceSize(null));
  await tester.pumpWidget(
    MaterialApp(
      theme: AppTheme.light(),
      home: Scaffold(
        body: DirectorDashboardView(
          name: 'Asha',
          role: role,
          data: _data,
          onOpen: (_) {},
        ),
      ),
    ),
  );
  await tester.pump();
  expect(tester.takeException(), isNull);
  return tester.widgetList<DashboardModuleCard>(find.byType(DashboardModuleCard)).toList();
}

void main() {
  testWidgets('coordinator dashboard shows every director module in the same order', (tester) async {
    final director = await _pump(tester, UserRole.director, 411);
    final directorTitles = [for (final card in director) card.data.title];
    final coordinator = await _pump(tester, UserRole.centerCoordinator, 411);
    final coordinatorTitles = [for (final card in coordinator) card.data.title];

    expect(directorTitles, isNotEmpty);
    expect(coordinatorTitles, directorTitles);
    expect(
      [for (final card in coordinator) card.metric],
      [for (final card in director) card.metric],
    );
    expect(find.text('Center Coordinator'), findsOneWidget);
  });

  testWidgets('dashboard cards stay in two columns on 360dp phones', (tester) async {
    for (final role in [UserRole.director, UserRole.centerCoordinator]) {
      final cards = await _pump(tester, role, 360);
      final finder = find.byType(DashboardModuleCard);
      final first = tester.getRect(finder.at(0));
      final second = tester.getRect(finder.at(1));
      expect(cards.length, greaterThan(2));
      expect(second.top, first.top, reason: '${role.value} second card should share the first row');
      expect(second.left, greaterThan(first.right));
    }
  });
}
