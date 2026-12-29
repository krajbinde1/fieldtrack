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

  late _CoordinatorExpenseStore store;

  setUp(() {
    store = _CoordinatorExpenseStore();
    ExpenseApi.debugCreate = () async => ExpenseApi(store.dio);
  });

  tearDown(() {
    ExpenseApi.debugCreate = null;
  });

  testWidgets('coordinator approval refreshes pending, approved count, and timeline', (tester) async {
    await tester.binding.setSurfaceSize(const Size(390, 844));
    addTearDown(() => tester.binding.setSurfaceSize(null));

    final router = _coordinatorRouter();
    addTearDown(router.dispose);

    await tester.pumpWidget(MaterialApp.router(theme: AppTheme.light(), routerConfig: router));
    await tester.pumpAndSettle();

    expect(find.text('Pending (1)'), findsOneWidget);
    expect(find.text('Approved by Me (0)'), findsOneWidget);
    expect(find.text('EXP-2026-0012'), findsOneWidget);

    await tester.tap(find.text('Review & Approve'));
    await tester.pumpAndSettle();

    expect(find.text('Center Coordinator Approval — waiting on Ravi Coordinator'), findsOneWidget);
    await _approve(tester);
    await tester.pumpAndSettle();

    expect(find.text('Approve'), findsNothing);
    expect(find.text('You have approved this expense.', skipOffstage: false), findsOneWidget);
    expect(find.text('Director Approval — waiting on Asha Director', skipOffstage: false), findsOneWidget);
    expect(find.text('Center Coordinator Approval — waiting on Ravi Coordinator', skipOffstage: false), findsNothing);

    await tester.pageBack();
    await tester.pumpAndSettle();

    expect(find.text('Pending (0)'), findsOneWidget);
    expect(find.text('Approved by Me (1)'), findsOneWidget);
    expect(find.text('EXP-2026-0012'), findsNothing);
    expect(find.text('No expenses in this list.'), findsOneWidget);

    await tester.tap(find.text('Approved by Me (1)'));
    await tester.pumpAndSettle();
    expect(find.text('EXP-2026-0012'), findsOneWidget);
    expect(find.text('Pending at Director'), findsOneWidget);
  });

  testWidgets('coordinator rejection refreshes pending and rejected tabs', (tester) async {
    await tester.binding.setSurfaceSize(const Size(390, 844));
    addTearDown(() => tester.binding.setSurfaceSize(null));

    final router = _coordinatorRouter();
    addTearDown(router.dispose);

    await tester.pumpWidget(MaterialApp.router(theme: AppTheme.light(), routerConfig: router));
    await tester.pumpAndSettle();

    await tester.tap(find.text('Review & Approve'));
    await tester.pumpAndSettle();
    await tester.enterText(find.byType(TextField), 'Not this month');
    await _reject(tester);
    await tester.pumpAndSettle();

    expect(find.text('Approve'), findsNothing);
    expect(find.text('Rejected'), findsWidgets);

    await tester.pageBack();
    await tester.pumpAndSettle();

    expect(find.text('Pending (0)'), findsOneWidget);
    expect(find.text('Rejected (1)'), findsOneWidget);
    expect(find.text('EXP-2026-0012'), findsNothing);

    await tester.scrollUntilVisible(
      find.text('Rejected (1)'),
      80,
      scrollable: find.byType(Scrollable).first,
    );
    await tester.tap(find.text('Rejected (1)'));
    await tester.pumpAndSettle();
    expect(find.text('EXP-2026-0012'), findsOneWidget);
    expect(find.text('Rejected'), findsWidgets);
  });

  testWidgets('coordinator queue refreshes after approval opened from an alert route', (tester) async {
    await tester.binding.setSurfaceSize(const Size(390, 844));
    addTearDown(() => tester.binding.setSurfaceSize(null));

    final router = _coordinatorRouter();
    addTearDown(router.dispose);

    await tester.pumpWidget(MaterialApp.router(theme: AppTheme.light(), routerConfig: router));
    await tester.pumpAndSettle();
    expect(find.text('Pending (1)'), findsOneWidget);

    router.push('/director/expenses/12');
    await tester.pumpAndSettle();
    await _approve(tester);
    await tester.pumpAndSettle();
    expect(find.text('Director Approval — waiting on Asha Director', skipOffstage: false), findsOneWidget);

    await tester.pageBack();
    await tester.pumpAndSettle();

    expect(find.text('Pending (0)'), findsOneWidget);
    expect(find.text('Approved by Me (1)'), findsOneWidget);
    expect(find.text('EXP-2026-0012'), findsNothing);
    expect(find.text('No expenses in this list.'), findsOneWidget);
  });

  testWidgets('director queue still reloads after returning from details', (tester) async {
    await tester.binding.setSurfaceSize(const Size(390, 844));
    addTearDown(() => tester.binding.setSurfaceSize(null));

    store.director = true;
    final router = _directorRouter();
    addTearDown(router.dispose);

    await tester.pumpWidget(MaterialApp.router(theme: AppTheme.light(), routerConfig: router));
    await tester.pumpAndSettle();
    expect(find.text('Pending (1)'), findsOneWidget);

    await tester.tap(find.text('Review & Approve'));
    await tester.pumpAndSettle();
    await _approve(tester);
    await tester.pumpAndSettle();
    await tester.pageBack();
    await tester.pumpAndSettle();

    expect(find.text('Pending (0)'), findsOneWidget);
    expect(find.text('Approved by Me (1)'), findsOneWidget);
    expect(find.text('EXP-2026-0012'), findsNothing);
  });
}

