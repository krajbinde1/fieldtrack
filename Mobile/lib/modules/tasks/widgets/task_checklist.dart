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
            const SizedBox(height: 12),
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

    return Material(
      color: Theme.of(context).colorScheme.surface,
      borderRadius: BorderRadius.circular(16),
      child: InkWell(
        borderRadius: BorderRadius.circular(16),
        onTap: onOpen,
        child: Container(
          padding: const EdgeInsets.all(16),
          decoration: BoxDecoration(
            borderRadius: BorderRadius.circular(16),
            border: Border.all(color: const Color(0xFFE4EAF3)),
          ),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Row(
                children: [
                  Expanded(
                    child: Text(
                      task.title,
                      style: const TextStyle(
                        fontSize: 16,
                        fontWeight: FontWeight.w700,
                      ),
                    ),
                  ),
                  Text(
                    task.priorityLabel,
                    style: TextStyle(
                      fontWeight: FontWeight.w700,
                      color: task.highPriority
                          ? const Color(0xFFB91C1C)
                          : AppColors.textSecondary,
                    ),
                  ),
                ],
              ),
              const SizedBox(height: 6),
              Text(
                task.overdue
                    ? '${task.statusLabel} · ${task.daysOverdue} ${task.daysOverdue == 1 ? 'day' : 'days'} overdue'
                    : task.statusLabel,
                style: TextStyle(color: statusColor, fontWeight: FontWeight.w700),
              ),
              if (mine && task.description.isNotEmpty) ...[
                const SizedBox(height: 8),
                Text(task.description),
              ],
              const SizedBox(height: 12),
              _PersonLine(
                caption: 'Assigned By',
                name: task.assignedByName,
                designation: task.assignedByDesignation,
                initials: task.assignedByInitials,
                photoUrl: task.assignedByPhotoUrl,
              ),
              const Padding(
                padding: EdgeInsets.symmetric(vertical: 4),
                child: Icon(Icons.arrow_downward_rounded, size: 18),
              ),
              _PersonLine(
                caption: 'Assigned To',
                name: task.assigneeName,
                designation: task.assigneeDesignation,
                initials: task.assigneeInitials,
                photoUrl: task.assigneePhotoUrl,
              ),
              const SizedBox(height: 10),
              Text(
                '${task.centerName} · Assigned ${task.assignedAtLabel.isEmpty ? task.assignedDateLabel : task.assignedAtLabel} · Due ${task.dueDateLabel}',
                style: Theme.of(context).textTheme.bodySmall,
              ),
              if (task.completedAtLabel.isNotEmpty)
                Text(
                  'Completed ${task.completedAtLabel}',
                  style: Theme.of(context).textTheme.bodySmall,
                ),
              const SizedBox(height: 10),
              Wrap(
                spacing: 8,
                children: [
                  if (onOpen != null)
                    TextButton(
                      onPressed: onOpen,
                      child: const Text('View Task Details'),
                    ),
                  if (mine && task.canComplete)
                    FilledButton(
                      onPressed: onToggle,
                      child: const Text('Mark Completed'),
                    ),
                ],
              ),
            ],
          ),
        ),
      ),
    );
  }
}

class _PersonLine extends StatelessWidget {
  const _PersonLine({
    required this.caption,
    required this.name,
    required this.designation,
    required this.initials,
    this.photoUrl,
  });

  final String caption;
  final String name;
  final String designation;
  final String initials;
  final String? photoUrl;

  @override
  Widget build(BuildContext context) {
    return Row(
      children: [
        CircleAvatar(
          radius: 18,
          backgroundColor: const Color(0xFF15336B),
          backgroundImage:
              photoUrl != null && photoUrl!.isNotEmpty ? NetworkImage(photoUrl!) : null,
          child: photoUrl == null || photoUrl!.isEmpty
              ? Text(
                  initials.isEmpty ? 'U' : initials,
                  style: const TextStyle(color: Colors.white, fontSize: 12),
                )
              : null,
        ),
        const SizedBox(width: 10),
        Expanded(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(caption, style: Theme.of(context).textTheme.labelSmall),
              Text(name, style: const TextStyle(fontWeight: FontWeight.w700)),
              if (designation.isNotEmpty)
                Text(designation, style: Theme.of(context).textTheme.bodySmall),
            ],
          ),
        ),
      ],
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
