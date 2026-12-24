import 'dart:io';

import 'package:fieldtrack/core/auth/user_role.dart';
import 'package:fieldtrack/core/design/app_theme.dart';
import 'package:fieldtrack/modules/tasks/api/task_api.dart';
import 'package:fieldtrack/modules/tasks/screens/assign_task_screen.dart';
import 'package:fieldtrack/modules/tasks/screens/center_wise_tasks_screen.dart';
import 'package:fieldtrack/modules/tasks/screens/task_details_screen.dart';
import 'package:fieldtrack/modules/tasks/screens/task_hub_screen.dart';
import 'package:fieldtrack/modules/tasks/screens/task_list_screen.dart';
import 'package:fieldtrack/modules/tasks/screens/team_wise_tasks_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:go_router/go_router.dart';

Future<void> _loadFonts() async {
  Future<void> load(String family, String path) async {
    final bytes = File(path).readAsBytesSync();
    final loader = FontLoader(family)
      ..addFont(Future.value(ByteData.sublistView(bytes)));
    await loader.load();
  }

  final flutterRoot = Platform.environment['FLUTTER_ROOT'] ??
      File(Platform.resolvedExecutable).parent.parent.parent.path;
  final materialFonts = '$flutterRoot${Platform.pathSeparator}bin${Platform.pathSeparator}cache${Platform.pathSeparator}artifacts${Platform.pathSeparator}material_fonts';
  await load('Roboto', '$materialFonts${Platform.pathSeparator}roboto-regular.ttf');
  await load('MaterialIcons', '$materialFonts${Platform.pathSeparator}materialicons-regular.otf');
  await load('Poppins', 'assets${Platform.pathSeparator}fonts${Platform.pathSeparator}Poppins-Regular.ttf');
  await load('Poppins', 'assets${Platform.pathSeparator}fonts${Platform.pathSeparator}Poppins-Medium.ttf');
  await load('Poppins', 'assets${Platform.pathSeparator}fonts${Platform.pathSeparator}Poppins-SemiBold.ttf');
  await load('Poppins', 'assets${Platform.pathSeparator}fonts${Platform.pathSeparator}Poppins-Bold.ttf');
}

TaskItem _task({
  required int id,
  required String title,
  required String status,
  required String statusLabel,
  bool overdue = false,
  bool completed = false,
  int daysOverdue = 0,
  String remarks = '',
  String completedAt = '',
  String timing = '',
}) {
  return TaskItem(
    id: id,
    title: title,
    description: 'Confirm the pending field visit and upload the register.',
    centerName: 'Shabari Harsul',
    assigneeName: 'Yogesh Ghandge',
    assignedByName: 'Krishna Rajbinde',
    dueDateLabel: '25 Dec 2026',
    priorityLabel: 'High',
    status: status,
    statusLabel: statusLabel,
    completedAtLabel: completedAt,
    overdue: overdue,
    canComplete: !completed,
    highPriority: true,
    referenceNumber: 'TSK-00001$id',
    assignedByDesignation: 'Director',
    assigneeDesignation: 'Trainer',
    assignedByInitials: 'KR',
    assigneeInitials: 'YG',
    assignedDateLabel: '23 Dec 2026',
    assignedAtLabel: '23 Dec 2026, 10:15 AM',
    completionRemarks: remarks,
    completedByName: completed ? 'Yogesh Ghandge' : '',
    completionTimingLabel: timing,
    daysOverdue: daysOverdue,
    statusBucket: overdue
        ? 'overdue'
        : completed
            ? 'completed'
            : 'pending',
    events: [
      const TaskEventItem(
        label: 'Task Created',
        actorName: 'Krishna Rajbinde',
        createdAtLabel: '23 Dec 2026, 10:15 AM',
      ),
      if (completed)
        const TaskEventItem(
          label: 'Task Completed',
          actorName: 'Yogesh Ghandge',
          createdAtLabel: '24 Dec 2026, 04:10 PM',
        ),
    ],
  );
}