GoRouter _coordinatorRouter() {
  return GoRouter(
    initialLocation: '/director/expenses',
    routes: [
      GoRoute(
        path: '/director/expenses',
        builder: (_, _) => const Scaffold(
          body: ExpenseQueueScreen(
            apiPrefix: '/director/expenses',
            detailPrefix: '/director/expenses',
            audience: ExpenseAudience.coordinator,
          ),
        ),
      ),
      GoRoute(
        path: '/director/expenses/:id',
        builder: (_, state) => ExpenseDetailScreen(
          claimId: int.parse(state.pathParameters['id']!),
          apiPrefix: '/director/expenses',
          canDecide: true,
        ),
      ),
    ],
  );
}

GoRouter _directorRouter() {
  return GoRouter(
    initialLocation: '/director/expenses',
    routes: [
      GoRoute(
        path: '/director/expenses',
        builder: (_, _) => const Scaffold(
          body: ExpenseQueueScreen(
            apiPrefix: '/director/expenses',
            detailPrefix: '/director/expenses',
            audience: ExpenseAudience.director,
          ),
        ),
      ),
      GoRoute(
        path: '/director/expenses/:id',
        builder: (_, state) => ExpenseDetailScreen(
          claimId: int.parse(state.pathParameters['id']!),
          apiPrefix: '/director/expenses',
          canDecide: true,
        ),
      ),
    ],
  );
}

Future<void> _approve(WidgetTester tester) async {
  await tester.tap(find.widgetWithText(FilledButton, 'Approve'));
}

Future<void> _reject(WidgetTester tester) async {
  await tester.tap(find.widgetWithText(OutlinedButton, 'Reject'));
}

class _CoordinatorExpenseStore {
  _CoordinatorExpenseStore() {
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
  bool director = false;
  String decision = 'pending';

  Map<String, dynamic> _respond(RequestOptions options) {
    final path = options.path;
    final status = '${options.queryParameters['status'] ?? 'pending'}';
    if (options.method == 'POST' && path.endsWith('/approve')) {
      decision = 'approved';
      return {'success': true, 'data': _claim()};
    }
    if (options.method == 'POST' && path.endsWith('/reject')) {
      decision = 'rejected';
      return {'success': true, 'data': _claim()};
    }
    if (options.method == 'GET' && path.contains('/director/expenses/')) {
      return {'success': true, 'data': _claim()};
    }
    return {
      'success': true,
      'counts': _counts(),
      'data': _queue(status),
    };
  }

  Map<String, int> _counts() {
    return {
      'pending': decision == 'pending' ? 1 : 0,
      'approved': decision == 'approved' ? 1 : 0,
      'paid': 0,
      'rejected': decision == 'rejected' ? 1 : 0,
    };
  }

  List<Map<String, dynamic>> _queue(String status) {
    if (status == 'pending' && decision == 'pending') return [_claim()];
    if (status == 'approved' && decision == 'approved') return [_claim()];
    if (status == 'rejected' && decision == 'rejected') return [_claim()];
    return const [];
  }

  Map<String, dynamic> _claim() {
    final pending = decision == 'pending';
    final approved = decision == 'approved';
    final rejected = decision == 'rejected';
    return {
      'id': 12,
      'claim_number': 'EXP-2026-0012',
      'status': rejected
          ? 'rejected'
          : approved
              ? (director ? 'approved' : 'pending_director')
              : (director ? 'pending_director' : 'pending_center_coordinator'),
      'status_label': rejected
          ? 'Rejected'
          : approved
              ? (director ? 'Approved' : 'Pending at Director')
              : (director ? 'Pending at Director' : 'Pending at Center Coordinator'),
      'payment_status': 'unpaid',
      'total_amount': '250.00',
      'employee_name': 'Anita Deshmukh',
      'employee_designation': 'Mobilizer',
      'employee_role': 'Employee',
      'center_name': 'Pune Center',
      'submitted_at': '2026-12-14 10:30:00',
      'can_decide': pending,
      'can_approve': pending,
      'can_reject': pending,
      'already_approved': approved,
      'remaining_required_approvals': approved && !director ? 1 : 0,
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
        'pending_text': pending
            ? (director
                ? 'Director Approval — waiting on Asha Director'
                : 'Center Coordinator Approval — waiting on Ravi Coordinator')
            : approved
                ? (director ? null : 'Director Approval — waiting on Asha Director')
                : 'Rejected by Center Coordinator',
        'stages': [
          {
            'key': 'created',
            'title': 'Request Created',
            'status': 'completed',
            'status_label': 'Submitted',
            'color': 'green',
            'person_name': 'Anita Deshmukh',
            'role': 'Mobilizer',
          },
          {
            'key': 'center_coordinator',
            'title': 'Center Coordinator Approval',
            'status': pending && !director ? 'pending' : (rejected ? 'rejected' : 'completed'),
            'status_label': pending && !director ? 'Pending' : (rejected ? 'Rejected' : 'Approved'),
            'color': pending && !director ? 'orange' : (rejected ? 'red' : 'green'),
            'person_name': 'Ravi Coordinator',
            'role': 'Center Coordinator',
          },
          {
            'key': 'director',
            'title': 'Director Approval',
            'status': approved && director
                ? 'completed'
                : (approved || (pending && director) ? 'pending' : 'waiting'),
            'status_label': approved && director
                ? 'Approved'
                : (approved || (pending && director) ? 'Pending' : 'Waiting'),
            'color': approved && director
                ? 'green'
                : (approved || (pending && director) ? 'orange' : 'grey'),
            'person_name': 'Asha Director',
            'role': 'Director',
          },
        ],
      },
    };
  }
}
