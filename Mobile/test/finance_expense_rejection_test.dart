import 'package:dio/dio.dart';
import 'package:fieldtrack/core/design/app_theme.dart';
import 'package:fieldtrack/modules/expenses/api/expense_api.dart';
import 'package:fieldtrack/modules/expenses/screens/expense_detail_screen.dart';
import 'package:fieldtrack/modules/expenses/screens/expense_queue_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:go_router/go_router.dart';

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();

  late _FinanceRejectStore store;

  setUp(() {
    store = _FinanceRejectStore();
    ExpenseApi.debugCreate = () async => ExpenseApi(store.dio);
  });

  tearDown(() {
    ExpenseApi.debugCreate = null;
  });

  testWidgets('finance payment screen shows reject beside complete payment', (tester) async {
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
            claim: ExpenseRecord(store.claim()),
            canPay: true,
            remarks: remarks,
            reference: reference,
            paymentMode: 'upi',
            completionMethod: 'vendor_payment',
            onPaymentMode: (_) {},
            onOpenReceipt: (_) {},
            onApprove: () {},
            onReject: () {},
            onPay: () {},
            onFinanceReject: () {},
          ),
        ),
      ),
    );
    await tester.pump();

    expect(find.text('Complete Payment'), findsWidgets);
    expect(find.widgetWithText(OutlinedButton, 'Reject'), findsOneWidget);
    expect(find.text('Direct Payment to Vendor'), findsOneWidget);
    expect(find.text('Settle with Center Wallet'), findsOneWidget);
  });

  testWidgets('finance rejection requires a reason and refreshes pending and rejected tabs', (tester) async {
    await tester.binding.setSurfaceSize(const Size(390, 1400));
    addTearDown(() => tester.binding.setSurfaceSize(null));

    final router = GoRouter(
      initialLocation: '/finance/expenses',
      routes: [
        GoRoute(
          path: '/finance/expenses',
          builder: (_, _) => const Scaffold(
            body: ExpenseQueueScreen(
              apiPrefix: '/finance/expenses',
              detailPrefix: '/finance/expenses',
              audience: ExpenseAudience.finance,
            ),
          ),
        ),
        GoRoute(
          path: '/finance/expenses/:id',
          builder: (_, state) => ExpenseDetailScreen(
            claimId: int.parse(state.pathParameters['id']!),
            apiPrefix: '/finance/expenses',
            canPay: true,
            openPayment: state.uri.queryParameters['pay'] == '1',
          ),
        ),
      ],
    );
    addTearDown(router.dispose);

    await tester.pumpWidget(MaterialApp.router(theme: AppTheme.light(), routerConfig: router));
    await tester.pumpAndSettle();

    expect(find.text('Pending Payments (1)'), findsOneWidget);
    expect(find.text('Rejected (0)'), findsOneWidget);
    expect(find.text('EXP-2026-0099'), findsOneWidget);

    await tester.tap(find.text('Payment Done'));
    await tester.pumpAndSettle();

    final reject = find.widgetWithText(OutlinedButton, 'Reject');
    await tester.scrollUntilVisible(reject, 300, scrollable: find.byType(Scrollable).first);
    await tester.tap(reject);
    await tester.pumpAndSettle();

    expect(find.text('Reject expense'), findsOneWidget);
    final confirm = find.widgetWithText(FilledButton, 'Reject');
    expect(tester.widget<FilledButton>(confirm).onPressed, isNull);

    await tester.enterText(find.widgetWithText(TextField, 'Rejection reason'), 'Vendor invoice mismatch');
    await tester.pump();
    await tester.tap(find.widgetWithText(FilledButton, 'Reject'));
    await tester.pumpAndSettle();

    expect(find.text('Rejected by Finance', skipOffstage: false), findsWidgets);
    expect(find.text('Vendor invoice mismatch', skipOffstage: false), findsWidgets);
    expect(find.text('Rejection Remarks', skipOffstage: false), findsOneWidget);

    await tester.pageBack();
    await tester.pumpAndSettle();

    expect(find.text('Pending Payments (0)'), findsOneWidget);
    expect(find.text('Rejected (1)'), findsOneWidget);
    expect(find.text('EXP-2026-0099'), findsNothing);

    await tester.scrollUntilVisible(
      find.text('Rejected (1)'),
      80,
      scrollable: find.byType(Scrollable).first,
    );
    await tester.tap(find.text('Rejected (1)'));
    await tester.pumpAndSettle();
    expect(find.text('EXP-2026-0099'), findsOneWidget);
    expect(find.text('Rejected by Finance'), findsWidgets);
  });
}

class _FinanceRejectStore {
  _FinanceRejectStore() {
    dio = Dio(BaseOptions(baseUrl: 'http://expense.test'));
    dio.interceptors.add(
      InterceptorsWrapper(
        onRequest: (options, handler) {
          handler.resolve(
            Response<Map<String, dynamic>>(
              requestOptions: options,
              statusCode: 200,
              data: _respond(options),
            ),
          );
        },
      ),
    );
  }

  late final Dio dio;
  bool rejected = false;

  Map<String, dynamic> _respond(RequestOptions options) {
    final path = options.path;
    final status = '${options.queryParameters['status'] ?? 'pending'}';
    if (options.method == 'POST' && path.endsWith('/reject')) {
      rejected = true;
      return {'success': true, 'data': claim()};
    }
    if (options.method == 'GET' && path.contains('/finance/expenses/')) {
      return {'success': true, 'data': claim()};
    }
    return {
      'success': true,
      'counts': {
        'pending': rejected ? 0 : 1,
        'paid': 0,
        'rejected': rejected ? 1 : 0,
        'history': 0,
      },
      'data': _queue(status),
    };
  }

  List<Map<String, dynamic>> _queue(String status) {
    if (status == 'pending' && !rejected) return [claim()];
    if (status == 'rejected' && rejected) return [claim()];
    return const [];
  }

  Map<String, dynamic> claim() {
    return {
      'id': 99,
      'claim_number': 'EXP-2026-0099',
      'status': rejected ? 'rejected' : 'approved',
      'status_label': rejected ? 'Rejected by Finance' : 'Approved – Pending Payment',
      'payment_status': 'unpaid',
      'payment_type': 'vendor_payment',
      'suggested_payment_type': 'vendor_payment',
      'payment_type_label': 'Vendor Payment',
      'total_amount': '250.00',
      'employee_name': 'Anita Deshmukh',
      'employee_designation': 'Mobilizer',
      'center_name': 'Pune Center',
      'submitted_at': '2026-12-14 10:30:00',
      'can_pay': !rejected,
      'can_reject_payment': !rejected,
      'rejection_remarks': rejected ? 'Vendor invoice mismatch' : '',
      'items': [
        {
          'id': 3,
          'type_label': 'Food',
          'description': 'Field lunch',
          'expense_date': '2026-12-14',
          'amount': '250.00',
        },
      ],
      'timeline': {
        'visible': true,
        'pending_text': rejected ? null : 'Payment',
        'stages': [
          {
            'key': 'director',
            'title': 'Director Approval',
            'status': 'completed',
            'status_label': 'Approved',
            'color': 'green',
            'person_name': 'Asha Director',
          },
          if (rejected)
            {
              'key': 'finance_rejection',
              'title': 'Rejected by Finance',
              'status': 'rejected',
              'status_label': 'Rejected',
              'color': 'red',
              'person_name': 'Center Finance',
              'remarks': 'Vendor invoice mismatch',
              'date': '29 Dec 2026',
              'time': '03:50 PM',
            },
        ],
      },
    };
  }
}
