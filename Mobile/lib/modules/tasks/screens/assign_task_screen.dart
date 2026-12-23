import 'package:flutter/material.dart';
import 'package:intl/intl.dart';

import '../../../core/api/api_errors.dart';
import '../../../core/widgets/design/pg_empty_state.dart';
import '../../../core/widgets/design/pg_scaffold.dart';
import '../api/task_api.dart';

class AssignTaskScreen extends StatefulWidget {
  const AssignTaskScreen({super.key, this.previewForm});

  final Map<String, dynamic>? previewForm;

  @override
  State<AssignTaskScreen> createState() => _AssignTaskScreenState();
}

class _AssignTaskScreenState extends State<AssignTaskScreen> {
  final _title = TextEditingController();
  final _description = TextEditingController();
  final _search = TextEditingController();
  late Future<Map<String, dynamic>> _form;
  List<TaskPerson> _centers = const [];
  List<TaskPerson> _roles = const [];
  List<TaskPerson> _people = const [];
  int? _centerId;
  String? _role;
  int? _assigneeId;
  DateTime? _dueDate;
  String _priority = 'normal';
  bool _saving = false;
  String _assignedBy = '';
  String _assignedByDesignation = '';
  String _assignedDate = '';

  @override
  void initState() {
    super.initState();
    _form = _loadForm();
  }

  @override
  void dispose() {
    _title.dispose();
    _description.dispose();
    _search.dispose();
    super.dispose();
  }

  Future<Map<String, dynamic>> _loadForm() async {
    final data = widget.previewForm ?? await (await TaskApi.create()).form();
    final centers = (data['centers'] as List? ?? const [])
        .whereType<Map>()
        .map((row) => TaskPerson.fromJson(Map<String, dynamic>.from(row)))
        .toList();
    final assignedBy = data['assigned_by'] is Map
        ? Map<String, dynamic>.from(data['assigned_by'] as Map)
        : const <String, dynamic>{};
    _centers = centers;
    _assignedBy = '${assignedBy['name'] ?? ''}';
    _assignedByDesignation = '${assignedBy['designation'] ?? ''}';
    _assignedDate = '${data['assigned_date_label'] ?? ''}';
    final selected = int.tryParse('${data['selected_center_id'] ?? ''}');
    if (selected != null && selected > 0) {
      _centerId = selected;
      if (widget.previewForm == null) {
        await _loadRoles(selected);
      } else {
        _roles = (data['roles'] as List? ?? const [])
            .whereType<Map>()
            .map((row) => TaskPerson.fromJson({
                  'id': 0,
                  'name': row['label'] ?? row['name'],
                  'role': row['value'] ?? row['role'],
                  'designation': row['label'] ?? row['designation'],
                }))
            .toList();
        _people = (data['people'] as List? ?? const [])
            .whereType<Map>()
            .map((row) => TaskPerson.fromJson(Map<String, dynamic>.from(row)))
            .toList();
        final previewRole = '${data['selected_role'] ?? ''}';
        if (previewRole.isNotEmpty) _role = previewRole;
        final previewAssignee = int.tryParse('${data['selected_assignee_id'] ?? ''}');
        if (previewAssignee != null && previewAssignee > 0) {
          _assigneeId = previewAssignee;
        }
      }
    }
    return data;
  }

  Future<void> _loadRoles(int centerId) async {
    final api = await TaskApi.create();
    final roles = await api.roles(centerId);
    if (!mounted) return;
    setState(() {
      _roles = roles;
      _role = null;
      _assigneeId = null;
      _people = const [];
    });
  }

