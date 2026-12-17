import 'package:flutter/material.dart';

import '../../../core/design/app_colors.dart';
import '../../../core/design/app_spacing.dart';
import '../../../core/widgets/design/pg_empty_state.dart';
import '../../../core/widgets/design/pg_status_badge.dart';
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
    final scheme = Theme.of(context).colorScheme;
    final isLight = Theme.of(context).brightness == Brightness.light;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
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
                    showCheckmark: false,
                    visualDensity: VisualDensity.compact,
                    materialTapTargetSize: MaterialTapTargetSize.shrinkWrap,
                    selectedColor: AppColors.primary,
                    backgroundColor: isLight
                        ? AppColors.surface
                        : scheme.surface,
                    checkmarkColor: scheme.onPrimary,
                    labelStyle: TextStyle(
                      fontSize: 13,
                      fontWeight: filter == item.$1
                          ? FontWeight.w700
                          : FontWeight.w600,
                      color: filter == item.$1
                          ? scheme.onPrimary
                          : (isLight
                                ? AppColors.textPrimary
                                : scheme.onSurface),
                    ),
                    side: BorderSide(
                      color: filter == item.$1
                          ? AppColors.primary
                          : (isLight ? AppColors.border : scheme.outline),
                    ),
                    shape: RoundedRectangleBorder(
                      borderRadius: BorderRadius.circular(999),
                    ),
                    onSelected: (_) => onFilter(item.$1),
                  ),
                ),
            ],
          ),
        ),
        const SizedBox(height: AppSpacing.md),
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
    final scheme = Theme.of(context).colorScheme;
    final text = Theme.of(context).textTheme;
    final overdue = task.overdue;
    final titleColor = task.completed
        ? scheme.onSurfaceVariant
        : scheme.onSurface;

    return Container(
      margin: const EdgeInsets.only(bottom: AppSpacing.sm),
      padding: const EdgeInsets.all(AppSpacing.md),
      decoration: BoxDecoration(
        color: scheme.surface,
        borderRadius: BorderRadius.circular(AppSpacing.radiusMd),
        border: Border.all(
          color: overdue
              ? AppColors.rejectedFg.withValues(alpha: 0.45)
              : scheme.outline,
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
          const SizedBox(width: 10),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Row(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Expanded(
                      child: Text(
                        task.title,
                        style: text.titleSmall?.copyWith(
                          fontSize: 15,
                          height: 1.3,
                          fontWeight: FontWeight.w700,
                          color: titleColor,
                          decoration: task.completed
                              ? TextDecoration.lineThrough
                              : null,
                          decorationColor: titleColor,
                        ),
                      ),
                    ),
                    const SizedBox(width: AppSpacing.sm),
                    PgStatusBadge(
                      label: task.priorityLabel.isEmpty
                          ? 'Normal'
                          : task.priorityLabel,
                      tone: _priorityTone(task),
                    ),
                  ],
                ),
                if (task.description.isNotEmpty) ...[
                  const SizedBox(height: 6),
                  Text(
                    task.description,
                    style: text.bodyMedium?.copyWith(
                      color: scheme.onSurfaceVariant,
                      height: 1.35,
                    ),
                  ),
                ],
                const SizedBox(height: 10),
                _MetaLine(
                  icon: Icons.person_outline_rounded,
                  label: mine ? 'Assigned by' : 'Assigned to',
                  value: mine ? task.assignedByName : task.assigneeName,
                ),
                const SizedBox(height: 4),
                _MetaLine(
                  icon: Icons.event_outlined,
                  label: 'Due',
                  value: task.dueDateLabel,
                  valueColor: overdue ? AppColors.rejectedFg : scheme.onSurface,
                ),
                if (task.centerName.isNotEmpty) ...[
                  const SizedBox(height: 4),
                  _MetaLine(
                    icon: Icons.apartment_outlined,
                    label: 'Center',
                    value: task.centerName,
                  ),
                ],
                const SizedBox(height: 10),
                Wrap(
                  spacing: AppSpacing.sm,
                  runSpacing: 6,
                  crossAxisAlignment: WrapCrossAlignment.center,
                  children: [
                    PgStatusBadge(
                      label: task.statusLabel.isEmpty
                          ? 'Pending'
                          : task.statusLabel,
                      tone: _statusTone(task),
                    ),
                    if (task.completedAtLabel.isNotEmpty)
                      Text(
                        'Completed ${task.completedAtLabel}',
                        style: text.labelMedium?.copyWith(
                          color: scheme.onSurface,
                          fontWeight: FontWeight.w600,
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

class _MetaLine extends StatelessWidget {
  const _MetaLine({
    required this.icon,
    required this.label,
    required this.value,
    this.valueColor,
  });

  final IconData icon;
  final String label;
  final String value;
  final Color? valueColor;

  @override
  Widget build(BuildContext context) {
    final scheme = Theme.of(context).colorScheme;
    final text = Theme.of(context).textTheme;
    final shown = value.trim().isEmpty ? '—' : value.trim();

    return Row(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Padding(
          padding: const EdgeInsets.only(top: 1),
          child: Icon(icon, size: 16, color: scheme.onSurfaceVariant),
        ),
        const SizedBox(width: 6),
        Expanded(
          child: Text.rich(
            TextSpan(
              children: [
                TextSpan(
                  text: '$label ',
                  style: text.labelMedium?.copyWith(
                    color: scheme.onSurfaceVariant,
                    fontWeight: FontWeight.w600,
                  ),
                ),
                TextSpan(
                  text: shown,
                  style: text.labelLarge?.copyWith(
                    color: valueColor ?? scheme.onSurface,
                    fontWeight: FontWeight.w700,
                  ),
                ),
              ],
            ),
          ),
        ),
      ],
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
      visualDensity: VisualDensity.compact,
      constraints: const BoxConstraints.tightFor(width: 32, height: 32),
      icon: Icon(
        done ? Icons.check_circle : Icons.circle_outlined,
        color: done ? AppColors.primary : AppColors.textMuted,
      ),
    );
  }
}

PgStatusTone _priorityTone(TaskItem task) {
  final value = task.priorityLabel.toLowerCase();
  if (value.contains('urgent')) return PgStatusTone.rejected;
  if (value.contains('high') || task.highPriority) return PgStatusTone.pending;
  return PgStatusTone.info;
}

PgStatusTone _statusTone(TaskItem task) {
  final value = '${task.status} ${task.statusLabel}'.toLowerCase();
  if (task.overdue || value.contains('overdue')) return PgStatusTone.rejected;
  if (value.contains('complete')) return PgStatusTone.approved;
  if (value.contains('progress')) return PgStatusTone.info;
  return PgStatusTone.pending;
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
