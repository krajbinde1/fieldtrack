import 'package:fieldtrack/core/design/app_theme.dart';
import 'package:fieldtrack/modules/expenses/api/expense_api.dart';
import 'package:fieldtrack/modules/expenses/screens/expense_detail_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  test('pending claims expose a complete payment action', () {
    final wallet = ExpenseRecord({
      'payment_type': 'wallet',
      'suggested_payment_type': 'wallet',
      'settlement_action': 'complete',
      'payment_status': 'unpaid',
      'status': 'approved',
    });
    final vendor = ExpenseRecord({
      'payment_type': 'vendor_payment',
      'suggested_payment_type': 'vendor_payment',
      'settlement_action': 'complete',
      'payment_status': 'unpaid',
      'status': 'approved',
    });

    expect(wallet.settlementAction, 'complete');
    expect(vendor.settlementAction, 'complete');
    expect(wallet.suggestedCompletionMethod(), 'wallet');
    expect(vendor.suggestedCompletionMethod(), 'vendor_payment');
  });

  testWidgets('finance payment screen offers both payment types', (tester) async {
    await tester.binding.setSurfaceSize(const Size(390, 1400));
    addTearDown(() => tester.binding.setSurfaceSize(null));
    final remarks = TextEditingController();
    final reference = TextEditingController();
    addTearDown(remarks.dispose);
    addTearDown(reference.dispose);

    await tester.pumpWidget(
      MaterialApp(
        theme: AppTheme.light(),
        home: Scaffold(
          body: ExpenseDetailView(
            claim: ExpenseRecord({
              'id': 9,
              'claim_number': 'EXP-WALLET-9',
              'status': 'approved',
              'status_label': 'Approved – Pending Payment',
              'payment_status': 'unpaid',
              'payment_type': 'wallet',
              'suggested_payment_type': 'wallet',
              'payment_type_label': 'Center Wallet / Petty Cash',
              'settlement_action': 'complete',
              'total_amount': '250.00',
              'employee_name': 'Asha',
              'employee_designation': 'Mobilizer',
              'center_name': 'Center A',
              'can_pay': true,
              'wallet': {
                'current_balance': '2000.00',
                'available_balance': '2000.00',
                'settlement_amount': '250.00',
                'balance_after_settlement': '1750.00',
                'expected_balance_after_approval': '1750.00',
              },
              'items': [
                {
                  'id': 1,
                  'expense_date': '2026-12-01',
                  'type_label': 'Office',
                  'amount': '250.00',
                  'description': 'Stationery',
                },
              ],
            }),
            canPay: true,
            remarks: remarks,
            reference: reference,
            paymentMode: 'upi',
            completionMethod: 'wallet',
            onPaymentMode: (_) {},
            onCompletionMethod: (_) {},
            onOpenReceipt: (_) {},
            onApprove: () {},
            onReject: () {},
            onPay: () {},
          ),
        ),
      ),
    );
    await tester.pump();

    expect(find.text('Designation'), findsOneWidget);
    expect(find.text('Mobilizer'), findsOneWidget);
    expect(find.text('Direct Payment to Vendor'), findsOneWidget);
    expect(find.text('Settle with Center Wallet'), findsOneWidget);
    final pay = find.widgetWithText(FilledButton, 'Complete Payment');
    await tester.scrollUntilVisible(pay, 400, scrollable: find.byType(Scrollable).first);
    expect(pay, findsOneWidget);
    expect(find.text('Mark as Settled'), findsNothing);
    expect(find.text('Mark as Paid'), findsNothing);
  });

  testWidgets('suggested vendor payment still offers wallet settlement', (tester) async {
    await tester.binding.setSurfaceSize(const Size(390, 1400));
    addTearDown(() => tester.binding.setSurfaceSize(null));
    final remarks = TextEditingController();
    final reference = TextEditingController();
    addTearDown(remarks.dispose);
    addTearDown(reference.dispose);

    await tester.pumpWidget(
      MaterialApp(
        theme: AppTheme.light(),
        home: Scaffold(
          body: ExpenseDetailView(
            claim: ExpenseRecord({
              'id': 10,
              'claim_number': 'EXP-VENDOR-10',
              'status': 'approved',
              'status_label': 'Approved – Pending Payment',
              'payment_status': 'unpaid',
              'payment_type': 'vendor_payment',
              'suggested_payment_type': 'vendor_payment',
              'payment_type_label': 'Vendor Payment',
              'settlement_action': 'complete',
              'total_amount': '180.00',
              'employee_name': 'Center Manager',
              'center_name': 'Center A',
              'vendor_name': 'Unify Vendor',
              'can_pay': true,
              'wallet': {
                'current_balance': '2000.00',
                'available_balance': '2000.00',
                'settlement_amount': '180.00',
                'balance_after_settlement': '1820.00',
              },
              'items': [
                {
                  'id': 1,
                  'expense_date': '2026-12-01',
                  'type_label': 'Office',
                  'amount': '180.00',
                  'description': 'Vendor unify expense',
                },
              ],
            }),
            canPay: true,
            remarks: remarks,
            reference: reference,
            paymentMode: 'upi',
            completionMethod: 'vendor_payment',
            onPaymentMode: (_) {},
            onCompletionMethod: (_) {},
            onOpenReceipt: (_) {},
            onApprove: () {},
            onReject: () {},
            onPay: () {},
          ),
        ),
      ),
    );
    await tester.pump();

    expect(find.text('Suggested payment method'), findsOneWidget);
    expect(find.text('Vendor Payment'), findsOneWidget);
    expect(find.text('Direct Payment to Vendor'), findsOneWidget);
    expect(find.text('Settle with Center Wallet'), findsOneWidget);
    final pay = find.widgetWithText(FilledButton, 'Complete Payment');
    await tester.scrollUntilVisible(pay, 400, scrollable: find.byType(Scrollable).first);
    expect(pay, findsOneWidget);
  });
}
