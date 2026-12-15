import 'package:flutter/material.dart';
import 'package:intl/intl.dart';

import '../../../core/api/api_errors.dart';
import '../../../core/design/app_colors.dart';
import '../../../core/design/app_spacing.dart';
import '../../../core/widgets/design/pg_empty_state.dart';
import '../../../core/widgets/design/pg_scaffold.dart';
import '../api/task_api.dart';

class AssignTaskScreen extends StatefulWidget {
  const AssignTaskScreen({super.key});

  @override
  State<AssignTaskScreen> createState() => _AssignTaskScreenState();
}

class _AssignTaskScreenState extends State<AssignTaskScreen> {
  final _title = TextEditingController();
  final _description = TextEditingController();
  late Future<List<TaskPerson>> _centers;
  Future<List<TaskPerson>>? _assignees;
  int? _centerId;
  int? _assigneeId;
  DateTime? _dueDate;
  String _priority = 'normal';
  bool _saving = false;

  @override
  void initState() {
    super.initState();
    _centers = _loadCenters();
  }

  @override
  void dispose() {
    _title.dispose();
    _description.dispose();
    super.dispose();
  }

  Future<List<TaskPerson>> _loadCenters() async {
    return (await TaskApi.create()).centers();
  }

  Future<void> _pickCenter(int? id) async {
    setState(() {
      _centerId = id;
      _assigneeId = null;
      _assignees = id == null
          ? null
          : TaskApi.create().then((api) => api.assignees(id));
    });
  }

  Future<void> _pickDate() async {
    final now = DateTime.now();
    final picked = await showDatePicker(
      context: context,
      initialDate: _dueDate ?? now,
      firstDate: DateTime(now.year - 1),
      lastDate: DateTime(now.year + 3),
    );
    if (picked == null) return;
    setState(() => _dueDate = picked);
  }

  Future<void> _save() async {
    final title = _title.text.trim();
    if (title.isEmpty || _centerId == null || _assigneeId == null || _dueDate == null) {
      _message('Enter the title, center, assignee, and due date.');
      return;
    }
    setState(() => _saving = true);
    try {
      await (await TaskApi.create()).assign(
        centerId: _centerId!,
        assigneeId: _assigneeId!,
        title: title,
        description: _description.text.trim(),
        dueDate: DateFormat('yyyy-MM-dd').format(_dueDate!),
        priority: _priority,
      );
      if (!mounted) return;
      _title.clear();
      _description.clear();
      setState(() {
        _centerId = null;
        _assigneeId = null;
        _assignees = null;
        _dueDate = null;
        _priority = 'normal';
      });
      _message('Task assigned.');
    } catch (error) {
      if (!mounted) return;
      _message(errorMessage(error));
    } finally {
      if (mounted) setState(() => _saving = false);
    }
  }

  void _message(String text) {
    ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(text)));
  }

  @override
  Widget build(BuildContext context) {
    return PgPageScaffold(
      title: 'Assign Task',
      showBack: true,
      body: FutureBuilder<List<TaskPerson>>(
        future: _centers,
        builder: (context, snapshot) {
          if (snapshot.connectionState != ConnectionState.done) {
            return const PgLoadingState();
          }
          if (snapshot.hasError) {
            return PgErrorState(
              message: errorMessage(snapshot.error),
              onRetry: () => setState(() => _centers = _loadCenters()),
            );
          }
          final centers = snapshot.data ?? const <TaskPerson>[];
          return ListView(
            padding: const EdgeInsets.all(AppSpacing.screenPadding),
            children: [
              TextField(
                controller: _title,
                decoration: const InputDecoration(
                  labelText: 'Task Title',
                  border: OutlineInputBorder(),
                ),
              ),
              const SizedBox(height: 12),
              TextField(
                controller: _description,
                minLines: 3,
                maxLines: 5,
                decoration: const InputDecoration(
                  labelText: 'Description',
                  border: OutlineInputBorder(),
                ),
              ),
              const SizedBox(height: 12),
              DropdownButtonFormField<int>(
                initialValue: _centerId,
                decoration: const InputDecoration(
                  labelText: 'Center',
                  border: OutlineInputBorder(),
                ),
                items: [
                  for (final center in centers)
                    DropdownMenuItem(value: center.id, child: Text(center.name)),
                ],
                onChanged: _pickCenter,
              ),
              const SizedBox(height: 12),
              FutureBuilder<List<TaskPerson>>(
                future: _assignees,
                builder: (context, people) {
                  final rows = people.data ?? const <TaskPerson>[];
                  return DropdownButtonFormField<int>(
                    key: ValueKey(_centerId),
                    initialValue: _assigneeId,
                    decoration: const InputDecoration(
                      labelText: 'Assigned To',
                      border: OutlineInputBorder(),
                    ),
                    items: [
                      for (final person in rows)
                        DropdownMenuItem(
                          value: person.id,
                          child: Text(person.name),
                        ),
                    ],
                    onChanged: _centerId == null
                        ? null
                        : (value) => setState(() => _assigneeId = value),
                  );
                },
              ),
              const SizedBox(height: 12),
              OutlinedButton.icon(
                onPressed: _pickDate,
                icon: const Icon(Icons.event_rounded),
                label: Text(
                  _dueDate == null
                      ? 'Due Date'
                      : 'Due ${DateFormat('d MMM yyyy').format(_dueDate!)}',
                ),
              ),
              const SizedBox(height: 12),
              SegmentedButton<String>(
                segments: const [
                  ButtonSegment(value: 'normal', label: Text('Normal')),
                  ButtonSegment(value: 'high', label: Text('High')),
                ],
                selected: {_priority},
                onSelectionChanged: (value) {
                  setState(() => _priority = value.first);
                },
              ),
              const SizedBox(height: 8),
              Text(
                'Assigned by you on today\'s date.',
                style: Theme.of(context).textTheme.bodySmall?.copyWith(
                      color: AppColors.textSecondary,
                    ),
              ),
              const SizedBox(height: 16),
              FilledButton(
                onPressed: _saving ? null : _save,
                child: Text(_saving ? 'Assigning…' : 'Assign Task'),
              ),
            ],
          );
        },
      ),
    );
  }
}