  Future<void> _loadPeople() async {
    if (_centerId == null || _role == null) return;
    final people = await (await TaskApi.create()).assignees(_centerId!, role: _role);
    if (!mounted) return;
    setState(() {
      _people = people;
      _assigneeId = null;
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
    if (title.isEmpty ||
        _centerId == null ||
        _role == null ||
        _assigneeId == null ||
        _dueDate == null) {
      _message('Enter the title, center, role, assignee, and due date.');
      return;
    }
    if (_saving) return;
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
        _assigneeId = null;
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
    final bottom = MediaQuery.paddingOf(context).bottom;
    final keyboard = MediaQuery.viewInsetsOf(context).bottom;
    final query = _search.text.trim().toLowerCase();
    final visiblePeople = _people
        .where((person) =>
            query.isEmpty ||
            person.name.toLowerCase().contains(query) ||
            person.designation.toLowerCase().contains(query))
        .toList();

    return PgPageScaffold(
      title: 'Assign Task',
      showBack: true,
      body: FutureBuilder<Map<String, dynamic>>(
        future: _form,
        builder: (context, snapshot) {
          if (snapshot.connectionState != ConnectionState.done) {
            return const PgLoadingState();
          }
          if (snapshot.hasError) {
            return PgErrorState(
              message: errorMessage(snapshot.error),
              onRetry: () => setState(() => _form = _loadForm()),
            );
          }
          return ListView(
            padding: EdgeInsets.fromLTRB(16, 16, 16, 24 + bottom + keyboard),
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
                  for (final center in _centers)
                    DropdownMenuItem(value: center.id, child: Text(center.name)),
                ],
                onChanged: (id) async {
                  setState(() => _centerId = id);
                  if (id != null) await _loadRoles(id);
                },
              ),
              const SizedBox(height: 12),
              DropdownButtonFormField<String>(
                initialValue: _role,
                decoration: const InputDecoration(
                  labelText: 'Assign To Role',
                  border: OutlineInputBorder(),
                ),
                items: [
                  for (final role in _roles)
                    DropdownMenuItem(value: role.role, child: Text(role.designation)),
                ],
                onChanged: _centerId == null
                    ? null
                    : (value) async {
                        setState(() => _role = value);
                        await _loadPeople();
                      },
              ),
              const SizedBox(height: 12),
              TextField(
                controller: _search,
                decoration: const InputDecoration(
                  labelText: 'Search employee',
                  border: OutlineInputBorder(),
                ),
                onChanged: (_) => setState(() {}),
              ),
              const SizedBox(height: 12),
              const Align(
                alignment: Alignment.centerLeft,
                child: Text('Assign To Employee', style: TextStyle(fontWeight: FontWeight.w700)),
              ),
              const SizedBox(height: 8),
              if (_role == null)
                const Text('Select a role to load eligible team members.')
              else if (visiblePeople.isEmpty)
                const Text('No eligible team members for this role and center.')
              else
                for (final person in visiblePeople)
                  Card(
                    color: _assigneeId == person.id ? const Color(0xFFE7F0FF) : null,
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
                      title: Text(person.name, style: const TextStyle(fontWeight: FontWeight.w700)),
                      subtitle: Text(person.designation),
                      trailing: _assigneeId == person.id
                          ? const Icon(Icons.check_circle_rounded, color: Color(0xFF194AA3))
                          : null,
                      onTap: () => setState(() => _assigneeId = person.id),
                    ),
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
              const SizedBox(height: 12),
              TextFormField(
                initialValue: _assignedBy,
                readOnly: true,
                decoration: const InputDecoration(
                  labelText: 'Assigned By Name',
                  border: OutlineInputBorder(),
                ),
              ),
              const SizedBox(height: 12),
              TextFormField(
                initialValue: _assignedByDesignation,
                readOnly: true,
                decoration: const InputDecoration(
                  labelText: 'Assigned By Designation',
                  border: OutlineInputBorder(),
                ),
              ),
              const SizedBox(height: 12),
              TextFormField(
                initialValue: _assignedDate,
                readOnly: true,
                decoration: const InputDecoration(
                  labelText: 'Assigned Date',
                  border: OutlineInputBorder(),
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
