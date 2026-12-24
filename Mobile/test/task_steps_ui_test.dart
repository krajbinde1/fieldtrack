import 'package:fieldtrack/modules/tasks/api/task_api.dart';
import 'package:fieldtrack/modules/tasks/screens/task_details_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:go_router/go_router.dart';

void main() {
  testWidgets('task details show optional steps, progress, and completion guard', (tester) async {
    await tester.binding.setSurfaceSize(const Size(390, 1400));
    addTearDown(() => tester.binding.setSurfaceSize(null));

    await tester.pumpWidget(
      MaterialApp.router(
        routerConfig: GoRouter(
          routes: [
            GoRoute(
              path: '/',
              builder: (_, _) => TaskDetailsScreen(
                taskId: 1,
                previewTask: TaskItem(
                  id: 1,
                  title: 'CCTV Camera Installation',
                  description: '',
                  centerName: 'Center A',
                  assigneeName: 'Emp A',
                  assignedByName: 'CM',
                  dueDateLabel: '26 Dec 2026',
                  priorityLabel: 'High',
                  status: 'pending',
                  statusLabel: 'Pending',
                  completedAtLabel: '',
                  overdue: false,
                  canComplete: true,
                  highPriority: true,
                  canManageSteps: true,
                  hasSteps: true,
                  stepsTotal: 4,
                  stepsCompleted: 2,
                  progressPercent: 50,
                  progressLabel: '2/4 Steps Completed — 50%',
                  steps: const [
                    TaskStepItem(
                      id: 1,
                      title: 'Find CCTV Vendor',
                      status: 'completed',
                      statusLabel: 'Completed',
                      completed: true,
                      completedAtLabel: '25 Dec 2026, 10:00 AM',
                      completedByName: 'Emp A',
                    ),
                    TaskStepItem(
                      id: 2,
                      title: 'Finalize Deal',
                      status: 'completed',
                      statusLabel: 'Completed',
                      completed: true,
                    ),
                    TaskStepItem(
                      id: 3,
                      title: 'CCTV Fitting',
                      status: 'in_progress',
                      statusLabel: 'In Progress',
                    ),
                    TaskStepItem(
                      id: 4,
                      title: 'Testing and Final Completion',
                      status: 'pending',
                      statusLabel: 'Pending',
                    ),
                  ],
                ),
              ),
            ),
          ],
        ),
      ),
    );
    await tester.pumpAndSettle();

    expect(find.text('Task Steps'), findsOneWidget);
    expect(find.text('Find CCTV Vendor'), findsOneWidget);
    expect(find.text('2/4 Steps Completed — 50%'), findsWidgets);
    expect(find.text('Add Step'), findsWidgets);
    await tester.scrollUntilVisible(
      find.text('Complete every step before marking this task as completed.'),
      300,
      scrollable: find.byType(Scrollable).first,
    );
    expect(find.text('Complete every step before marking this task as completed.'), findsOneWidget);
    final button = tester.widget<FilledButton>(find.widgetWithText(FilledButton, 'Mark Task as Completed'));
    expect(button.onPressed, isNull);
  });

  testWidgets('tasks without steps keep direct completion available', (tester) async {
    await tester.pumpWidget(
      MaterialApp.router(
        routerConfig: GoRouter(
          routes: [
            GoRoute(
              path: '/',
              builder: (_, _) => const TaskDetailsScreen(
                taskId: 2,
                previewTask: TaskItem(
                  id: 2,
                  title: 'Direct completion task',
                  description: '',
                  centerName: 'Center A',
                  assigneeName: 'Emp A',
                  assignedByName: 'CM',
                  dueDateLabel: '26 Dec 2026',
                  priorityLabel: 'Normal',
                  status: 'pending',
                  statusLabel: 'Pending',
                  completedAtLabel: '',
                  overdue: false,
                  canComplete: true,
                  highPriority: false,
                ),
              ),
            ),
          ],
        ),
      ),
    );
    await tester.pumpAndSettle();

    expect(find.text('No steps yet. Steps are optional.'), findsOneWidget);
    await tester.scrollUntilVisible(
      find.widgetWithText(FilledButton, 'Mark Task as Completed'),
      300,
      scrollable: find.byType(Scrollable).first,
    );
    final button = tester.widget<FilledButton>(find.widgetWithText(FilledButton, 'Mark Task as Completed'));
    expect(button.onPressed, isNotNull);
  });
}
