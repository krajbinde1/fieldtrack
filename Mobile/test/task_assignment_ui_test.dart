import 'package:fieldtrack/core/auth/user_role.dart';
import 'package:fieldtrack/modules/tasks/api/task_api.dart';
import 'package:fieldtrack/modules/tasks/screens/assign_task_screen.dart';
import 'package:fieldtrack/modules/tasks/screens/task_hub_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:go_router/go_router.dart';

Widget _app(Widget home) {
  return MaterialApp.router(
    routerConfig: GoRouter(
      routes: [
        GoRoute(path: '/', builder: (_, _) => home),
        GoRoute(path: '/tasks/:id', builder: (_, _) => home),
      ],
    ),
  );
}

void main() {
  testWidgets('Center Manager task hub keeps My Tasks, Assign Task, Assigned Tasks', (tester) async {
    await tester.binding.setSurfaceSize(const Size(390, 900));
    addTearDown(() => tester.binding.setSurfaceSize(null));
    await tester.pumpWidget(
      _app(
        const TaskHubScreen(
          previewRole: UserRole.centerManager,
          previewCounts: TaskCounts(total: 8, pending: 3, completed: 4, overdue: 1),
        ),
      ),
    );
    await tester.pumpAndSettle();

    expect(find.text('Total Tasks'), findsOneWidget);
    expect(find.text('Pending Tasks'), findsOneWidget);
    expect(find.text('Completed Tasks'), findsOneWidget);
    expect(find.text('Overdue Tasks'), findsOneWidget);
    expect(find.text('My Tasks'), findsOneWidget);
    expect(find.text('Assign Task'), findsOneWidget);
    expect(find.text('Assigned Tasks'), findsOneWidget);
    expect(find.text('All Team Tasks'), findsNothing);
    expect(find.text('Center-wise Tasks'), findsNothing);
    expect(find.text('Team-wise Tasks'), findsNothing);

    final myTasks = tester.getTopLeft(find.text('My Tasks'));
    final assign = tester.getTopLeft(find.text('Assign Task'));
    final assigned = tester.getTopLeft(find.text('Assigned Tasks'));
    expect(myTasks.dy < assign.dy && assign.dy < assigned.dy, isTrue);
  });

  testWidgets('Director task hub preserves existing monitoring navigation', (tester) async {
    await tester.binding.setSurfaceSize(const Size(390, 1100));
    addTearDown(() => tester.binding.setSurfaceSize(null));
    await tester.pumpWidget(
      _app(
        const TaskHubScreen(
          previewRole: UserRole.director,
          previewCounts: TaskCounts(total: 4, pending: 1, completed: 2, overdue: 1),
        ),
      ),
    );
    await tester.pumpAndSettle();

    expect(find.text('Assign Task'), findsOneWidget);
    await tester.scrollUntilVisible(find.text('My Tasks'), 200, scrollable: find.byType(Scrollable).first);
    expect(find.text('My Tasks'), findsOneWidget);
    expect(find.text('All Team Tasks'), findsOneWidget);
    expect(find.text('Center-wise Tasks'), findsOneWidget);
    expect(find.text('Team-wise Tasks'), findsOneWidget);
    expect(find.text('Assigned Tasks'), findsNothing);
  });

  testWidgets('single assigned center is selected automatically and remains visible', (tester) async {
    await tester.binding.setSurfaceSize(const Size(390, 980));
    addTearDown(() => tester.binding.setSurfaceSize(null));
    await tester.pumpWidget(
      _app(
        const AssignTaskScreen(
          previewForm: {
            'centers': [
              {'id': 1, 'name': 'Shabari Harsul'},
            ],
            'selected_center_id': 1,
            'people': [
              {
                'id': 9,
                'name': 'Yogesh Ghandge',
                'designation': 'Trainer',
                'role': 'employee',
              },
            ],
          },
        ),
      ),
    );
    await tester.pumpAndSettle();

    expect(find.text('Shabari Harsul'), findsOneWidget);
    expect(find.text('Assign To Role'), findsNothing);
    expect(find.text('Search employee'), findsNothing);
    expect(find.text('Description'), findsNothing);
    expect(find.text('Assigned By Name'), findsNothing);
    expect(find.text('Today'), findsOneWidget);
    expect(find.text('Normal'), findsOneWidget);
    expect(find.text('Enter task...'), findsOneWidget);

    await tester.tap(find.text('Select employee'));
    await tester.pumpAndSettle();
    expect(find.text('Yogesh Ghandge · Trainer'), findsOneWidget);
    expect(find.byType(BottomSheet), findsNothing);
    final search = tester.widget<TextField>(find.widgetWithText(TextField, 'Search'));
    expect(search.autofocus, isFalse);
    await tester.tap(find.text('Yogesh Ghandge · Trainer'));
    await tester.pumpAndSettle();
    expect(find.text('Yogesh Ghandge · Trainer'), findsOneWidget);
    expect(tester.takeException(), isNull);
  });

  testWidgets('employee search stays inline and filters without opening a sheet', (tester) async {
    await tester.binding.setSurfaceSize(const Size(390, 980));
    addTearDown(() => tester.binding.setSurfaceSize(null));
    await tester.pumpWidget(
      _app(
        const AssignTaskScreen(
          previewForm: {
            'centers': [
              {'id': 1, 'name': 'Shabari Harsul'},
            ],
            'selected_center_id': 1,
            'people': [
              {'id': 9, 'name': 'Yogesh Ghandge', 'designation': 'Trainer', 'role': 'employee'},
              {'id': 10, 'name': 'Anita Patil', 'designation': 'Mobilizer', 'role': 'employee'},
            ],
          },
        ),
      ),
    );
    await tester.pumpAndSettle();

    await tester.tap(find.text('Select employee'));
    await tester.pumpAndSettle();
    await tester.enterText(find.widgetWithText(TextField, 'Search'), 'Anita');
    await tester.pumpAndSettle();
    expect(find.text('Anita Patil · Mobilizer'), findsOneWidget);
    expect(find.text('Yogesh Ghandge · Trainer'), findsNothing);
    expect(find.byType(BottomSheet), findsNothing);
    expect(tester.takeException(), isNull);
  });

  testWidgets('multiple centers stay unselected until a center is chosen', (tester) async {
    await tester.pumpWidget(
      _app(
        const AssignTaskScreen(
          previewForm: {
            'centers': [
              {'id': 1, 'name': 'Shabari Harsul'},
              {'id': 2, 'name': 'Pune Center'},
            ],
            'people': [],
          },
        ),
      ),
    );
    await tester.pumpAndSettle();

    expect(find.text('Select Center'), findsWidgets);
    expect(find.text('Select a center first'), findsOneWidget);
    await tester.tap(find.byType(InkWell).first);
    await tester.pumpAndSettle();
    expect(find.text('Pune Center'), findsOneWidget);
  });

  testWidgets('no authorized center disables assignment', (tester) async {
    await tester.pumpWidget(
      _app(
        const AssignTaskScreen(
          previewForm: {
            'centers': [],
            'people': [],
          },
        ),
      ),
    );
    await tester.pumpAndSettle();

    expect(find.text('No authorized center is available for task assignment.'), findsOneWidget);
    final button = tester.widget<FilledButton>(find.widgetWithText(FilledButton, 'Assign Task'));
    expect(button.onPressed, isNull);
  });
}
