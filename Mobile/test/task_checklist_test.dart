import 'package:fieldtrack/core/design/app_theme.dart';
import 'package:fieldtrack/modules/tasks/api/task_api.dart';
import 'package:fieldtrack/modules/tasks/widgets/task_checklist.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  testWidgets('compact my tasks cards show assignment, due date, priority, and status', (
    tester,
  ) async {
    TaskItem? opened;
    await tester.pumpWidget(
      MaterialApp(
        home: Scaffold(
          body: TaskChecklist(
            mine: true,
            filter: 'all',
            onFilter: (_) {},
            onToggle: (_) {},
            onOpen: (task) => opened = task,
            tasks: const [
              TaskItem(
                id: 1,
                title: 'Collect photos',
                description: 'Three visits',
                centerName: 'Center A',
                assigneeName: 'Emp A',
                assignedByName: 'CM',
                dueDateLabel: '18 Dec 2026',
                priorityLabel: 'High',
                status: 'pending',
                statusLabel: 'Overdue',
                completedAtLabel: '',
                overdue: true,
                canComplete: true,
                highPriority: true,
                assignedByDesignation: 'Center Manager',
                assigneeDesignation: 'Trainer',
                assignedByInitials: 'CM',
                assigneeInitials: 'EA',
                daysOverdue: 2,
                hasSteps: true,
                stepsTotal: 4,
                stepsCompleted: 2,
                progressPercent: 50,
                progressLabel: '2/4 Steps Completed — 50%',
              ),
            ],
          ),
        ),
      ),
    );

    expect(find.text('Collect photos'), findsOneWidget);
    expect(find.text('Assigned By'), findsOneWidget);
    expect(find.text('Assigned To'), findsOneWidget);
    expect(find.text('CM'), findsOneWidget);
    expect(find.text('Emp A'), findsOneWidget);
    expect(find.text('High · Overdue · 2 days overdue'), findsOneWidget);
    expect(find.text('Due 18 Dec 2026'), findsOneWidget);
    expect(find.text('Center A'), findsNothing);
    expect(find.text('2/4 Steps Completed — 50%'), findsOneWidget);
    expect(find.text('View Task Details'), findsNothing);
    expect(find.byType(CircleAvatar), findsNothing);
    expect(find.byIcon(Icons.arrow_downward_rounded), findsNothing);
    expect(find.byIcon(Icons.chevron_right_rounded), findsOneWidget);

    await tester.tap(find.text('Collect photos'));
    expect(opened?.id, 1);
  });

  testWidgets('shared team tasks stay read-only for viewers', (tester) async {
    await tester.pumpWidget(
      MaterialApp(
        home: Scaffold(
          body: TaskChecklist(
            mine: false,
            filter: 'completed',
            onFilter: (_) {},
            onToggle: (_) {},
            tasks: const [
              TaskItem(
                id: 2,
                title: 'File the register',
                description: '',
                centerName: 'Center A',
                assigneeName: 'Emp A',
                assignedByName: 'CM',
                dueDateLabel: '19 Dec 2026',
                priorityLabel: 'Normal',
                status: 'completed',
                statusLabel: 'Completed',
                completedAtLabel: '18 Dec 2026, 04:10 PM',
                overdue: false,
                canComplete: false,
                highPriority: false,
              ),
            ],
          ),
        ),
      ),
    );

    expect(find.text('Assigned To'), findsOneWidget);
    expect(find.text('Center A · Due 19 Dec 2026'), findsOneWidget);
    expect(find.text('Mark Completed'), findsNothing);
    expect(find.text('View Task Details'), findsNothing);
  });

  testWidgets('filters stay readable on a small screen', (tester) async {
    tester.view.physicalSize = const Size(320, 640);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.resetPhysicalSize);
    addTearDown(tester.view.resetDevicePixelRatio);

    await tester.pumpWidget(
      MaterialApp(
        theme: AppTheme.light(),
        home: Scaffold(
          body: TaskListPadding(
            child: TaskChecklist(
              mine: true,
              filter: 'pending',
              onFilter: (_) {},
              onToggle: (_) {},
              tasks: const [
                TaskItem(
                  id: 3,
                  title: 'Call the center',
                  description: 'Confirm the visit',
                  centerName: 'Demo Center',
                  assigneeName: 'Emp A',
                  assignedByName: 'Director',
                  dueDateLabel: '20 Dec 2026',
                  priorityLabel: 'Normal',
                  status: 'pending',
                  statusLabel: 'Pending',
                  completedAtLabel: '',
                  overdue: false,
                  canComplete: true,
                  highPriority: false,
                ),
              ],
            ),
          ),
        ),
      ),
    );

    expect(find.text('Call the center'), findsOneWidget);
    expect(tester.takeException(), isNull);
  });
}
