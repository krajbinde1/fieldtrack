import 'package:fieldtrack/core/auth/user_role.dart';
import 'package:fieldtrack/core/design/app_theme.dart';
import 'package:fieldtrack/modules/director/screens/director_dashboard_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter/rendering.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  testWidgets('director expenses card says Payment Approval and keeps the count', (tester) async {
    await tester.binding.setSurfaceSize(const Size(360, 800));
    addTearDown(() => tester.binding.setSurfaceSize(null));

    await tester.pumpWidget(
      MaterialApp(
        theme: AppTheme.light(),
        home: Scaffold(
          body: DirectorDashboardView(
            name: 'Asha',
            role: UserRole.director,
            data: const {'pending_expenses': 12},
            onOpen: (_) {},
          ),
        ),
      ),
    );
    await tester.pump();

    expect(find.text('Expenses'), findsOneWidget);
    expect(find.text('Payment approvals'), findsOneWidget);
    expect(find.text('12'), findsOneWidget);
    expect(find.textContaining('Pending final'), findsNothing);
    final paragraph = tester.renderObject<RenderParagraph>(find.text('Payment approvals'));
    expect(paragraph.didExceedMaxLines, isFalse);
    expect(tester.takeException(), isNull);
  });
}