Widget _app(Widget home) {
  final router = GoRouter(
    routes: [
      GoRoute(path: '/', builder: (_, _) => home),
      GoRoute(path: '/tasks/:id', builder: (_, _) => home),
    ],
  );
  final base = AppTheme.light();
  const poppins = 'Poppins';
  return MaterialApp.router(
    debugShowCheckedModeBanner: false,
    theme: base.copyWith(
      appBarTheme: base.appBarTheme.copyWith(
        titleTextStyle: base.appBarTheme.titleTextStyle?.copyWith(fontFamily: poppins),
      ),
      filledButtonTheme: FilledButtonThemeData(
        style: base.filledButtonTheme.style?.copyWith(
          textStyle: const WidgetStatePropertyAll(
            TextStyle(fontFamily: poppins, fontWeight: FontWeight.w600),
          ),
        ),
      ),
      outlinedButtonTheme: OutlinedButtonThemeData(
        style: base.outlinedButtonTheme.style?.copyWith(
          textStyle: const WidgetStatePropertyAll(
            TextStyle(fontFamily: poppins, fontWeight: FontWeight.w600),
          ),
        ),
      ),
      textButtonTheme: TextButtonThemeData(
        style: base.textButtonTheme.style?.copyWith(
          textStyle: const WidgetStatePropertyAll(
            TextStyle(fontFamily: poppins, fontWeight: FontWeight.w600),
          ),
        ),
      ),
      chipTheme: base.chipTheme.copyWith(
        labelStyle: base.chipTheme.labelStyle?.copyWith(fontFamily: poppins),
        secondaryLabelStyle: base.chipTheme.secondaryLabelStyle?.copyWith(fontFamily: poppins),
      ),
    ),
    routerConfig: router,
  );
}

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();

  setUpAll(_loadFonts);

  Future<void> pumpScreen(WidgetTester tester, Widget home, {double height = 844}) async {
    await tester.binding.setSurfaceSize(Size(390, height));
    addTearDown(() => tester.binding.setSurfaceSize(null));
    await tester.pumpWidget(_app(home));
    await tester.pumpAndSettle();
  }

  testWidgets('task management dashboard screenshot', (tester) async {
    await pumpScreen(
      tester,
      const TaskHubScreen(
        previewRole: UserRole.director,
        previewCounts: TaskCounts(total: 48, pending: 12, completed: 30, overdue: 6),
      ),
    );
    expect(find.text('Total Tasks'), findsOneWidget);
    expect(find.text('Pending Tasks'), findsOneWidget);
    expect(find.text('Completed Tasks'), findsOneWidget);
    expect(find.text('Overdue Tasks'), findsOneWidget);
    expect(find.text('Assign Task'), findsOneWidget);
    expect(find.text('All Team Tasks'), findsOneWidget);
  });

  testWidgets('assign task screenshot', (tester) async {
    await pumpScreen(
      tester,
      const AssignTaskScreen(
        previewForm: {
          'centers': [
            {'id': 1, 'name': 'Shabari Harsul'},
          ],
          'selected_center_id': 1,
          'selected_role': 'employee',
          'selected_assignee_id': 9,
          'assigned_by': {
            'name': 'Krishna Rajbinde',
            'designation': 'Director',
          },
          'assigned_date_label': '23 Dec 2026, 10:15 AM',
          'roles': [
            {'value': 'project_head', 'label': 'Project Manager'},
            {'value': 'center_manager', 'label': 'Center Manager'},
            {'value': 'employee', 'label': 'Employee'},
          ],
          'people': [
            {
              'id': 9,
              'name': 'Yogesh Ghandge',
              'designation': 'Trainer',
              'role': 'employee',
              'initials': 'YG',
            },
          ],
        },
      ),
      height: 1200,
    );
    expect(find.text('Select Center'), findsWidgets);
    expect(find.text('Assign To'), findsOneWidget);
    expect(find.text('Task'), findsOneWidget);
    expect(find.text('Today'), findsOneWidget);
    expect(find.text('Tomorrow'), findsOneWidget);
    expect(find.text('Select Date'), findsOneWidget);
    expect(find.text('Normal'), findsOneWidget);
    expect(find.text('High'), findsOneWidget);
    expect(find.text('Assign To Role'), findsNothing);
    expect(find.text('Description'), findsNothing);
    expect(find.text('Assigned By Name'), findsNothing);
    expect(find.textContaining('Yogesh Ghandge'), findsOneWidget);
  });

  testWidgets('my tasks screenshot', (tester) async {
    await pumpScreen(
      tester,
      TaskListScreen(
        mine: true,
        previewTasks: [
          _task(id: 1, title: 'CCTV Installation', status: 'pending', statusLabel: 'Pending'),
        ],
      ),
      height: 1100,
    );
    expect(find.text('Assigned By'), findsOneWidget);
    expect(find.text('Assigned To'), findsOneWidget);
    await expectLater(
      find.byType(MaterialApp),
      matchesGoldenFile('goldens/task_my_tasks.png'),
    );
  });

  testWidgets('all team tasks screenshot', (tester) async {
    await pumpScreen(
      tester,
      TaskListScreen(
        mine: false,
        previewTasks: [
          _task(id: 2, title: 'CCTV Installation', status: 'pending', statusLabel: 'Pending'),
        ],
        previewCenters: const [
          TaskPerson(id: 1, name: 'Shabari Harsul'),
        ],
        previewPeople: const [
          TaskPerson(id: 3, name: 'Krishna Rajbinde', designation: 'Director'),
          TaskPerson(id: 9, name: 'Yogesh Ghandge', designation: 'Trainer'),
        ],
      ),
      height: 1400,
    );
    expect(find.text('Assigned by Me'), findsOneWidget);
    expect(find.text('Krishna Rajbinde'), findsWidgets);
    await expectLater(
      find.byType(MaterialApp),
      matchesGoldenFile('goldens/task_all_team.png'),
    );
  });

  testWidgets('center-wise tasks screenshot', (tester) async {
    await pumpScreen(
      tester,
      const CenterWiseTasksScreen(
        previewCenters: [
          TaskPerson(
            id: 1,
            name: 'Shabari Harsul',
            total: 20,
            pending: 5,
            completed: 12,
            overdue: 3,
          ),
        ],
      ),
    );
    expect(find.text('Shabari Harsul'), findsOneWidget);
    await expectLater(
      find.byType(MaterialApp),
      matchesGoldenFile('goldens/task_center_wise.png'),
    );
  });

  testWidgets('team-wise tasks screenshot', (tester) async {
    await pumpScreen(
      tester,
      const TeamWiseTasksScreen(
        previewPeople: [
          TaskPerson(
            id: 9,
            name: 'Yogesh Ghandge',
            designation: 'Trainer',
            initials: 'YG',
            centerLabel: 'Shabari Harsul',
            total: 8,
            pending: 2,
            completed: 5,
            overdue: 1,
          ),
        ],
      ),
    );
    expect(find.text('Yogesh Ghandge'), findsOneWidget);
    await expectLater(
      find.byType(MaterialApp),
      matchesGoldenFile('goldens/task_team_wise.png'),
    );
  });

  testWidgets('task details screenshot', (tester) async {
    await pumpScreen(
      tester,
      TaskDetailsScreen(
        taskId: 1,
        previewTask: _task(
          id: 1,
          title: 'CCTV Installation',
          status: 'pending',
          statusLabel: 'Pending',
        ),
      ),
      height: 1200,
    );
    expect(find.text('Assigned By'), findsOneWidget);
    await expectLater(
      find.byType(MaterialApp),
      matchesGoldenFile('goldens/task_details.png'),
    );
  });

  testWidgets('completed task details screenshot', (tester) async {
    await pumpScreen(
      tester,
      TaskDetailsScreen(
        taskId: 2,
        previewTask: _task(
          id: 2,
          title: 'CCTV Installation',
          status: 'completed',
          statusLabel: 'Completed',
          completed: true,
          remarks: 'Cameras installed and tested.',
          completedAt: '24 Dec 2026, 04:10 PM',
          timing: 'Completed On Time',
        ),
      ),
      height: 1200,
    );
    expect(find.text('Completed On Time'), findsOneWidget);
    await expectLater(
      find.byType(MaterialApp),
      matchesGoldenFile('goldens/task_details_completed.png'),
    );
  });

  testWidgets('overdue task details screenshot', (tester) async {
    await pumpScreen(
      tester,
      TaskDetailsScreen(
        taskId: 3,
        previewTask: _task(
          id: 3,
          title: 'CCTV Installation',
          status: 'pending',
          statusLabel: 'Overdue',
          overdue: true,
          daysOverdue: 2,
        ),
      ),
      height: 1200,
    );
    expect(find.textContaining('days overdue'), findsOneWidget);
    await expectLater(
      find.byType(MaterialApp),
      matchesGoldenFile('goldens/task_details_overdue.png'),
    );
  });
}
