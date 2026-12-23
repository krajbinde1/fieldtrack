import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';

import '../../../core/api/api_errors.dart';
import '../../../core/widgets/design/pg_empty_state.dart';
import '../../../core/widgets/design/pg_scaffold.dart';
import '../api/task_api.dart';
import '../widgets/task_checklist.dart';

class CenterWiseTasksScreen extends StatefulWidget {
  const CenterWiseTasksScreen({
    super.key,
    this.centerId,
    this.previewCenters,
    this.previewDetail,
  });

  final int? centerId;
  final List<TaskPerson>? previewCenters;
  final Map<String, dynamic>? previewDetail;

  @override
  State<CenterWiseTasksScreen> createState() => _CenterWiseTasksScreenState();
}

class _CenterWiseTasksScreenState extends State<CenterWiseTasksScreen> {
  late Future<dynamic> _future;
  String _status = 'all';
  String _role = '';
  String _priority = '';
  int? _assigneeId;
  List<TaskPerson> _people = const [];

  @override
  void initState() {
    super.initState();
    _future = _load();
    if (widget.previewCenters == null && widget.previewDetail == null) {
      _loadPeople();
    }
  }

  Map<String, dynamic> get _filters => {
        'status': _status,
        if (_assigneeId != null) 'assignee_user_id': _assigneeId,
        if (_role.isNotEmpty) 'role': _role,
        if (_priority.isNotEmpty) 'priority': _priority,
      };

  Future<void> _loadPeople() async {
    try {
      final data = await (await TaskApi.create()).scope();
      if (!mounted) return;
      setState(() {
        _people = (data['people'] as List? ?? const [])
            .whereType<Map>()
            .map((row) => TaskPerson.fromJson(Map<String, dynamic>.from(row)))
            .toList();
      });
    } catch (_) {}
  }

  Future<dynamic> _load() async {
    if (widget.centerId != null && widget.previewDetail != null) {
      return widget.previewDetail;
    }
    if (widget.centerId == null && widget.previewCenters != null) {
      return widget.previewCenters;
    }
    final api = await TaskApi.create();
    if (widget.centerId != null) {
      return api.centerDetail(widget.centerId!, filters: _filters);
    }
    return api.centerSummaries(filters: _filters);
  }

  void _reload() => setState(() => _future = _load());

  @override
  Widget build(BuildContext context) {
    final bottom = MediaQuery.paddingOf(context).bottom;
    return PgPageScaffold(
      title: widget.centerId == null ? 'Center-wise Tasks' : 'Center Tasks',
      showBack: true,
      body: FutureBuilder<dynamic>(
        future: _future,
        builder: (context, snapshot) {
          if (snapshot.connectionState != ConnectionState.done) {
            return const PgLoadingState();
          }
          if (snapshot.hasError) {
            return PgErrorState(
              message: errorMessage(snapshot.error),
              onRetry: _reload,
            );
          }
          final filters = Padding(
            padding: const EdgeInsets.only(bottom: 12),
            child: Column(
              children: [
                DropdownButtonFormField<String>(
                  initialValue: _status,
                  decoration: const InputDecoration(
                    labelText: 'Status',
                    border: OutlineInputBorder(),
                  ),
                  items: const [
                    DropdownMenuItem(value: 'all', child: Text('All')),
                    DropdownMenuItem(value: 'pending', child: Text('Pending')),
                    DropdownMenuItem(value: 'completed', child: Text('Completed')),
                    DropdownMenuItem(value: 'overdue', child: Text('Overdue')),
                  ],
                  onChanged: (value) {
                    _status = value ?? 'all';
                    _reload();
                  },
                ),
                const SizedBox(height: 8),
                DropdownButtonFormField<int>(
                  initialValue: _assigneeId,
                  decoration: const InputDecoration(
                    labelText: 'Employee',
                    border: OutlineInputBorder(),
                  ),
                  items: [
                    const DropdownMenuItem(value: null, child: Text('All employees')),
                    for (final person in _people)
                      DropdownMenuItem(value: person.id, child: Text(person.name)),
                  ],
                  onChanged: (value) {
                    _assigneeId = value;
                    _reload();
                  },
                ),
                const SizedBox(height: 8),
                TextField(
                  decoration: const InputDecoration(
                    labelText: 'Role / Designation',
                    border: OutlineInputBorder(),
                  ),
                  onSubmitted: (value) {
                    _role = value.trim();
                    _reload();
                  },
                ),
                const SizedBox(height: 8),
                DropdownButtonFormField<String>(
                  initialValue: _priority.isEmpty ? 'all' : _priority,
                  decoration: const InputDecoration(
                    labelText: 'Priority',
                    border: OutlineInputBorder(),
                  ),
                  items: const [
                    DropdownMenuItem(value: 'all', child: Text('All priorities')),
                    DropdownMenuItem(value: 'normal', child: Text('Normal')),
                    DropdownMenuItem(value: 'high', child: Text('High')),
                  ],
                  onChanged: (value) {
                    _priority = value == 'all' ? '' : (value ?? '');
                    _reload();
                  },
                ),
              ],
            ),
          );
          if (widget.centerId == null) {
            final centers = snapshot.data as List<TaskPerson>;
            return ListView(
              padding: EdgeInsets.fromLTRB(16, 16, 16, 24 + bottom),
              children: [
                filters,
                for (final center in centers)
                  Card(
                    child: ListTile(
                      title: Text(center.name, style: const TextStyle(fontWeight: FontWeight.w700)),
                      subtitle: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(
                            'Total: ${center.total}  Pending: ${center.pending}  Completed: ${center.completed}  Overdue: ${center.overdue}',
                          ),
                          const SizedBox(height: 8),
                          LinearProgressIndicator(
                            value: center.total == 0 ? 0.0 : center.completed / center.total,
                          ),
                        ],
                      ),
                      onTap: () => context.push('/tasks/centers/${center.id}'),
                    ),
                  ),
              ],
            );
          }

          final detail = Map<String, dynamic>.from(snapshot.data as Map);
          final tasks = (detail['tasks'] as List? ?? const [])
              .whereType<Map>()
              .map((row) => TaskItem.fromJson(Map<String, dynamic>.from(row)))
              .toList();
          final employees = (detail['employees'] as List? ?? const [])
              .whereType<Map>()
              .map((row) => TaskPerson.fromJson(Map<String, dynamic>.from(row)))
              .toList();
          return ListView(
            padding: EdgeInsets.fromLTRB(16, 16, 16, 24 + bottom),
            children: [
              filters,
              Text(
                '${detail['center']?['name'] ?? ''}',
                style: const TextStyle(fontSize: 20, fontWeight: FontWeight.w700),
              ),
              const SizedBox(height: 12),
              for (final person in employees)
                ListTile(
                  leading: CircleAvatar(
                    backgroundColor: const Color(0xFF15336B),
                    child: Text(
                      person.initials.isEmpty ? 'U' : person.initials,
                      style: const TextStyle(color: Colors.white),
                    ),
                  ),
                  title: Text(person.name),
                  subtitle: Text(
                    '${person.designation} · Total ${person.total} · Pending ${person.pending} · Completed ${person.completed} · Overdue ${person.overdue}',
                  ),
                ),
              const SizedBox(height: 12),
              TaskChecklist(
                tasks: tasks,
                filter: 'all',
                mine: false,
                onFilter: (_) {},
                onToggle: (_) {},
                onOpen: (task) => context.push('/tasks/${task.id}'),
              ),
            ],
          );
        },
      ),
    );
  }
}
