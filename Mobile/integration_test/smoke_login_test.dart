import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:integration_test/integration_test.dart';

import 'package:fieldtrack/main.dart' as app;

/// Smoke test: app boots to the login screen. Extend with role logins when
/// `API_BASE_URL` points at an isolated backend with seeded accounts.
void main() {
  final binding = IntegrationTestWidgetsFlutterBinding.ensureInitialized();

  testWidgets('login screen loads', (WidgetTester tester) async {
    app.main();
    await tester.pumpAndSettle(const Duration(seconds: 15));

    expect(find.byType(TextField), findsWidgets);

    await binding.takeScreenshot('01-login-screen');
  });
}