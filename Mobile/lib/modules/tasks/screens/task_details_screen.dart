import 'package:flutter/material.dart';

import '../../../core/api/api_errors.dart';
import '../../../core/widgets/design/pg_empty_state.dart';
import '../../../core/widgets/design/pg_scaffold.dart';
import '../api/task_api.dart';

class TaskDetailsScreen extends StatefulWidget {
  const TaskDetailsScreen({super.key, required this.taskId, this.previewTask});

  final int taskId;
  final TaskItem? previewTask;

  @override
  State<TaskDetailsScreen> createState() => _TaskDetailsScreenState();
}

class _TaskDetailsScreenState extends State<TaskDetailsScreen> {
  late Future<TaskItem> _future;
  final _remarks = TextEditingController();
  final _stepTitle = TextEditingController();
  bool _saving = false;
  bool _stepBusy = false;

  @override
  void initState() {
    super.initState();
    _future = _load();
  }

  @override
  void dispose() {
    _remarks.dispose();
    _stepTitle.dispose();
    super.dispose();
  }

  Future<TaskItem> _load() async {
    if (widget.previewTask != null) return widget.previewTask!;
    return (await TaskApi.create()).show(widget.taskId);
  }

  Future<void> _reload() async {
    setState(() => _future = _load());
    await _future;
  }

