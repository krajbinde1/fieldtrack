import 'package:fieldtrack/modules/tasks/api/task_api.dart';
import 'package:fieldtrack/modules/tasks/widgets/task_checklist.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  testWidgets('my tasks show the assigner, due date, priority, and status', (tester) async {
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
}
