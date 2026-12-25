import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import 'package:open_filex/open_filex.dart';
import 'package:share_plus/share_plus.dart';

import '../../../core/widgets/design/pg_scaffold.dart';
import '../../auth/providers/auth_controller.dart';
import '../inspection_api.dart';
import '../inspection_theme.dart';

class InspectionScorecardScreen extends StatefulWidget {
  const InspectionScorecardScreen({super.key, required this.auth, required this.inspectionId});

  final AuthController auth;
  final int inspectionId;

  @override
  State<InspectionScorecardScreen> createState() => _InspectionScorecardScreenState();
}

class _InspectionScorecardScreenState extends State<InspectionScorecardScreen> {
  late Future<Map<String, dynamic>> _future;

  @override
  void initState() {
    super.initState();
    _future = InspectionApi(widget.auth).show(widget.inspectionId);
  }

  String? _busy;

  Future<void> _pdf({required bool share, bool viewOnly = false}) async {
    setState(() => _busy = share ? 'Preparing PDF' : (viewOnly ? 'Opening PDF' : 'Downloading PDF'));
    try {
      final file = await InspectionApi(widget.auth).downloadPdf(widget.inspectionId);
      if (share) {
        await SharePlus.instance.share(ShareParams(files: [XFile(file.path)], text: 'DDU-GKY 2.0 Maharashtra Compliance'));
      } else {
        await OpenFilex.open(file.path);
      }
    } catch (error) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text('Unable to prepare PDF. $error')));
    } finally {
      if (mounted) setState(() => _busy = null);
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
            if (snapshot.connectionState != ConnectionState.done) return const Center(child: CircularProgressIndicator());
            if (snapshot.hasError) {
              return Center(child: TextButton(onPressed: () => setState(() => _future = InspectionApi(widget.auth).show(widget.inspectionId)), child: const Text('Retry')));
            }
            final data = snapshot.data!;
            final inspection = Map<String, dynamic>.from(data['inspection'] as Map);
            final scores = Map<String, dynamic>.from(data['scores'] as Map);
            final overall = Map<String, dynamic>.from(scores['overall'] as Map);
            final common = Map<String, dynamic>.from(scores['common'] as Map);
            final details = Map<String, dynamic>.from(data['basic_details'] as Map? ?? {});
            final batches = (scores['batches'] as List? ?? const []);
            final sections = (scores['sections'] as List? ?? const []);
            final actions = (data['corrective_actions'] as List? ?? const []);
            final documents = (data['documents'] as List? ?? const []);
            final answers = (data['answers'] as List? ?? const []);
            final submitted = inspection['submitted_at'] != null || inspection['compliance_percentage'] != null;
            final stage = InspectionTheme.centreStages[inspection['centre_stage']] ?? InspectionTheme.centreStages['pre_opening_inspection']!;
            return ListView(
              padding: const EdgeInsets.all(16),
              children: [
                Text('${inspection['inspection_type_label'] ?? 'DDU-GKY 2.0 Maharashtra Compliance'}', style: const TextStyle(fontSize: 20, fontWeight: FontWeight.w700, height: 1.35)),
                const Text('DDU-GKY 2.0 Maharashtra Compliance', style: TextStyle(fontWeight: FontWeight.w700)),
                Text('Status: ${inspection['status_label'] ?? inspection['status']}'),
                Text('Inspection Completion: ${inspection['completion_percentage'] ?? 0}%'),
                Text('${inspection['completed_master_questions'] ?? 0} of ${inspection['total_master_questions'] ?? inspection['master_entry_count'] ?? 0} answered'),
                if (overall['mandatory_total'] != null) Text('Mandatory Checks Passed / Total: ${overall['mandatory_passed']} / ${overall['mandatory_total']}'),
                if (overall['readiness_status'] != null) Text('Readiness Status: ${overall['readiness_status']}'),
                const SizedBox(height: 8),
                Text('${inspection['centre_name']}', style: const TextStyle(fontSize: 18, fontWeight: FontWeight.w700, height: 1.35)),
                const SizedBox(height: 8),
                StageBadge(label: '${inspection['centre_stage_label'] ?? stage.$1}', background: stage.$2, color: stage.$3, icon: stage.$4, prominent: true),
                const SizedBox(height: 12),
                Text('Inspection Date: ${inspection['inspection_date']}'),
                Text('${inspection['inspector_name']} · ${inspection['inspector_designation']}'),
                Text('Scope: ${inspection['scope_label'] ?? ''}'),
                const SizedBox(height: 12),
                ComplianceRing(label: submitted ? '${overall['display']}' : '${inspection['completion_percentage'] ?? 0}%'),
                const SizedBox(height: 8),
                if (submitted) ...[
                  const Text('Inspection Completion: 100%'),
                  Text('Final SOP Compliance Score: ${overall['display']}'),
                  Text('Common Centre Inspection Score: ${common['display']}'),
                  Text('Applicable ${overall['applicable_count']} · Compliant ${overall['compliant_count']} · Non-Compliant ${overall['non_compliant_count']}'),
                  Text('Not Applicable ${overall['not_applicable_count']} · Not Yet Due ${overall['not_yet_due_count']}'),
                ] else ...[
                  const Text('Inspection in Progress'),
                  TextButton(onPressed: () => context.push('/inspections/${widget.inspectionId}'), child: const Text('Resume Inspection')),
                ],
                Text('PIA: ${details['pia_legal_name'] ?? '—'}'),
                const SizedBox(height: 8),
                const Text('This compliance percentage is calculated by the application and is not a government-issued grade.'),
                const SizedBox(height: 12),
                if (_busy != null) Text(_busy!),
                if (submitted)
                  Wrap(spacing: 8, runSpacing: 8, children: [
                    OutlinedButton(onPressed: _busy == null ? () => _pdf(share: false, viewOnly: true) : null, child: const Text('View PDF')),
                    OutlinedButton(onPressed: _busy == null ? () => _pdf(share: false) : null, child: const Text('Download PDF')),
                    FilledButton(onPressed: _busy == null ? () => _pdf(share: true) : null, child: const Text('Share PDF')),
                  ]),
                TextButton(onPressed: () => context.push('/inspections/corrective-actions?center_id=${inspection['center_id']}'), child: const Text('Corrective Actions')),
                if ((data['permissions'] as Map?)?['can_qa_verify'] == true)
                  FilledButton(onPressed: () async { await InspectionApi(widget.auth).qaVerify(widget.inspectionId); setState(() => _future = InspectionApi(widget.auth).show(widget.inspectionId)); }, child: const Text('Complete QA Verification')),
                if ((data['permissions'] as Map?)?['can_finalize'] == true)
                  FilledButton(onPressed: () async { await InspectionApi(widget.auth).finalize(widget.inspectionId); setState(() => _future = InspectionApi(widget.auth).show(widget.inspectionId)); }, child: const Text('Finalize Internal Inspection')),
                if ((data['permissions'] as Map?)?['can_review'] == true && inspection['status'] == 'pending_coordinator_review')
                  OutlinedButton(onPressed: () async { await InspectionApi(widget.auth).returnInspection(widget.inspectionId, 'Returned for correction'); setState(() => _future = InspectionApi(widget.auth).show(widget.inspectionId)); }, child: const Text('Return for Correction')),
                const SizedBox(height: 16),
                if (submitted) ...[
                const Text('Photo Evidence', style: TextStyle(fontWeight: FontWeight.w700)),
                ...answers.expand((raw) {
                  final answer = Map<String, dynamic>.from(raw as Map);
                  final repeats = (answer['repeats'] as List? ?? const []);
                  final units = repeats.length > 1 ? repeats : [answer];
                  return units.expand((unitRaw) {
                    final unit = Map<String, dynamic>.from(unitRaw as Map);
                    return ((unit['evidence'] as List?) ?? const []).map((item) {
                      final photo = Map<String, dynamic>.from(item as Map);
                      return Text('${unit['checklist_id'] ?? unit['code'] ?? answer['checklist_id'] ?? answer['code'] ?? ''} · Photo · ${photo['captured_at'] ?? '—'} · GPS: ${photo['latitude'] ?? '—'}, ${photo['longitude'] ?? '—'}');
                    });
                  });
                }),
                if (answers.every((raw) {
                  final answer = Map<String, dynamic>.from(raw as Map);
                  final repeats = (answer['repeats'] as List? ?? const []);
                  final units = repeats.length > 1 ? repeats : [answer];
                  return units.every((unitRaw) => (((Map<String, dynamic>.from(unitRaw as Map)['evidence'] as List?) ?? const []).isEmpty));
                }))
                  const Text('No photo evidence saved.'),
                const SizedBox(height: 12),
                const Text('Section-wise Scores', style: TextStyle(fontWeight: FontWeight.w700)),
                ...sections.map((raw) {
                  final section = Map<String, dynamic>.from(raw as Map);
                  final score = Map<String, dynamic>.from(section['score'] as Map? ?? {});
                  return ListTile(
                    contentPadding: EdgeInsets.zero,
                    title: Text('${section['section']}', style: const TextStyle(fontFamily: 'NotoSansDevanagari', height: 1.4)),
                    subtitle: Text('${score['display'] ?? ''}'),
                  );
                }),
                ] else ...[
                  const Text('Draft Report', style: TextStyle(fontWeight: FontWeight.w700)),
                  ...answers.asMap().entries.map((entry) {
                    final answer = Map<String, dynamic>.from(entry.value as Map);
                    final repeats = (answer['repeats'] as List? ?? const []);
                    final units = repeats.length > 1 ? repeats : [answer];
                    return Card(
                      child: Padding(
                        padding: const EdgeInsets.all(12),
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Text('Question ${entry.key + 1} · ${answer['checklist_id'] ?? answer['code']}', style: const TextStyle(fontWeight: FontWeight.w700)),
                            Text('${answer['question_en'] ?? ''}'),
                            if ('${answer['question_mr'] ?? ''}'.trim().isNotEmpty)
                              Text('${answer['question_mr']}', style: const TextStyle(fontFamily: 'NotoSansDevanagari', height: 1.4)),
                            ...units.map((raw) {
                              final unit = Map<String, dynamic>.from(raw as Map);
                              return Padding(
                                padding: const EdgeInsets.only(top: 8),
                                child: Column(
                                  crossAxisAlignment: CrossAxisAlignment.start,
                                  children: [
                                    if (units.length > 1) Text('${unit['repeat_label'] ?? 'Response'}', style: const TextStyle(fontWeight: FontWeight.w700)),
                                    Text('Answer: ${unit['status_label'] ?? unit['status'] ?? '—'}'),
                                    if (unit['actual_value'] != null) Text('Actual Value: ${unit['actual_value']} ${unit['measurement_unit'] ?? ''}'),
                                    if ('${unit['values']?['details'] ?? ''}'.trim().isNotEmpty) Text('Recorded details: ${unit['values']['details']}'),
                                    if ('${unit['remarks_mr'] ?? ''}'.trim().isNotEmpty) Text('Remarks: ${unit['remarks_mr']}'),
                                    if (((unit['evidence'] as List?) ?? const []).isNotEmpty)
                                      const Text('Photo Evidence', style: TextStyle(fontWeight: FontWeight.w700)),
                                    ...((unit['evidence'] as List?) ?? const []).map((item) {
                                      final photo = Map<String, dynamic>.from(item as Map);
                                      return Text('Photo · ${photo['captured_at'] ?? '—'} · GPS: ${photo['latitude'] ?? '—'}, ${photo['longitude'] ?? '—'}');
                                    }),
                                  ],
                                ),
                              );
                            }),
                          ],
                        ),
                      ),
                    );
                  }),
                ],
                const SizedBox(height: 12),
                if (submitted)
                ...batches.map((raw) {
                  final batch = Map<String, dynamic>.from(raw as Map);
                  final batchStage = InspectionTheme.batchStages[batch['batch_stage']] ?? InspectionTheme.batchStages['admission_enrollment']!;
                  final score = Map<String, dynamic>.from(batch['score'] as Map);
                  return Card(
                    child: ListTile(
                      title: Text('${batch['batch_name']}'),
                      subtitle: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                        Text('${batch['trade_name']}'),
                        StageBadge(label: batchStage.$1, background: batchStage.$2, color: batchStage.$3, icon: batchStage.$4),
                        Text('Batch Compliance Score: ${score['display']}'),
                      ]),
                    ),
                  );
                }),
                const SizedBox(height: 12),
                const Text('Corrective Actions', style: TextStyle(fontWeight: FontWeight.w700)),
                ...actions.map((raw) {
                  final action = Map<String, dynamic>.from(raw as Map);
                  return ListTile(title: Text('${action['observation_mr']}', style: const TextStyle(fontFamily: 'NotoSansDevanagari')), subtitle: Text('${action['status']}'));
                }),
                const Text('Document Verification', style: TextStyle(fontWeight: FontWeight.w700)),
                ...documents.map((raw) {
                  final document = Map<String, dynamic>.from(raw as Map);
                  return ListTile(
                    title: Text('${document['code']} · ${document['name_mr']}', style: const TextStyle(fontFamily: 'NotoSansDevanagari')),
                    subtitle: Text('${document['batch_name'] ?? 'Centre'} · ${InspectionTheme.answers[document['status']]?.$1 ?? document['status']}', style: const TextStyle(fontFamily: 'NotoSansDevanagari')),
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