  Future<void> _complete() async {
    setState(() => _saving = true);
    try {
      await (await TaskApi.create()).complete(
        widget.taskId,
        remarks: _remarks.text.trim(),
      );
      if (!mounted) return;
      await _reload();
    } catch (error) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text(errorMessage(error))),
      );
    } finally {
      if (mounted) setState(() => _saving = false);
    }
  }

  Future<void> _runStep(Future<TaskItem> Function(TaskApi api) action) async {
    if (_stepBusy || widget.previewTask != null) return;
    setState(() => _stepBusy = true);
    try {
      await action(await TaskApi.create());
      if (!mounted) return;
      await _reload();
    } catch (error) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text(errorMessage(error))),
      );
    } finally {
      if (mounted) setState(() => _stepBusy = false);
    }
  }

  Future<void> _addStep() async {
    final title = _stepTitle.text.trim();
    if (title.isEmpty) return;
    await _runStep((api) => api.addStep(widget.taskId, title));
    if (mounted) _stepTitle.clear();
  }

  Future<void> _renameStep(TaskStepItem step) async {
    final controller = TextEditingController(text: step.title);
    final next = await showDialog<String>(
      context: context,
      builder: (context) => AlertDialog(
        title: const Text('Edit step'),
        content: TextField(
          controller: controller,
          autofocus: false,
          decoration: const InputDecoration(labelText: 'Step name'),
        ),
        actions: [
          TextButton(onPressed: () => Navigator.pop(context), child: const Text('Cancel')),
          FilledButton(
            onPressed: () => Navigator.pop(context, controller.text.trim()),
            child: const Text('Save'),
          ),
        ],
      ),
    );
    controller.dispose();
    if (next == null || next.isEmpty || next == step.title) return;
    await _runStep((api) => api.updateStep(widget.taskId, step.id, title: next));
  }

  Future<void> _deleteStep(TaskStepItem step) async {
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: const Text('Delete step'),
        content: Text('Delete "${step.title}"?'),
        actions: [
          TextButton(onPressed: () => Navigator.pop(context, false), child: const Text('Cancel')),
          FilledButton(onPressed: () => Navigator.pop(context, true), child: const Text('Delete')),
        ],
      ),
    );
    if (confirmed != true) return;
    await _runStep((api) => api.deleteStep(widget.taskId, step.id));
  }

  Future<void> _moveStep(TaskItem task, int index, int direction) async {
    final target = index + direction;
    if (target < 0 || target >= task.steps.length) return;
    final ids = task.steps.map((step) => step.id).toList();
    final current = ids[index];
    ids[index] = ids[target];
    ids[target] = current;
    await _runStep((api) => api.reorderSteps(widget.taskId, ids));
  }

  @override
  Widget build(BuildContext context) {
    final bottom = MediaQuery.paddingOf(context).bottom;
    final keyboard = MediaQuery.viewInsetsOf(context).bottom;
    return PgPageScaffold(
      title: 'Task Details',
      showBack: true,
      body: FutureBuilder<TaskItem>(
        future: _future,
        builder: (context, snapshot) {
          if (snapshot.connectionState != ConnectionState.done) {
            return const PgLoadingState();
          }
          if (snapshot.hasError) {
            return PgErrorState(
              message: errorMessage(snapshot.error),
              onRetry: () => setState(() => _future = _load()),
            );
          }
          final task = snapshot.data!;
          final canComplete = task.canComplete && task.stepsReady;
          return ListView(
            padding: EdgeInsets.fromLTRB(16, 16, 16, 24 + bottom + keyboard),
            children: [
              _Section(
                title: 'Task Information',
                children: [
                  Text(task.referenceNumber, style: const TextStyle(fontWeight: FontWeight.w700)),
                  Text(task.title, style: const TextStyle(fontSize: 20, fontWeight: FontWeight.w700)),
                  Text(task.description.isEmpty ? 'No description provided.' : task.description),
                  Text('${task.centerName} · ${task.priorityLabel} · ${task.statusLabel}'),
                  if (task.overdue)
                    Text(
                      '${task.daysOverdue} ${task.daysOverdue == 1 ? 'day' : 'days'} overdue',
                      style: const TextStyle(color: Color(0xFFB91C1C), fontWeight: FontWeight.w700),
                    ),
                  if (task.hasSteps) ...[
                    Text(
                      task.progressLabel.isEmpty
                          ? '${task.stepsCompleted}/${task.stepsTotal} Steps Completed — ${task.progressPercent}%'
                          : task.progressLabel,
                      style: const TextStyle(fontWeight: FontWeight.w700),
                    ),
                    ClipRRect(
                      borderRadius: BorderRadius.circular(99),
                      child: LinearProgressIndicator(
                        value: task.progressPercent.clamp(0, 100) / 100,
                        minHeight: 4,
                        backgroundColor: const Color(0xFFE2E8F0),
                        color: const Color(0xFF15803D),
                      ),
                    ),
                  ],
                ],
              ),
              _Section(
                title: 'Assignment Information',
                children: [
                  _PersonLine(
                    caption: 'Assigned By',
                    name: task.assignedByName,
                    designation: task.assignedByDesignation,
                    initials: task.assignedByInitials,
                    photoUrl: task.assignedByPhotoUrl,
                  ),
                  const Icon(Icons.arrow_downward_rounded, size: 18),
                  _PersonLine(
                    caption: 'Assigned To',
                    name: task.assigneeName,
                    designation: task.assigneeDesignation,
                    initials: task.assigneeInitials,
                    photoUrl: task.assigneePhotoUrl,
                  ),
                  Text('Assigned: ${task.assignedAtLabel}'),
                  Text('Due: ${task.dueDateLabel}'),
                ],
              ),
              _Section(
                title: 'Task Steps',
                children: [
                  if (task.steps.isEmpty)
                    const Text('No steps yet. Steps are optional.'),
                  for (var i = 0; i < task.steps.length; i++)
                    _StepRow(
                      step: task.steps[i],
                      canManage: task.canManageSteps && !_stepBusy,
                      onToggle: () => _runStep(
                        (api) => api.updateStep(
                          widget.taskId,
                          task.steps[i].id,
                          status: task.steps[i].completed ? 'pending' : 'completed',
                        ),
                      ),
                      onStatus: (status) => _runStep(
                        (api) => api.updateStep(widget.taskId, task.steps[i].id, status: status),
                      ),
                      onEdit: () => _renameStep(task.steps[i]),
                      onDelete: task.steps[i].completed ? null : () => _deleteStep(task.steps[i]),
                      onMoveUp: i == 0 ? null : () => _moveStep(task, i, -1),
                      onMoveDown: i == task.steps.length - 1 ? null : () => _moveStep(task, i, 1),
                    ),
                  if (task.canManageSteps) ...[
                    const SizedBox(height: 8),
                    TextField(
                      controller: _stepTitle,
                      enabled: !_stepBusy,
                      decoration: const InputDecoration(
                        labelText: 'Add Step',
                        hintText: 'Enter a step name',
                        border: OutlineInputBorder(),
                        isDense: true,
                      ),
                      onSubmitted: (_) => _addStep(),
                    ),
                    const SizedBox(height: 8),
                    Align(
                      alignment: Alignment.centerLeft,
                      child: FilledButton(
                        onPressed: _stepBusy ? null : _addStep,
                        child: Text(_stepBusy ? 'Saving…' : 'Add Step'),
                      ),
                    ),
                  ],
                ],
              ),
              _Section(
                title: 'Completion Information',
                children: [
                  Text('Completed: ${task.completedAtLabel.isEmpty ? '—' : task.completedAtLabel}'),
                  Text('Completed By: ${task.completedByName.isEmpty ? '—' : task.completedByName}'),
                  Text('Remarks: ${task.completionRemarks.isEmpty ? '—' : task.completionRemarks}'),
                  Text(task.completionTimingLabel.isEmpty ? '—' : task.completionTimingLabel),
                  if (task.canComplete) ...[
                    if (!task.stepsReady)
                      const Text('Complete every step before marking this task as completed.'),
                    const SizedBox(height: 8),
                    TextField(
                      controller: _remarks,
                      maxLines: 3,
                      decoration: const InputDecoration(
                        labelText: 'Completion remarks',
                        border: OutlineInputBorder(),
                      ),
                    ),
                    const SizedBox(height: 12),
                    FilledButton(
                      onPressed: _saving || !canComplete ? null : _complete,
                      child: Text(_saving ? 'Saving…' : 'Mark Task as Completed'),
                    ),
                  ],
                ],
              ),
              _Section(
                title: 'Activity History',
                children: [
                  if (task.events.isEmpty) const Text('No recorded history.'),
                  for (final event in task.events)
                    Padding(
                      padding: const EdgeInsets.only(bottom: 8),
                      child: Text(
                        '${event.label} · ${event.actorName.isEmpty ? 'System' : event.actorName} · ${event.createdAtLabel}',
                      ),
                    ),
                ],
              ),
            ],
          );
        },
      ),
    );
  }
}

