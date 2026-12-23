import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';

import '../../../core/api/api_client.dart';
import '../../../core/storage/session_store.dart';
import '../../../core/widgets/design/pg_scaffold.dart';
import '../../auth/providers/auth_controller.dart';
import '../../inspection/inspection_theme.dart';

class StudentBatchHubScreen extends StatefulWidget {
  const StudentBatchHubScreen({super.key, required this.auth});

  final AuthController auth;

  @override
  State<StudentBatchHubScreen> createState() => _StudentBatchHubScreenState();
}

class _StudentBatchHubScreenState extends State<StudentBatchHubScreen> {
  late Future<Map<String, dynamic>> _future;

  @override
  void initState() {
    super.initState();
    _future = _load();
  }

  Future<Map<String, dynamic>> _load() async {
    final dio = ApiClient(SessionStore(), onUnauthorized: widget.auth.sessionExpired).dio;
    final response = await dio.get('/student-batches/dashboard');
    final body = response.data;
    if (body is Map && body['data'] is Map) {
      return Map<String, dynamic>.from(body['data'] as Map);
    }
    return const {};
  }

  @override
  Widget build(BuildContext context) {
    return PgPageScaffold(
      title: 'Student & Batch Management',
      showBack: true,
      body: SafeArea(
        child: FutureBuilder<Map<String, dynamic>>(
          future: _future,
          builder: (context, snapshot) {
            if (snapshot.connectionState != ConnectionState.done) {
              return const Center(child: CircularProgressIndicator());
            }
            if (snapshot.hasError) {
              return Center(child: Text('Unable to load student dashboard.\n${snapshot.error}'));
            }
            final metrics = Map<String, dynamic>.from(snapshot.data?['metrics'] as Map? ?? {});
            return ListView(
              padding: const EdgeInsets.fromLTRB(16, 12, 16, 24),
              children: [
                const Text('Student & Batch Management', style: TextStyle(fontSize: 22, fontWeight: FontWeight.w700, color: InspectionTheme.navy)),
                const SizedBox(height: 8),
                const Text('Confirmed Admission records appear here automatically. Student information is not entered again.', style: TextStyle(color: InspectionTheme.slate, height: 1.4)),
                const SizedBox(height: 12),
                Wrap(
                  spacing: 8,
                  runSpacing: 8,
                  children: [
                    _metric('Total Students', '${metrics['total_students'] ?? 0}'),
                    _metric('Active Students', '${metrics['active_students'] ?? 0}'),
                    _metric('Active Batches', '${metrics['active_batches'] ?? 0}'),
                    _metric('Today Attendance', '${metrics['today_present'] ?? 0}/${metrics['today_expected'] ?? 0}'),
                    _metric('Assessment Pending', '${metrics['assessment_pending'] ?? 0}'),
                    _metric('Certified Students', '${metrics['certified_students'] ?? 0}'),
                    _metric('Placed Students', '${metrics['placed_students'] ?? 0}'),
                    _metric('Dropout Students', '${metrics['dropout_students'] ?? 0}'),
                  ],
                ),
                const SizedBox(height: 16),
                _option(context, 'Students', '/student-batches/students'),
                _option(context, 'Batches', '/student-batches/batches'),
                _option(context, 'Student Attendance', '/student-batches/attendance'),
                _option(context, 'Student Entitlements', '/student-batches/entitlements'),
                _option(context, 'On-the-Job Training', '/student-batches/ojt'),
                _option(context, 'Assessment & Certification', '/student-batches/assessment'),
                _option(context, 'Placement & Retention', '/student-batches/placement'),
                _option(context, 'Reports', '/student-batches/reports'),
              ],
            );
          },
        ),
      ),
    );
  }

  Widget _metric(String label, String value) {
    return Container(
      width: 160,
      padding: const EdgeInsets.all(12),
      decoration: BoxDecoration(color: Colors.white, borderRadius: BorderRadius.circular(16), border: Border.all(color: const Color(0xFFE4E8EC))),
      child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Text(label, style: const TextStyle(color: InspectionTheme.slate, height: 1.3)),
        const SizedBox(height: 4),
        Text(value, style: const TextStyle(fontSize: 18, fontWeight: FontWeight.w700, color: InspectionTheme.navy)),
      ]),
    );
  }

  Widget _option(BuildContext context, String label, String path) {
    return Card(
      child: ListTile(
        title: Text(label, style: const TextStyle(height: 1.35)),
        trailing: const Icon(Icons.chevron_right),
        onTap: () => context.push(path),
      ),
    );
  }
}
