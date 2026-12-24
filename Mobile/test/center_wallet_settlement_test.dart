import 'package:fieldtrack/core/design/app_theme.dart';
import 'package:fieldtrack/modules/expenses/api/expense_api.dart';
import 'package:fieldtrack/modules/expenses/screens/expense_detail_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  test('wallet claims use the settle action and reimbursements use pay', () {
    final wallet = ExpenseRecord({
      'payment_type': 'wallet',
      'settlement_action': 'settle',
      'payment_status': 'unpaid',
      'status': 'approved',
    });
    final reimbursement = ExpenseRecord({
      'payment_type': 'reimbursement',
      'settlement_action': 'pay',
      'payment_status': 'unpaid',
      'status': 'approved',
    });

    expect(wallet.settlesFromWallet, isTrue);
    expect(reimbursement.settlesFromWallet, isFalse);
  });

  testWidgets('finance wallet settlement shows Mark as Settled', (tester) async {
    await tester.binding.setSurfaceSize(const Size(390, 1200));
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
              'payment_type_label': 'Center Wallet / Petty Cash',
              'settlement_action': 'settle',
              'total_amount': '250.00',
              'employee_name': 'Asha',
              'employee_designation': 'Mobilizer',
              'center_name': 'Center A',
              'can_pay': true,
              'wallet': {
                'current_balance': '2000.00',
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
            onPaymentMode: (_) {},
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
    expect(find.text('After settlement'), findsOneWidget);
    final settle = find.text('Mark as Settled');
    await tester.scrollUntilVisible(settle, 400, scrollable: find.byType(Scrollable).first);
    expect(settle, findsOneWidget);
    expect(find.text('Mark as Paid'), findsNothing);
  });

  testWidgets('finance vendor payment shows Mark as Paid', (tester) async {
    await tester.binding.setSurfaceSize(const Size(390, 1200));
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
              'payment_type_label': 'Vendor Payment',
              'settlement_action': 'pay',
              'total_amount': '180.00',
              'employee_name': 'Center Manager',
              'center_name': 'Center A',
              'vendor_name': 'Unify Vendor',
              'can_pay': true,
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
            onPaymentMode: (_) {},
            onOpenReceipt: (_) {},
            onApprove: () {},
            onReject: () {},
            onPay: () {},
          ),
        ),
      ),
    );
    await tester.pump();

    expect(find.text('Payment type'), findsOneWidget);
    expect(find.text('Vendor Payment'), findsOneWidget);
    final pay = find.text('Mark as Paid');
    await tester.scrollUntilVisible(pay, 400, scrollable: find.byType(Scrollable).first);
    expect(pay, findsOneWidget);
    expect(find.text('Mark as Settled'), findsNothing);
  });
}
