import 'package:flutter/material.dart';

import '../../../core/api/api_client.dart';
import '../../../core/storage/session_store.dart';
import '../../../core/widgets/design/pg_scaffold.dart';
import '../../auth/providers/auth_controller.dart';
import '../../inspection/inspection_theme.dart';

class StudentProfileScreen extends StatefulWidget {
  const StudentProfileScreen({super.key, required this.auth, required this.admissionId});

  final AuthController auth;
  final int admissionId;

  @override
  State<StudentProfileScreen> createState() => _StudentProfileScreenState();
}

class _StudentProfileScreenState extends State<StudentProfileScreen> {
  late Future<Map<String, dynamic>> _future;

  @override
  void initState() {
    super.initState();
    _future = _load();
  }

  Future<Map<String, dynamic>> _load() async {
    final dio = ApiClient(SessionStore(), onUnauthorized: widget.auth.sessionExpired).dio;
    final response = await dio.get('/student-batches/students/${widget.admissionId}');
    return Map<String, dynamic>.from((response.data as Map)['data'] as Map);
  }

  @override
  Widget build(BuildContext context) {
    return PgPageScaffold(
      title: 'Student Profile',
      showBack: true,
      body: SafeArea(
        child: FutureBuilder<Map<String, dynamic>>(
          future: _future,
          builder: (context, snapshot) {
            if (snapshot.connectionState != ConnectionState.done) {
              return const Center(child: CircularProgressIndicator());
            }
            if (snapshot.hasError) {
              return Center(child: Text('Unable to load student profile.\n${snapshot.error}'));
            }
            final data = snapshot.data ?? const {};
            final personal = Map<String, dynamic>.from(data['personal'] as Map? ?? {});
            final admission = Map<String, dynamic>.from(data['admission'] as Map? ?? {});
            final hostel = Map<String, dynamic>.from(data['hostel'] as Map? ?? {});
            return ListView(
              padding: const EdgeInsets.fromLTRB(16, 12, 16, 24),
              children: [
                Text('${personal['full_name'] ?? ''}', style: const TextStyle(fontSize: 22, fontWeight: FontWeight.w700, color: InspectionTheme.navy, height: 1.35)),
                Text('${admission['centre'] ?? ''} · ${admission['project'] ?? ''} · ${admission['trade'] ?? ''}', style: const TextStyle(height: 1.4)),
                Text('${admission['batch'] ?? 'Not assigned'} · ${admission['residential'] ?? ''} · ${admission['admission_status'] ?? ''}'),
                const SizedBox(height: 8),
                Text('Mobile: ${personal['mobile'] ?? '—'} · Parent: ${personal['parent_name'] ?? '—'}'),
                Text('${personal['address'] ?? ''} · ${personal['village'] ?? ''} · ${personal['taluka'] ?? ''} · ${personal['district'] ?? ''}'),
                const SizedBox(height: 12),
                Text(hostel['status'] == 'Not Applicable' ? 'Hostel: Not Applicable' : 'Hostel: ${hostel['hostel_name'] ?? '—'} · Room ${hostel['room_number'] ?? '—'}'),
                const SizedBox(height: 12),
                _section('Attendance', data['attendance']),
                _section('Entitlements', data['entitlements']),
                _section('OJT', data['ojt']),
                _section('Assessment', data['assessments']),
                _section('Certification', data['certifications']),
                _section('Placement', data['placements']),
                _section('Outstanding Assets', data['outstanding_assets']),
                _section('Inspection Verification History', data['inspection_history']),
                _section('Student Activity History', data['activity']),
              ],
            );
          },
        ),
      ),
    );
  }

  Widget _section(String title, dynamic rows) {
    final items = rows is List ? rows : const [];
    return Padding(
      padding: const EdgeInsets.only(bottom: 12),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(title, style: const TextStyle(fontWeight: FontWeight.w700, color: InspectionTheme.navy)),
          Text(items.isEmpty ? 'No records' : '${items.length} records'),
        ],
      ),
    );
  }
}
