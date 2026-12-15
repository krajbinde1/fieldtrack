import 'package:fieldtrack/modules/wallets/wallet_money.dart';
import 'package:fieldtrack/modules/wallets/widgets/center_wallet_card.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  test('formats wallet amounts in Indian currency without dropping paise', () {
    expect(formatInr('41000.00'), '₹41,000.00');
    expect(formatInr('100000.50'), '₹1,00,000.50');
    expect(formatInr('0'), '₹0.00');
    expect(formatInr('-5.5'), '-₹5.50');
  });

  testWidgets('center wallet card stays hidden unless wallet data is supplied', (tester) async {
    await tester.pumpWidget(
      MaterialApp(
        home: Scaffold(
          body: CenterWalletCard(
            wallet: const {
              'available_balance': '42000.00',
              'current_balance': '50000.00',
              'total_credit': '50000.00',
              'total_debit': '0.00',
              'pending_expenses': '8000.00',
              'center': {
                'center_id': 4,
                'center_name': 'Center A',
                'available_balance': '42000.00',
                'total_credit': '50000.00',
                'total_debit': '0.00',
                'pending_expenses': '8000.00',
                'last_fund_received_date': '2026-12-10',
              },
            },
            onOpen: (_) {},
          ),
        ),
      ),
    );

    expect(find.text('Center A'), findsOneWidget);
    expect(find.text('₹42,000.00'), findsWidgets);
    expect(find.text('View Wallet'), findsOneWidget);
    expect(find.text('Add Expense'), findsOneWidget);
    expect(tester.takeException(), isNull);
  });
}