class _StepRow extends StatelessWidget {
  const _StepRow({
    required this.step,
    required this.canManage,
    required this.onToggle,
    required this.onStatus,
    required this.onEdit,
    this.onDelete,
    this.onMoveUp,
    this.onMoveDown,
  });

  final TaskStepItem step;
  final bool canManage;
  final VoidCallback onToggle;
  final ValueChanged<String> onStatus;
  final VoidCallback onEdit;
  final VoidCallback? onDelete;
  final VoidCallback? onMoveUp;
  final VoidCallback? onMoveDown;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.only(bottom: 8),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Checkbox(
                value: step.completed,
                onChanged: canManage ? (_) => onToggle() : null,
              ),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(step.title, style: const TextStyle(fontWeight: FontWeight.w700)),
                    Text(
                      [
                        step.statusLabel,
                        if (step.completedAtLabel.isNotEmpty) step.completedAtLabel,
                        if (step.completedByName.isNotEmpty) step.completedByName,
                      ].join(' · '),
                      style: Theme.of(context).textTheme.bodySmall,
                    ),
                  ],
                ),
              ),
              if (canManage) ...[
                IconButton(
                  visualDensity: VisualDensity.compact,
                  onPressed: onMoveUp,
                  icon: const Icon(Icons.keyboard_arrow_up_rounded),
                ),
                IconButton(
                  visualDensity: VisualDensity.compact,
                  onPressed: onMoveDown,
                  icon: const Icon(Icons.keyboard_arrow_down_rounded),
                ),
                IconButton(
                  visualDensity: VisualDensity.compact,
                  onPressed: onEdit,
                  icon: const Icon(Icons.edit_outlined, size: 18),
                ),
                if (onDelete != null)
                  IconButton(
                    visualDensity: VisualDensity.compact,
                    onPressed: onDelete,
                    icon: const Icon(Icons.delete_outline_rounded, size: 18),
                  ),
              ],
            ],
          ),
          if (canManage)
            Wrap(
              spacing: 6,
              children: [
                for (final item in const [
                  ('pending', 'Pending'),
                  ('in_progress', 'In Progress'),
                  ('completed', 'Completed'),
                ])
                  ChoiceChip(
                    label: Text(item.$2),
                    selected: step.status == item.$1,
                    onSelected: (_) => onStatus(item.$1),
                    visualDensity: VisualDensity.compact,
                  ),
              ],
            ),
        ],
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

class _Section extends StatelessWidget {
  const _Section({required this.title, required this.children});

  final String title;
  final List<Widget> children;

  @override
  Widget build(BuildContext context) {
    return Card(
      margin: const EdgeInsets.only(bottom: 12),
      child: Padding(
        padding: const EdgeInsets.all(16),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(title, style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 16)),
            const SizedBox(height: 8),
            ...children.map(
              (child) => Padding(
                padding: const EdgeInsets.only(bottom: 6),
                child: child,
              ),
            ),
          ],
        ),
      ),
    );
  }
}
