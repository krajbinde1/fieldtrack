import 'package:flutter/material.dart';

import '../../../core/api/api_client.dart';
import '../../../core/storage/session_store.dart';
import '../../../core/widgets/design/pg_scaffold.dart';
import '../../auth/providers/auth_controller.dart';
import '../inspection_theme.dart';

class InspectionConductScreen extends StatefulWidget {
  const InspectionConductScreen({super.key, required this.auth, required this.inspectionId});

  final AuthController auth;
  final int inspectionId;

  @override
  State<InspectionConductScreen> createState() => _InspectionConductScreenState();
}

class _InspectionConductScreenState extends State<InspectionConductScreen> {
  Map<String, dynamic>? _payload;
  int _index = 0;
  String? _error;
  bool _saving = false;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    final dio = ApiClient(SessionStore(), onUnauthorized: widget.auth.sessionExpired).dio;
    final response = await dio.get('/inspections/${widget.inspectionId}');
    setState(() => _payload = Map<String, dynamic>.from((response.data as Map)['data'] as Map));
  }

  List<Map<String, dynamic>> get _answers {
    final raw = _payload?['answers'] as List? ?? const [];
    return raw.map((item) => Map<String, dynamic>.from(item as Map)).toList();
  }

  Future<void> _save(String status) async {
    if (_answers.isEmpty) return;
    setState(() => _saving = true);
    final answer = _answers[_index];
    final dio = ApiClient(SessionStore(), onUnauthorized: widget.auth.sessionExpired).dio;
    try {
      await dio.post('/inspections/${widget.inspectionId}/answers', data: {
        'answer_id': answer['id'],
        'status': status,
        'remarks_mr': answer['remarks_mr'],
        'observation_mr': status == 'non_compliant' ? (answer['observation_mr'] ?? 'निरीक्षणात त्रुटी आढळली.') : answer['observation_mr'],
        'corrective_action_mr': status == 'non_compliant' ? (answer['corrective_action_mr'] ?? 'आवश्यक सुधारणा करावी.') : answer['corrective_action_mr'],
        'responsible_user_id': answer['responsible_user_id'] ?? 0,
        'corrective_due_date': DateTime.now().add(const Duration(days: 7)).toIso8601String().substring(0, 10),
      });
      await _load();
    } catch (error) {
      setState(() => _error = error.toString());
    } finally {
      if (mounted) setState(() => _saving = false);
    }
  }

  Future<void> _submit() async {
    final dio = ApiClient(SessionStore(), onUnauthorized: widget.auth.sessionExpired).dio;
    try {
      await dio.post('/inspections/${widget.inspectionId}/submit');
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(const SnackBar(content: Text('Inspection submitted')));
      Navigator.of(context).pop();
    } catch (error) {
      setState(() => _error = 'Final submit is blocked while applicable questions remain Not Verified.');
    }
  }

  @override
  Widget build(BuildContext context) {
    final answers = _answers;
    final current = answers.isEmpty ? null : answers[_index.clamp(0, answers.length - 1)];
    return PgPageScaffold(
      title: 'Inspection',
      showBack: true,
      body: SafeArea(
        child: current == null
            ? const Center(child: CircularProgressIndicator())
            : Column(
                children: [
                  Expanded(
                    child: ListView(
                      padding: const EdgeInsets.fromLTRB(16, 12, 16, 16),
                      children: [
                        Text('${_payload?['inspection']?['centre_name'] ?? ''}', style: const TextStyle(fontSize: 18, fontWeight: FontWeight.w700, height: 1.35)),
                        Text('Section: ${current['section'] ?? ''}'),
                        Text('Question ${_index + 1} of ${answers.length}'),
                        const SizedBox(height: 12),
                        Text('${current['question_mr']}', style: const TextStyle(fontFamily: 'NotoSansDevanagari', fontSize: 18, height: 1.55, color: InspectionTheme.navy)),
                        const SizedBox(height: 8),
                        Text('Reference: ${current['source_clause'] ?? ''}'),
                        if ((current['batch_name'] ?? '').toString().isNotEmpty) Text('Batch: ${current['batch_name']}'),
                        if (current['asset_assist'] is Map) ...[
                          const SizedBox(height: 12),
                          Text('Registered quantity: ${current['asset_assist']['registered_quantity'] ?? '—'}'),
                          Text('Recorded working quantity: ${current['asset_assist']['working_quantity'] ?? '—'}'),
                          Text('Recorded under repair: ${current['asset_assist']['under_repair_quantity'] ?? '—'}'),
                          Text('Verified required quantity: ${current['asset_assist']['required_quantity'] ?? 'Not assumed'}'),
                          const Text('Physically Verified Working Quantity must be entered by the inspecting officer. ERP records do not mark this requirement Compliant.'),
                        ],
                        const SizedBox(height: 16),
                        ...InspectionTheme.answers.entries.map((entry) {
                          final selected = current['status'] == entry.key;
                          return Padding(
                            padding: const EdgeInsets.only(bottom: 8),
                            child: OutlinedButton(
                              style: OutlinedButton.styleFrom(
                                backgroundColor: selected ? entry.value.$2 : Colors.white,
                                foregroundColor: entry.value.$3,
                                alignment: Alignment.centerLeft,
                                padding: const EdgeInsets.all(14),
                              ),
                              onPressed: _saving ? null : () => _save(entry.key),
                              child: Text(entry.value.$1, style: const TextStyle(fontFamily: 'NotoSansDevanagari', height: 1.4)),
                            ),
                          );
                        }),
                        if (_error != null) Text(_error!, style: const TextStyle(color: Color(0xFFA63E3E))),
                      ],
                    ),
                  ),
                  Padding(
                    padding: const EdgeInsets.fromLTRB(16, 8, 16, 12),
                    child: Row(
                      children: [
                        Expanded(child: OutlinedButton(onPressed: _index == 0 ? null : () => setState(() => _index--), child: const Text('Previous'))),
                        const SizedBox(width: 8),
                        Expanded(child: OutlinedButton(onPressed: _index >= answers.length - 1 ? null : () => setState(() => _index++), child: const Text('Next'))),
                        const SizedBox(width: 8),
                        Expanded(child: FilledButton(onPressed: _submit, child: const Text('Final Submit'))),
                      ],
                    ),
                  ),
                ],
              ),
      ),
    );
  }
}
