import 'package:flutter/material.dart';

import '../../../core/design/app_colors.dart';
import '../../../core/design/app_spacing.dart';
import '../../../core/widgets/design/pg_empty_state.dart';
import '../api/task_api.dart';

class TaskChecklist extends StatelessWidget {
  const TaskChecklist({
    super.key,
    required this.tasks,
    required this.filter,
    required this.onFilter,
    required this.onToggle,
    required this.mine,
    this.onOpen,
    this.assignment,
    this.onAssignment,
  });

  final List<TaskItem> tasks;
  final String filter;
  final ValueChanged<String> onFilter;
  final ValueChanged<TaskItem> onToggle;
  final bool mine;
  final ValueChanged<TaskItem>? onOpen;
  final String? assignment;
  final ValueChanged<String>? onAssignment;

  static const filters = <(String, String)>[
    ('all', 'All'),
    ('pending', 'Pending'),
    ('completed', 'Completed'),
    ('overdue', 'Overdue'),
  ];

  @override
  Widget build(BuildContext context) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        if (onAssignment != null) ...[
          Wrap(
            spacing: 8,
            runSpacing: 8,
            children: [
              for (final item in const [
                ('all', 'All Tasks'),
                ('assigned_by_me', 'Assigned by Me'),
                ('assigned_to_me', 'Assigned to Me'),
              ])
                ChoiceChip(
                  label: Text(item.$2),
                  selected: assignment == item.$1,
                  onSelected: (_) => onAssignment!(item.$1),
                ),
            ],
          ),
          const SizedBox(height: 8),
        ],
        SingleChildScrollView(
          scrollDirection: Axis.horizontal,
          child: Row(
            children: [
              for (final item in filters)
                Padding(
                  padding: const EdgeInsets.only(right: AppSpacing.sm),
                  child: ChoiceChip(
                    label: Text(item.$2),
                    selected: filter == item.$1,
                    onSelected: (_) => onFilter(item.$1),
                  ),
                ),
            ],
          ),
        ),
        const SizedBox(height: AppSpacing.md),
        if (tasks.isEmpty)
          const PgEmptyState(
            icon: Icon(Icons.checklist_rounded),
            message: 'No tasks in this list. Assigned work will appear here.',
          )
        else
          for (final task in tasks) ...[
            TaskCard(
              task: task,
              mine: mine,
              onToggle: () => onToggle(task),
              onOpen: onOpen == null ? null : () => onOpen!(task),
            ),
            const SizedBox(height: 8),
          ],
      ],
    );
  }
}

class TaskCard extends StatelessWidget {
  const TaskCard({
    super.key,
    required this.task,
    required this.mine,
    required this.onToggle,
    this.onOpen,
  });

  final TaskItem task;
  final bool mine;
  final VoidCallback onToggle;
  final VoidCallback? onOpen;

  @override
  Widget build(BuildContext context) {
    final statusColor = task.overdue
        ? const Color(0xFFB91C1C)
        : task.completed
            ? const Color(0xFF15803D)
            : const Color(0xFFD97706);
    final showCenter = !mine && task.centerName.isNotEmpty;

    return Material(
      color: Theme.of(context).colorScheme.surface,
      borderRadius: BorderRadius.circular(12),
      child: InkWell(
        borderRadius: BorderRadius.circular(12),
        onTap: onOpen,
        child: Container(
          padding: const EdgeInsets.fromLTRB(12, 10, 8, 10),
          decoration: BoxDecoration(
            borderRadius: BorderRadius.circular(12),
            border: Border.all(color: const Color(0xFFE4EAF3)),
          ),
          child: Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      task.title,
                      maxLines: 2,
                      overflow: TextOverflow.ellipsis,
                      style: const TextStyle(fontSize: 15, fontWeight: FontWeight.w700),
                    ),
                    const SizedBox(height: 4),
                    Text(
                      '${task.priorityLabel} · ${task.overdue ? '${task.statusLabel} · ${task.daysOverdue} ${task.daysOverdue == 1 ? 'day' : 'days'} overdue' : task.statusLabel}',
                      style: TextStyle(
                        fontSize: 12,
                        fontWeight: FontWeight.w700,
                        color: task.highPriority ? const Color(0xFFB91C1C) : statusColor,
                      ),
                    ),
                    const SizedBox(height: 4),
                    Text('Assigned By', style: Theme.of(context).textTheme.labelSmall),
                    Text(task.assignedByName, style: const TextStyle(fontWeight: FontWeight.w600, fontSize: 13)),
                    Text('Assigned To', style: Theme.of(context).textTheme.labelSmall),
                    Text(task.assigneeName, style: const TextStyle(fontWeight: FontWeight.w600, fontSize: 13)),
                    Text(
                      showCenter
                          ? '${task.centerName} · Due ${task.dueDateLabel}'
                          : 'Due ${task.dueDateLabel}',
                      style: Theme.of(context).textTheme.bodySmall,
                    ),
                    if (task.hasSteps) ...[
                      const SizedBox(height: 6),
                      Text(
                        task.progressLabel.isEmpty
                            ? '${task.stepsCompleted}/${task.stepsTotal} Steps Completed — ${task.progressPercent}%'
                            : task.progressLabel,
                        style: const TextStyle(fontSize: 12, fontWeight: FontWeight.w700),
                      ),
                      const SizedBox(height: 4),
                      ClipRRect(
                        borderRadius: BorderRadius.circular(99),
                        child: LinearProgressIndicator(
                          value: (task.progressPercent.clamp(0, 100)) / 100,
                          minHeight: 4,
                          backgroundColor: const Color(0xFFE2E8F0),
                          color: const Color(0xFF15803D),
                        ),
                      ),
                    ],
                  ],
                ),
              ),
              const Padding(
                padding: EdgeInsets.only(top: 8, left: 4),
                child: Icon(Icons.chevron_right_rounded, color: AppColors.textSecondary),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

class TaskListPadding extends StatelessWidget {
  const TaskListPadding({super.key, required this.child});

  final Widget child;

  @override
  Widget build(BuildContext context) {
    final bottom = MediaQuery.paddingOf(context).bottom;
    return ListView(
      physics: const AlwaysScrollableScrollPhysics(),
      padding: EdgeInsets.fromLTRB(16, 16, 16, 24 + bottom),
      children: [child],
    );
  }
}
