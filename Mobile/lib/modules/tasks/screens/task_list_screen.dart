import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';

import '../../../core/api/api_errors.dart';
import '../../../core/widgets/design/pg_empty_state.dart';
import '../../../core/widgets/design/pg_scaffold.dart';
import '../api/task_api.dart';
import '../widgets/task_checklist.dart';

class TaskListScreen extends StatefulWidget {
  const TaskListScreen({
    super.key,
    required this.mine,
    this.initialStatus = 'all',
    this.initialAssignment = 'all',
    this.previewTasks,
    this.previewCenters = const [],
    this.previewPeople = const [],
    this.title,
  });

  final bool mine;
  final String initialStatus;
  final String initialAssignment;
  final List<TaskItem>? previewTasks;
  final List<TaskPerson> previewCenters;
  final List<TaskPerson> previewPeople;
  final String? title;

  @override
  State<TaskListScreen> createState() => _TaskListScreenState();
}

class _TaskListScreenState extends State<TaskListScreen> {
  late Future<List<TaskItem>> _future;
  late String _filter;
  late String _assignment;
  final _search = TextEditingController();
  List<TaskPerson> _centers = const [];
  List<TaskPerson> _people = const [];
  int? _centerId;
  int? _assignedById;
  int? _assigneeId;
  String _role = '';
  String _priority = '';
  DateTime? _from;
  DateTime? _to;

  @override
  void initState() {
    super.initState();
    _filter = widget.initialStatus;
    _assignment = widget.initialAssignment;
    _centers = widget.previewCenters;
    _people = widget.previewPeople;
    _future = _load();
    if (!widget.mine && widget.previewTasks == null) {
      _loadScope();
    }
  }

  @override
  void dispose() {
    _search.dispose();
    super.dispose();
  }

  Future<void> _loadScope() async {
    try {
      final data = await (await TaskApi.create()).scope();
      if (!mounted) return;
      setState(() {
        _centers = (data['centers'] as List? ?? const [])
            .whereType<Map>()
            .map((row) => TaskPerson.fromJson(Map<String, dynamic>.from(row)))
            .toList();
        _people = (data['people'] as List? ?? const [])
            .whereType<Map>()
            .map((row) => TaskPerson.fromJson(Map<String, dynamic>.from(row)))
            .toList();
      });
    } catch (_) {}
  }

  Future<List<TaskItem>> _load() async {
    if (widget.previewTasks != null) return widget.previewTasks!;
    final client = await TaskApi.create();
    if (widget.mine) {
      return client.mine(filter: _filter);
    }
    return client.team(
      assignment: _assignment,
      status: _filter,
      centerId: _centerId,
      assignedByUserId: _assignedById,
      assigneeUserId: _assigneeId,
      search: _search.text.trim(),
      priority: _priority,
      role: _role,
      from: _from == null ? null : _iso(_from!),
      to: _to == null ? null : _iso(_to!),
    );
  }

  String _iso(DateTime value) =>
      '${value.year.toString().padLeft(4, '0')}-${value.month.toString().padLeft(2, '0')}-${value.day.toString().padLeft(2, '0')}';

  Future<void> _reload() async {
    final next = _load();
    setState(() => _future = next);
    await next;
  }

  void _reset() {
    setState(() {
      _assignment = 'all';
      _filter = 'all';
      _centerId = null;
      _assignedById = null;
      _assigneeId = null;
      _role = '';
      _priority = '';
      _from = null;
      _to = null;
      _search.clear();
      _future = _load();
    });
  }

  Future<void> _pickDate({required bool from}) async {
    final picked = await showDatePicker(
      context: context,
      initialDate: (from ? _from : _to) ?? DateTime.now(),
      firstDate: DateTime(2024),
      lastDate: DateTime(2030),
    );
    if (picked == null) return;
    setState(() {
      if (from) {
        _from = picked;
      } else {
        _to = picked;
      }
      _future = _load();
    });
  }

