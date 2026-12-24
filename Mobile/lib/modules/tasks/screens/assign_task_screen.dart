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
  static const _navy = Color(0xFF18374D);

  final _task = TextEditingController();
  late Future<Map<String, dynamic>> _form;
  List<TaskPerson> _centers = const [];
  List<TaskPerson> _people = const [];
  int? _centerId;
  int? _assigneeId;
  String _dueChoice = 'today';
  DateTime _dueDate = DateTime.now();
  String _priority = 'normal';
  bool _saving = false;
  bool _centerLocked = false;
  bool _centerOpen = false;
  bool _assigneeOpen = false;

  @override
  void initState() {
    super.initState();
    _dueDate = _today();
    _form = _loadForm();
  }

  @override
  void dispose() {
    _task.dispose();
    super.dispose();
  }

  DateTime _today() {
    final now = DateTime.now();
    return DateTime(now.year, now.month, now.day);
  }

  Future<Map<String, dynamic>> _loadForm() async {
    final data = widget.previewForm ?? await (await TaskApi.create()).form();
    final centers = (data['centers'] as List? ?? const [])
        .whereType<Map>()
        .map((row) => TaskPerson.fromJson(Map<String, dynamic>.from(row)))
        .toList();
    _centers = centers;
    final selected = int.tryParse('${data['selected_center_id'] ?? ''}');
    if (centers.length == 1) {
      _centerId = centers.first.id;
      _centerLocked = true;
    } else if (selected != null && selected > 0) {
      _centerId = selected;
    }
    if (_centerId != null) {
      if (widget.previewForm != null) {
        _people = (data['people'] as List? ?? const [])
            .whereType<Map>()
            .map((row) => TaskPerson.fromJson(Map<String, dynamic>.from(row)))
            .toList();
        final previewAssignee = int.tryParse('${data['selected_assignee_id'] ?? ''}');
        if (previewAssignee != null && previewAssignee > 0) {
          _assigneeId = previewAssignee;
        }
      } else {
        await _loadPeople(_centerId!, resetAssignee: false);
      }
    }
    return data;
  }

  Future<void> _loadPeople(int centerId, {bool resetAssignee = true}) async {
    final people = await (await TaskApi.create()).assignees(centerId);
    if (!mounted) return;
    setState(() {
      _people = people;
      if (resetAssignee) _assigneeId = null;
    });
  }

  Future<void> _selectCenter(int centerId) async {
    setState(() {
      _centerId = centerId;
      _assigneeId = null;
      _people = const [];
      _centerOpen = false;
      _assigneeOpen = false;
    });
    if (widget.previewForm == null) {
      await _loadPeople(centerId);
    }
  }

  Future<void> _pickCustomDate() async {
    final now = _today();
    final picked = await showDatePicker(
      context: context,
      initialDate: _dueDate,
      firstDate: DateTime(now.year - 1),
      lastDate: DateTime(now.year + 3),
    );
    if (picked == null) return;
    setState(() {
      _dueChoice = 'custom';
      _dueDate = DateTime(picked.year, picked.month, picked.day);
    });
  }

  void _setDueChoice(String choice) {
    final today = _today();
    setState(() {
      _dueChoice = choice;
      if (choice == 'today') {
        _dueDate = today;
      } else if (choice == 'tomorrow') {
        _dueDate = today.add(const Duration(days: 1));
      }
    });
    if (choice == 'custom') {
      _pickCustomDate();
    }
  }

  Future<void> _save() async {
    final task = _task.text.trim();
    if (_centers.isEmpty) {
      _message('No authorized center is available for task assignment.');
      return;
    }
    if (task.isEmpty || _centerId == null || _assigneeId == null) {
      _message('Select a center, assign a team member, and enter the task.');
      return;
    }
    if (_saving) return;
    setState(() => _saving = true);
    try {
      await (await TaskApi.create()).assign(
        centerId: _centerId!,
        assigneeId: _assigneeId!,
        title: task,
        description: '',
        dueDate: DateFormat('yyyy-MM-dd').format(_dueDate),
        priority: _priority,
      );
      if (!mounted) return;
      _task.clear();
      setState(() {
        _assigneeId = null;
        _dueChoice = 'today';
        _dueDate = _today();
        _priority = 'normal';
        _assigneeOpen = false;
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

  InputDecoration _decoration(String label) {
    return InputDecoration(
      labelText: label,
      border: const OutlineInputBorder(),
      isDense: true,
      contentPadding: const EdgeInsets.symmetric(horizontal: 12, vertical: 12),
    );
  }

  @override
  Widget build(BuildContext context) {
    final bottom = MediaQuery.paddingOf(context).bottom;
    final keyboard = MediaQuery.viewInsetsOf(context).bottom;
    TaskPerson? selectedCenter;
    for (final center in _centers) {
      if (center.id == _centerId) selectedCenter = center;
    }
    TaskPerson? selectedPerson;
    for (final person in _people) {
      if (person.id == _assigneeId) selectedPerson = person;
    }
    final canAssign = _centers.isNotEmpty;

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
            padding: EdgeInsets.fromLTRB(16, 12, 16, 20 + bottom + keyboard),
            children: [
              if (!canAssign)
                const Padding(
                  padding: EdgeInsets.only(bottom: 12),
                  child: Text('No authorized center is available for task assignment.'),
                ),
              _InlineSearchSelect(
                key: const ValueKey('assign-center'),
                label: 'Select Center',
                valueText: selectedCenter?.name ?? 'Select Center',
                enabled: canAssign && !_centerLocked,
                open: _centerOpen,
                items: _centers,
                labelOf: (center) => center.name,
                emptyText: 'No authorized center is available.',
                onToggle: () => setState(() {
                  _centerOpen = !_centerOpen;
                  _assigneeOpen = false;
                }),
                onSelected: (center) => _selectCenter(center.id),
              ),
              const SizedBox(height: 10),
              _InlineSearchSelect(
                key: const ValueKey('assign-employee'),
                label: 'Assign To',
                valueText: selectedPerson == null
                    ? (_centerId == null ? 'Select a center first' : 'Select employee')
                    : '${selectedPerson.name} · ${selectedPerson.designation}',
                enabled: _centerId != null,
                open: _assigneeOpen,
                items: _people,
                labelOf: (person) => '${person.name} · ${person.designation}',
                emptyText: 'No eligible employees for this center.',
                onToggle: () => setState(() {
                  _assigneeOpen = !_assigneeOpen;
                  _centerOpen = false;
                }),
                onSelected: (person) => setState(() {
                  _assigneeId = person.id;
                  _assigneeOpen = false;
                }),
              ),
              const SizedBox(height: 10),
              TextField(
                controller: _task,
                minLines: 3,
                maxLines: 5,
                enabled: canAssign,
                decoration: _decoration('Task').copyWith(hintText: 'Enter task...'),
              ),
              const SizedBox(height: 10),
              const Text('Due Date', style: TextStyle(fontWeight: FontWeight.w700)),
              const SizedBox(height: 6),
              Wrap(
                spacing: 8,
                children: [
                  ChoiceChip(
                    label: const Text('Today'),
                    selected: _dueChoice == 'today',
                    onSelected: canAssign ? (_) => _setDueChoice('today') : null,
                  ),
                  ChoiceChip(
                    label: const Text('Tomorrow'),
                    selected: _dueChoice == 'tomorrow',
                    onSelected: canAssign ? (_) => _setDueChoice('tomorrow') : null,
                  ),
                  ChoiceChip(
                    label: const Text('Select Date'),
                    selected: _dueChoice == 'custom',
                    onSelected: canAssign ? (_) => _setDueChoice('custom') : null,
                  ),
                ],
              ),
              const SizedBox(height: 6),
              Text('Due ${DateFormat('d MMM yyyy').format(_dueDate)}'),
              const SizedBox(height: 10),
              const Text('Priority', style: TextStyle(fontWeight: FontWeight.w700)),
              const SizedBox(height: 6),
              Wrap(
                spacing: 8,
                children: [
                  ChoiceChip(
                    label: const Text('Normal'),
                    selected: _priority == 'normal',
                    onSelected: canAssign ? (_) => setState(() => _priority = 'normal') : null,
                  ),
                  ChoiceChip(
                    label: const Text('High'),
                    selected: _priority == 'high',
                    onSelected: canAssign ? (_) => setState(() => _priority = 'high') : null,
                  ),
                ],
              ),
              const SizedBox(height: 14),
              SizedBox(
                width: double.infinity,
                child: FilledButton(
                  onPressed: !canAssign || _saving ? null : _save,
                  style: FilledButton.styleFrom(
                    backgroundColor: _navy,
                    padding: const EdgeInsets.symmetric(vertical: 14),
                    shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
                  ),
                  child: Text(_saving ? 'Assigning…' : 'Assign Task'),
                ),
              ),
            ],
          );
        },
      ),
    );
  }
}

