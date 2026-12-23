import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';

import '../../../core/api/api_client.dart';
import '../../../core/storage/session_store.dart';
import '../../../core/widgets/design/pg_scaffold.dart';

import '../../auth/providers/auth_controller.dart';
import '../inspection_theme.dart';
import 'inspection_conduct_screen.dart';

class InspectionHubScreen extends StatefulWidget {
  const InspectionHubScreen({super.key, required this.auth});

  final AuthController auth;

  @override
  State<InspectionHubScreen> createState() => _InspectionHubScreenState();
}

class _InspectionHubScreenState extends State<InspectionHubScreen> {
  late Future<Map<String, dynamic>> _future;

  @override
  void initState() {
    super.initState();
    _future = _load();
  }

  Future<Map<String, dynamic>> _load() async {
    final dio = ApiClient(SessionStore(), onUnauthorized: widget.auth.sessionExpired).dio;
    final response = await dio.get('/inspections/dashboard');
    final body = response.data;
    if (body is Map && body['data'] is Map) {
      return Map<String, dynamic>.from(body['data'] as Map);
    }
    return const {};
  }

  @override
  Widget build(BuildContext context) {
    return PgPageScaffold(
      title: 'Centre Inspection',
      showBack: true,
      body: SafeArea(
        child: FutureBuilder<Map<String, dynamic>>(
          future: _future,
          builder: (context, snapshot) {
            if (snapshot.connectionState != ConnectionState.done) {
              return const Center(child: CircularProgressIndicator());
            }
            if (snapshot.hasError) {
              return Center(child: Text('Unable to load inspection dashboard.\n${snapshot.error}'));
            }
            final data = snapshot.data ?? const {};
            final metrics = Map<String, dynamic>.from(data['metrics'] as Map? ?? {});
            final centres = (data['centres'] as List? ?? const []).cast<dynamic>();
            final checklistA = Map<String, dynamic>.from(data['checklist_a'] as Map? ?? {});
            return ListView(
              padding: const EdgeInsets.fromLTRB(16, 12, 16, 24),
              children: [
                const Text('Centre Inspection', style: TextStyle(fontSize: 22, fontWeight: FontWeight.w700, color: InspectionTheme.navy)),
                const SizedBox(height: 8),
                const Text('Internal Compliance Monitoring. This is not an official government-issued grade.', style: TextStyle(color: InspectionTheme.slate, height: 1.4)),
                if ((checklistA['message'] ?? '').toString().isNotEmpty) ...[
                  const SizedBox(height: 8),
                  Text(checklistA['message'].toString(), style: const TextStyle(height: 1.4)),
                ],
                const SizedBox(height: 12),
                Wrap(
                  spacing: 8,
                  runSpacing: 8,
                  children: [
                    _metric('Total Centres', '${metrics['total_centres'] ?? 0}'),
                    _metric('Inspections Completed', '${metrics['inspections_completed'] ?? 0}'),
                    _metric('Inspections Pending', '${metrics['inspections_pending'] ?? 0}'),
                    _metric('Current Overall Compliance', metrics['current_overall_compliance'] == null ? 'Not Inspected' : '${metrics['current_overall_compliance']}%'),
                    _metric('Open Corrective Actions', '${metrics['open_corrective_actions'] ?? 0}'),
                    _metric('Overdue Corrective Actions', '${metrics['overdue_corrective_actions'] ?? 0}'),
                  ],
                ),
                const SizedBox(height: 16),
                _option(context, 'Checklist A – Internal Quality Inspection', '/inspections/checklist-a'),
                _option(context, 'Checklist B – DDU-GKY 2.0 Maharashtra Compliance', '/inspections/checklist-b'),
                _option(context, 'Inspection History', '/inspections/history'),
                _option(context, 'Compliance Scorecards', '/inspections/scorecards'),
                _option(context, 'Corrective Actions', '/inspections/corrective-actions'),
                _option(context, 'Inspection Reports', '/inspections/reports'),
                const SizedBox(height: 16),
                ...centres.map((raw) {
                  final centre = Map<String, dynamic>.from(raw as Map);
                  final stage = InspectionTheme.centreStages[centre['stage']] ?? InspectionTheme.centreStages['pre_opening_inspection']!;
                  return Card(
                    margin: const EdgeInsets.only(bottom: 12),
                    child: InkWell(
                      onTap: () => context.push('/inspections/centres/${centre['id']}'),
                      child: Padding(
                        padding: const EdgeInsets.all(16),
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Text('${centre['name']}', style: const TextStyle(fontSize: 16, fontWeight: FontWeight.w700, color: InspectionTheme.navy, height: 1.35)),
                            const SizedBox(height: 8),
                            StageBadge(label: stage.$1, background: stage.$2, color: stage.$3, icon: stage.$4, prominent: true),
                            const SizedBox(height: 8),
                            Text('Applicable batches: ${centre['batch_count']}'),
                            Text('Latest verified compliance: ${centre['compliance_label']}'),
                            Text('Open observations: ${centre['open_observations']}'),
                            Text('Last inspection: ${centre['last_inspection_date'] ?? 'Not Inspected'}'),
                          ],
                        ),
                      ),
                    ),
                  );
                }),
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
        const SizedBox(height: 6),
        Text(value, style: const TextStyle(fontWeight: FontWeight.w700, color: InspectionTheme.navy)),
      ]),
    );
  }

  Widget _option(BuildContext context, String label, String path) {
    return ListTile(
      contentPadding: EdgeInsets.zero,
      title: Text(label, style: const TextStyle(height: 1.35)),
      trailing: const Icon(Icons.chevron_right),
      onTap: () => context.push(path),
    );
  }
}

class InspectionCentreScreen extends StatefulWidget {
  const InspectionCentreScreen({super.key, required this.auth, required this.centerId});
  final AuthController auth;
  final int centerId;

