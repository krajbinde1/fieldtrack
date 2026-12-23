import 'package:flutter/material.dart';

import '../../../core/api/api_client.dart';
import '../../../core/storage/session_store.dart';
import '../../../core/widgets/design/pg_scaffold.dart';
import '../../auth/providers/auth_controller.dart';
import '../../inspection/inspection_theme.dart';

class BatchDetailScreen extends StatefulWidget {
  const BatchDetailScreen({super.key, required this.auth, required this.batchId});

  final AuthController auth;
  final int batchId;

  @override
  State<BatchDetailScreen> createState() => _BatchDetailScreenState();
}

class _BatchDetailScreenState extends State<BatchDetailScreen> {
  late Future<Map<String, dynamic>> _future;

  @override
  void initState() {
    super.initState();
    _future = _load();
  }

  Future<Map<String, dynamic>> _load() async {
    final dio = ApiClient(SessionStore(), onUnauthorized: widget.auth.sessionExpired).dio;
    final response = await dio.get('/student-batches/batches/${widget.batchId}');
    return Map<String, dynamic>.from((response.data as Map)['data'] as Map);
  }

  @override
  Widget build(BuildContext context) {
    return PgPageScaffold(
      title: 'Batch Detail',
      showBack: true,
      body: SafeArea(
        child: FutureBuilder<Map<String, dynamic>>(
          future: _future,
          builder: (context, snapshot) {
            if (snapshot.connectionState != ConnectionState.done) {
              return const Center(child: CircularProgressIndicator());
            }
            if (snapshot.hasError) {
              return Center(child: Text('Unable to load batch detail.\n${snapshot.error}'));
            }
            final data = snapshot.data ?? const {};
            final batch = Map<String, dynamic>.from(data['batch'] as Map? ?? {});
            final stage = InspectionTheme.batchStages[batch['stage']] ?? InspectionTheme.batchStages['admission_enrollment']!;
            final students = data['students'] is List ? data['students'] as List : const [];
            return ListView(
              padding: const EdgeInsets.fromLTRB(16, 12, 16, 24),
              children: [
                Text('${batch['centre_name'] ?? batch['centre'] ?? ''}', style: const TextStyle(fontWeight: FontWeight.w700, color: InspectionTheme.navy, height: 1.35)),
                Text('${batch['centre_stage'] ?? ''}'),
                Text('${batch['name'] ?? ''} · ${batch['batch_number'] ?? ''} · ${batch['trade_name'] ?? ''}', style: const TextStyle(height: 1.4)),
                const SizedBox(height: 8),
                StageBadge(label: stage.$1, background: stage.$2, color: stage.$3, icon: stage.$4, prominent: true),
                const SizedBox(height: 12),
                Text('Capacity ${batch['approved_capacity'] ?? '—'} · Enrolled ${batch['enrolled_students'] ?? 0} · Active ${batch['active_students'] ?? 0}'),
                Text('Today ${batch['today_present'] ?? 0}/${batch['today_expected'] ?? 0} · Attendance ${batch['attendance_percentage'] ?? '—'}%'),
                Text('Latest Applicable Inspection Score: ${batch['latest_inspection_score'] ?? 'Not Inspected'} · DDU-GKY 2.0 Maharashtra Compliance'),
                const SizedBox(height: 16),
                const Text('Students', style: TextStyle(fontWeight: FontWeight.w700, color: InspectionTheme.navy)),
                ...students.map((item) {
                  final student = Map<String, dynamic>.from(item as Map);
                  return ListTile(
                    title: Text('${student['full_name']}', style: const TextStyle(height: 1.35)),
                    subtitle: Text('${student['enrollment_status'] ?? ''} · ${student['progress_stage'] ?? ''}'),
                  );
                }),
              ],
            );
          },
        ),
      ),
    );
  }
}
