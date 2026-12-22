import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:fieldtrack/core/design/app_colors.dart';
import 'package:fieldtrack/core/widgets/dashboard/dashboard_module_card.dart';

void main() {
  Future<void> pumpCard(
    WidgetTester tester, {
    required double width,
    String? metric,
    String subtitle = 'View balances',
  }) async {
    await tester.binding.setSurfaceSize(Size(width, 800));
    addTearDown(() => tester.binding.setSurfaceSize(null));

    await tester.pumpWidget(
      MaterialApp(
        home: MediaQuery(
          data: const MediaQueryData(size: Size(400, 800)),
          child: Center(
            child: SizedBox(
              width: width,
              height: 150,
              child: DashboardModuleCard(
                metric: metric,
                data: const DashboardModuleCardData(
                  icon: Icon(Icons.account_balance_wallet_outlined),
                  title: 'Center Wallets',
                  subtitle: 'View balances',
                  accent: AppColors.primary,
                  background: Color(0xFFE8F1FF),
                ),
                onTap: () {},
              ),
            ),
          ),
        ),
      ),
    );
    await tester.pumpAndSettle();
  }

  testWidgets('shows module title as primary label', (tester) async {
    await pumpCard(tester, width: 360);
    expect(find.text('Center Wallets'), findsOneWidget);
    expect(find.text('View balances'), findsOneWidget);
  });

  testWidgets('does not overflow at narrow widths', (tester) async {
    for (final width in [320.0, 360.0, 390.0, 412.0]) {
      await pumpCard(
        tester,
        width: width,
        metric: '128',
        subtitle: 'Payment approvals',
      );
      expect(tester.takeException(), isNull);
    }
  });

  testWidgets('respects larger accessibility text scaling', (tester) async {
    await tester.binding.setSurfaceSize(const Size(360, 900));
  addTearDown(() => tester.binding.setSurfaceSize(null));

    await tester.pumpWidget(
      MaterialApp(
        home: MediaQuery(
          data: const MediaQueryData(
            size: Size(360, 900),
            textScaler: TextScaler.linear(1.3),
          ),
          child: Center(
            child: SizedBox(
              width: 360,
              height: 220,
              child: DashboardModuleCard(
                metric: '12',
                data: const DashboardModuleCardData(
                  icon: Icon(Icons.receipt_long_rounded),
                  title: 'Expenses',
                  subtitle: 'Payment approvals',
                  accent: AppColors.warning,
                  background: Color(0xFFFFF7ED),
                ),
                onTap: () {},
              ),
            ),
          ),
        ),
      ),
    );
    await tester.pumpAndSettle();
    expect(tester.takeException(), isNull);
  });
}