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
  });

  final List<TaskItem> tasks;
  final String filter;
  final ValueChanged<String> onFilter;
  final ValueChanged<TaskItem> onToggle;
  final bool mine;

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
        SingleChildScrollView(
          scrollDirection: Axis.horizontal,
          child: Row(
            children: [
              for (final item in filters)
                Padding(
                  padding: const EdgeInsets.only(right: 8),
                  child: ChoiceChip(
                    label: Text(item.$2),
                    selected: filter == item.$1,
                    onSelected: (_) => onFilter(item.$1),
                  ),
                ),
            ],
          ),
        ),
        const SizedBox(height: 12),
        if (tasks.isEmpty)
          const Padding(
            padding: EdgeInsets.only(top: 48),
            child: PgEmptyState(message: 'No tasks in this list.'),
          )
        else
          for (final task in tasks)
            _TaskRow(task: task, mine: mine, onToggle: onToggle),
      ],
    );
  }
}

class _TaskRow extends StatelessWidget {
  const _TaskRow({
    required this.task,
    required this.mine,
    required this.onToggle,
  });

  final TaskItem task;
  final bool mine;
  final ValueChanged<TaskItem> onToggle;

  @override
  Widget build(BuildContext context) {
    final text = Theme.of(context).textTheme;
    return Container(
      margin: const EdgeInsets.only(bottom: 8),
      padding: const EdgeInsets.fromLTRB(12, 12, 12, 12),
      decoration: BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.circular(16),
        border: Border.all(
          color: task.overdue ? const Color(0xFFFECACA) : AppColors.border,
        ),
      ),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          _TaskCheck(
            done: task.completed,
            enabled: task.canComplete,
            onPressed: () => onToggle(task),
          ),
          const SizedBox(width: 12),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Row(
                  children: [
                    Expanded(
                      child: Text(
                        task.title,
                        style: text.titleSmall?.copyWith(
                          fontWeight: FontWeight.w800,
                          decoration: task.completed
                              ? TextDecoration.lineThrough
                              : null,
                          color: task.completed
                              ? AppColors.textSecondary
                              : AppColors.textPrimary,
                        ),
                      ),
                    ),
                    const SizedBox(width: 8),
                    Container(
                      padding: const EdgeInsets.symmetric(
                        horizontal: 8,
                        vertical: 3,
                      ),
                      decoration: BoxDecoration(
                        color: task.highPriority
                            ? const Color(0xFFFEE2E2)
                            : const Color(0xFFF1F5F9),
                        borderRadius: BorderRadius.circular(99),
                      ),
                      child: Text(
                        task.priorityLabel,
                        style: text.labelSmall?.copyWith(
                          fontWeight: FontWeight.w800,
                          color: task.highPriority
                              ? const Color(0xFFB91C1C)
                              : AppColors.textSecondary,
                        ),
                      ),
                    ),
                  ],
                ),
                if (task.description.isNotEmpty) ...[
                  const SizedBox(height: 4),
                  Text(task.description, style: text.bodySmall),
                ],
                const SizedBox(height: 6),
                Wrap(
                  spacing: 10,
                  runSpacing: 4,
                  children: [
                    Text(
                      mine
                          ? 'Assigned by ${task.assignedByName}'
                          : 'Assigned to ${task.assigneeName}',
                      style: text.labelMedium?.copyWith(
                        color: AppColors.textSecondary,
                        fontWeight: FontWeight.w700,
                      ),
                    ),
                    Text(
                      'Due ${task.dueDateLabel}',
                      style: text.labelMedium?.copyWith(
                        color: task.overdue
                            ? const Color(0xFFB91C1C)
                            : AppColors.textSecondary,
                        fontWeight: FontWeight.w700,
                      ),
                    ),
                    Text(
                      task.statusLabel,
                      style: text.labelMedium?.copyWith(
                        color: task.overdue
                            ? const Color(0xFFB91C1C)
                            : AppColors.textSecondary,
                        fontWeight: FontWeight.w800,
                      ),
                    ),
                    if (task.centerName.isNotEmpty)
                      Text(
                        task.centerName,
                        style: text.labelMedium?.copyWith(
                          color: AppColors.textSecondary,
                        ),
                      ),
                    if (task.completedAtLabel.isNotEmpty)
                      Text(
                        'Completed ${task.completedAtLabel}',
                        style: text.labelMedium?.copyWith(
                          color: AppColors.textSecondary,
                        ),
                      ),
                  ],
                ),
              ],
            ),
          ),
        ],
      ),
    );
  }
}

class _TaskCheck extends StatelessWidget {
  const _TaskCheck({
    required this.done,
    required this.enabled,
    required this.onPressed,
  });

  final bool done;
  final bool enabled;
  final VoidCallback onPressed;

  @override
  Widget build(BuildContext context) {
    return IconButton(
      onPressed: enabled ? onPressed : null,
      padding: EdgeInsets.zero,
      constraints: const BoxConstraints.tightFor(width: 28, height: 28),
      icon: Icon(
        done ? Icons.check_circle : Icons.circle_outlined,
        color: done ? AppColors.primary : const Color(0xFF94A3B8),
      ),
    );
  }
}

class TaskListPadding extends StatelessWidget {
  const TaskListPadding({super.key, required this.child});

  final Widget child;

  @override
  Widget build(BuildContext context) {
    return ListView(
      physics: const AlwaysScrollableScrollPhysics(),
      padding: const EdgeInsets.all(AppSpacing.screenPadding),
      children: [child],
    );
  }
}
