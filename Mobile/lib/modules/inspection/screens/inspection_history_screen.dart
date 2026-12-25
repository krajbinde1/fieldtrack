import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import 'package:share_plus/share_plus.dart';

import '../../../core/widgets/design/pg_scaffold.dart';
import '../../auth/providers/auth_controller.dart';
import '../inspection_api.dart';

class InspectionHistoryScreen extends StatefulWidget {
  const InspectionHistoryScreen({super.key, required this.auth, this.centerId});

  final AuthController auth;
  final int? centerId;

  @override
  State<InspectionHistoryScreen> createState() => _InspectionHistoryScreenState();
}

class _InspectionHistoryScreenState extends State<InspectionHistoryScreen> {
  late Future<List<Map<String, dynamic>>> _future;

  @override
  void initState() {
    super.initState();
    _future = InspectionApi(widget.auth).history(centerId: widget.centerId);
  }

  String? _busy;

  Future<void> _share(int id) async {
    setState(() => _busy = 'Preparing PDF');
    try {
      final file = await InspectionApi(widget.auth).downloadPdf(id);
      await SharePlus.instance.share(ShareParams(files: [XFile(file.path)], text: 'DDU-GKY 2.0 Maharashtra Compliance'));
    } catch (error) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text('Unable to share PDF. $error')));
    } finally {
      if (mounted) setState(() => _busy = null);
    }
  }

  @override
  Widget build(BuildContext context) {
    return PgPageScaffold(
      title: 'Inspection History',
      showBack: true,
      body: SafeArea(
        child: FutureBuilder<List<Map<String, dynamic>>>(
          future: _future,
          builder: (context, snapshot) {
            if (snapshot.connectionState != ConnectionState.done) return const Center(child: CircularProgressIndicator());
            if (snapshot.hasError) {
              return Center(child: TextButton(onPressed: () => setState(() => _future = InspectionApi(widget.auth).history(centerId: widget.centerId)), child: const Text('Retry')));
            }
            final rows = snapshot.data ?? const [];
            if (rows.isEmpty) return const Center(child: Text('Not Inspected'));
            return ListView.builder(
              padding: const EdgeInsets.all(16),
              itemCount: rows.length + (_busy == null ? 0 : 1),
              itemBuilder: (context, index) {
                if (_busy != null && index == 0) return Padding(padding: const EdgeInsets.only(bottom: 12), child: Text(_busy!));
                final row = rows[_busy == null ? index : index - 1];
                final completed = row['status'] == 'submitted' || row['status'] == 'finalized';
                final inProgress = !completed && row['submitted_at'] == null && !['pending_qa_verification', 'pending_coordinator_review'].contains(row['status']);
                final canOpenScorecard = completed || row['status'] == 'pending_qa_verification' || row['status'] == 'pending_coordinator_review';
                final batchStages = (row['batch_stage_labels'] as List? ?? const []).join(', ');
                return Card(
                  child: Padding(
                    padding: const EdgeInsets.all(16),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text('${row['inspection_date'] ?? ''}', style: const TextStyle(fontWeight: FontWeight.w700)),
                        Text('${row['centre_name'] ?? ''}'),
                        Text('${row['scope_label'] ?? row['scope']}'),
                        Text('${row['inspector_name'] ?? ''} · ${row['inspector_designation'] ?? ''}'),
                        Text('${row['centre_stage_label'] ?? ''}'),
                        if (batchStages.isNotEmpty) Text(batchStages),
                        Text(completed || row['submitted_at'] != null
                            ? '${row['compliance_label']} · DDU-GKY 2.0 Maharashtra Compliance'
                            : 'Inspection Completion: ${row['completion_percentage'] ?? 0}%'),
                        Text('${row['status_label']}'),
                        if (canOpenScorecard)
                          Wrap(spacing: 8, children: [
                            TextButton(onPressed: () => context.push('/inspections/${row['id']}/scorecard'), child: Text(completed ? 'View Report' : 'Open Review')),
                            if (completed) TextButton(onPressed: () => _share(row['id'] as int), child: const Text('Share PDF')),
                          ])
                        else if (inProgress)
                          Wrap(spacing: 8, children: [
                            TextButton(onPressed: () => context.push('/inspections/${row['id']}'), child: const Text('Resume Inspection')),
                            TextButton(onPressed: () => context.push('/inspections/${row['id']}/scorecard'), child: const Text('View Draft Report')),
                          ]),
                      ],
                    ),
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
