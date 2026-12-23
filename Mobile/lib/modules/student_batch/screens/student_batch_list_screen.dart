import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';

import '../../../core/api/api_client.dart';
import '../../../core/storage/session_store.dart';
import '../../../core/widgets/design/pg_scaffold.dart';
import '../../auth/providers/auth_controller.dart';
import '../../inspection/inspection_theme.dart';

class StudentBatchListScreen extends StatefulWidget {
  const StudentBatchListScreen({super.key, required this.auth, required this.title, required this.endpoint, required this.kind});

  final AuthController auth;
  final String title;
  final String endpoint;
  final String kind;

  @override
  State<StudentBatchListScreen> createState() => _StudentBatchListScreenState();
}

class _StudentBatchListScreenState extends State<StudentBatchListScreen> {
  late Future<List<Map<String, dynamic>>> _future;

  @override
  void initState() {
    super.initState();
    _future = _load();
  }

  Future<List<Map<String, dynamic>>> _load() async {
    final dio = ApiClient(SessionStore(), onUnauthorized: widget.auth.sessionExpired).dio;
    final response = await dio.get(widget.endpoint);
    final data = (response.data as Map)['data'];
    if (data is List) {
      return data.map((item) => Map<String, dynamic>.from(item as Map)).toList();
    }
    return const [];
  }

  @override
  Widget build(BuildContext context) {
    return PgPageScaffold(
      title: widget.title,
      showBack: true,
      body: SafeArea(
        child: FutureBuilder<List<Map<String, dynamic>>>(
          future: _future,
          builder: (context, snapshot) {
            if (snapshot.connectionState != ConnectionState.done) {
              return const Center(child: CircularProgressIndicator());
            }
            final rows = snapshot.data ?? const [];
            if (rows.isEmpty) {
              return const Center(child: Text('No authorised records are available.'));
            }
            return ListView.builder(
              padding: const EdgeInsets.fromLTRB(16, 12, 16, 24),
              itemCount: rows.length,
              itemBuilder: (context, index) {
                final row = rows[index];
                if (widget.kind == 'batch') {
                  final stage = InspectionTheme.batchStages[row['stage']] ?? InspectionTheme.batchStages['admission_enrollment']!;
                  return Card(
                    child: InkWell(
                      onTap: () => context.push('/student-batches/batches/${row['id']}'),
                      child: Padding(
                        padding: const EdgeInsets.all(16),
                        child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                          Text('${row['name']}', style: const TextStyle(fontWeight: FontWeight.w700, color: InspectionTheme.navy, height: 1.35)),
                          Text('${row['centre'] ?? ''} · ${row['trade_name'] ?? ''}'),
                          const SizedBox(height: 8),
                          StageBadge(label: stage.$1, background: stage.$2, color: stage.$3, icon: stage.$4, prominent: true),
                        ]),
                      ),
                    ),
                  );
                }
                return Card(
                  child: ListTile(
                    title: Text('${row['full_name']}', style: const TextStyle(height: 1.35)),
                    subtitle: Text('${row['centre'] ?? ''} · ${row['batch'] ?? 'Not assigned'}\n${row['student_status'] ?? ''}'),
                    isThreeLine: true,
                    onTap: () => context.push('/student-batches/students/${row['id']}'),
                  ),
                );
              },
            );
          },
        ),
      ),
    );
  }
}
