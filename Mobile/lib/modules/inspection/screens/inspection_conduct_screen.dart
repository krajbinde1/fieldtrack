import 'package:file_picker/file_picker.dart';
import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import 'package:image_picker/image_picker.dart';

import '../../../core/widgets/design/pg_scaffold.dart';
import '../../auth/providers/auth_controller.dart';
import '../inspection_api.dart';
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
  bool _review = false;
  final _observation = TextEditingController();
  final _action = TextEditingController();
  final _remarks = TextEditingController();
  final _actual = TextEditingController();
  final _length = TextEditingController();
  final _width = TextEditingController();
  final _functional = TextEditingController();
  int? _responsibleId;
  DateTime _dueDate = DateTime.now().add(const Duration(days: 7));

  InspectionApi get _api => InspectionApi(widget.auth);

  @override
  void initState() {
    super.initState();
    _load();
  }

  @override
  void dispose() {
    _observation.dispose();
    _action.dispose();
    _remarks.dispose();
    _actual.dispose();
    _length.dispose();
    _width.dispose();
    _functional.dispose();
    super.dispose();
  }

  Future<void> _load() async {
    try {
      final payload = await _api.show(widget.inspectionId);
      if (!mounted) return;
      setState(() {
        _payload = payload;
        _error = null;
      });
      _syncFields();
    } catch (error) {
      if (!mounted) return;
      setState(() => _error = 'Unable to load inspection. $error');
    }
  }

  List<Map<String, dynamic>> get _answers {
    final raw = _payload?['answers'] as List? ?? const [];
    return raw.map((item) => Map<String, dynamic>.from(item as Map)).toList();
  }

  List<Map<String, dynamic>> get _staff {
    final raw = _payload?['staff'] as List? ?? const [];
    return raw.map((item) => Map<String, dynamic>.from(item as Map)).toList();
  }

  void _syncFields() {
    if (_answers.isEmpty) return;
    final current = _answers[_index.clamp(0, _answers.length - 1)];
    _observation.text = '${current['observation_mr'] ?? ''}';
    _action.text = '${current['corrective_action_mr'] ?? ''}';
    _remarks.text = '${current['remarks_mr'] ?? ''}';
    _actual.text = '${current['actual_value'] ?? current['values']?['actual'] ?? ''}';
    _length.text = '${current['values']?['length'] ?? ''}';
    _width.text = '${current['values']?['width'] ?? ''}';
    _functional.text = '${current['values']?['functional_quantity'] ?? ''}';
    _responsibleId = int.tryParse('${current['responsible_user_id'] ?? ''}');
    final due = DateTime.tryParse('${current['corrective_due_date'] ?? ''}');
    if (due != null) _dueDate = due;
  }

  Future<void> _save(String status, {bool advance = false}) async {
    if (_answers.isEmpty) return;
    final answer = _answers[_index];
    if (status == 'non_compliant' || status == 'no' || status == 'partially_available') {
      if (_remarks.text.trim().isEmpty && _observation.text.trim().isEmpty) {
        setState(() => _error = 'Failed or partially available requirements require remarks.');
        return;
      }
    }
    if (answer['auto_status'] == null && (status == 'not_applicable' || status == 'not_yet_due') && _remarks.text.trim().isEmpty) {
      setState(() => _error = 'Not Applicable and Not Yet Due answers require a recorded applicability reason.');
      return;
    }
    setState(() => _saving = true);
    try {
      await _api.saveAnswer(widget.inspectionId, {
        'answer_id': answer['id'],
        'status': status,
        'remarks_mr': _remarks.text,
        'observation_mr': _observation.text,
        'corrective_action_mr': _action.text,
        'responsible_user_id': _responsibleId,
        'corrective_due_date': _dueDate.toIso8601String().substring(0, 10),
        if (_length.text.trim().isNotEmpty) 'length': _length.text.trim(),
        if (_width.text.trim().isNotEmpty) 'width': _width.text.trim(),
        if (_actual.text.trim().isNotEmpty && (_length.text.trim().isEmpty || _width.text.trim().isEmpty)) 'actual': _actual.text.trim(),
        if (_functional.text.trim().isNotEmpty) 'functional_quantity': _functional.text.trim(),
        if (answer['auto_status'] == null && (status == 'not_applicable' || status == 'not_yet_due')) 'override_reason': _remarks.text,
      });
      await _load();
      if (advance && mounted && _index < _answers.length - 1) {
        setState(() => _index++);
        _syncFields();
      }
    } catch (error) {
      setState(() => _error = error.toString());
    } finally {
      if (mounted) setState(() => _saving = false);
    }
  }

  Future<void> _evidence() async {
    final picked = await ImagePicker().pickImage(source: ImageSource.camera, imageQuality: 80);
    if (picked == null || _answers.isEmpty) return;
    await _api.uploadEvidence(widget.inspectionId, picked.path, answerId: _answers[_index]['id'] as int);
    if (!mounted) return;
    ScaffoldMessenger.of(context).showSnackBar(const SnackBar(content: Text('Evidence uploaded')));
  }

  Future<void> _uploadDocument(int verificationId) async {
    final files = await FilePicker.pickFiles(type: FileType.custom, allowedExtensions: const ['pdf', 'jpg', 'jpeg', 'png']);
    if (files.isEmpty || files.first.path == null) return;
    await _api.uploadDocument(widget.inspectionId, verificationId, files.first.path!);
    await _load();
  }

  Future<void> _submit() async {
    try {
      await _api.submit(widget.inspectionId);
      if (!mounted) return;
      context.go('/inspections/${widget.inspectionId}/scorecard');
    } catch (_) {
      setState(() => _error = 'Final submit is blocked while applicable questions remain Not Verified.');
    }
  }

  @override
  Widget build(BuildContext context) {
    final answers = _answers;
    final current = answers.isEmpty ? null : answers[_index.clamp(0, answers.length - 1)];
    final documents = (_payload?['documents'] as List? ?? const []);
    final reusable = (_payload?['reusable_documents'] as List? ?? const []);
    final inspection = Map<String, dynamic>.from(_payload?['inspection'] as Map? ?? {});
    return PgPageScaffold(
      title: '${inspection['inspection_type_label'] ?? 'Centre Inspection'}',
      showBack: true,
      body: SafeArea(
        child: _payload == null
            ? Center(child: _error == null ? const CircularProgressIndicator() : TextButton(onPressed: _load, child: Text(_error!)))
            : answers.isEmpty
                ? const Center(child: Text('No applicable inspection questions were returned.'))
                : Column(
                    children: [
                      Expanded(
                        child: ListView(
                          padding: const EdgeInsets.fromLTRB(16, 12, 16, 16),
                          children: [
                            Text('${inspection['centre_name'] ?? ''}', style: const TextStyle(fontSize: 18, fontWeight: FontWeight.w700, height: 1.35)),
                            const Text('DDU-GKY 2.0 Maharashtra Compliance'),
                            Text('${inspection['status_label'] ?? 'Inspection in Progress'} · Saved Draft'),
                            if (_review) ...[
                              Text('Review Answers · ${answers.where((a) => a['status'] != 'not_verified').length}/${answers.length} verified'),
                              const SizedBox(height: 8),
                              const Text('Common Centre Inspection', style: TextStyle(fontWeight: FontWeight.w700)),
                              ...answers.where((answer) => (answer['batch_name'] ?? '').toString().isEmpty && answer['excluded'] != true).map(_reviewTile),
                              ..._batchGroups(answers.where((answer) => answer['excluded'] != true).toList()),
                              const SizedBox(height: 12),
                              const Text('Excluded Questions', style: TextStyle(fontWeight: FontWeight.w700)),
                              ...answers.where((answer) => answer['excluded'] == true).map(_reviewTile),
                              const SizedBox(height: 12),
                              const Text('Document Verification', style: TextStyle(fontWeight: FontWeight.w700)),
                              ...documents.map((raw) => _documentCard(Map<String, dynamic>.from(raw as Map), reusable)),
                            ] else if (current != null) ...[
                              Text((current['batch_name'] ?? '').toString().isEmpty ? 'Common Centre Inspection' : 'Batch-wise Inspection'),
                              Text('${current['section'] ?? ''}'),
                              Text('Question ${_index + 1} of ${answers.length} · ${answers.where((a) => a['status'] != 'not_verified').length} answered'),
                              if (current['excluded'] == true) Text('Excluded: ${current['applicability_reason'] ?? current['status']}'),
                              if ((current['batch_name'] ?? '').toString().isNotEmpty) ...[
                                Text('${current['batch_name']}'),
                                Text('${current['trade_name'] ?? ''}'),
                                Text('${current['batch_stage_label'] ?? ''}'),
                              ],
                              const SizedBox(height: 12),
                              Text('${current['code']} · ${current['question_mr']}', style: const TextStyle(fontFamily: 'NotoSansDevanagari', fontSize: 18, height: 1.55, color: InspectionTheme.navy)),
                              const SizedBox(height: 8),
                              Text('${current['description_en'] ?? current['question_en'] ?? ''}', style: const TextStyle(height: 1.4)),
                              const SizedBox(height: 8),
                              Text('Required Standard: ${current['required_standard'] ?? current['source_clause'] ?? ''}'),
                              Text('Reference: ${current['source_clause'] ?? ''}'),
                              const SizedBox(height: 16),
                              if (current['excluded'] == true)
                                Text('Excluded: ${current['applicability_reason'] ?? current['status']}')
                              else if (current['answer_mode'] == 'measurable') ...[
                                Card(
                                  child: Padding(
                                    padding: const EdgeInsets.all(12),
                                    child: Column(
                                      crossAxisAlignment: CrossAxisAlignment.start,
                                      children: [
                                        Text('Required as per SOP: ${current['required_value'] ?? 'Pending official confirmation'} ${current['measurement_unit'] ?? ''}'),
                                        TextField(controller: _actual, keyboardType: TextInputType.number, decoration: const InputDecoration(labelText: 'Actual')),
                                        TextField(controller: _length, keyboardType: TextInputType.number, decoration: const InputDecoration(labelText: 'Length')),
                                        TextField(controller: _width, keyboardType: TextInputType.number, decoration: const InputDecoration(labelText: 'Width')),
                                        TextField(controller: _functional, keyboardType: TextInputType.number, decoration: const InputDecoration(labelText: 'Functional quantity')),
                                        Text('Shortfall: ${current['shortfall'] ?? '—'}'),
                                        Text('Automatic Result: ${current['status_label'] ?? current['status']}'),
                                      ],
                                    ),
                                  ),
                                ),
                                FilledButton(onPressed: _saving ? null : () => _save('${current['status'] ?? 'not_verified'}'), child: const Text('Calculate and Save')),
                                if (current['required_value'] == null)
                                  Wrap(
                                    spacing: 8,
                                    children: [
                                      FilledButton(onPressed: _saving ? null : () => _save('yes'), child: const Text('YES')),
                                      OutlinedButton(onPressed: _saving ? null : () => _save('partially_available'), child: const Text('PARTIALLY AVAILABLE')),
                                      OutlinedButton(onPressed: _saving ? null : () => _save('no'), child: const Text('NO')),
                                    ],
                                  ),
                              ] else
                                Wrap(
                                  spacing: 8,
                                  children: [
                                    FilledButton(onPressed: _saving ? null : () => _save('yes'), child: const Text('YES')),
                                    OutlinedButton(onPressed: _saving ? null : () => _save('partially_available'), child: const Text('PARTIALLY AVAILABLE')),
                                    OutlinedButton(onPressed: _saving ? null : () => _save('no'), child: const Text('NO')),
                                  ],
                                ),
                              TextField(controller: _remarks, decoration: const InputDecoration(labelText: 'Remarks'), maxLines: 2),
                              TextField(controller: _observation, decoration: const InputDecoration(labelText: 'Observation (Marathi)'), maxLines: 2),
                              TextField(controller: _action, decoration: const InputDecoration(labelText: 'Corrective Action (Marathi)'), maxLines: 2),
                              DropdownButtonFormField<int>(
                                isExpanded: true,
                                initialValue: _staff.any((person) => person['id'] == _responsibleId) ? _responsibleId : null,
                                decoration: const InputDecoration(labelText: 'Responsible person'),
                                items: _staff
                                    .map((person) => DropdownMenuItem<int>(
                                          value: person['id'] as int,
                                          child: Text('${person['name']} · ${person['role']}', overflow: TextOverflow.ellipsis),
                                        ))
                                    .toList(),
                                onChanged: (value) => setState(() => _responsibleId = value),
                              ),
                              ListTile(
                                contentPadding: EdgeInsets.zero,
                                title: Text('Due date: ${_dueDate.toIso8601String().substring(0, 10)}'),
                                trailing: const Icon(Icons.event),
                                onTap: () async {
                                  final picked = await showDatePicker(context: context, initialDate: _dueDate, firstDate: DateTime.now(), lastDate: DateTime.now().add(const Duration(days: 365)));
                                  if (picked != null) setState(() => _dueDate = picked);
                                },
                              ),
                              TextButton(onPressed: _evidence, child: const Text('Upload Evidence')),
                              Align(
                                alignment: Alignment.centerLeft,
                                child: FilledButton(
                                  onPressed: _saving ? null : () => _save('${current['status'] ?? 'not_verified'}', advance: true),
                                  child: const Text('Save and Continue'),
                                ),
                              ),
                            ],
                            if (_error != null) Text(_error!, style: const TextStyle(color: Color(0xFFA63E3E))),
                          ],
                        ),
                      ),
                      Padding(
                        padding: const EdgeInsets.fromLTRB(16, 8, 16, 12),
                        child: Row(
                          children: [
                            Expanded(child: OutlinedButton(onPressed: _review || _index == 0 ? null : () { setState(() => _index--); _syncFields(); }, child: const Text('Previous'))),
                            const SizedBox(width: 8),
                            Expanded(child: OutlinedButton(onPressed: () { setState(() { if (_review) { _review = false; } else if (_index >= answers.length - 1) { _review = true; } else { _index++; } }); _syncFields(); }, child: Text(_review ? 'Back' : (_index >= answers.length - 1 ? 'Review' : 'Next')))),
                            if (_review) ...[
                              const SizedBox(width: 8),
                              Expanded(child: FilledButton(onPressed: _submit, child: const Text('Final Submit'))),
                            ],
                          ],
                        ),
                      ),
                    ],
                  ),
      ),
    );
  }

  Widget _reviewTile(Map<String, dynamic> answer) {
    return ListTile(
      contentPadding: EdgeInsets.zero,
      title: Text('${answer['code']} · ${answer['question_mr']}', style: const TextStyle(fontFamily: 'NotoSansDevanagari', height: 1.4)),
      subtitle: Text('${answer['status']}${answer['excluded'] == true ? ' · ${answer['applicability_reason'] ?? ''}' : ''}'),
    );
  }

  List<Widget> _batchGroups(List<Map<String, dynamic>> answers) {
    final grouped = <String, List<Map<String, dynamic>>>{};
    for (final answer in answers.where((item) => (item['batch_name'] ?? '').toString().isNotEmpty)) {
      grouped.putIfAbsent('${answer['batch_name']}', () => []).add(answer);
    }
    return grouped.entries.expand((entry) {
      final first = entry.value.first;
      return [
        const SizedBox(height: 8),
        Text(entry.key, style: const TextStyle(fontWeight: FontWeight.w700)),
        Text('${first['trade_name'] ?? ''} · ${first['batch_stage_label'] ?? ''}'),
        ...entry.value.map(_reviewTile),
      ];
    }).toList();
  }

  Widget _documentCard(Map<String, dynamic> document, List reusable) {
    return Card(
      child: Padding(
        padding: const EdgeInsets.all(12),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text('${document['code']} · ${document['name_mr']}', style: const TextStyle(fontFamily: 'NotoSansDevanagari', height: 1.4, fontWeight: FontWeight.w700)),
            Text('${document['batch_name'] ?? 'Centre'} · ${document['batch_stage_label'] ?? ''}'),
            Text('${InspectionTheme.answers[document['status']]?.$1 ?? document['status']} · ${document['verified_by_name'] ?? '—'} · ${document['verified_at'] ?? '—'}', style: const TextStyle(fontFamily: 'NotoSansDevanagari')),
            if ((document['applicability_reason'] ?? '').toString().isNotEmpty) Text('Applicability: ${document['applicability_reason']}'),
            if (document['confidential'] == true) const Text('Confidential student document. Restricted access.'),
            if ((document['remarks_mr'] ?? '').toString().isNotEmpty) Text('${document['remarks_mr']}', style: const TextStyle(fontFamily: 'NotoSansDevanagari')),
            Wrap(
              spacing: 8,
              children: InspectionTheme.answers.keys.map((key) {
                return TextButton(
                  onPressed: () async {
                    await _api.saveDocument(widget.inspectionId, {'verification_id': document['id'], 'status': key, 'remarks_mr': document['remarks_mr']});
                    await _load();
                  },
                  child: Text(InspectionTheme.answers[key]!.$1, style: const TextStyle(fontFamily: 'NotoSansDevanagari')),
                );
              }).toList(),
            ),
            TextButton(onPressed: () => _uploadDocument(document['id'] as int), child: const Text('Upload Document')),
            if (document['confidential'] != true)
              ...reusable.where((raw) => (raw as Map)['code'] == document['code']).map((raw) {
                final existing = Map<String, dynamic>.from(raw as Map);
                return TextButton(
                  onPressed: () async {
                    await _api.saveDocument(widget.inspectionId, {
                      'verification_id': document['id'],
                      'status': document['status'],
                      'reuse_verification_id': existing['verification_id'],
                    });
                    await _load();
                  },
                  child: Text('Reuse ${existing['reference_number']}'),
                );
              }),
          ],
        ),
      ),
    );
  }

  String _english(String key) {
    return switch (key) {
      'compliant' => 'Compliant',
      'non_compliant' => 'Non-Compliant',
      'not_applicable' => 'Not Applicable',
      'not_yet_due' => 'Not Yet Due',
      _ => 'Not Verified',
    };
  }
}