class _InlineSearchSelect extends StatefulWidget {
  const _InlineSearchSelect({
    super.key,
    required this.label,
    required this.valueText,
    required this.enabled,
    required this.open,
    required this.items,
    required this.labelOf,
    required this.emptyText,
    required this.onToggle,
    required this.onSelected,
  });

  final String label;
  final String valueText;
  final bool enabled;
  final bool open;
  final List<TaskPerson> items;
  final String Function(TaskPerson item) labelOf;
  final String emptyText;
  final VoidCallback onToggle;
  final ValueChanged<TaskPerson> onSelected;

  @override
  State<_InlineSearchSelect> createState() => _InlineSearchSelectState();
}

class _InlineSearchSelectState extends State<_InlineSearchSelect> {
  final _query = TextEditingController();
  final _focus = FocusNode();

  @override
  void didUpdateWidget(covariant _InlineSearchSelect oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (!widget.open && oldWidget.open) {
      _query.clear();
      _focus.unfocus();
    }
  }

  @override
  void dispose() {
    _query.dispose();
    _focus.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final needle = _query.text.trim().toLowerCase();
    final visible = widget.items.where((item) {
      final label = widget.labelOf(item).toLowerCase();
      return needle.isEmpty || label.contains(needle);
    }).toList();

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        InkWell(
          onTap: widget.enabled ? widget.onToggle : null,
          child: InputDecorator(
            decoration: InputDecoration(
              labelText: widget.label,
              border: const OutlineInputBorder(),
              isDense: true,
              contentPadding: const EdgeInsets.symmetric(horizontal: 12, vertical: 12),
              suffixIcon: Icon(widget.open ? Icons.expand_less_rounded : Icons.expand_more_rounded),
            ),
            child: Text(widget.valueText),
          ),
        ),
        if (widget.open) ...[
          const SizedBox(height: 8),
          TextField(
            controller: _query,
            focusNode: _focus,
            autofocus: false,
            decoration: const InputDecoration(
              labelText: 'Search',
              border: OutlineInputBorder(),
              isDense: true,
            ),
            onChanged: (_) => setState(() {}),
          ),
          const SizedBox(height: 6),
          ConstrainedBox(
            constraints: const BoxConstraints(maxHeight: 220),
            child: Material(
              color: Theme.of(context).colorScheme.surface,
              shape: RoundedRectangleBorder(
                borderRadius: BorderRadius.circular(12),
                side: const BorderSide(color: Color(0xFFE4EAF3)),
              ),
              child: visible.isEmpty
                  ? Padding(
                      padding: const EdgeInsets.all(12),
                      child: Text(widget.emptyText),
                    )
                  : ListView.builder(
                      shrinkWrap: true,
                      itemCount: visible.length,
                      itemBuilder: (context, index) {
                        final item = visible[index];
                        return ListTile(
                          dense: true,
                          title: Text(widget.labelOf(item)),
                          onTap: () => widget.onSelected(item),
                        );
                      },
                    ),
            ),
          ),
        ],
      ],
    );
  }
}
