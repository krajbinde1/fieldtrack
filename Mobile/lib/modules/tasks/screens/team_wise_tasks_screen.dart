import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';

import '../../../core/api/api_errors.dart';
import '../../../core/widgets/design/pg_empty_state.dart';
import '../../../core/widgets/design/pg_scaffold.dart';
import '../api/task_api.dart';
import '../widgets/task_checklist.dart';

class TeamWiseTasksScreen extends StatefulWidget {
  const TeamWiseTasksScreen({
    super.key,
    this.userId,
    this.previewPeople,
    this.previewDetail,
  });

  final int? userId;
  final List<TaskPerson>? previewPeople;
  final Map<String, dynamic>? previewDetail;

  @override
  State<TeamWiseTasksScreen> createState() => _TeamWiseTasksScreenState();
}

class _TeamWiseTasksScreenState extends State<TeamWiseTasksScreen> {
  late Future<dynamic> _future;
  List<TaskPerson> _centers = const [];
  List<TaskPerson> _people = const [];
  int? _centerId;
  int? _assigneeId;
  String _role = '';
  String _status = 'all';
  String _priority = '';

  @override
  void initState() {
    super.initState();
    _future = _load();
    if (widget.previewPeople == null && widget.previewDetail == null) {
      _loadScope();
    }
  }

  Map<String, dynamic> get _filters => {
        if (_centerId != null) 'center_id': _centerId,
        if (_assigneeId != null) 'assignee_user_id': _assigneeId,
        if (_role.isNotEmpty) 'role': _role,
        'status': _status,
        if (_priority.isNotEmpty) 'priority': _priority,
      };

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

  Future<dynamic> _load() async {
    if (widget.userId != null && widget.previewDetail != null) {
      return widget.previewDetail;
    }
    if (widget.userId == null && widget.previewPeople != null) {
      return widget.previewPeople;
    }
    final api = await TaskApi.create();
    if (widget.userId != null) {
      return api.personDetail(widget.userId!, filters: _filters);
    }
    return api.teamSummaries(filters: _filters);
  }

  void _reload() => setState(() => _future = _load());

  @override
  Widget build(BuildContext context) {
    final bottom = MediaQuery.paddingOf(context).bottom;
    return PgPageScaffold(
      title: widget.userId == null ? 'Team-wise Tasks' : 'Employee Tasks',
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
                DropdownButtonFormField<int>(
                  initialValue: _centerId,
                  decoration: const InputDecoration(
                    labelText: 'Center',
                    border: OutlineInputBorder(),
                  ),
                  items: [
                    const DropdownMenuItem(value: null, child: Text('All centers')),
                    for (final center in _centers)
                      DropdownMenuItem(value: center.id, child: Text(center.name)),
                  ],
                  onChanged: (value) {
                    _centerId = value;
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
          if (widget.userId == null) {
            final people = snapshot.data as List<TaskPerson>;
            return ListView(
              padding: EdgeInsets.fromLTRB(16, 16, 16, 24 + bottom),
              children: [
                filters,
                for (final person in people)
                  Card(
                    child: ListTile(
                      leading: CircleAvatar(
                        backgroundColor: const Color(0xFF15336B),
                        backgroundImage: person.photoUrl != null && person.photoUrl!.isNotEmpty
                            ? NetworkImage(person.photoUrl!)
                            : null,
                        child: person.photoUrl == null || person.photoUrl!.isEmpty
                            ? Text(
                                person.initials.isEmpty ? 'U' : person.initials,
                                style: const TextStyle(color: Colors.white),
                              )
                            : null,
                      ),
                      title: Text(person.name),
                      subtitle: Text(
                        '${person.designation} · ${person.centerLabel}\nTotal ${person.total} · Pending ${person.pending} · Completed ${person.completed} · Overdue ${person.overdue}',
                      ),
                      isThreeLine: true,
                      onTap: () => context.push('/tasks/people/${person.id}'),
                    ),
                  ),
              ],
            );
          }

          final detail = Map<String, dynamic>.from(snapshot.data as Map);
          final person = Map<String, dynamic>.from(detail['person'] as Map? ?? {});
          final tasks = (detail['tasks'] as List? ?? const [])
              .whereType<Map>()
              .map((row) => TaskItem.fromJson(Map<String, dynamic>.from(row)))
              .toList();
          return ListView(
            padding: EdgeInsets.fromLTRB(16, 16, 16, 24 + bottom),
            children: [
              filters,
              Text(
                '${person['name'] ?? ''}',
                style: const TextStyle(fontSize: 20, fontWeight: FontWeight.w700),
              ),
              Text('${person['designation'] ?? ''}'),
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
