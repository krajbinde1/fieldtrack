import 'package:fieldtrack/modules/expenses/screens/expense_queue_screen.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  const expected = ['pending', 'approved', 'paid', 'rejected'];
  const labels = ['Pending', 'Approved by Me', 'Paid', 'Rejected'];

  for (final audience in [
    ExpenseAudience.coordinator,
    ExpenseAudience.director,
    ExpenseAudience.team,
  ]) {
    test('$audience uses Pending, Approved by Me, Paid, and Rejected', () {
      final tabs = expenseApprovalTabs(audience);
      expect(tabs.map((tab) => tab.key), expected);
      expect(tabs.map((tab) => tab.label), labels);
      expect(tabs.any((tab) => tab.key == 'pending_payment'), isFalse);
    });
  }

  test('finance and admin tab sets stay unchanged', () {
    expect(expenseApprovalTabs(ExpenseAudience.finance).map((tab) => tab.key), [
      'pending',
      'paid',
      'rejected',
      'history',
    ]);
    expect(expenseApprovalTabs(ExpenseAudience.admin).map((tab) => tab.label), [
      'Pending Payment',
      'Paid',
      'Rejected',
    ]);
  });
}
