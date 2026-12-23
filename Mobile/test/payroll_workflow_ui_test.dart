import 'package:fieldtrack/core/auth/user_role.dart';
import 'package:fieldtrack/core/routing/route_permissions.dart';
import 'package:fieldtrack/modules/payroll/screens/payroll_hub_screen.dart';
import 'package:fieldtrack/modules/payroll/widgets/payroll_widgets.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  group('payroll modules', () {
    test('no role sees Full & Final Settlement on mobile', () {
      for (final role in UserRole.values) {
        final titles = payrollModulesFor(role).map((m) => m.title.toLowerCase());
        expect(titles.any((t) => t.contains('final') || t.contains('settlement')), isFalse, reason: role.name);
        expect(payrollModulesFor(role).any((m) => m.path.contains('settlements')), isFalse, reason: role.name);
      }
    });

    test('approver roles share the same payroll modules', () {
      const expected = ['Attendance Corrections', 'Salary Approvals', 'Salary Advances', 'Approval History', 'Payroll Reports'];
      for (final role in [UserRole.director, UserRole.projectHead, UserRole.centerCoordinator, UserRole.admin]) {
        expect(payrollModulesFor(role).map((m) => m.title).toList(), expected, reason: role.name);
      }
    });

    test('center manager gets submit-side modules and no approval module', () {
      final modules = payrollModulesFor(UserRole.centerManager);
      expect(modules.map((m) => m.title).toList(), ['Generate Salary', 'Attendance Correction', 'Salary Advance', 'Approval Tracking', 'Salary History', 'Payroll Reports']);
      expect(modules.any((m) => m.path == '/payroll/approvals'), isFalse);
    });

    test('project manager can open payroll routes', () {
      expect(RoutePermissions.canAccessPath('/payroll', UserRole.projectHead), isTrue);
      expect(RoutePermissions.canAccessPath('/payroll/approvals', UserRole.projectHead), isTrue);
    });
  });

  group('payroll widgets', () {
    Future<void> pump(WidgetTester tester, Widget child) {
      return tester.pumpWidget(MaterialApp(home: Scaffold(body: SingleChildScrollView(child: child))));
    }

    testWidgets('timeline shows approver, designation, rejection reason', (tester) async {
      await pump(
        tester,
        const PayrollTimeline(row: {
          'timeline': [
            {'label': 'Correction submitted', 'outcome': 'submitted', 'actor_name': 'CM', 'actor_role': 'Center Manager', 'at': '2026-12-01T10:00:00+05:30'},
            {'label': 'Correction rejected', 'outcome': 'rejected', 'actor_name': 'Asha', 'actor_role': 'Project Manager', 'reason': 'No field record', 'at': '2026-12-02T11:00:00+05:30'},
          ],
        }),
      );
      expect(find.text('Correction submitted'), findsOneWidget);
      expect(find.text('Asha · Project Manager'), findsOneWidget);
      expect(find.text('Reason: No field record'), findsOneWidget);
    });

    testWidgets('timeline shows pending authority and configuration errors', (tester) async {
      await pump(
        tester,
        const PayrollTimeline(row: {
          'timeline': [],
          'pending_with': {
            'label': 'Center Coordinator / Project Manager',
            'names': '',
            'configuration_error': 'No Center Coordinator or Project Manager is assigned to this center.',
          },
        }),
      );
      expect(find.text('Pending with Center Coordinator / Project Manager'), findsOneWidget);
      expect(find.text('No Center Coordinator or Project Manager is assigned to this center.'), findsOneWidget);
    });

    testWidgets('empty list shows a meaningful message instead of a blank screen', (tester) async {
      await tester.pumpWidget(MaterialApp(
        home: Scaffold(
          body: PayrollAsyncList(
            loading: false,
            error: null,
            rows: const [],
            emptyMessage: 'No salary advance requests have been submitted yet.',
            onRefresh: () async {},
            itemBuilder: (_, _) => const SizedBox(),
          ),
        ),
      ));
      expect(find.text('No salary advance requests have been submitted yet.'), findsOneWidget);
    });

    testWidgets('rejection requires a reason before it is sent', (tester) async {
      final decisions = <String>[];
      await pump(tester, PayrollDecisionBar(onDecide: (decision, reason) async => decisions.add('$decision:$reason')));
      await tester.tap(find.text('Reject'));
      await tester.pumpAndSettle();
      await tester.tap(find.text('Submit'));
      await tester.pumpAndSettle();
      expect(find.text('Enter a reason.'), findsOneWidget);
      await tester.enterText(find.byType(TextField), 'Wrong month');
      await tester.tap(find.text('Submit'));
      await tester.pumpAndSettle();
      expect(decisions, ['reject:Wrong month']);
    });
  });
}