  @override
  State<InspectionCentreScreen> createState() => _InspectionCentreScreenState();
}

class _InspectionCentreScreenState extends State<InspectionCentreScreen> {
  late Future<Map<String, dynamic>> _future;

  @override
  void initState() {
    super.initState();
    _future = _load();
  }

  Future<Map<String, dynamic>> _load() async {
    final dio = ApiClient(SessionStore(), onUnauthorized: widget.auth.sessionExpired).dio;
    final response = await dio.get('/inspections/centres/${widget.centerId}');
    return Map<String, dynamic>.from((response.data as Map)['data'] as Map);
  }

  Future<void> _start(String scope, List<int> batchIds) async {
    final dio = ApiClient(SessionStore(), onUnauthorized: widget.auth.sessionExpired).dio;
    try {
      final response = await dio.post('/inspections', data: {
        'center_id': widget.centerId,
        'checklist': 'B',
        'scope': scope,
        'batch_ids': batchIds,
        'idempotency_key': 'mob-${widget.centerId}-${DateTime.now().millisecondsSinceEpoch}',
      });
      final data = Map<String, dynamic>.from((response.data as Map)['data'] as Map);
      final inspection = Map<String, dynamic>.from(data['inspection'] as Map);
      if (!mounted) return;
      Navigator.of(context).push(MaterialPageRoute(builder: (_) => InspectionConductScreen(auth: widget.auth, inspectionId: inspection['id'] as int)));
    } on DioException catch (error) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(error.response?.data?['message']?.toString() ?? 'Unable to start inspection')));
    }
  }

  @override
  Widget build(BuildContext context) {
    return PgPageScaffold(
      title: 'Centre Inspection',
      showBack: true,
      body: SafeArea(
        child: FutureBuilder<Map<String, dynamic>>(
          future: _future,
          builder: (context, snapshot) {
            if (!snapshot.hasData) return const Center(child: CircularProgressIndicator());
            final data = snapshot.data!;
            final centre = Map<String, dynamic>.from(data['centre'] as Map);
            final batches = (data['batches'] as List? ?? const []);
            final stage = InspectionTheme.centreStages[centre['stage']] ?? InspectionTheme.centreStages['pre_opening_inspection']!;
            return ListView(
              padding: const EdgeInsets.all(16),
              children: [
                Text('${centre['name']}', style: const TextStyle(fontSize: 20, fontWeight: FontWeight.w700, height: 1.35)),
                const SizedBox(height: 8),
                StageBadge(label: stage.$1, background: stage.$2, color: stage.$3, icon: stage.$4, prominent: true),
                const SizedBox(height: 16),
                const Text('A. Common Centre Inspection', style: TextStyle(fontWeight: FontWeight.w700)),
                const Text('Common centre requirements are inspected once.'),
                const SizedBox(height: 12),
                const Text('B. Batch-wise Verification', style: TextStyle(fontWeight: FontWeight.w700)),
                ...batches.map((raw) {
                  final batch = Map<String, dynamic>.from(raw as Map);
                  final batchStage = InspectionTheme.batchStages[batch['stage']] ?? InspectionTheme.batchStages['admission_enrollment']!;
                  return Card(
                    child: ListTile(
                      title: Text('${batch['name']}', style: const TextStyle(height: 1.35)),
                      subtitle: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text('${batch['trade_name']}', style: const TextStyle(height: 1.35)),
                          const SizedBox(height: 6),
                          StageBadge(label: batchStage.$1, background: batchStage.$2, color: batchStage.$3, icon: batchStage.$4),
                        ],
                      ),
                    ),
                  );
                }),
                const SizedBox(height: 16),
                FilledButton(
                  onPressed: () => _start('full_centre', batches.map((b) => (b as Map)['id'] as int).toList()),
                  child: const Text('Start Full Centre Inspection'),
                ),
              ],
            );
          },
        ),
      ),
    );
  }
}