  Future<void> _complete(TaskItem task) async {
    if (!task.canComplete) return;
    final remarks = TextEditingController();
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: const Text('Complete task'),
        content: TextField(
          controller: remarks,
          decoration: const InputDecoration(labelText: 'Completion remarks'),
          maxLines: 3,
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(context, false),
            child: const Text('Cancel'),
          ),
          FilledButton(
            onPressed: () => Navigator.pop(context, true),
            child: const Text('Mark Completed'),
          ),
        ],
      ),
    );
    if (confirmed != true) return;
    await (await TaskApi.create()).complete(task.id, remarks: remarks.text.trim());
    if (!mounted) return;
    await _reload();
  }

  @override
  Widget build(BuildContext context) {
    return PgPageScaffold(
      title: widget.title ?? (widget.mine ? 'My Tasks' : 'All Team Tasks'),
      showBack: true,
      body: RefreshIndicator(
        onRefresh: _reload,
        child: FutureBuilder<List<TaskItem>>(
          future: _future,
          builder: (context, snapshot) {
            if (snapshot.connectionState != ConnectionState.done) {
              return const PgLoadingState();
            }
            if (snapshot.hasError) {
              return ListView(
                physics: const AlwaysScrollableScrollPhysics(),
                children: [
                  PgErrorState(
                    message: errorMessage(snapshot.error),
                    onRetry: _reload,
                  ),
                ],
              );
            }
            return TaskListPadding(
              child: Column(
                children: [
                  if (!widget.mine) ...[
                    TextField(
                      controller: _search,
                      decoration: const InputDecoration(
                        labelText: 'Search title or employee',
                        border: OutlineInputBorder(),
                      ),
                      onSubmitted: (_) => _reload(),
                    ),
                    const SizedBox(height: 12),
                    DropdownButtonFormField<int>(
                      initialValue: _centerId,
                      isExpanded: true,
                      decoration: const InputDecoration(
                        labelText: 'Center',
                        border: OutlineInputBorder(),
                      ),
                      items: [
                        const DropdownMenuItem(value: null, child: Text('All centers')),
                        for (final center in _centers)
                          DropdownMenuItem(
                            value: center.id,
                            child: Text(center.name, overflow: TextOverflow.ellipsis),
                          ),
                      ],
                      onChanged: (value) {
                        setState(() {
                          _centerId = value;
                          _future = _load();
                        });
                      },
                    ),
                    const SizedBox(height: 12),
                    DropdownButtonFormField<int>(
                      initialValue: _assignedById,
                      isExpanded: true,
                      decoration: const InputDecoration(
                        labelText: 'Assigned By',
                        border: OutlineInputBorder(),
                      ),
                      items: [
                        const DropdownMenuItem(value: null, child: Text('Anyone')),
                        for (final person in _people)
                          DropdownMenuItem(
                            value: person.id,
                            child: Text(
                              '${person.name} · ${person.designation}',
                              overflow: TextOverflow.ellipsis,
                            ),
                          ),
                      ],
                      onChanged: (value) {
                        setState(() {
                          _assignedById = value;
                          _future = _load();
                        });
                      },
                    ),
                    const SizedBox(height: 12),
                    DropdownButtonFormField<int>(
                      initialValue: _assigneeId,
                      isExpanded: true,
                      decoration: const InputDecoration(
                        labelText: 'Assigned To',
                        border: OutlineInputBorder(),
                      ),
                      items: [
                        const DropdownMenuItem(value: null, child: Text('Anyone')),
                        for (final person in _people)
                          DropdownMenuItem(
                            value: person.id,
                            child: Text(
                              '${person.name} · ${person.designation}',
                              overflow: TextOverflow.ellipsis,
                            ),
                          ),
                      ],
                      onChanged: (value) {
                        setState(() {
                          _assigneeId = value;
                          _future = _load();
                        });
                      },
                    ),
                    const SizedBox(height: 12),
                    TextField(
                      decoration: const InputDecoration(
                        labelText: 'Role / Designation',
                        border: OutlineInputBorder(),
                      ),
                      onSubmitted: (value) {
                        setState(() {
                          _role = value.trim();
                          _future = _load();
                        });
                      },
                    ),
                    const SizedBox(height: 12),
                    DropdownButtonFormField<String>(
                      initialValue: _priority.isEmpty ? null : _priority,
                      isExpanded: true,
                      decoration: const InputDecoration(
                        labelText: 'Priority',
                        border: OutlineInputBorder(),
                      ),
                      items: const [
                        DropdownMenuItem(value: null, child: Text('All priorities')),
                        DropdownMenuItem(value: 'normal', child: Text('Normal')),
                        DropdownMenuItem(value: 'high', child: Text('High')),
                      ],
                      onChanged: (value) {
                        setState(() {
                          _priority = value ?? '';
                          _future = _load();
                        });
                      },
                    ),
                    const SizedBox(height: 12),
                    Row(
                      children: [
                        Expanded(
                          child: OutlinedButton(
                            onPressed: () => _pickDate(from: true),
                            child: Text(_from == null ? 'From date' : _iso(_from!)),
                          ),
                        ),
                        const SizedBox(width: 8),
                        Expanded(
                          child: OutlinedButton(
                            onPressed: () => _pickDate(from: false),
                            child: Text(_to == null ? 'To date' : _iso(_to!)),
                          ),
                        ),
                      ],
                    ),
                    Align(
                      alignment: Alignment.centerLeft,
                      child: TextButton(
                        onPressed: _reset,
                        child: const Text('Reset Filters'),
                      ),
                    ),
                  ],
                  TaskChecklist(
                    tasks: snapshot.data ?? const [],
                    filter: _filter,
                    mine: widget.mine,
                    assignment: widget.mine ? null : _assignment,
                    onAssignment: widget.mine
                        ? null
                        : (value) {
                            setState(() {
                              _assignment = value;
                              _future = _load();
                            });
                          },
                    onFilter: (value) {
                      setState(() {
                        _filter = value;
                        _future = _load();
                      });
                    },
                    onToggle: _complete,
                    onOpen: (task) => context.push('/tasks/${task.id}'),
                  ),
                ],
              ),
            );
          },
        ),
      ),
    );
  }
}
