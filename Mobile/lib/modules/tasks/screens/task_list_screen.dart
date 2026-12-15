import 'package:flutter/material.dart';

import '../../../core/api/api_errors.dart';
import '../../../core/widgets/design/pg_empty_state.dart';
import '../../../core/widgets/design/pg_scaffold.dart';
import '../api/task_api.dart';
import '../widgets/task_checklist.dart';

class TaskListScreen extends StatefulWidget {
  const TaskListScreen({super.key, required this.mine});

  final bool mine;

  @override
  State<TaskListScreen> createState() => _TaskListScreenState();
}

class _TaskListScreenState extends State<TaskListScreen> {
  late Future<List<TaskItem>> _future;
  String _filter = 'all';

  @override
  void initState() {
    super.initState();
    _future = _load();
  }

  Future<List<TaskItem>> _load() {
    final api = TaskApi.create();
    return api.then(
      (client) => widget.mine
          ? client.mine(filter: _filter)
          : client.assigned(filter: _filter),
    );
  }

  Future<void> _reload() async {
    final next = _load();
    setState(() => _future = next);
    await next;
  }

  Future<void> _toggle(TaskItem task) async {
    if (!task.canComplete) return;
    final client = await TaskApi.create();
    if (task.completed) {
      await client.reopen(task.id);
    } else {
      await client.complete(task.id);
    }
    if (!mounted) return;
    await _reload();
  }

  @override
  Widget build(BuildContext context) {
    return PgPageScaffold(
      title: widget.mine ? 'My Tasks' : 'Assigned Tasks',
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
              child: TaskChecklist(
                tasks: snapshot.data ?? const [],
                filter: _filter,
                mine: widget.mine,
                onFilter: (value) {
                  setState(() {
                    _filter = value;
                    _future = _load();
                  });
                },
                onToggle: (task) {
                  _toggle(task);
                },
              ),
            );
          },
        ),
      ),
    );
  }
}
