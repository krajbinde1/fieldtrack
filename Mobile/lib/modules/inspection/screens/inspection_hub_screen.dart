import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import 'package:share_plus/share_plus.dart';

import '../../../core/widgets/design/pg_scaffold.dart';
import '../../auth/providers/auth_controller.dart';
import '../inspection_api.dart';
import '../inspection_theme.dart';

class InspectionHubScreen extends StatefulWidget {
  const InspectionHubScreen({super.key, required this.auth, this.inspectionType = 'regular'});

  final AuthController auth;
  final String inspectionType;

  @override
  State<InspectionHubScreen> createState() => _InspectionHubScreenState();
}

class _InspectionHubScreenState extends State<InspectionHubScreen> {
  late Future<Map<String, dynamic>> _future;
  String? _busy;

  @override
  void initState() {
    super.initState();
    _future = InspectionApi(widget.auth).dashboard(inspectionType: widget.inspectionType);
  }

  Future<void> _reload() async {
    setState(() {
      _future = InspectionApi(widget.auth).dashboard(inspectionType: widget.inspectionType);
    });
    await _future;
  }

  Future<void> _open(String path) async {
    await context.push(path);
    if (mounted) await _reload();
  }

  Future<void> _share(int inspectionId) async {
    setState(() => _busy = 'Preparing PDF');
    try {
      final file = await InspectionApi(widget.auth).downloadPdf(inspectionId);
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
      title: _inspectionTitle(widget.inspectionType),
      showBack: true,
      body: SafeArea(
        child: FutureBuilder<Map<String, dynamic>>(
          future: _future,
          builder: (context, snapshot) {
            if (snapshot.connectionState != ConnectionState.done) {
              return const Center(child: CircularProgressIndicator());
            }
            if (snapshot.hasError) {
              return Center(
                child: Column(
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    const Text('Unable to load Centre Inspection.'),
                    TextButton(onPressed: _reload, child: const Text('Retry')),
                  ],
                ),
              );
            }
            final centres = (snapshot.data?['centres'] as List? ?? const []);
            if (centres.isEmpty) {
              return const Center(child: Text('No authorised centres are available.'));
            }
            return ListView(
              padding: const EdgeInsets.fromLTRB(16, 12, 16, 24),
              children: [
                if (_busy != null) Padding(padding: const EdgeInsets.only(bottom: 12), child: Text(_busy!)),
                ...centres.map((raw) => _centreCard(Map<String, dynamic>.from(raw as Map))),
              ],
            );
          },
        ),
      ),
    );
  }

  Widget _centreCard(Map<String, dynamic> centre) {
    final stage = InspectionTheme.centreStages[centre['stage']] ?? InspectionTheme.centreStages['pre_opening_inspection']!;
    final score = centre['latest_compliance'];
    final notInspected = (centre['inspection_status'] ?? '') == 'Not Inspected';
    final inProgress = (centre['score_kind'] ?? '') == 'completion';
    final ringLabel = score == null ? '—' : '${_pretty(score)}%';
    return Card(
      margin: const EdgeInsets.only(bottom: 12),
      child: Padding(
        padding: const EdgeInsets.all(16),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text('${centre['name']}', style: const TextStyle(fontSize: 18, fontWeight: FontWeight.w700, color: InspectionTheme.navy, height: 1.35)),
            const SizedBox(height: 8),
            StageBadge(label: stage.$1, background: stage.$2, color: stage.$3, icon: stage.$4, prominent: true),
            const SizedBox(height: 12),
            Row(
              children: [
                ComplianceRing(label: ringLabel),
                const SizedBox(width: 12),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      if (notInspected) const Text('Not Inspected', style: TextStyle(fontWeight: FontWeight.w700, height: 1.35)),
                      Text(inProgress ? 'Inspection Completion' : 'DDU-GKY 2.0 Maharashtra Compliance', style: const TextStyle(fontWeight: FontWeight.w700, height: 1.35)),
                      if (inProgress && centre['completed_master_questions'] != null)
                        Text('${centre['completed_master_questions']} of ${centre['total_master_questions']} answered', style: const TextStyle(height: 1.35)),
                      if (!inProgress && (centre['score_kind'] ?? '') == 'compliance')
                        Text('Inspection Completion: ${centre['completion_percentage'] ?? 100}%', style: const TextStyle(height: 1.35)),
                    ],
                  ),
                ),
              ],
            ),
            const SizedBox(height: 8),
            Text('Last Inspection: ${centre['last_inspection_date'] ?? '—'}'),
            if ((centre['last_inspector_name'] ?? '').toString().isNotEmpty)
              Text('Inspector: ${centre['last_inspector_name']} · ${centre['last_inspector_role'] ?? ''}'),
            if (!notInspected) Text('${centre['inspection_status'] ?? ''}'),
            const SizedBox(height: 12),
            Wrap(
              spacing: 8,
              runSpacing: 8,
              children: [
                if (centre['can_continue'] == true)
                  FilledButton(onPressed: () => _open('/inspections/${centre['draft_inspection_id']}'), child: const Text('Resume Inspection'))
                else if (centre['can_start'] == true)
                  FilledButton(
                    onPressed: () => _open('/inspections/centres/${centre['id']}?type=${widget.inspectionType}'),
                    child: Text('${centre['start_label'] ?? (notInspected ? 'Start Inspection' : 'Start New Inspection')}'),
                  ),
                if (centre['can_open_review'] == true)
                  FilledButton(onPressed: () => _open('/inspections/${centre['review_inspection_id']}/scorecard'), child: const Text('Open Review')),
                if (centre['can_view_draft_report'] == true)
                  OutlinedButton(onPressed: () => _open('/inspections/${centre['draft_inspection_id']}/scorecard'), child: const Text('View Draft Report')),
                if (centre['can_view_report'] == true)
                  OutlinedButton(onPressed: () => _open('/inspections/${centre['last_inspection_id']}/scorecard'), child: const Text('View Report')),
                if (centre['can_share_pdf'] == true)
                  OutlinedButton(onPressed: () => _share(centre['last_inspection_id'] as int), child: const Text('Share PDF')),
                TextButton(onPressed: () => _open('/inspections/history?center_id=${centre['id']}'), child: const Text('Inspection History >')),
              ],
            ),
          ],
        ),
      ),
    );
  }

  String _pretty(dynamic value) {
    final number = double.tryParse('$value');
    if (number == null) return '$value';
    return number == number.roundToDouble() ? '${number.toInt()}' : number.toStringAsFixed(2);
  }
}

