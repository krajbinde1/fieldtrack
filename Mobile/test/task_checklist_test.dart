import 'package:fieldtrack/core/design/app_colors.dart';
import 'package:fieldtrack/core/design/app_theme.dart';
import 'package:fieldtrack/modules/tasks/api/task_api.dart';
import 'package:fieldtrack/modules/tasks/widgets/task_checklist.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  testWidgets('my tasks show the assigner, due date, priority, and status', (
    tester,
  ) async {
    TaskItem? toggled;
    await tester.pumpWidget(
      MaterialApp(
        home: Scaffold(
          body: TaskChecklist(
            mine: true,
            filter: 'all',
            onFilter: (_) {},
            onToggle: (task) => toggled = task,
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
                statusLabel: 'Pending',
                completedAtLabel: '',
                overdue: true,
                canComplete: true,
                highPriority: true,
              ),
            ],
          ),
        ),
      ),
    );

    expect(find.text('Collect photos'), findsOneWidget);
    expect(find.text('Assigned by CM'), findsOneWidget);
    expect(find.text('Due 18 Dec 2026'), findsOneWidget);
    expect(find.text('High'), findsOneWidget);
    expect(find.text('Pending'), findsWidgets);
    expect(find.text('All'), findsOneWidget);
    expect(find.text('Overdue'), findsOneWidget);

    await tester.tap(find.byIcon(Icons.circle_outlined));
    expect(toggled?.id, 1);
  });

  testWidgets('assigned tasks show who the task was given to', (tester) async {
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

    expect(find.text('Assigned to Emp A'), findsOneWidget);
    expect(find.text('Completed 18 Dec 2026, 04:10 PM'), findsOneWidget);
    expect(find.byIcon(Icons.check_circle), findsOneWidget);
  });

  testWidgets('filters and badges stay readable in light and dark themes', (
    tester,
  ) async {
    tester.view.physicalSize = const Size(320, 640);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.resetPhysicalSize);
    addTearDown(tester.view.resetDevicePixelRatio);

    for (final theme in [AppTheme.light(), AppTheme.dark()]) {
      await tester.pumpWidget(
        MaterialApp(
          theme: theme,
          home: Theme(
            data: theme,
            child: Scaffold(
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
                      dueDateLabel: '17 Dec 2026',
                      priorityLabel: 'Urgent',
                      status: 'in_progress',
                      statusLabel: 'In Progress',
                      completedAtLabel: '',
                      overdue: false,
                      canComplete: true,
                      highPriority: false,
                    ),
                    TaskItem(
                      id: 4,
                      title: 'File notes',
                      description: '',
                      centerName: 'Demo Center',
                      assigneeName: 'Emp A',
                      assignedByName: 'Director',
                      dueDateLabel: '16 Dec 2026',
                      priorityLabel: 'Normal',
                      status: 'completed',
                      statusLabel: 'Completed',
                      completedAtLabel: '',
                      overdue: false,
                      canComplete: true,
                      highPriority: false,
                    ),
                    TaskItem(
                      id: 5,
                      title: 'Late visit',
                      description: '',
                      centerName: 'Demo Center',
                      assigneeName: 'Emp A',
                      assignedByName: 'Director',
                      dueDateLabel: '01 Dec 2026',
                      priorityLabel: 'High',
                      status: 'pending',
                      statusLabel: 'Overdue',
                      completedAtLabel: '',
                      overdue: true,
                      canComplete: true,
                      highPriority: true,
                    ),
                  ],
                ),
              ),
            ),
          ),
        ),
      );

      final selected = tester.widget<ChoiceChip>(
        find.widgetWithText(ChoiceChip, 'Pending').first,
      );
      final idle = tester.widget<ChoiceChip>(
        find.widgetWithText(ChoiceChip, 'All'),
      );
      final unselectedText = theme.brightness == Brightness.light
          ? AppColors.textPrimary
          : theme.colorScheme.onSurface;
      final unselectedBackground = theme.brightness == Brightness.light
          ? AppColors.surface
          : theme.colorScheme.surface;

      expect(selected.selected, isTrue);
      expect(selected.selectedColor, AppColors.primary);
      expect(selected.labelStyle?.color, theme.colorScheme.onPrimary);
      expect(idle.selected, isFalse);
      expect(idle.backgroundColor, unselectedBackground);
      expect(idle.labelStyle?.color, unselectedText);
      expect(_paintedColor('Urgent'), AppColors.rejectedFg);
      expect(_paintedColor('Normal'), AppColors.info);
      expect(_paintedColor('High'), AppColors.pendingFg);
      expect(_paintedColor('In Progress'), AppColors.info);
      expect(_paintedColor('Completed'), AppColors.approvedFg);
      expect(_paintedColor('Overdue'), AppColors.rejectedFg);
      expect(find.text('Assigned by Director'), findsWidgets);
      expect(find.text('Due 17 Dec 2026'), findsOneWidget);
      expect(find.text('Center Demo Center'), findsWidgets);
    }
  });
}

Color _paintedColor(String label) {
  final matches = find
      .text(label)
      .evaluate()
      .map((element) => element.widget)
      .whereType<Text>();
  return matches.firstWhere((text) => text.style?.color != null).style!.color!;
}
