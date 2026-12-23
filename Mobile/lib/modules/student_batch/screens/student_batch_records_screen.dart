import 'package:flutter/material.dart';

import '../../../core/api/api_client.dart';
import '../../../core/storage/session_store.dart';
import '../../../core/widgets/design/pg_scaffold.dart';
import '../../auth/providers/auth_controller.dart';
import '../../inspection/inspection_theme.dart';

class StudentBatchRecordsScreen extends StatefulWidget {
  const StudentBatchRecordsScreen({
    super.key,
    required this.auth,
    required this.title,
    required this.endpoint,
    required this.note,
  });

  final AuthController auth;
  final String title;
  final String endpoint;
  final String note;

  @override
  State<StudentBatchRecordsScreen> createState() => _StudentBatchRecordsScreenState();
}

class _StudentBatchRecordsScreenState extends State<StudentBatchRecordsScreen> {
  late Future<List<Map<String, dynamic>>> _future;

  @override
  void initState() {
    super.initState();
    _future = _load();
  }

  Future<List<Map<String, dynamic>>> _load() async {
    final dio = ApiClient(SessionStore(), onUnauthorized: widget.auth.sessionExpired).dio;
    final response = await dio.get(widget.endpoint);
    return _rows((response.data as Map)['data']);
  }

  List<Map<String, dynamic>> _rows(dynamic data) {
    if (data is List) {
      return data.map((item) => Map<String, dynamic>.from(item as Map)).toList();
    }
    if (data is Map) {
      final rows = <Map<String, dynamic>>[];
      for (final key in ['distributions', 'assessments', 'certifications', 'placements', 'records']) {
        final value = data[key];
        if (value is List) {
          rows.addAll(value.map((item) => Map<String, dynamic>.from(item as Map)));
        }
      }
      if (rows.isEmpty) {
        rows.add(Map<String, dynamic>.from(data));
      }
      return rows;
    }
    return const [];
  }

  String _titleFor(Map<String, dynamic> row) {
    final admission = row['admission'];
    if (admission is Map && admission['full_name'] != null) {
      return '${admission['full_name']}';
    }
    return '${row['full_name'] ?? row['name'] ?? row['company_name'] ?? row['certificate_number'] ?? row['status'] ?? 'Record'}';
  }

  String _subtitleFor(Map<String, dynamic> row) {
    final parts = <String>[
      if (row['status'] != null) '${row['status']}',
      if (row['attendance_date'] != null) '${row['attendance_date']}',
      if (row['source'] != null) row['source'] == 'imported' ? 'Officially imported' : 'Internally recorded',
      if (row['company_name'] != null) '${row['company_name']}',
      if (row['distributed_quantity'] != null) 'Distributed ${row['distributed_quantity']}',
      if (row['attempt_number'] != null) 'Attempt ${row['attempt_number']}',
      if (row['verification_status'] != null) '${row['verification_status']}',
    ];
    return parts.isEmpty ? widget.note : parts.join(' · ');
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
            if (snapshot.hasError) {
              return Center(child: Text('Unable to load ${widget.title}.\n${snapshot.error}'));
            }
            final rows = snapshot.data ?? const [];
            return ListView(
              padding: const EdgeInsets.fromLTRB(16, 12, 16, 24),
              children: [
                Text(widget.note, style: const TextStyle(color: InspectionTheme.slate, height: 1.4)),
                const SizedBox(height: 12),
                if (rows.isEmpty) const Text('No authorised records are available.'),
                ...rows.map(
                  (row) => Card(
                    child: ListTile(
                      title: Text(_titleFor(row), style: const TextStyle(height: 1.35)),
                      subtitle: Text(_subtitleFor(row), style: const TextStyle(height: 1.35)),
                    ),
                  ),
                ),
              ],
            );
          },
        ),
      ),
    );
  }
}
