import 'dart:async';
import 'dart:io';

import 'package:file_picker/file_picker.dart';
import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import 'package:uuid/uuid.dart';

import '../../../core/widgets/design/pg_scaffold.dart';
import '../../auth/providers/auth_controller.dart';
import '../inspection_api.dart';
import '../inspection_draft_store.dart';
import '../inspection_evidence_capture.dart';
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
  String _syncLabel = 'Saved locally';
  bool _saving = false;
  bool _review = false;
  String? _selectedStatus;
  Timer? _debounce;
  final _remarks = TextEditingController();
  final _actual = TextEditingController();
  final _length = TextEditingController();
  final _width = TextEditingController();
  final _functional = TextEditingController();
  final Map<int, File> _thumbs = {};

  InspectionApi get _api => InspectionApi(widget.auth);
  int get _userId => widget.auth.session?.user.id ?? 0;

  @override
  void initState() {
    super.initState();
    _load();
  }

  @override
  void dispose() {
    _debounce?.cancel();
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
      final local = await InspectionDraftStore.load(_userId, widget.inspectionId);
      if (!mounted) return;
      final answers = ((payload['answers'] as List?) ?? const []);
      final lastId = int.tryParse('${payload['inspection']?['last_answer_id'] ?? local?['last_answer_id'] ?? ''}');
      var index = 0;
      if (lastId != null) {
        final found = answers.indexWhere((item) => (item as Map)['id'] == lastId);
        if (found >= 0) index = found;
      }
      setState(() {
        _payload = payload;
        _index = index;
        _error = null;
        _syncLabel = 'Successfully synchronized';
      });
      _syncFields();
    } catch (error) {
      final local = await InspectionDraftStore.load(_userId, widget.inspectionId);
      if (!mounted) return;
      setState(() {
        _error = local == null ? 'Unable to load inspection. $error' : 'Synchronization pending. Local draft restored.';
        _syncLabel = local == null ? 'Upload failed' : 'Synchronization pending';
      });
    }
  }

  List<Map<String, dynamic>> get _answers {
    final raw = _payload?['answers'] as List? ?? const [];
    return raw.map((item) => Map<String, dynamic>.from(item as Map)).toList();
  }

  Map<String, dynamic>? get _current {
    final answers = _answers;
    if (answers.isEmpty) return null;
    return answers[_index.clamp(0, answers.length - 1)];
  }

  void _syncFields() {
    final current = _current;
    if (current == null) return;
    final status = '${current['status'] ?? ''}';
    _selectedStatus = ['yes', 'no', 'partially_available', 'compliant', 'non_compliant'].contains(status)
        ? (status == 'compliant' ? 'yes' : status == 'non_compliant' ? 'no' : status)
        : null;
    _remarks.text = '${current['remarks_mr'] ?? ''}';
    _actual.text = '${current['actual_value'] ?? current['values']?['actual'] ?? ''}';
    _length.text = '${current['values']?['length'] ?? ''}';
    _width.text = '${current['values']?['width'] ?? ''}';
    _functional.text = '${current['values']?['functional_quantity'] ?? ''}';
    unawaited(_loadThumbs(current));
  }

  Future<void> _loadThumbs(Map<String, dynamic> current) async {
    final evidence = (current['evidence'] as List? ?? const []);
    for (final raw in evidence) {
      final item = Map<String, dynamic>.from(raw as Map);
      final id = item['id'] as int?;
      if (id == null || _thumbs.containsKey(id)) continue;
      try {
        final file = await _api.downloadEvidence(widget.inspectionId, id);
        if (mounted) setState(() => _thumbs[id] = file);
      } catch (_) {}
    }
  }

  String? _expectedMeasurementStatus(Map<String, dynamic> current) {
    final required = double.tryParse('${current['required_value'] ?? ''}');
    final actual = double.tryParse(_actual.text.trim().isNotEmpty
        ? _actual.text.trim()
        : ((_length.text.trim().isNotEmpty && _width.text.trim().isNotEmpty)
            ? '${(double.tryParse(_length.text.trim()) ?? 0) * (double.tryParse(_width.text.trim()) ?? 0)}'
            : ''));
    if (required == null || actual == null) return null;
    final comparator = '${current['comparator'] ?? 'minimum'}';
    if (comparator == 'maximum') {
      if (actual <= required) return 'yes';
      return actual > 0 ? 'no' : null;
    }
    if (actual >= required) return 'yes';
    if (actual > 0) return 'partially_available';
    return 'no';
  }

  void _scheduleSave() {
    _debounce?.cancel();
    setState(() => _syncLabel = 'Saved locally');
    _persistLocal();
    _debounce = Timer(const Duration(milliseconds: 600), () => _save(draft: true));
  }

  Future<void> _persistLocal() async {
    final current = _current;
    if (current == null) return;
    await InspectionDraftStore.save(_userId, widget.inspectionId, {
      'last_answer_id': current['id'],
      'status': _selectedStatus,
      'remarks_mr': _remarks.text,
      'actual': _actual.text,
      'saved_at': DateTime.now().toIso8601String(),
    });
  }

  Future<void> _save({bool draft = true, bool advance = false}) async {
    final current = _current;
    if (current == null) return;
    if (!draft && (_selectedStatus == 'no' || _selectedStatus == 'partially_available') && _remarks.text.trim().isEmpty) {
      setState(() => _error = 'Failed or partially available requirements require remarks.');
      return;
    }
    setState(() {
      _saving = true;
      _syncLabel = 'Synchronization pending';
    });
    try {
      await _api.saveAnswer(widget.inspectionId, {
        'answer_id': current['id'],
        'draft': draft,
        'last_answer_id': current['id'],
        if (_selectedStatus != null) 'status': _selectedStatus,
        'remarks_mr': _remarks.text,
        if (_actual.text.trim().isNotEmpty && (_length.text.trim().isEmpty || _width.text.trim().isEmpty)) 'actual': _actual.text.trim(),
        if (_length.text.trim().isNotEmpty) 'length': _length.text.trim(),
        if (_width.text.trim().isNotEmpty) 'width': _width.text.trim(),
        if (_functional.text.trim().isNotEmpty) 'functional_quantity': _functional.text.trim(),
      });
      await InspectionDraftStore.save(_userId, widget.inspectionId, {
        'last_answer_id': current['id'],
        'saved_at': DateTime.now().toIso8601String(),
      });
      await _load();
      if (advance && mounted && _index < _answers.length - 1) {
        setState(() => _index++);
        _syncFields();
      }
      if (mounted) setState(() => _syncLabel = 'Successfully synchronized');
    } catch (error) {
      await _persistLocal();
      if (mounted) {
        setState(() {
          _error = error.toString();
          _syncLabel = 'Synchronization pending';
        });
      }
    } finally {
      if (mounted) setState(() => _saving = false);
    }
  }

  Future<void> _selectStatus(String status) async {
    final current = _current;
    if (current == null) return;
    if (current['answer_mode'] == 'measurable') {
      if (_actual.text.trim().isNotEmpty && double.tryParse(_actual.text.trim()) == null) {
        setState(() => _error = 'Actual quantity or area must be a number.');
        return;
      }
      final expected = _expectedMeasurementStatus(current);
      if (expected != null && status != expected) {
        setState(() => _error = 'The selected answer does not match the actual SOP measurement.');
        return;
      }
    }
    setState(() {
      _selectedStatus = status;
      _error = null;
    });
    await _save(draft: status == 'yes' ? true : _remarks.text.trim().isEmpty);
  }

  Future<void> _captureEvidence() async {
    final current = _current;
    if (current == null) return;
    try {
      setState(() => _syncLabel = 'Evidence upload pending');
      final captured = await InspectionEvidenceCapture.capture();
      final uploaded = await _api.uploadEvidence(
        widget.inspectionId,
        captured.file.path,
        answerId: current['id'] as int,
        latitude: captured.latitude,
        longitude: captured.longitude,
        accuracy: captured.accuracy,
        capturedAt: captured.capturedAt.toIso8601String(),
        clientUploadId: const Uuid().v4(),
      );
      if (uploaded['id'] == null) {
        throw Exception('The server did not confirm evidence storage.');
      }
      await _load();
      if (mounted) setState(() => _syncLabel = 'Successfully synchronized');
    } catch (error) {
      if (!mounted) return;
      setState(() {
        _error = '$error';
        _syncLabel = 'Upload failed';
      });
    }
  }

  Future<void> _retryCapture() async {
    setState(() => _error = null);
    await _captureEvidence();
  }

  Future<void> _removeEvidence(int evidenceId) async {
    await _api.deleteEvidence(widget.inspectionId, evidenceId);
    await _load();
  }

  Future<void> _viewEvidence(int evidenceId) async {
    final file = await _api.downloadEvidence(widget.inspectionId, evidenceId);
    if (!mounted) return;
    await showDialog<void>(
      context: context,
      builder: (context) => Dialog(child: Image.file(file)),
    );
  }

  Future<void> _uploadDocument(int verificationId) async {
    final files = await FilePicker.pickFiles(type: FileType.custom, allowedExtensions: const ['pdf', 'jpg', 'jpeg', 'png']);
    if (files.isEmpty || files.first.path == null) return;
    await _api.uploadDocument(widget.inspectionId, verificationId, files.first.path!);
    await _load();
  }

  Future<void> _submit() async {
    final incompleteIndex = _answers.indexWhere((answer) {
      if (answer['excluded'] == true) return false;
      if (answer['status'] == 'not_verified') return true;
      if (answer['answer_mode'] == 'measurable' && (answer['actual_value'] == null || '${answer['actual_value']}'.isEmpty)) return true;
      if (['no', 'partially_available', 'non_compliant'].contains(answer['status']) && '${answer['remarks_mr'] ?? ''}'.trim().isEmpty) return true;
      if (answer['evidence_requirement'] == 'photo' && ((answer['evidence'] as List?) ?? const []).isEmpty) return true;
      return false;
    });
    if (incompleteIndex >= 0) {
      final answer = _answers[incompleteIndex];
      setState(() {
        _review = false;
        _index = incompleteIndex;
        _error = 'Question ${incompleteIndex + 1} (${answer['code']}) is incomplete.';
      });
      _syncFields();
      return;
    }
    try {
      await _save(draft: false);
      await _api.submit(widget.inspectionId);
      await InspectionDraftStore.clear(_userId, widget.inspectionId);
      if (!mounted) return;
      context.go('/inspections/${widget.inspectionId}/scorecard');
    } catch (error) {
      setState(() => _error = 'Final submit is blocked until every applicable question is complete. $error');
    }
  }

  @override
  Widget build(BuildContext context) {
    final answers = _answers;
    final current = _current;
    final documents = (_payload?['documents'] as List? ?? const []);
    final reusable = (_payload?['reusable_documents'] as List? ?? const []);
    final inspection = Map<String, dynamic>.from(_payload?['inspection'] as Map? ?? {});
    final answered = answers.where((answer) => answer['status'] != 'not_verified').length;
    final bottomInset = MediaQuery.viewInsetsOf(context).bottom + MediaQuery.paddingOf(context).bottom;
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
                            if (_review) ...[
                              Text('Review Answers · $answered/${answers.length} verified'),
                              const SizedBox(height: 8),
                              ...answers.where((answer) => answer['excluded'] != true).map(_reviewTile),
                              const SizedBox(height: 12),
                              const Text('Document Verification', style: TextStyle(fontWeight: FontWeight.w700)),
                              ...documents.map((raw) => _documentCard(Map<String, dynamic>.from(raw as Map), reusable)),
                            ] else if (current != null) ...[
                              Text('${inspection['inspection_type_label'] ?? 'Centre Inspection'}', style: const TextStyle(fontWeight: FontWeight.w700, color: InspectionTheme.navy)),
                              Text((current['batch_name'] ?? '').toString().isEmpty ? 'Common Centre Inspection' : 'Batch-wise Inspection'),
                              Text('${current['section'] ?? ''}'),
                              if ((current['batch_name'] ?? '').toString().isNotEmpty) Text('${current['batch_name']} · ${current['trade_name'] ?? ''} · ${current['batch_stage_label'] ?? ''}'),
                              if (current['excluded'] == true) Text('Excluded: ${current['applicability_reason'] ?? current['status']}'),
                              Text('Question ${_index + 1} of ${answers.length} · $answered answered'),
                              const SizedBox(height: 8),
                              LinearProgressIndicator(
                                value: answers.isEmpty ? 0 : answered / answers.length,
                                color: InspectionTheme.navy,
                                backgroundColor: const Color(0xFFE4EAF3),
                              ),
                              const SizedBox(height: 12),
                              _questionCard(current),
                              const SizedBox(height: 8),
                              Text(_syncLabel, style: const TextStyle(color: InspectionTheme.slate)),
                              if ((inspection['draft_saved_at'] ?? '').toString().isNotEmpty)
                                Text('Last saved: ${inspection['draft_saved_at']}'),
                            ],
                            if (_error != null) ...[
                              Text(_error!, style: const TextStyle(color: Color(0xFFA63E3E))),
                              if (_syncLabel == 'Upload failed') TextButton(onPressed: _retryCapture, child: const Text('Retry')),
                            ],
                          ],
                        ),
                      ),
                      Padding(
                        padding: EdgeInsets.fromLTRB(16, 8, 16, 12 + bottomInset),
                        child: Column(
                          children: [
                            SizedBox(
                              width: double.infinity,
                              child: OutlinedButton.icon(
                                onPressed: _saving ? null : () => _save(draft: true),
                                icon: const Icon(Icons.save_outlined),
                                label: const Text('Save as Draft'),
                                style: OutlinedButton.styleFrom(
                                  foregroundColor: InspectionTheme.navy,
                                  side: const BorderSide(color: InspectionTheme.navy, width: 1.5),
                                  shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
                                ),
                              ),
                            ),
                            const SizedBox(height: 8),
                            Row(
                              children: [
                                Expanded(
                                  child: OutlinedButton(
                                    onPressed: _review || _index == 0
                                        ? null
                                        : () async {
                                            await _save(draft: true);
                                            if (!mounted) return;
                                            setState(() => _index--);
                                            _syncFields();
                                          },
                                    style: OutlinedButton.styleFrom(
                                      foregroundColor: InspectionTheme.navy,
                                      side: const BorderSide(color: InspectionTheme.navy),
                                      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
                                    ),
                                    child: const Text('Previous'),
                                  ),
                                ),
                                const SizedBox(width: 8),
                                Expanded(
                                  child: FilledButton(
                                    onPressed: () async {
                                      if (_review) {
                                        setState(() => _review = false);
                                        return;
                                      }
                                      await _save(draft: true);
                                      if (!mounted) return;
                                      if (_index >= answers.length - 1) {
                                        setState(() => _review = true);
                                      } else {
                                        setState(() => _index++);
                                        _syncFields();
                                      }
                                    },
                                    style: FilledButton.styleFrom(
                                      backgroundColor: InspectionTheme.navy,
                                      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
                                    ),
                                    child: Text(_review ? 'Back' : (_index >= answers.length - 1 ? 'Review' : 'Next')),
                                  ),
                                ),
                                if (_review) ...[
                                  const SizedBox(width: 8),
                                  Expanded(child: FilledButton(onPressed: _submit, child: const Text('Final Submit'))),
                                ],
                              ],
                            ),
                          ],
                        ),
                      ),
                    ],
                  ),
      ),
    );
  }

  Widget _questionCard(Map<String, dynamic> current) {
    final evidence = (current['evidence'] as List? ?? const []).map((item) => Map<String, dynamic>.from(item as Map)).toList();
    final measurable = current['answer_mode'] == 'measurable';
    final allowsPartial = current['allows_partial'] == true;
    final sf = '${current['sf_reference'] ?? ''}'.trim();
    final unit = '${current['measurement_unit'] ?? ''}'.trim();
    return Container(
      padding: const EdgeInsets.all(14),
      decoration: BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.circular(12),
        border: Border.all(color: InspectionTheme.navy, width: 1.5),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text('Question ${_index + 1}', style: const TextStyle(fontWeight: FontWeight.w700, color: InspectionTheme.navy)),
          const SizedBox(height: 6),
          Text('${current['question_mr'] ?? ''}', style: const TextStyle(fontFamily: 'NotoSansDevanagari', fontSize: 17, height: 1.45, color: InspectionTheme.navy)),
          if ('${current['question_en'] ?? ''}'.trim().isNotEmpty && current['question_en'] != current['question_mr']) ...[
            const SizedBox(height: 6),
            Text('${current['question_en']}', style: const TextStyle(height: 1.4)),
          ],
          const SizedBox(height: 10),
          Container(
            width: double.infinity,
            padding: const EdgeInsets.all(10),
            decoration: BoxDecoration(
              color: const Color(0xFFEEF3F7),
              borderRadius: BorderRadius.circular(10),
              border: Border.all(color: const Color(0xFFD5DEE7)),
            ),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                const Text('Required Standard', style: TextStyle(fontWeight: FontWeight.w700)),
                Text('${current['required_standard'] ?? ''}'.trim().isEmpty ? 'SOP requirement recorded with this question.' : '${current['required_standard']}'),
                if (sf.isNotEmpty) Text('As per SF No.: $sf'),
              ],
            ),
          ),
          if ('${current['description_en'] ?? ''}'.trim().isNotEmpty &&
              current['description_en'] != current['question_en'] &&
              current['description_en'] != current['required_standard']) ...[
            const SizedBox(height: 8),
            Text('${current['description_en']}'),
          ],
          if (measurable) ...[
            const SizedBox(height: 10),
            Row(
              children: [
                Expanded(
                  child: InputDecorator(
                    decoration: InputDecoration(
                      labelText: 'Required Quantity / Area',
                      border: const OutlineInputBorder(),
                      suffixText: unit.isEmpty ? null : unit,
                    ),
                    child: Text('${current['required_value'] ?? '—'}'),
                  ),
                ),
                const SizedBox(width: 8),
                Expanded(
                  child: TextField(
                    controller: _actual,
                    keyboardType: const TextInputType.numberWithOptions(decimal: true),
                    decoration: InputDecoration(
                      labelText: 'Actual Quantity / Area',
                      border: const OutlineInputBorder(),
                      suffixText: unit.isEmpty ? null : unit,
                    ),
                    onChanged: (_) {
                      if (_actual.text.trim().isNotEmpty && double.tryParse(_actual.text.trim()) == null) {
                        setState(() => _error = 'Actual quantity or area must be a number.');
                        return;
                      }
                      final expected = _expectedMeasurementStatus(current);
                      if (_selectedStatus != null && expected != null && _selectedStatus != expected) {
                        setState(() => _selectedStatus = null);
                      }
                      _scheduleSave();
                    },
                  ),
                ),
              ],
            ),
            if (['sq_ft', 'sq. ft.', 'sq_m'].contains(unit) || '${current['calculation_rule'] ?? ''}'.contains('sqft') || '${current['calculation_rule'] ?? ''}'.contains('area')) ...[
              const SizedBox(height: 8),
              Row(
                children: [
                  Expanded(child: TextField(controller: _length, keyboardType: const TextInputType.numberWithOptions(decimal: true), decoration: const InputDecoration(labelText: 'Length', border: OutlineInputBorder()), onChanged: (_) => _scheduleSave())),
                  const SizedBox(width: 8),
                  Expanded(child: TextField(controller: _width, keyboardType: const TextInputType.numberWithOptions(decimal: true), decoration: const InputDecoration(labelText: 'Width', border: OutlineInputBorder()), onChanged: (_) => _scheduleSave())),
                ],
              ),
            ],
            if ('${current['calculation_rule'] ?? ''}' == 'functional_minimum') ...[
              const SizedBox(height: 8),
              TextField(controller: _functional, keyboardType: const TextInputType.numberWithOptions(decimal: true), decoration: const InputDecoration(labelText: 'Functional quantity', border: OutlineInputBorder()), onChanged: (_) => _scheduleSave()),
            ],
          ],
          const SizedBox(height: 10),
          Container(
            width: double.infinity,
            padding: const EdgeInsets.fromLTRB(8, 8, 8, 4),
            decoration: BoxDecoration(
              borderRadius: BorderRadius.circular(10),
              border: Border.all(color: const Color(0xFFD5DEE7)),
            ),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                const Text('Compliance Status', style: TextStyle(fontWeight: FontWeight.w700)),
                RadioGroup<String>(
                  groupValue: _selectedStatus,
                  onChanged: (value) {
                    if (value != null) _selectStatus(value);
                  },
                  child: Column(
                    children: [
                      const RadioListTile<String>(
                        dense: true,
                        value: 'yes',
                        activeColor: Color(0xFF246B47),
                        title: Text('Yes', style: TextStyle(color: Color(0xFF246B47), fontWeight: FontWeight.w700)),
                      ),
                      const RadioListTile<String>(
                        dense: true,
                        value: 'no',
                        activeColor: Color(0xFFA63E3E),
                        title: Text('No', style: TextStyle(color: Color(0xFFA63E3E), fontWeight: FontWeight.w700)),
                      ),
                      if (allowsPartial)
                        const RadioListTile<String>(
                          dense: true,
                          value: 'partially_available',
                          activeColor: Color(0xFF956820),
                          title: Text('Partially Available', style: TextStyle(color: Color(0xFF956820), fontWeight: FontWeight.w700)),
                        ),
                    ],
                  ),
                ),
              ],
            ),
          ),
          if (_selectedStatus != null) ...[
            const SizedBox(height: 10),
            TextField(
              controller: _remarks,
              maxLines: 2,
              decoration: InputDecoration(
                labelText: _selectedStatus == 'yes' ? 'Remarks (optional)' : 'Remarks',
                border: const OutlineInputBorder(),
              ),
              onChanged: (_) => _scheduleSave(),
            ),
            const SizedBox(height: 10),
            Container(
              width: double.infinity,
              padding: const EdgeInsets.all(10),
              decoration: BoxDecoration(
                borderRadius: BorderRadius.circular(10),
                border: Border.all(color: InspectionTheme.navy, width: 1.2),
              ),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  const Text('Photo Evidence', style: TextStyle(fontWeight: FontWeight.w700)),
                  const Text('Camera Only · Automatic GPS Location · Automatic Date & Time'),
                  const SizedBox(height: 8),
                  OutlinedButton.icon(
                    onPressed: _captureEvidence,
                    icon: const Icon(Icons.photo_camera_outlined),
                    label: const Text('Capture Photo'),
                  ),
                  for (final item in evidence) ...[
                    const SizedBox(height: 8),
                    if (_thumbs[item['id']] != null) Image.file(_thumbs[item['id']]!, height: 96, fit: BoxFit.cover),
                    Text('Captured: ${item['captured_at'] ?? '—'}'),
                    Text('GPS: ${item['latitude'] ?? '—'}, ${item['longitude'] ?? '—'}'),
                    const Text('Upload status: Successfully stored'),
                    Wrap(
                      spacing: 8,
                      children: [
                        TextButton(onPressed: () => _viewEvidence(item['id'] as int), child: const Text('View Photo')),
                        TextButton(onPressed: _captureEvidence, child: const Text('Retake Photo')),
                        TextButton(onPressed: () => _removeEvidence(item['id'] as int), child: const Text('Remove Photo')),
                      ],
                    ),
                  ],
                ],
              ),
            ),
          ],
        ],
      ),
    );
  }

  Widget _reviewTile(Map<String, dynamic> answer) {
    return ListTile(
      contentPadding: EdgeInsets.zero,
      title: Text('${answer['code']} · ${answer['question_mr']}', style: const TextStyle(fontFamily: 'NotoSansDevanagari', height: 1.4)),
      subtitle: Text('${answer['status']}${answer['excluded'] == true ? ' · ${answer['applicability_reason'] ?? ''}' : ''}'),
      onTap: () {
        final index = _answers.indexWhere((item) => item['id'] == answer['id']);
        if (index >= 0) {
          setState(() {
            _review = false;
            _index = index;
          });
          _syncFields();
        }
      },
    );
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
}
