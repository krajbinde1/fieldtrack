import 'package:fieldtrack/modules/expenses/api/expense_api.dart';
import 'package:fieldtrack/modules/expenses/screens/expense_dashboard_screen.dart';
import 'package:fieldtrack/modules/expenses/screens/expense_detail_screen.dart';
import 'package:fieldtrack/modules/expenses/widgets/expense_board.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:fieldtrack/core/design/app_theme.dart';

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();

  test('my expense tabs split pending, payment and paid claims', () {
    final pending = ExpenseRecord({
      'status': 'pending_center_manager',
      'payment_status': 'unpaid',
    });
    final awaitingPayment = ExpenseRecord({
      'status': 'approved',
      'payment_status': 'unpaid',
    });
    final paid = ExpenseRecord({
      'status': 'approved',
      'payment_status': 'paid',
    });

    expect(mineTabMatches('pending', pending), isTrue);
    expect(mineTabMatches('approved', awaitingPayment), isTrue);
    expect(mineTabMatches('pending_payment', awaitingPayment), isTrue);
    expect(mineTabMatches('paid', paid), isTrue);
    expect(mineTabMatches('pending', paid), isFalse);
    expect(mineTabMatches('rejected', pending), isFalse);
  });

  testWidgets('expense approval board renders the sales ERP layout', (tester) async {
    await tester.binding.setSurfaceSize(const Size(390, 844));
    addTearDown(() => tester.binding.setSurfaceSize(null));

    await tester.pumpWidget(_boardApp(Brightness.light));
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 50));

    expect(find.text('Expense Approval'), findsOneWidget);
    expect(find.text('Welcome, Krishna'), findsOneWidget);
    expect(find.text('Pending (1)'), findsOneWidget);
    expect(find.text('Approved by Me (1)'), findsOneWidget);
    expect(find.text('Pending Payment (1)'), findsOneWidget);
    expect(find.text('Total Requests'), findsOneWidget);
    expect(find.textContaining('₹'), findsWidgets);
    expect(find.text('Review & Approve'), findsOneWidget);
    expect(find.text('EXP-2026-0012'), findsOneWidget);
    expect(tester.takeException(), isNull);

    await expectLater(
      find.byType(Scaffold),
      matchesGoldenFile('goldens/expense_approval_light.png'),
    );

    await tester.enterText(find.byType(TextField), 'Nashik');
    await tester.pump();
    expect(find.text('No expenses in this list.'), findsOneWidget);
    expect(tester.takeException(), isNull);
  });

  testWidgets('expense board fits a narrow phone', (tester) async {
    await tester.binding.setSurfaceSize(const Size(320, 700));
    addTearDown(() => tester.binding.setSurfaceSize(null));
    await tester.pumpWidget(_boardApp(Brightness.light));
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 50));
    expect(find.text('Review & Approve'), findsOneWidget);
    expect(tester.takeException(), isNull);
  });

  testWidgets('expense approval board stays readable in dark theme', (tester) async {
    await tester.binding.setSurfaceSize(const Size(390, 844));
    addTearDown(() => tester.binding.setSurfaceSize(null));

    await tester.pumpWidget(_boardApp(Brightness.dark));
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 50));
    expect(find.text('Anita Deshmukh'), findsOneWidget);
    expect(tester.takeException(), isNull);

    await expectLater(
      find.byType(Scaffold),
      matchesGoldenFile('goldens/expense_approval_dark.png'),
    );
  });

  testWidgets('expense details show approval actions', (tester) async {
    await tester.binding.setSurfaceSize(const Size(390, 900));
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
            claim: _claim(),
            canDecide: true,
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
    await tester.pumpAndSettle();

    final approve = find.text('Approve');
    await tester.scrollUntilVisible(
      approve,
      400,
      scrollable: find.byType(Scrollable).first,
    );
    expect(approve, findsOneWidget);
    expect(find.text('Reject'), findsOneWidget);
    expect(find.text('EXP-2026-0012'), findsOneWidget);
    expect(find.text('Expense items (1)'), findsNothing);
    expect(tester.takeException(), isNull);

    await expectLater(
      find.byType(Scaffold),
      matchesGoldenFile('goldens/expense_detail_light.png'),
    );
  });
}

Widget _boardApp(Brightness brightness) {
  return MaterialApp(
    theme: brightness == Brightness.dark ? AppTheme.dark() : AppTheme.light(),
    home: Scaffold(
      backgroundColor: brightness == Brightness.dark ? const Color(0xFF0B1220) : const Color(0xFFF5F7FA),
      appBar: AppBar(
        leading: const Icon(Icons.arrow_back_rounded),
        title: const Text('Expense Approval'),
        actions: const [
          Icon(Icons.notifications_none_rounded),
          Icon(Icons.more_vert_rounded),
        ],
      ),
      body: ExpenseBoard(
        title: 'Expense Approval',
        welcomeName: 'Krishna Rajbinde',
        embedded: true,
        detailPrefix: '/director/expenses',
        tabs: const [
          ExpenseBoardTab('pending', 'Pending'),
          ExpenseBoardTab('approved', 'Approved by Me'),
          ExpenseBoardTab('pending_payment', 'Pending Payment'),
          ExpenseBoardTab('paid', 'Paid'),
          ExpenseBoardTab('rejected', 'Rejected'),
        ],
        load: (tab) async {
          final visible = tab == 'paid'
              ? [_paidClaim()]
              : tab == 'pending'
                  ? [_claim()]
                  : tab == 'approved' || tab == 'pending_payment'
                      ? [_claim()]
                      : const <ExpenseRecord>[];
          return ExpenseBoardSnapshot(
            claims: visible,
            counts: const {
              'pending': 1,
              'approved': 1,
              'pending_payment': 1,
              'paid': 1,
              'rejected': 0,
            },
          );
        },
      ),
    ),
  );
}

ExpenseRecord _claim() {
  return ExpenseRecord({
    'id': 12,
    'claim_number': 'EXP-2026-0012',
    'status': 'pending_director',
    'status_label': 'Pending at Director',
    'payment_status': 'unpaid',
    'total_amount': '12500.50',
    'employee_name': 'Anita Deshmukh',
    'employee_designation': 'Mobilizer',
    'employee_role': 'Employee',
    'center_name': 'Pune Center',
    'submitted_at': '2026-12-14 10:30:00',
    'pending_with': 'Director',
    'rejection_remarks': '',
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
    'timeline': {
      'visible': true,
      'pending_text': 'Waiting for Director',
      'stages': [
        {
          'key': 'created',
          'title': 'Submitted',
          'status': 'done',
          'status_label': 'Submitted',
          'color': 'green',
          'person_name': 'Anita Deshmukh',
          'role': 'Mobilizer',
          'date': '14 Dec 2026',
          'time': '10:30 AM',
        },
      ],
    },
  });
}

ExpenseRecord _paidClaim() {
  return ExpenseRecord({
    'id': 8,
    'claim_number': 'EXP-2026-0008',
    'status': 'approved',
    'status_label': 'Paid',
    'payment_status': 'paid',
    'total_amount': '800.00',
    'employee_name': 'Ravi Kulkarni',
    'employee_designation': 'Center Manager',
    'employee_role': 'Center Manager',
    'center_name': 'Nashik Center',
    'submitted_at': '2026-12-01 09:00:00',
    'items': [
      {
        'type_label': 'Food',
        'description': 'Team lunch',
        'expense_date': '2026-12-01',
        'amount': '800.00',
      },
    ],
  });
}
