import 'dart:async';
import 'dart:io';

import 'package:dio/dio.dart';
import 'package:file_picker/file_picker.dart';
import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import 'package:intl/intl.dart';
import 'package:uuid/uuid.dart';

import '../../../core/api/api_errors.dart';
import '../../../core/navigation/navigation_guard.dart';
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
  int? _sectionIndex;
  String? _error;
  String _syncLabel = 'Saved locally';
  bool _saving = false;
  bool _uploading = false;
  Timer? _debounce;
  File? _pendingPhoto;
  InspectionCaptureResult? _pendingCapture;
  String? _pendingUploadId;
  final _scroll = ScrollController();
  int? _replaceEvidenceId;
  int? _pendingAnswerId;
  final Map<int, File> _thumbs = {};
  final Map<int, String> _status = {};
  final Map<int, TextEditingController> _remarks = {};
  final Map<int, TextEditingController> _actual = {};
  final Map<int, TextEditingController> _length = {};
  final Map<int, TextEditingController> _width = {};
  final Map<int, TextEditingController> _functional = {};
  final Map<int, TextEditingController> _details = {};
  final Map<int, TextEditingController> _required = {};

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
    _scroll.dispose();
    for (final controller in [
      ..._remarks.values,
      ..._actual.values,
      ..._length.values,
      ..._width.values,
      ..._functional.values,
      ..._details.values,
      ..._required.values,
    ]) {
      controller.dispose();
    }
    super.dispose();
  }

  String _userMessage(Object error, {required String fallback}) {
    if (error is DioException) {
      final status = error.response?.statusCode ?? 0;
      if (status >= 500) return fallback;
      final mapped = errorMessage(error).trim();
      if (mapped.isNotEmpty &&
          !mapped.contains('DioException') &&
          !mapped.contains('status code') &&
          !mapped.contains('SQLSTATE') &&
          !mapped.contains('Stack trace') &&
          mapped.length < 180) {
        return mapped;
      }
      return fallback;
    }
    final text = error.toString().replaceFirst('Exception: ', '').trim();
    if (text.isEmpty ||
        text.contains('DioException') ||
        text.contains('status code') ||
        text.contains('SQLSTATE') ||
        text.contains('http') ||
        text.length > 180) {
      return fallback;
    }
    return text;
  }

  Future<void> _load({bool restoreSection = true}) async {
    try {
      final payload = await _api.show(widget.inspectionId);
      final local = await InspectionDraftStore.load(_userId, widget.inspectionId);
      if (!mounted) return;
      setState(() {
        _payload = payload;
        _error = null;
      });
      _hydrateControllers(overwrite: restoreSection);
      if (restoreSection) {
        await _restoreLocalDraft(local);
      }
      unawaited(_loadVisibleThumbs());
    } catch (error) {
      final local = await InspectionDraftStore.load(_userId, widget.inspectionId);
      if (!mounted) return;
      setState(() {
        _error = local == null ? 'Unable to load inspection. Please try again.' : 'Saved locally — synchronization pending.';
        _syncLabel = local == null ? 'Save failed — Retry' : 'Saved locally — synchronization pending';
      });
    }
  }

  List<Map<String, dynamic>> get _answers {
    final raw = _payload?['answers'] as List? ?? const [];
    return raw.map((item) => Map<String, dynamic>.from(item as Map)).toList();
  }

  List<Map<String, dynamic>> get _sections {
    final payloadSections = (_payload?['section_progress'] as List? ?? const [])
        .map((item) => Map<String, dynamic>.from(item as Map))
        .toList();
    if (payloadSections.isNotEmpty) return payloadSections;
    final grouped = <String, Map<String, dynamic>>{};
    final order = <String>[];
    for (final answer in _answers) {
      final name = '${answer['section_en'] ?? answer['section'] ?? 'Section'}';
      grouped.putIfAbsent(name, () {
        order.add(name);
        return {'section': name, 'total': 0, 'answered': 0, 'status': 'Not Started', 'percentage': 0};
      });
      grouped[name]!['total'] = (grouped[name]!['total'] as int) + 1;
      if (_masterComplete(answer)) {
        grouped[name]!['answered'] = (grouped[name]!['answered'] as int) + 1;
      }
    }
    return [
      for (var i = 0; i < order.length; i++)
        {
          ...grouped[order[i]]!,
          'index': i,
          'remaining': (grouped[order[i]]!['total'] as int) - (grouped[order[i]]!['answered'] as int),
          'status': (grouped[order[i]]!['answered'] as int) == 0
              ? 'Not Started'
              : ((grouped[order[i]]!['answered'] as int) >= (grouped[order[i]]!['total'] as int) ? 'Completed' : 'In Progress'),
        },
    ];
  }

  List<Map<String, dynamic>> get _sectionAnswers {
    if (_sectionIndex == null || _sections.isEmpty) return const [];
    final name = '${_sections[_sectionIndex!.clamp(0, _sections.length - 1)]['section']}';
    return _answers.where((answer) => '${answer['section_en'] ?? answer['section'] ?? 'Section'}' == name).toList();
  }

  int? _sectionIndexForAnswer(int answerId) {
    final answers = _answers;
    final found = answers.indexWhere((answer) {
      if (answer['id'] == answerId) return true;
      final repeats = answer['repeats'] as List? ?? const [];
      return repeats.any((repeat) => (repeat as Map)['id'] == answerId);
    });
    if (found < 0) return null;
    final name = '${answers[found]['section_en'] ?? answers[found]['section'] ?? 'Section'}';
    final index = _sections.indexWhere((section) => '${section['section']}' == name);
    return index >= 0 ? index : null;
  }

  int _masterNumber(Map<String, dynamic> answer) {
    final index = _answers.indexWhere((item) => item['id'] == answer['id'] || item['code'] == answer['code']);
    return index < 0 ? 1 : index + 1;
  }

  List<Map<String, dynamic>> _units(Map<String, dynamic> answer) {
    final repeats = (answer['repeats'] as List? ?? const []).map((item) => Map<String, dynamic>.from(item as Map)).toList();
    return repeats.length > 1 ? repeats : [answer];
  }

  TextEditingController _controller(Map<int, TextEditingController> store, int id, String value) {
    return store.putIfAbsent(id, () => TextEditingController(text: value == 'null' ? '' : value));
  }

  void _hydrateControllers({required bool overwrite}) {
    for (final answer in _answers) {
      for (final unit in _units(answer)) {
        final id = unit['id'] as int;
        final status = '${unit['status'] ?? ''}';
        if (overwrite || !_status.containsKey(id)) {
          if (['yes', 'no', 'partially_available', 'not_applicable', 'compliant', 'non_compliant'].contains(status)) {
            _status[id] = status == 'compliant' ? 'yes' : (status == 'non_compliant' ? 'no' : status);
          } else if (overwrite) {
            _status.remove(id);
          }
        }
        void fill(Map<int, TextEditingController> store, String value) {
          final controller = _controller(store, id, value);
          if (overwrite && controller.text != value && value != 'null') {
            controller.text = value == 'null' ? '' : value;
          }
        }
        fill(_remarks, '${unit['remarks_mr'] ?? ''}');
        fill(_actual, '${unit['actual_value'] ?? unit['values']?['actual'] ?? ''}');
        fill(_length, '${unit['values']?['length'] ?? ''}');
        fill(_width, '${unit['values']?['width'] ?? ''}');
        fill(_functional, '${unit['values']?['functional_quantity'] ?? ''}');
        fill(_details, '${unit['values']?['details'] ?? unit['values']?['selection'] ?? unit['values']?['amount'] ?? ''}');
        fill(_required, '${unit['required_value'] ?? unit['values']?['required'] ?? ''}');
      }
    }
  }

  Future<void> _restoreLocalDraft(Map<String, dynamic>? local) async {
    if (local == null) return;
    final answers = local['answers'];
    if (answers is Map) {
      answers.forEach((key, raw) {
        final id = int.tryParse('$key');
        if (id == null || raw is! Map) return;
        final item = Map<String, dynamic>.from(raw);
        final status = '${item['status'] ?? ''}';
        if (['yes', 'no', 'partially_available', 'not_applicable'].contains(status)) {
          _status[id] = status;
        }
        if ('${item['remarks_mr'] ?? ''}'.isNotEmpty) _controller(_remarks, id, '').text = '${item['remarks_mr']}';
        if ('${item['actual'] ?? ''}'.isNotEmpty) _controller(_actual, id, '').text = '${item['actual']}';
        if ('${item['details'] ?? ''}'.isNotEmpty) _controller(_details, id, '').text = '${item['details']}';
      });
    }
    final replaceId = int.tryParse('${local['replace_evidence_id'] ?? ''}');
    if (replaceId != null) _replaceEvidenceId = replaceId;
    final pendingPath = '${local['pending_photo'] ?? ''}';
    if (pendingPath.isNotEmpty && File(pendingPath).existsSync()) {
      _pendingPhoto = File(pendingPath);
      _pendingUploadId = '${local['pending_upload_id'] ?? ''}';
      _pendingAnswerId = int.tryParse('${local['pending_answer_id'] ?? ''}');
      final capturedAt = DateTime.tryParse('${local['captured_at'] ?? ''}');
      final latitude = double.tryParse('${local['latitude'] ?? ''}');
      final longitude = double.tryParse('${local['longitude'] ?? ''}');
      if (capturedAt != null && latitude != null && longitude != null) {
        _pendingCapture = InspectionCaptureResult(
          file: _pendingPhoto!,
          latitude: latitude,
          longitude: longitude,
          accuracy: double.tryParse('${local['accuracy'] ?? ''}') ?? 0,
          capturedAt: capturedAt,
        );
      }
    }
    if (mounted) setState(() {});
  }

  Future<void> _loadVisibleThumbs() async {
    if (_sectionIndex == null) return;
    final units = _sectionAnswers.expand(_units);
    for (final unit in units) {
      for (final raw in (unit['evidence'] as List? ?? const [])) {
        final item = Map<String, dynamic>.from(raw as Map);
        final id = item['id'] as int?;
        if (id == null || _thumbs.containsKey(id)) continue;
        try {
          final file = await _api.downloadEvidence(widget.inspectionId, id);
          if (mounted) setState(() => _thumbs[id] = file);
        } catch (_) {}
      }
    }
  }

  String? _expectedMeasurementStatus(Map<String, dynamic> current, int id) {
    final required = double.tryParse('${'${current['required_value'] ?? ''}'.trim().isNotEmpty ? current['required_value'] : (_required[id]?.text ?? '')}');
    final actualText = _actual[id]?.text.trim() ?? '';
    final length = _length[id]?.text.trim() ?? '';
    final width = _width[id]?.text.trim() ?? '';
    final actual = double.tryParse(actualText.isNotEmpty
        ? actualText
        : ((length.isNotEmpty && width.isNotEmpty) ? '${(double.tryParse(length) ?? 0) * (double.tryParse(width) ?? 0)}' : ''));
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
    _persistLocal();
    _debounce = Timer(const Duration(milliseconds: 800), () => _saveSection(silent: true));
  }

  Future<void> _persistLocal() async {
    final answers = <String, Map<String, dynamic>>{};
    for (final answer in _sectionIndex == null ? _answers : _sectionAnswers) {
      for (final unit in _units(answer)) {
        final id = unit['id'] as int;
        answers['$id'] = {
          'status': _status[id],
          'remarks_mr': _remarks[id]?.text ?? '',
          'actual': _actual[id]?.text ?? '',
          'details': _details[id]?.text ?? '',
        };
      }
    }
    final lastId = _sectionAnswers.isEmpty ? null : _units(_sectionAnswers.first).first['id'];
    await InspectionDraftStore.save(_userId, widget.inspectionId, {
      'last_answer_id': ?lastId,
      'last_section': _sectionIndex,
      'answers': answers,
      'replace_evidence_id': _replaceEvidenceId,
      'pending_photo': _pendingPhoto?.path,
      'pending_upload_id': _pendingUploadId,
      'pending_answer_id': _pendingAnswerId,
      'latitude': _pendingCapture?.latitude,
      'longitude': _pendingCapture?.longitude,
      'accuracy': _pendingCapture?.accuracy,
      'captured_at': _pendingCapture?.capturedAt.toIso8601String(),
      'saved_at': DateTime.now().toIso8601String(),
    });
  }

  Future<bool> _saveUnit(Map<String, dynamic> unit, {bool draft = true}) async {
    final id = unit['id'] as int;
    final status = _status[id];
    final remarks = _remarks[id]?.text ?? '';
    final details = _details[id]?.text ?? '';
    final actual = _actual[id]?.text ?? '';
    final length = _length[id]?.text ?? '';
    final width = _width[id]?.text ?? '';
    final functional = _functional[id]?.text ?? '';
    final required = _required[id]?.text ?? '';
    await _api.saveAnswer(widget.inspectionId, {
      'answer_id': id,
      'draft': draft,
      'last_answer_id': id,
      'status': ?status,
      'remarks_mr': remarks,
      if (actual.trim().isNotEmpty && (length.trim().isEmpty || width.trim().isEmpty)) 'actual': actual.trim(),
      if (length.trim().isNotEmpty) 'length': length.trim(),
      if (width.trim().isNotEmpty) 'width': width.trim(),
      if (functional.trim().isNotEmpty) 'functional_quantity': functional.trim(),
      if (details.trim().isNotEmpty) 'details': details.trim(),
      if (details.trim().isNotEmpty) 'selection': details.trim(),
      if (required.trim().isNotEmpty) 'required': required.trim(),
    });
    return true;
  }

  Future<bool> _saveSection({bool silent = false}) async {
    if (_sectionIndex == null) {
      await _persistLocal();
      return true;
    }
    if (!silent) {
      setState(() {
        _saving = true;
        _syncLabel = 'Saving...';
        _error = null;
      });
    }
    try {
      await _persistLocal();
      for (final answer in _sectionAnswers) {
        for (final unit in _units(answer)) {
          await _saveUnit(unit);
        }
      }
      if (_pendingPhoto != null && _pendingCapture != null) {
        await _uploadPending();
      }
      final inspection = _payload?['inspection'];
      if (inspection is Map) {
        inspection['draft_saved_at'] = DateTime.now().toIso8601String().substring(0, 19).replaceFirst('T', ' ');
      }
      if (!mounted) return true;
      setState(() => _syncLabel = 'Draft saved successfully.');
      return true;
    } catch (error) {
      await _persistLocal();
      if (mounted) {
        setState(() {
          _error = _userMessage(error, fallback: 'Save failed — Retry.');
          _syncLabel = 'Saved locally — synchronization pending';
        });
      }
      return false;
    } finally {
      if (mounted && !silent) setState(() => _saving = false);
    }
  }

  Future<void> _openSection(int index) async {
    if (_sectionIndex != null) {
      final saved = await _saveSection();
      if (!saved) return;
    }
    setState(() => _sectionIndex = index);
    if (_scroll.hasClients) _scroll.jumpTo(0);
    unawaited(_loadVisibleThumbs());
  }

  Future<void> _leaveSection() async {
    final saved = await _saveSection();
    if (!saved || !mounted) return;
    await _load(restoreSection: false);
    if (!mounted) return;
    setState(() => _sectionIndex = null);
  }

  Future<void> _selectStatus(Map<String, dynamic> unit, String status) async {
    final id = unit['id'] as int;
    if (unit['answer_mode'] == 'measurable') {
      final actual = _actual[id]?.text.trim() ?? '';
      if (actual.isNotEmpty && double.tryParse(actual) == null) {
        setState(() => _error = 'Actual quantity or area must be a number.');
        return;
      }
      final expected = _expectedMeasurementStatus(unit, id);
      if (expected != null && status != expected) {
        setState(() => _error = 'The selected answer does not match the actual SOP measurement.');
        return;
      }
    }
    setState(() {
      _status[id] = status;
      _error = null;
    });
    _scheduleSave();
  }

  Future<void> _captureEvidence({int? replaceEvidenceId, required int answerId}) async {
    _pendingAnswerId = answerId;
    try {
      final captured = await InspectionEvidenceCapture.capture();
      setState(() {
        _pendingPhoto = captured.file;
        _pendingCapture = captured;
        _pendingUploadId = const Uuid().v4();
        _replaceEvidenceId = replaceEvidenceId;
        _syncLabel = 'Evidence upload pending';
        _error = null;
      });
      await _persistLocal();
      await _uploadPending();
    } catch (error) {
      if (!mounted) return;
      setState(() {
        _error = _userMessage(error, fallback: 'Photo capture failed. Please try again.');
        _syncLabel = 'Upload failed';
      });
    }
  }

  Future<void> _uploadPending() async {
    final captured = _pendingCapture;
    final photo = _pendingPhoto;
    final answerId = _pendingAnswerId;
    if (captured == null || photo == null || answerId == null) return;
    setState(() {
      _uploading = true;
      _syncLabel = 'Evidence upload pending';
    });
    try {
      final uploaded = await _api.uploadEvidence(
        widget.inspectionId,
        photo.path,
        answerId: answerId,
        latitude: captured.latitude,
        longitude: captured.longitude,
        accuracy: captured.accuracy,
        capturedAt: DateFormat('yyyy-MM-dd HH:mm:ss').format(captured.capturedAt),
        clientUploadId: _pendingUploadId ?? const Uuid().v4(),
        replaceEvidenceId: _replaceEvidenceId,
      );
      if (uploaded['id'] == null) {
        throw Exception('Photo upload failed. Please try again.');
      }
      if (_replaceEvidenceId != null) {
        _thumbs.remove(_replaceEvidenceId);
      }
      _pendingPhoto = null;
      _pendingCapture = null;
      _pendingUploadId = null;
      _replaceEvidenceId = null;
      _pendingAnswerId = null;
      await _load(restoreSection: false);
      if (mounted) setState(() => _syncLabel = 'Successfully synchronized');
    } catch (error) {
      if (!mounted) return;
      setState(() {
        _error = _userMessage(error, fallback: 'Photo upload failed. Please try again.');
        _syncLabel = 'Upload failed';
      });
    } finally {
      if (mounted) setState(() => _uploading = false);
    }
  }

  Future<void> _removeEvidence(int evidenceId) async {
    await _api.deleteEvidence(widget.inspectionId, evidenceId);
    _thumbs.remove(evidenceId);
    await _load(restoreSection: false);
  }

  Future<void> _viewEvidence(int evidenceId) async {
    final file = _thumbs[evidenceId] ?? await _api.downloadEvidence(widget.inspectionId, evidenceId);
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
    await _load(restoreSection: false);
  }

  Future<void> _submit() async {
    if (_sectionIndex != null) {
      final saved = await _saveSection();
      if (!saved) return;
      await _load(restoreSection: false);
    }
    final incomplete = _answers.where((answer) => !_masterComplete(answer)).toList();
    if (incomplete.isNotEmpty) {
      final answer = incomplete.first;
      final section = _sectionIndexForAnswer(answer['id'] as int);
      setState(() {
        _sectionIndex = section;
        _error = 'Question ${_masterNumber(answer)} (${answer['code']}) is incomplete.';
      });
      return;
    }
    try {
      await _api.submit(widget.inspectionId);
      await InspectionDraftStore.clear(_userId, widget.inspectionId);
      if (!mounted) return;
      context.go('/inspections/${widget.inspectionId}/scorecard');
    } catch (error) {
      setState(() => _error = _userMessage(error, fallback: 'Final submit is blocked until every applicable question is complete.'));
    }
  }

  bool _masterComplete(Map<String, dynamic> answer) {
    if (answer['master_complete'] == true) return true;
    return _units(answer).every((unit) {
      if (unit['excluded'] == true) return true;
      if (unit['status'] == 'not_verified') return false;
      if (unit['requires_details'] == true && unit['requires_yes_no'] != true && !['recorded', 'not_applicable'].contains(unit['status'])) return false;
      if (unit['answer_mode'] == 'measurable' && (unit['actual_value'] == null || '${unit['actual_value']}'.isEmpty)) return false;
      if (['no', 'partially_available', 'non_compliant'].contains(unit['status']) && '${unit['remarks_mr'] ?? ''}'.trim().isEmpty) return false;
      if (unit['evidence_requirement'] == 'photo' && ((unit['evidence'] as List?) ?? const []).isEmpty) return false;
      return true;
    });
  }

  Color _statusBackground(String status) {
    return switch (status) {
      'Completed' => const Color(0xFFE5F3E9),
      'In Progress' => const Color(0xFFFAEFD9),
      _ => const Color(0xFFE8EEF2),
    };
  }

  Color _statusColor(String status) {
    return switch (status) {
      'Completed' => const Color(0xFF246B47),
      'In Progress' => const Color(0xFF956820),
      _ => const Color(0xFF52657C),
    };
  }

  @override
  Widget build(BuildContext context) {
    final answers = _answers;
    final inspection = Map<String, dynamic>.from(_payload?['inspection'] as Map? ?? {});
    final answered = int.tryParse('${inspection['completed_master_questions'] ?? ''}') ?? answers.where(_masterComplete).length;
    final total = int.tryParse('${inspection['total_master_questions'] ?? ''}') ?? answers.length;
    final remaining = int.tryParse('${inspection['remaining_master_questions'] ?? ''}') ?? (total - answered);
    final completion = inspection['completion_percentage'] ?? 0;
    final canSubmit = inspection['completion_complete'] == true;
    final keyboardOpen = MediaQuery.viewInsetsOf(context).bottom > 0;
    final bottomSafe = MediaQuery.paddingOf(context).bottom;
    final documents = (_payload?['documents'] as List? ?? const []);
    final reusable = (_payload?['reusable_documents'] as List? ?? const []);
    return PgPageScaffold(
      title: '${inspection['inspection_type_label'] ?? 'Centre Inspection'}',
      showBack: true,
      onBack: () async {
        if (_sectionIndex != null) {
          await _leaveSection();
          return;
        }
        if (context.mounted) smartBack(context);
      },
      body: _payload == null
          ? Center(child: _error == null ? const CircularProgressIndicator() : TextButton(onPressed: _load, child: Text(_error!)))
          : answers.isEmpty
              ? const Center(child: Text('No applicable inspection questions were returned.'))
              : Column(
                  children: [
                    Expanded(
                      child: _sectionIndex == null
                          ? ListView(
                              controller: _scroll,
                              padding: const EdgeInsets.fromLTRB(16, 12, 16, 16),
                              children: [
                                _summary(inspection, answered, total, remaining, completion),
                                const SizedBox(height: 12),
                                _domainLabReference(),
                                ..._sections.asMap().entries.map((entry) => _sectionCard(entry.key, entry.value)),
                                const SizedBox(height: 12),
                                const Text('Document Verification', style: TextStyle(fontWeight: FontWeight.w700)),
                                ...documents.map((raw) => _documentCard(Map<String, dynamic>.from(raw as Map), reusable)),
                                if (_error != null) ...[
                                  const SizedBox(height: 8),
                                  Text(_error!, style: const TextStyle(color: Color(0xFFA63E3E))),
                                ],
                              ],
                            )
                          : ListView.builder(
                              controller: _scroll,
                              padding: const EdgeInsets.fromLTRB(16, 12, 16, 16),
                              keyboardDismissBehavior: ScrollViewKeyboardDismissBehavior.onDrag,
                              itemCount: _sectionAnswers.length + 2,
                              itemBuilder: (context, index) {
                                if (index == 0) {
                                  return Column(
                                    crossAxisAlignment: CrossAxisAlignment.start,
                                    children: [
                                      _summary(inspection, answered, total, remaining, completion),
                                      const SizedBox(height: 8),
                                      Text('${_sections[_sectionIndex!]['section']}', style: const TextStyle(fontWeight: FontWeight.w700, color: InspectionTheme.navy, fontSize: 16)),
                                      const SizedBox(height: 10),
                                    ],
                                  );
                                }
                                if (index == _sectionAnswers.length + 1) {
                                  return Column(
                                    crossAxisAlignment: CrossAxisAlignment.start,
                                    children: [
                                      Text(_syncLabel, style: const TextStyle(color: InspectionTheme.slate, fontSize: 13)),
                                      if ((inspection['draft_saved_at'] ?? '').toString().isNotEmpty)
                                        Text('Last saved: ${inspection['draft_saved_at']}', style: const TextStyle(fontSize: 12, color: InspectionTheme.slate)),
                                      if (_error != null) ...[
                                        const SizedBox(height: 8),
                                        Text(_error!, style: const TextStyle(color: Color(0xFFA63E3E))),
                                        if (_syncLabel == 'Upload failed' || _pendingPhoto != null)
                                          TextButton(onPressed: _uploading ? null : _uploadPending, child: const Text('Retry Upload')),
                                        if (_syncLabel == 'Saved locally — synchronization pending' || _syncLabel == 'Save failed — Retry')
                                          TextButton(onPressed: _saving ? null : () => _saveSection(), child: const Text('Retry Save')),
                                      ],
                                    ],
                                  );
                                }
                                return Padding(
                                  padding: const EdgeInsets.only(bottom: 10),
                                  child: _questionCard(_sectionAnswers[index - 1]),
                                );
                              },
                            ),
                    ),
                    if (!keyboardOpen)
                      Padding(
                        padding: EdgeInsets.fromLTRB(16, 8, 16, 12 + bottomSafe),
                        child: _sectionIndex == null
                            ? Column(
                                children: [
                                  SizedBox(
                                    width: double.infinity,
                                    child: OutlinedButton.icon(
                                      onPressed: _saving ? null : () => _saveSection(),
                                      icon: const Icon(Icons.save_outlined),
                                      label: Text(_saving ? 'Saving...' : 'Save as Draft'),
                                    ),
                                  ),
                                  if (canSubmit) ...[
                                    const SizedBox(height: 8),
                                    SizedBox(
                                      width: double.infinity,
                                      child: FilledButton(onPressed: _submit, child: const Text('Submit Inspection')),
                                    ),
                                  ],
                                ],
                              )
                            : Row(
                                children: [
                                  Expanded(
                                    child: OutlinedButton(
                                      onPressed: () async {
                                        if (_sectionIndex == 0) {
                                          await _leaveSection();
                                        } else {
                                          await _openSection(_sectionIndex! - 1);
                                        }
                                      },
                                      child: const Text('Previous Section'),
                                    ),
                                  ),
                                  const SizedBox(width: 8),
                                  Expanded(
                                    child: OutlinedButton(
                                      onPressed: _saving ? null : () => _saveSection(),
                                      child: Text(_saving ? 'Saving...' : 'Save as Draft'),
                                    ),
                                  ),
                                  const SizedBox(width: 8),
                                  Expanded(
                                    child: FilledButton(
                                      onPressed: () async {
                                        if (_sectionIndex! >= _sections.length - 1) {
                                          await _leaveSection();
                                        } else {
                                          await _openSection(_sectionIndex! + 1);
                                        }
                                      },
                                      style: FilledButton.styleFrom(backgroundColor: InspectionTheme.navy),
                                      child: const Text('Next Section'),
                                    ),
                                  ),
                                ],
                              ),
                      ),
                  ],
                ),
    );
  }

  Widget _domainLabReference() {
    final assist = Map<String, dynamic>.from(_payload?['erp_assist'] as Map? ?? {});
    final domain = Map<String, dynamic>.from(
      (assist['domain_lab_equipment'] as Map?) ??
          ((assist['centre_assets'] as Map?)?['domain_lab_equipment'] as Map?) ??
          const {},
    );
    final rows = (domain['equipment'] as List? ?? const []).whereType<Map>().toList();
    if (rows.isEmpty) {
      return const SizedBox.shrink();
    }
    return Padding(
      padding: const EdgeInsets.only(bottom: 12),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          const Text('Domain Lab Equipment Reference', style: TextStyle(fontWeight: FontWeight.w700)),
          Text(
            '${domain['note'] ?? 'Independently verify the equipment before recording inspection answers.'}',
            style: const TextStyle(color: InspectionTheme.slate, height: 1.35),
          ),
          ...rows.map((row) => Padding(
                padding: const EdgeInsets.only(top: 6),
                child: Text(
                  '${row['equipment_name'] ?? ''} · ${row['job_role'] ?? ''} · Required ${row['required_quantity'] ?? 0} · Actual ${row['actual_quantity'] ?? 0} · Working ${row['working_quantity'] ?? 0} · ${row['status'] ?? ''}',
                  style: const TextStyle(height: 1.35),
                ),
              )),
        ],
      ),
    );
  }

  Widget _summary(Map<String, dynamic> inspection, int answered, int total, int remaining, dynamic completion) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text('${inspection['inspection_type_label'] ?? 'Centre Inspection'}', style: const TextStyle(fontWeight: FontWeight.w700, color: InspectionTheme.navy, fontSize: 16)),
        Text('${inspection['centre_name'] ?? ''}', style: const TextStyle(fontWeight: FontWeight.w600)),
        Text('Status: ${inspection['status_label'] ?? inspection['status'] ?? ''}'),
        Text('Inspection Completion: $completion%', style: const TextStyle(fontWeight: FontWeight.w600)),
        Text('Answered Questions / Total Questions: $answered / $total', style: const TextStyle(fontWeight: FontWeight.w600)),
        Text('Remaining Questions: $remaining', style: const TextStyle(fontWeight: FontWeight.w600)),
        const SizedBox(height: 6),
        LinearProgressIndicator(
          value: total == 0 ? 0 : (answered / total).clamp(0, 1),
          color: InspectionTheme.navy,
          backgroundColor: const Color(0xFFE4EAF3),
        ),
      ],
    );
  }

  Widget _sectionCard(int index, Map<String, dynamic> section) {
    final status = '${section['status'] ?? 'Not Started'}';
    final answered = int.tryParse('${section['answered'] ?? 0}') ?? 0;
    final total = int.tryParse('${section['total'] ?? 0}') ?? 0;
    final percentage = double.tryParse('${section['percentage'] ?? 0}') ?? 0;
    return Card(
      margin: const EdgeInsets.only(bottom: 8),
      child: InkWell(
        onTap: () => _openSection(index),
        borderRadius: BorderRadius.circular(12),
        child: Padding(
          padding: const EdgeInsets.all(12),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text('${section['section']}', style: const TextStyle(fontWeight: FontWeight.w700, color: InspectionTheme.navy, height: 1.35)),
              const SizedBox(height: 4),
              Text('$answered / $total'),
              const SizedBox(height: 6),
              LinearProgressIndicator(
                value: total == 0 ? 0 : (percentage / 100).clamp(0, 1),
                color: _statusColor(status),
                backgroundColor: const Color(0xFFE4EAF3),
              ),
              const SizedBox(height: 8),
              Container(
                padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 4),
                decoration: BoxDecoration(color: _statusBackground(status), borderRadius: BorderRadius.circular(999)),
                child: Text(status, style: TextStyle(color: _statusColor(status), fontWeight: FontWeight.w700, fontSize: 12)),
              ),
            ],
          ),
        ),
      ),
    );
  }

  Widget _questionCard(Map<String, dynamic> current) {
    final sf = '${current['sf_number'] ?? current['sf_reference'] ?? ''}'.trim();
    final itemNumber = '${current['item_number'] ?? ''}'.trim();
    final section = '${current['section_en'] ?? current['section'] ?? ''}'.trim();
    final sopEn = '${current['required_standard_en'] ?? current['required_standard'] ?? ''}'.trim();
    final sopMr = '${current['required_standard_mr'] ?? ''}'.trim();
    final units = _units(current);
    return Container(
      key: ValueKey('question-${current['id']}'),
      padding: const EdgeInsets.all(14),
      decoration: BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.circular(12),
        border: Border.all(color: InspectionTheme.navy, width: 1.2),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text('Question ${_masterNumber(current)} · ${current['checklist_id'] ?? current['code']}', style: const TextStyle(fontWeight: FontWeight.w700, color: InspectionTheme.navy)),
          const SizedBox(height: 4),
          Text('SF No.: ${sf.isEmpty ? '—' : sf}${section.isEmpty ? '' : ' · $section'}${itemNumber.isEmpty ? '' : ' · Item $itemNumber'}', style: const TextStyle(color: InspectionTheme.slate)),
          const SizedBox(height: 6),
          Text('${current['question_en'] ?? ''}', style: const TextStyle(fontSize: 16, height: 1.4, color: InspectionTheme.navy, fontWeight: FontWeight.w600)),
          if ('${current['question_mr'] ?? ''}'.trim().isNotEmpty) ...[
            const SizedBox(height: 4),
            Text('${current['question_mr']}', style: const TextStyle(fontFamily: 'NotoSansDevanagari', fontSize: 16, height: 1.45, color: InspectionTheme.navy)),
          ],
          if (sopEn.isNotEmpty || sopMr.isNotEmpty) ...[
            const SizedBox(height: 10),
            Container(
              width: double.infinity,
              padding: const EdgeInsets.all(10),
              decoration: BoxDecoration(color: const Color(0xFFEEF3F7), borderRadius: BorderRadius.circular(10)),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  const Text('Required SOP Standard', style: TextStyle(fontWeight: FontWeight.w700)),
                  if (sopEn.isNotEmpty) Text(sopEn),
                  if (sopMr.isNotEmpty && sopMr != sopEn) ...[
                    const SizedBox(height: 4),
                    Text(sopMr, style: const TextStyle(fontFamily: 'NotoSansDevanagari', height: 1.4)),
                  ],
                ],
              ),
            ),
          ],
          for (final unit in units) ...[
            if (units.length > 1) ...[
              const SizedBox(height: 12),
              Text('${unit['repeat_label'] ?? unit['unit_key'] ?? 'Response'}', style: const TextStyle(fontWeight: FontWeight.w700, color: InspectionTheme.navy)),
            ],
            ..._unitFields(unit),
          ],
        ],
      ),
    );
  }

  List<Widget> _unitFields(Map<String, dynamic> unit) {
    final id = unit['id'] as int;
    final evidence = (unit['evidence'] as List? ?? const []).map((item) => Map<String, dynamic>.from(item as Map)).toList();
    final measurable = unit['answer_mode'] == 'measurable';
    final allowsPartial = unit['allows_partial'] == true;
    final allowsNa = unit['allows_na'] == true;
    final requiresYesNo = unit['requires_yes_no'] != false;
    final requiresDetails = unit['requires_details'] == true;
    final selected = _status[id];
    final unitLabel = '${unit['measurement_unit'] ?? ''}'.trim();
    final showFollowUp = selected == 'no' || selected == 'partially_available' || selected == 'not_applicable';
    final showPhoto = showFollowUp || unit['evidence_requirement'] == 'photo' || evidence.isNotEmpty || (_pendingPhoto != null && _pendingAnswerId == id);
    final options = (unit['selection_options'] as List? ?? const []).map((item) => '$item').where((item) => item.isNotEmpty).toList();
    return [
      if (requiresDetails || options.isNotEmpty) ...[
        const SizedBox(height: 10),
        if (options.isNotEmpty)
          DropdownButtonFormField<String>(
            initialValue: options.contains(_controller(_details, id, '').text) ? _controller(_details, id, '').text : null,
            items: options.map((option) => DropdownMenuItem(value: option, child: Text(option))).toList(),
            onChanged: (value) {
              _controller(_details, id, '').text = value ?? '';
              _scheduleSave();
            },
            decoration: const InputDecoration(labelText: 'Recorded selection', border: OutlineInputBorder(), isDense: true),
          )
        else
          TextField(
            controller: _controller(_details, id, ''),
            minLines: 2,
            maxLines: 4,
            decoration: const InputDecoration(labelText: 'Recorded details', border: OutlineInputBorder(), isDense: true),
            onChanged: (_) => _scheduleSave(),
          ),
      ],
      if (measurable) ...[
        const SizedBox(height: 10),
        if ('${unit['required_value'] ?? ''}'.trim().isNotEmpty)
          InputDecorator(
            decoration: InputDecoration(
              labelText: 'Required as per SOP',
              border: const OutlineInputBorder(),
              isDense: true,
              suffixText: unitLabel.isEmpty ? null : unitLabel,
            ),
            child: Text('${unit['required_value']}'),
          ),
        const SizedBox(height: 8),
        TextField(
          controller: _controller(_actual, id, ''),
          keyboardType: const TextInputType.numberWithOptions(decimal: true),
          decoration: InputDecoration(
            labelText: 'Actual Available',
            border: const OutlineInputBorder(),
            isDense: true,
            suffixText: unitLabel.isEmpty ? null : unitLabel,
          ),
          onChanged: (_) => _scheduleSave(),
        ),
        if (['sq_ft', 'sq. ft.', 'sq_m'].contains(unitLabel) || '${unit['calculation_rule'] ?? ''}'.contains('sqft') || '${unit['calculation_rule'] ?? ''}'.contains('area')) ...[
          const SizedBox(height: 8),
          TextField(controller: _controller(_length, id, ''), keyboardType: const TextInputType.numberWithOptions(decimal: true), decoration: const InputDecoration(labelText: 'Length', border: OutlineInputBorder(), isDense: true), onChanged: (_) => _scheduleSave()),
          const SizedBox(height: 8),
          TextField(controller: _controller(_width, id, ''), keyboardType: const TextInputType.numberWithOptions(decimal: true), decoration: const InputDecoration(labelText: 'Width', border: OutlineInputBorder(), isDense: true), onChanged: (_) => _scheduleSave()),
        ],
        if ('${unit['calculation_rule'] ?? ''}' == 'functional_minimum') ...[
          const SizedBox(height: 8),
          TextField(controller: _controller(_functional, id, ''), keyboardType: const TextInputType.numberWithOptions(decimal: true), decoration: const InputDecoration(labelText: 'Functional quantity', border: OutlineInputBorder(), isDense: true), onChanged: (_) => _scheduleSave()),
        ],
      ],
      if (requiresYesNo) ...[
        const SizedBox(height: 8),
        const Text('Answer', style: TextStyle(fontWeight: FontWeight.w700)),
        Material(
          type: MaterialType.transparency,
          child: RadioGroup<String>(
            groupValue: selected,
            onChanged: (value) {
              if (value != null) _selectStatus(unit, value);
            },
            child: Column(
              children: [
                const RadioListTile<String>(dense: true, contentPadding: EdgeInsets.zero, value: 'yes', title: Text('Yes')),
                const RadioListTile<String>(dense: true, contentPadding: EdgeInsets.zero, value: 'no', title: Text('No')),
                if (allowsPartial) const RadioListTile<String>(dense: true, contentPadding: EdgeInsets.zero, value: 'partially_available', title: Text('Partially Available')),
                if (allowsNa) const RadioListTile<String>(dense: true, contentPadding: EdgeInsets.zero, value: 'not_applicable', title: Text('Not Applicable')),
              ],
            ),
          ),
        ),
      ],
      if (showFollowUp || selected == 'yes' || !requiresYesNo) ...[
        TextField(
          controller: _controller(_remarks, id, ''),
          minLines: 2,
          maxLines: 4,
          textInputAction: TextInputAction.newline,
          keyboardType: TextInputType.multiline,
          decoration: InputDecoration(
            labelText: showFollowUp || !requiresYesNo ? 'Remarks' : 'Remarks (optional)',
            border: const OutlineInputBorder(),
            isDense: true,
          ),
          onChanged: (_) => _scheduleSave(),
        ),
      ],
      if (showPhoto) ...[
        const SizedBox(height: 10),
        const Text('Photo Evidence', style: TextStyle(fontWeight: FontWeight.w700)),
        const Text('Camera Only · Automatic GPS Location · Automatic Date & Time', style: TextStyle(fontSize: 12, color: InspectionTheme.slate)),
        const SizedBox(height: 8),
        OutlinedButton.icon(
          onPressed: _uploading ? null : () => _captureEvidence(answerId: id),
          icon: const Icon(Icons.photo_camera_outlined),
          label: Text(_uploading ? 'Uploading...' : (evidence.isEmpty ? 'Capture Photo' : 'Add Photo')),
        ),
        if (_pendingPhoto != null && _pendingAnswerId == id) ...[
          const SizedBox(height: 8),
          Image.file(_pendingPhoto!, height: 120, fit: BoxFit.cover),
          Text(_uploading ? 'Upload status: Uploading...' : 'Upload status: Pending retry'),
          TextButton(onPressed: _uploading ? null : _uploadPending, child: const Text('Retry Upload')),
        ],
        for (final item in evidence) ...[
          const SizedBox(height: 8),
          if (_thumbs[item['id']] != null) Image.file(_thumbs[item['id']]!, height: 120, fit: BoxFit.cover),
          Text('Captured: ${item['captured_at'] ?? '—'}'),
          Text('GPS: ${item['latitude'] ?? '—'}, ${item['longitude'] ?? '—'}'),
          Wrap(
            spacing: 8,
            children: [
              TextButton(onPressed: () => _viewEvidence(item['id'] as int), child: const Text('View Photo')),
              TextButton(onPressed: _uploading ? null : () => _captureEvidence(replaceEvidenceId: item['id'] as int, answerId: id), child: const Text('Retake Photo')),
              TextButton(onPressed: () => _removeEvidence(item['id'] as int), child: const Text('Remove Photo')),
            ],
          ),
        ],
      ],
    ];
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
                    await _load(restoreSection: false);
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