String _inspectionTitle(String type) {
  return switch (type) {
    'per' => 'Project Execution Readiness (PER)',
    'training_centre_dd' => 'Due Diligence of Training Centre',
    'residential_dd' => 'Due Diligence of Residential Facilities',
    'pre_training' => 'Pre-Training Readiness',
    _ => 'Regular Centre Inspection',
  };
}

bool _isPreTrainingFamily(String type) {
  return const {'pre_training', 'per', 'training_centre_dd', 'residential_dd'}.contains(type);
}

class InspectionCentreScreen extends StatefulWidget {
  const InspectionCentreScreen({super.key, required this.auth, required this.centerId, this.inspectionType = 'regular'});
  final AuthController auth;
  final int centerId;
  final String inspectionType;

  @override
  State<InspectionCentreScreen> createState() => _InspectionCentreScreenState();
}

class _InspectionCentreScreenState extends State<InspectionCentreScreen> {
  late Future<Map<String, dynamic>> _future;
  String _scope = 'full_centre';
  final Set<int> _selected = {};
  bool _starting = false;

  @override
  void initState() {
    super.initState();
    _future = InspectionApi(widget.auth).centre(widget.centerId);
  }

  Future<void> _start() async {
    setState(() => _starting = true);
    try {
      final data = await InspectionApi(widget.auth).start(
        centerId: widget.centerId,
        scope: _isPreTrainingFamily(widget.inspectionType) ? 'full_centre' : _scope,
        batchIds: _scope == 'selected_batch' ? _selected.toList() : const [],
        inspectionType: widget.inspectionType,
      );
      final inspection = Map<String, dynamic>.from(data['inspection'] as Map);
      if (!mounted) return;
      context.push('/inspections/${inspection['id']}');
    } on DioException catch (error) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(error.response?.data?['message']?.toString() ?? 'Unable to start inspection')));
    } finally {
      if (mounted) setState(() => _starting = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return PgPageScaffold(
      title: 'Start ${_inspectionTitle(widget.inspectionType)}',
      showBack: true,
      body: SafeArea(
        child: FutureBuilder<Map<String, dynamic>>(
          future: _future,
          builder: (context, snapshot) {
            if (snapshot.connectionState != ConnectionState.done) return const Center(child: CircularProgressIndicator());
            if (snapshot.hasError) {
              return Center(child: TextButton(onPressed: () => setState(() => _future = InspectionApi(widget.auth).centre(widget.centerId)), child: const Text('Retry')));
            }
            final data = snapshot.data!;
            final centre = Map<String, dynamic>.from(data['centre'] as Map);
            final batches = (data['batches'] as List? ?? const []);
            final permissions = Map<String, dynamic>.from(data['permissions'] as Map? ?? {});
            final stage = InspectionTheme.centreStages[centre['stage']] ?? InspectionTheme.centreStages['pre_opening_inspection']!;
            final scope = (_scope == 'full_centre' && batches.isEmpty) ? 'common_centre' : _scope;
            return ListView(
              padding: const EdgeInsets.all(16),
              children: [
                Text('${centre['name']}', style: const TextStyle(fontSize: 20, fontWeight: FontWeight.w700, height: 1.35)),
                const SizedBox(height: 8),
                StageBadge(label: stage.$1, background: stage.$2, color: stage.$3, icon: stage.$4, prominent: true),
                const SizedBox(height: 12),
                Text('Inspection Date: ${data['inspection_date'] ?? ''}'),
                Text('Inspector: ${data['inspector_name'] ?? ''} · ${data['inspector_role'] ?? ''}'),
                const SizedBox(height: 16),
                if (!_isPreTrainingFamily(widget.inspectionType)) ...[
                const Text('Inspection Scope', style: TextStyle(fontWeight: FontWeight.w700)),
                RadioGroup<String>(
                  groupValue: scope,
                  onChanged: (value) => setState(() => _scope = value ?? 'full_centre'),
                  child: const Column(
                    children: [
                      RadioListTile<String>(value: 'common_centre', title: Text('Common Centre Inspection')),
                      RadioListTile<String>(value: 'selected_batch', title: Text('Individual Batch Inspection')),
                      RadioListTile<String>(value: 'full_centre', title: Text('Complete Centre Inspection')),
                    ],
                  ),
                ),
                const SizedBox(height: 8),
                const Text('Common centre parameters are answered once. A partial batch inspection does not replace the full centre compliance score.'),
                if (batches.isEmpty) const Padding(padding: EdgeInsets.only(top: 8), child: Text('No active batch has started. Common Centre Inspection can still be completed.')),
                const SizedBox(height: 12),
                ...batches.map((raw) {
                  final batch = Map<String, dynamic>.from(raw as Map);
                  final batchStage = InspectionTheme.batchStages[batch['stage']] ?? InspectionTheme.batchStages['admission_enrollment']!;
                  return Card(
                    child: CheckboxListTile(
                      value: scope != 'selected_batch' || _selected.contains(batch['id']),
                      onChanged: scope != 'selected_batch'
                          ? null
                          : (checked) => setState(() {
                                if (checked == true) {
                                  _selected.add(batch['id'] as int);
                                } else {
                                  _selected.remove(batch['id']);
                                }
                              }),
                      title: Text('${batch['name']}', style: const TextStyle(height: 1.35)),
                      subtitle: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text('${batch['trade_name']}', style: const TextStyle(height: 1.35)),
                          const SizedBox(height: 6),
                          StageBadge(label: '${batch['stage_label'] ?? batchStage.$1}', background: batchStage.$2, color: batchStage.$3, icon: batchStage.$4),
                        ],
                      ),
                    ),
                  );
                }),
                ],
                const SizedBox(height: 16),
                if (permissions['can_inspect'] == true)
                  FilledButton(onPressed: _starting ? null : _start, child: Text(_starting ? 'Starting…' : 'Start Inspection')),
              ],
            );
          },
        ),
      ),
    );
  }
}
