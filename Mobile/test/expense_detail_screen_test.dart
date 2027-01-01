import 'package:fieldtrack/core/design/app_theme.dart';
import 'package:fieldtrack/modules/expenses/api/expense_api.dart';
import 'package:fieldtrack/modules/expenses/screens/expense_detail_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();

  testWidgets('single-item expense details are not repeated', (tester) async {
    await tester.binding.setSurfaceSize(const Size(390, 844));
    addTearDown(() => tester.binding.setSurfaceSize(null));
    final remarks = TextEditingController();
    final reference = TextEditingController();
    addTearDown(remarks.dispose);
    addTearDown(reference.dispose);

    await tester.pumpWidget(_detailApp(_singleClaim(), remarks, reference));
    await tester.pumpAndSettle();

    expect(find.text('EXP-2026-0012'), findsOneWidget);
    expect(find.text('Travelling'), findsWidgets);
    expect(find.text('Field visit to the partner school'), findsOneWidget);
    expect(find.text('Expense items (1)'), findsNothing);
    expect(find.text('Item 1'), findsNothing);
    expect(find.text('Approve'), findsOneWidget);
    expect(find.text('Reject'), findsOneWidget);
    expect(tester.getSize(find.widgetWithText(FilledButton, 'Approve')).height, greaterThanOrEqualTo(48));
    expect(tester.takeException(), isNull);

    await expectLater(
      find.byType(Scaffold),
      matchesGoldenFile('goldens/expense_detail_before_approval.png'),
    );
  });

  testWidgets('multi-item expenses keep a summary and item cards', (tester) async {
    await tester.binding.setSurfaceSize(const Size(390, 844));
    addTearDown(() => tester.binding.setSurfaceSize(null));
    final remarks = TextEditingController();
    final reference = TextEditingController();
    addTearDown(remarks.dispose);
    addTearDown(reference.dispose);

    await tester.pumpWidget(_detailApp(_multiClaim(), remarks, reference));
    await tester.pumpAndSettle();

    expect(find.text('Expense items (2)'), findsOneWidget);
    expect(find.text('₹13,000.50'), findsOneWidget);
    expect(find.text('Food'), findsOneWidget);
    expect(find.text('Travel'), findsOneWidget);
    expect(find.text('Team lunch'), findsOneWidget);
    expect(find.text('Site visit'), findsOneWidget);
    expect(tester.takeException(), isNull);
  });

  testWidgets('director who already approved does not see actions', (tester) async {
    await tester.binding.setSurfaceSize(const Size(360, 740));
    addTearDown(() => tester.binding.setSurfaceSize(null));
    final remarks = TextEditingController();
    final reference = TextEditingController();
    addTearDown(remarks.dispose);
    addTearDown(reference.dispose);

    await tester.pumpWidget(_detailApp(_approvedByMeClaim(), remarks, reference, canDecide: true));
    await tester.pumpAndSettle();

    expect(find.text('Approve'), findsNothing);
    expect(find.text('Reject'), findsNothing);
    expect(find.text('Remarks'), findsNothing);
    expect(find.text('You have approved this expense.'), findsNothing);
    expect(find.text('Waiting for remaining Director approval.'), findsNothing);
    expect(find.text('Interest status'), findsNothing);
    expect(tester.takeException(), isNull);

    await expectLater(
      find.byType(Scaffold),
      matchesGoldenFile('goldens/expense_detail_after_director_approval.png'),
    );
  });

  testWidgets('remaining director still sees approval actions', (tester) async {
    await tester.binding.setSurfaceSize(const Size(412, 915));
    addTearDown(() => tester.binding.setSurfaceSize(null));
    final remarks = TextEditingController();
    final reference = TextEditingController();
    addTearDown(remarks.dispose);
    addTearDown(reference.dispose);

    await tester.pumpWidget(_detailApp(_pendingSecondDirectorClaim(), remarks, reference, canDecide: true));
    await tester.pumpAndSettle();

    expect(find.text('Approve'), findsOneWidget);
    expect(find.text('Reject'), findsOneWidget);
    expect(find.text('Remarks'), findsOneWidget);
    expect(find.text('You have approved this expense.'), findsNothing);
    expect(tester.takeException(), isNull);
  });

  testWidgets('paid expense details hide interest fields and keep payment details', (tester) async {
    await tester.binding.setSurfaceSize(const Size(390, 844));
    addTearDown(() => tester.binding.setSurfaceSize(null));
    final remarks = TextEditingController();
    final reference = TextEditingController();
    addTearDown(remarks.dispose);
    addTearDown(reference.dispose);

    await tester.pumpWidget(_detailApp(_paidInterestClaim(), remarks, reference));
    await tester.pumpAndSettle();

    expect(find.text('Interest and income adjustment'), findsNothing);
    expect(find.text('Interest Active'), findsNothing);
    expect(find.text('Interest status'), findsNothing);
    expect(find.text('Accrued interest'), findsNothing);
    expect(find.text('Payment Details'), findsOneWidget);
    expect(find.text('Vendor Payment'), findsWidgets);
    expect(tester.takeException(), isNull);
  });
}

