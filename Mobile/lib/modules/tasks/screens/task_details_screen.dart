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
  bool _saving = false;

  @override
  void initState() {
    super.initState();
    _future = _load();
  }

  @override
  void dispose() {
    _remarks.dispose();
    super.dispose();
  }

  Future<TaskItem> _load() async {
    if (widget.previewTask != null) return widget.previewTask!;
    return (await TaskApi.create()).show(widget.taskId);
  }

  Future<void> _complete() async {
    setState(() => _saving = true);
    try {
      await (await TaskApi.create()).complete(
        widget.taskId,
        remarks: _remarks.text.trim(),
      );
      if (!mounted) return;
      setState(() => _future = _load());
    } catch (error) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text(errorMessage(error))),
      );
    } finally {
      if (mounted) setState(() => _saving = false);
    }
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
                title: 'Completion Information',
                children: [
                  Text('Completed: ${task.completedAtLabel.isEmpty ? '—' : task.completedAtLabel}'),
                  Text('Completed By: ${task.completedByName.isEmpty ? '—' : task.completedByName}'),
                  Text('Remarks: ${task.completionRemarks.isEmpty ? '—' : task.completionRemarks}'),
                  Text(task.completionTimingLabel.isEmpty ? '—' : task.completionTimingLabel),
                  if (task.canComplete) ...[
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
                      onPressed: _saving ? null : _complete,
                      child: Text(_saving ? 'Saving…' : 'Mark Completed'),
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
