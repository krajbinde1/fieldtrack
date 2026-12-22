import 'package:fieldtrack/core/push/expense_approval_alert_controller.dart';
import 'package:fieldtrack/modules/expenses/widgets/expense_approval_alert_overlay.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  testWidgets('shows approval alert details and action buttons', (tester) async {
    final controller = ExpenseApprovalAlertController.instance;
    controller.activeAlert = const ExpenseApprovalAlertData(
      notificationId: 1,
      dedupeKey: 'expense_pending_level_1:9:3',
      route: '/manager/expenses/9',
      claimNumber: 'EXP-0009',
      totalAmount: '1500.00',
      requestedBy: 'Emp A',
      employeeDesignation: 'Mobilizer',
      centerName: 'Center A',
      expenseCategory: 'Travel',
      paymentType: 'Reimbursement',
      submittedAt: '2026-12-22 10:00:00',
      approvalStage: 'Center Manager — waiting on CM',
    );
    controller.loading = false;

    await tester.pumpWidget(
      const MaterialApp(
        home: Scaffold(
          body: ExpenseApprovalAlertOverlay(),
        ),
      ),
    );
    await tester.pump();

    expect(find.text('New Expense Approval'), findsOneWidget);
    expect(find.text('EXP-0009'), findsOneWidget);
    expect(find.text('₹ 1500.00'), findsOneWidget);
    expect(find.text('Ignore'), findsOneWidget);
    expect(find.text('View Expense'), findsOneWidget);
    expect(find.text('Approve'), findsNothing);

    controller.activeAlert = null;
    controller.notifyListeners();
  });
}