Widget _detailApp(
  ExpenseRecord claim,
  TextEditingController remarks,
  TextEditingController reference, {
  bool canDecide = false,
}) {
  return MaterialApp(
    theme: AppTheme.light(),
    home: MediaQuery(
      data: const MediaQueryData(
        size: Size(390, 844),
        padding: EdgeInsets.only(bottom: 48),
        viewPadding: EdgeInsets.only(bottom: 48),
      ),
      child: Scaffold(
        body: ExpenseDetailView(
          claim: claim,
          canDecide: canDecide,
          canPay: false,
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
}

ExpenseRecord _paidInterestClaim() {
  return ExpenseRecord({
    'id': 44,
    'claim_number': 'EXP-2026-0044',
    'status': 'approved',
    'status_label': 'Paid',
    'payment_status': 'paid',
    'payment_status_label': 'Paid',
    'payment_type_label': 'Vendor Payment',
    'total_amount': '500000.00',
    'employee_name': 'Anita Deshmukh',
    'center_name': 'Pune Center',
    'items': [
      {
        'id': 8,
        'type_label': 'Office',
        'description': 'Centre equipment',
        'expense_date': '2026-01-01',
        'amount': '500000.00',
      },
    ],
    'interest': {
      'original_paid_amount': '500000.00',
      'actual_paid_date': '2026-01-01',
      'monthly_interest_rate': '2.00',
      'accrued_interest': '10333.33',
      'total_including_interest': '510333.33',
      'adjusted_principal': '0.00',
      'active_principal': '500000.00',
      'interest_status': 'interest_active',
      'interest_status_label': 'Interest Active',
      'payment_type_label': 'Direct Paid to Vendor',
    },
  });
}

ExpenseRecord _singleClaim() {
  return ExpenseRecord({
    'id': 12,
    'claim_number': 'EXP-2026-0012',
    'status': 'pending_director',
    'status_label': 'Pending at Director',
    'payment_status': 'unpaid',
    'total_amount': '12500.50',
    'employee_name': 'Anita Deshmukh',
    'employee_designation': 'Center Manager',
    'center_name': 'Pune Center',
    'pending_with': 'Director',
    'can_decide': true,
    'can_approve': true,
    'can_reject': true,
    'items': [
      {
        'id': 3,
        'type_label': 'Travelling',
        'description': 'Field visit to the partner school',
        'expense_date': '2026-12-14',
        'amount': '12500.50',
        'has_receipt': true,
      },
    ],
  });
}

ExpenseRecord _multiClaim() {
  return ExpenseRecord({
    'id': 13,
    'claim_number': 'EXP-2026-0013',
    'status': 'pending_director',
    'status_label': 'Pending at Director',
    'payment_status': 'unpaid',
    'total_amount': '13000.50',
    'employee_name': 'Anita Deshmukh',
    'employee_designation': 'Center Manager',
    'center_name': 'Pune Center',
    'can_decide': true,
    'can_approve': true,
    'can_reject': true,
    'items': [
      {
        'id': 4,
        'type_label': 'Food',
        'description': 'Team lunch',
        'expense_date': '2026-12-14',
        'amount': '500.00',
      },
      {
        'id': 5,
        'type_label': 'Travel',
        'description': 'Site visit',
        'expense_date': '2026-12-15',
        'amount': '12500.50',
      },
    ],
  });
}

ExpenseRecord _approvedByMeClaim() {
  return ExpenseRecord({
    ..._singleClaim().json,
    'status_label': 'Partially Approved – Pending Director',
    'director_approval_progress': '1/2',
    'can_decide': false,
    'can_approve': false,
    'can_reject': false,
    'already_approved': true,
    'remaining_required_approvals': 1,
    'individual_approval_status': 'approved',
  });
}

ExpenseRecord _pendingSecondDirectorClaim() {
  return ExpenseRecord({
    ..._singleClaim().json,
    'status_label': 'Partially Approved – Pending Director',
    'director_approval_progress': '1/2',
    'can_decide': true,
    'can_approve': true,
    'can_reject': true,
    'already_approved': false,
    'remaining_required_approvals': 1,
    'individual_approval_status': 'pending',
  });
}
