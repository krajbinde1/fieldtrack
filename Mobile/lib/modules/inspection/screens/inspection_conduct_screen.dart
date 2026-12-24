import 'dart:async';
import 'dart:io';

import 'package:dio/dio.dart';
import 'package:file_picker/file_picker.dart';
import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import 'package:intl/intl.dart';
import 'package:uuid/uuid.dart';

import '../../../core/api/api_errors.dart';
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
  bool _uploading = false;
  bool _review = false;
  String? _selectedStatus;
  Timer? _debounce;
  File? _pendingPhoto;
  InspectionCaptureResult? _pendingCapture;
  String? _pendingUploadId;
  final _scroll = ScrollController();
  final _remarksFocus = FocusNode();
  final _remarks = TextEditingController();
  final _actual = TextEditingController();
  final _length = TextEditingController();
  final _width = TextEditingController();
  final _functional = TextEditingController();
  final _details = TextEditingController();
  final _required = TextEditingController();
  int? _replaceEvidenceId;
  int? _pendingAnswerId;
  final Map<int, File> _thumbs = {};
  final Map<int, String> _repeatStatus = {};
  final Map<int, TextEditingController> _repeatRemarks = {};
  final Map<int, TextEditingController> _repeatDetails = {};
  final Map<int, TextEditingController> _repeatActual = {};

  InspectionApi get _api => InspectionApi(widget.auth);
  int get _userId => widget.auth.session?.user.id ?? 0;

  @override
  void initState() {
    super.initState();
    _remarksFocus.addListener(() {
      if (_remarksFocus.hasFocus) {
        WidgetsBinding.instance.addPostFrameCallback((_) => _ensureRemarksVisible());
      }
    });
    _load();
  }

  @override
  void dispose() {
    _debounce?.cancel();
    _scroll.dispose();
    _remarksFocus.dispose();
    _remarks.dispose();
    _actual.dispose();
    _length.dispose();
    _width.dispose();
    _functional.dispose();
    _details.dispose();
    _required.dispose();
    for (final controller in [..._repeatRemarks.values, ..._repeatDetails.values, ..._repeatActual.values]) {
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

  Future<void> _ensureRemarksVisible() async {
    if (!_scroll.hasClients) return;
    await Future<void>.delayed(const Duration(milliseconds: 250));
    if (!_scroll.hasClients) return;
    await _scroll.animateTo(
      _scroll.position.maxScrollExtent,
      duration: const Duration(milliseconds: 200),
      curve: Curves.easeOut,
    );
  }

  Future<void> _load({bool restoreIndex = true}) async {
    try {
      final payload = await _api.show(widget.inspectionId);
      final local = await InspectionDraftStore.load(_userId, widget.inspectionId);
      if (!mounted) return;
      final answers = ((payload['answers'] as List?) ?? const []);
      var index = _index;
      if (restoreIndex) {
        final lastId = int.tryParse('${payload['inspection']?['last_answer_id'] ?? local?['last_answer_id'] ?? ''}');
        if (lastId != null) {
          final found = answers.indexWhere((item) {
            final map = item as Map;
            if (map['id'] == lastId) return true;
            final repeats = map['repeats'] as List? ?? const [];
            return repeats.any((repeat) => (repeat as Map)['id'] == lastId);
          });
          if (found >= 0) index = found;
        }
      }
      setState(() {
        _payload = payload;
        _index = index;
        _error = null;
      });
      _syncFields(preserveTyped: !restoreIndex);
      if (restoreIndex) {
        await _restoreLocalDraft(local);
      }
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

  Map<String, dynamic>? get _current {
    final answers = _answers;
    if (answers.isEmpty) return null;
    return answers[_index.clamp(0, answers.length - 1)];
  }

  void _syncFields({bool preserveTyped = false}) {
    final current = _current;
    if (current == null) return;
    if (!preserveTyped) {
      final status = '${current['status'] ?? ''}';
      _selectedStatus = ['yes', 'no', 'partially_available', 'not_applicable', 'compliant', 'non_compliant', 'recorded'].contains(status)
          ? (status == 'compliant' ? 'yes' : status == 'non_compliant' ? 'no' : status == 'recorded' ? null : status)
          : null;
      _remarks.text = '${current['remarks_mr'] ?? ''}';
      _actual.text = '${current['actual_value'] ?? current['values']?['actual'] ?? ''}';
      _length.text = '${current['values']?['length'] ?? ''}';
      _width.text = '${current['values']?['width'] ?? ''}';
      _functional.text = '${current['values']?['functional_quantity'] ?? ''}';
      _details.text = '${current['values']?['details'] ?? current['values']?['selection'] ?? current['values']?['amount'] ?? ''}';
      _required.text = '${current['required_value'] ?? current['values']?['required'] ?? ''}';
    }
    unawaited(_loadThumbs(current));
    for (final raw in (current['repeats'] as List? ?? const [])) {
      unawaited(_loadThumbs(Map<String, dynamic>.from(raw as Map)));
    }
  }

  Future<void> _restoreLocalDraft(Map<String, dynamic>? local) async {
    if (local == null) return;
    final current = _current;
    if (current == null) return;
    if ('${local['last_answer_id'] ?? ''}' != '${current['id']}') return;
    final remarks = '${local['remarks_mr'] ?? ''}';
    if (remarks.isNotEmpty) {
      _remarks.text = remarks;
    }
    final actual = '${local['actual'] ?? ''}';
    if (actual.isNotEmpty) {
      _actual.text = actual;
    }
    final status = '${local['status'] ?? ''}';
    if (['yes', 'no', 'partially_available', 'not_applicable'].contains(status)) {
      _selectedStatus = status;
    }
    final details = '${local['details'] ?? ''}';
    if (details.isNotEmpty) {
      _details.text = details;
    }
    final required = '${local['required'] ?? ''}';
    if (required.isNotEmpty) {
      _required.text = required;
    }
    final replaceId = int.tryParse('${local['replace_evidence_id'] ?? ''}');
    if (replaceId != null) {
      _replaceEvidenceId = replaceId;
    }
    final pendingPath = '${local['pending_photo'] ?? ''}';
    if (pendingPath.isNotEmpty && File(pendingPath).existsSync()) {
      _pendingPhoto = File(pendingPath);
      _pendingUploadId = '${local['pending_upload_id'] ?? ''}';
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
    final required = double.tryParse('${'${current['required_value'] ?? ''}'.trim().isNotEmpty ? current['required_value'] : _required.text}');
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
    _persistLocal();
    _debounce = Timer(const Duration(milliseconds: 800), () => _save(draft: true, silent: true));
  }

  Future<void> _persistLocal() async {
    final current = _current;
    if (current == null) return;
    await InspectionDraftStore.save(_userId, widget.inspectionId, {
      'last_answer_id': current['id'],
      'status': _selectedStatus,
      'remarks_mr': _remarks.text,
      'actual': _actual.text,
      'details': _details.text,
      'required': _required.text,
      'replace_evidence_id': _replaceEvidenceId,
      'pending_photo': _pendingPhoto?.path,
      'pending_upload_id': _pendingUploadId,
      'latitude': _pendingCapture?.latitude,
      'longitude': _pendingCapture?.longitude,
      'accuracy': _pendingCapture?.accuracy,
      'captured_at': _pendingCapture?.capturedAt.toIso8601String(),
      'saved_at': DateTime.now().toIso8601String(),
    });
  }

  void _rememberCurrentAnswer() {
    final raw = _payload?['answers'];
    if (raw is! List || _index < 0 || _index >= raw.length || raw[_index] is! Map) return;
    final item = raw[_index] as Map;
    if (_selectedStatus != null) item['status'] = _selectedStatus;
    item['remarks_mr'] = _remarks.text;
    if (_actual.text.trim().isNotEmpty) item['actual_value'] = _actual.text.trim();
  }

  Future<bool> _save({bool draft = true, bool silent = false, bool advance = false}) async {
    final current = _current;
    if (current == null) return false;
    if (!draft && (_selectedStatus == 'no' || _selectedStatus == 'partially_available') && _remarks.text.trim().isEmpty) {
      setState(() => _error = 'Remarks are required for No or Partially Available.');
      return false;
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
      final repeats = (current['repeats'] as List? ?? const []).map((item) => Map<String, dynamic>.from(item as Map)).toList();
      if (repeats.length > 1) {
        for (final repeat in repeats) {
          await _saveRepeat(repeat, draft: draft);
        }
      } else {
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
          if (_details.text.trim().isNotEmpty) 'details': _details.text.trim(),
          if (_details.text.trim().isNotEmpty) 'selection': _details.text.trim(),
          if (_required.text.trim().isNotEmpty) 'required': _required.text.trim(),
        });
      }
      if (_pendingPhoto != null && _pendingCapture != null) {
        await _uploadPending();
      }
      _rememberCurrentAnswer();
      if (!silent) {
        await _load(restoreIndex: false);
      }
      final inspection = _payload?['inspection'];
      if (inspection is Map) {
        inspection['draft_saved_at'] = DateTime.now().toIso8601String().substring(0, 19).replaceFirst('T', ' ');
        inspection['last_answer_id'] = current['id'];
      }
      if (!mounted) return true;
      setState(() => _syncLabel = draft ? 'Draft saved successfully.' : 'Successfully synchronized');
      if (advance && _index < _answers.length - 1) {
        setState(() => _index++);
        _syncFields();
      }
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
    await _save(draft: true, silent: true);
    await _load(restoreIndex: false);
  }

  Future<void> _captureEvidence({int? replaceEvidenceId, int? answerId}) async {
    final current = _current;
    if (current == null) return;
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
    final current = _current;
    final captured = _pendingCapture;
    final photo = _pendingPhoto;
    if (current == null || captured == null || photo == null) return;
    setState(() {
      _uploading = true;
      _syncLabel = 'Evidence upload pending';
    });
    try {
      final uploaded = await _api.uploadEvidence(
        widget.inspectionId,
        photo.path,
        answerId: _pendingAnswerId ?? current['id'] as int,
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
      await _load(restoreIndex: false);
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
    await _load(restoreIndex: false);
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
    await _load(restoreIndex: false);
  }

  Future<void> _submit() async {
    final incompleteIndex = _answers.indexWhere((answer) => !_masterComplete(answer));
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
      final saved = await _save(draft: false);
      if (!saved) return;
      await _api.submit(widget.inspectionId);
      await InspectionDraftStore.clear(_userId, widget.inspectionId);
      if (!mounted) return;
      context.go('/inspections/${widget.inspectionId}/scorecard');
    } catch (error) {
      setState(() => _error = _userMessage(error, fallback: 'Final submit is blocked until every applicable question is complete.'));
    }
  }

  @override
  Widget build(BuildContext context) {
    final answers = _answers;
    final current = _current;
    final documents = (_payload?['documents'] as List? ?? const []);
    final reusable = (_payload?['reusable_documents'] as List? ?? const []);
    final inspection = Map<String, dynamic>.from(_payload?['inspection'] as Map? ?? {});
    final answered = int.tryParse('${inspection['completed_master_questions'] ?? ''}') ?? answers.where(_masterComplete).length;
    final completion = inspection['completion_percentage'] ?? 0;
    final canSubmit = inspection['completion_complete'] == true;
    final keyboardOpen = MediaQuery.viewInsetsOf(context).bottom > 0;
    final bottomSafe = MediaQuery.paddingOf(context).bottom;
    return PgPageScaffold(
      title: '${inspection['inspection_type_label'] ?? 'Centre Inspection'}',
      showBack: true,
      body: _payload == null
          ? Center(child: _error == null ? const CircularProgressIndicator() : TextButton(onPressed: _load, child: Text(_error!)))
          : answers.isEmpty
              ? const Center(child: Text('No applicable inspection questions were returned.'))
              : Column(
                  children: [
                    Expanded(
                      child: ListView(
                        controller: _scroll,
                        padding: const EdgeInsets.fromLTRB(16, 12, 16, 16),
                        keyboardDismissBehavior: ScrollViewKeyboardDismissBehavior.onDrag,
                        children: [
                          if (_review) ...[
                            Text('Review Answers · $answered/${answers.length} answered · $completion% complete'),
                            const SizedBox(height: 8),
                            ...answers.where((answer) => answer['excluded'] != true).map(_reviewTile),
                            const SizedBox(height: 12),
                            const Text('Document Verification', style: TextStyle(fontWeight: FontWeight.w700)),
                            ...documents.map((raw) => _documentCard(Map<String, dynamic>.from(raw as Map), reusable)),
                          ] else if (current != null) ...[
                            _header(inspection, current, answers.length, answered, completion),
                            const SizedBox(height: 10),
                            ((current['repeats'] as List?) ?? const []).length > 1 ? _repeatQuestionCard(current) : _questionCard(current),
                            const SizedBox(height: 8),
                            Text(_syncLabel, style: const TextStyle(color: InspectionTheme.slate, fontSize: 13)),
                            if ((inspection['draft_saved_at'] ?? '').toString().isNotEmpty)
                              Text('Last saved: ${inspection['draft_saved_at']}', style: const TextStyle(fontSize: 12, color: InspectionTheme.slate)),
                          ],
                          if (_error != null) ...[
                            const SizedBox(height: 8),
                            Text(_error!, style: const TextStyle(color: Color(0xFFA63E3E))),
                            if (_syncLabel == 'Upload failed' || _pendingPhoto != null)
                              TextButton(onPressed: _uploading ? null : _uploadPending, child: const Text('Retry Upload')),
                            if (_syncLabel == 'Saved locally — synchronization pending' || _syncLabel == 'Save failed — Retry')
                              TextButton(onPressed: _saving ? null : () => _save(draft: true), child: const Text('Retry Save')),
                          ],
                        ],
                      ),
                    ),
                    if (!keyboardOpen)
                      Padding(
                        padding: EdgeInsets.fromLTRB(16, 8, 16, 12 + bottomSafe),
                        child: Column(
                          children: [
                            SizedBox(
                              width: double.infinity,
                              child: OutlinedButton.icon(
                                onPressed: _saving ? null : () => _save(draft: true),
                                icon: const Icon(Icons.save_outlined),
                                label: Text(_saving ? 'Saving...' : 'Save as Draft'),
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
                                            await _save(draft: true, silent: true);
                                            await _load(restoreIndex: false);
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
                                      await _save(draft: true, silent: true);
                                      await _load(restoreIndex: false);
                                      if (!mounted) return;
                                      if (_index >= _answers.length - 1) {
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
                                  Expanded(child: FilledButton(onPressed: canSubmit ? _submit : null, child: const Text('Submit Inspection'))),
                                ],
                              ],
                            ),
                          ],
                        ),
                      ),
                  ],
                ),
    );
  }

  bool _masterComplete(Map<String, dynamic> answer) {
    if (answer['master_complete'] == true) return true;
    final repeats = (answer['repeats'] as List? ?? const []).map((item) => Map<String, dynamic>.from(item as Map)).toList();
    final units = repeats.isEmpty ? [answer] : repeats;
    return units.every((unit) {
      if (unit['excluded'] == true) return true;
      if (unit['status'] == 'not_verified') return false;
      if (unit['requires_details'] == true && unit['requires_yes_no'] != true && !['recorded', 'not_applicable'].contains(unit['status'])) return false;
      if (unit['answer_mode'] == 'measurable' && (unit['actual_value'] == null || '${unit['actual_value']}'.isEmpty)) return false;
      if (['no', 'partially_available', 'non_compliant'].contains(unit['status']) && '${unit['remarks_mr'] ?? ''}'.trim().isEmpty) return false;
      if (unit['evidence_requirement'] == 'photo' && ((unit['evidence'] as List?) ?? const []).isEmpty) return false;
      return true;
    });
  }

  Widget _header(Map<String, dynamic> inspection, Map<String, dynamic> current, int total, int answered, dynamic completion) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text('${inspection['inspection_type_label'] ?? 'Centre Inspection'}', style: const TextStyle(fontWeight: FontWeight.w700, color: InspectionTheme.navy)),
        Text('${current['section'] ?? ''}', style: const TextStyle(color: InspectionTheme.slate)),
        const SizedBox(height: 4),
        Text('Question ${_index + 1} of $total', style: const TextStyle(fontWeight: FontWeight.w600)),
        Text('$answered of $total answered', style: const TextStyle(fontWeight: FontWeight.w600)),
        Text('Inspection Completion: $completion%', style: const TextStyle(fontWeight: FontWeight.w600)),
        const SizedBox(height: 6),
        LinearProgressIndicator(
          value: total == 0 ? 0 : answered / total,
          color: InspectionTheme.navy,
          backgroundColor: const Color(0xFFE4EAF3),
        ),
      ],
    );
  }

  Future<void> _saveRepeat(Map<String, dynamic> repeat, {bool draft = true}) async {
    final id = repeat['id'] as int;
    final status = _repeatStatus[id] ?? '${repeat['status'] ?? ''}';
    final remarks = _repeatRemarks[id]?.text ?? '${repeat['remarks_mr'] ?? ''}';
    final details = _repeatDetails[id]?.text ?? '';
    final actual = _repeatActual[id]?.text ?? '';
    await _api.saveAnswer(widget.inspectionId, {
      'answer_id': id,
      'draft': draft,
      'last_answer_id': id,
      if (['yes', 'no', 'partially_available', 'not_applicable'].contains(status)) 'status': status,
      'remarks_mr': remarks,
      if (details.trim().isNotEmpty) 'details': details.trim(),
      if (details.trim().isNotEmpty) 'selection': details.trim(),
      if (actual.trim().isNotEmpty) 'actual': actual.trim(),
    });
  }

  TextEditingController _repeatController(Map<int, TextEditingController> store, int id, String value) {
    return store.putIfAbsent(id, () => TextEditingController(text: value == 'null' ? '' : value));
  }

  Widget _repeatQuestionCard(Map<String, dynamic> current) {
    final repeats = (current['repeats'] as List? ?? const []).map((item) => Map<String, dynamic>.from(item as Map)).toList();
    final sf = '${current['sf_number'] ?? current['sf_reference'] ?? ''}'.trim();
    final itemNumber = '${current['item_number'] ?? ''}'.trim();
    return Container(
      padding: const EdgeInsets.all(14),
      decoration: BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.circular(12),
        border: Border.all(color: InspectionTheme.navy, width: 1.2),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text('Question ${_index + 1}', style: const TextStyle(fontWeight: FontWeight.w700, color: InspectionTheme.navy)),
          const SizedBox(height: 6),
          Text('${current['question_en'] ?? ''}', style: const TextStyle(fontSize: 16, height: 1.4, color: InspectionTheme.navy, fontWeight: FontWeight.w600)),
          if ('${current['question_mr'] ?? ''}'.trim().isNotEmpty) ...[
            const SizedBox(height: 4),
            Text('${current['question_mr']}', style: const TextStyle(fontFamily: 'NotoSansDevanagari', fontSize: 16, height: 1.45, color: InspectionTheme.navy)),
          ],
          const SizedBox(height: 10),
          Container(
            width: double.infinity,
            padding: const EdgeInsets.all(10),
            decoration: BoxDecoration(color: const Color(0xFFEEF3F7), borderRadius: BorderRadius.circular(10)),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                const Text('Required SOP Standard', style: TextStyle(fontWeight: FontWeight.w700)),
                Text('${current['required_standard_en'] ?? current['required_standard'] ?? ''}'),
                if ('${current['required_standard_mr'] ?? ''}'.trim().isNotEmpty) ...[
                  const SizedBox(height: 4),
                  Text('${current['required_standard_mr']}', style: const TextStyle(fontFamily: 'NotoSansDevanagari', height: 1.4)),
                ],
                if (sf.isNotEmpty || itemNumber.isNotEmpty)
                  Text('SF No.: ${sf.isEmpty ? '—' : sf}${itemNumber.isEmpty ? '' : ' · Item $itemNumber'}'),
                if ('${current['source_note'] ?? ''}'.trim().isNotEmpty)
                  Text('Source note: ${current['source_note']}', style: const TextStyle(fontSize: 12, color: InspectionTheme.slate)),
              ],
            ),
          ),
          for (final repeat in repeats) ...[
            const SizedBox(height: 12),
            Text('${repeat['repeat_label'] ?? repeat['unit_key'] ?? 'Response'}', style: const TextStyle(fontWeight: FontWeight.w700, color: InspectionTheme.navy)),
            if (repeat['requires_details'] == true) ...[
              const SizedBox(height: 8),
              TextField(
                controller: _repeatController(_repeatDetails, repeat['id'] as int, '${repeat['values']?['details'] ?? ''}'),
                minLines: 2,
                maxLines: 4,
                decoration: const InputDecoration(labelText: 'Recorded details', border: OutlineInputBorder(), isDense: true),
                onChanged: (_) => _scheduleSave(),
              ),
            ],
            if (repeat['answer_mode'] == 'measurable') ...[
              const SizedBox(height: 8),
              TextField(
                controller: _repeatController(_repeatActual, repeat['id'] as int, '${repeat['actual_value'] ?? ''}'),
                keyboardType: const TextInputType.numberWithOptions(decimal: true),
                decoration: const InputDecoration(labelText: 'Actual Available', border: OutlineInputBorder(), isDense: true),
                onChanged: (_) => _scheduleSave(),
              ),
            ],
            if (repeat['requires_yes_no'] != false) ...[
              RadioGroup<String>(
                groupValue: _repeatStatus[repeat['id'] as int] ?? (['yes', 'no', 'partially_available', 'not_applicable'].contains('${repeat['status']}') ? '${repeat['status']}' : null),
                onChanged: (value) {
                  if (value == null) return;
                  setState(() => _repeatStatus[repeat['id'] as int] = value);
                  _scheduleSave();
                },
                child: Column(
                  children: [
                    const RadioListTile<String>(dense: true, contentPadding: EdgeInsets.zero, value: 'yes', title: Text('Yes')),
                    const RadioListTile<String>(dense: true, contentPadding: EdgeInsets.zero, value: 'no', title: Text('No')),
                    if (repeat['allows_partial'] == true)
                      const RadioListTile<String>(dense: true, contentPadding: EdgeInsets.zero, value: 'partially_available', title: Text('Partially Available')),
                    if (repeat['allows_na'] == true)
                      const RadioListTile<String>(dense: true, contentPadding: EdgeInsets.zero, value: 'not_applicable', title: Text('Not Applicable')),
                  ],
                ),
              ),
            ],
            TextField(
              controller: _repeatController(_repeatRemarks, repeat['id'] as int, '${repeat['remarks_mr'] ?? ''}'),
              minLines: 2,
              maxLines: 3,
              decoration: const InputDecoration(labelText: 'Remarks', border: OutlineInputBorder(), isDense: true),
              onChanged: (_) => _scheduleSave(),
            ),
            ..._repeatPhotoSection(repeat),
          ],
        ],
      ),
    );
  }

  List<Widget> _repeatPhotoSection(Map<String, dynamic> repeat) {
    final evidence = (repeat['evidence'] as List? ?? const []).map((item) => Map<String, dynamic>.from(item as Map)).toList();
    final status = _repeatStatus[repeat['id'] as int] ?? '${repeat['status'] ?? ''}';
    final showPhoto = ['no', 'partially_available', 'not_applicable'].contains(status) || repeat['evidence_requirement'] == 'photo' || evidence.isNotEmpty;
    if (!showPhoto) return const [];
    return [
      const SizedBox(height: 8),
      const Text('Photo Evidence', style: TextStyle(fontWeight: FontWeight.w700)),
      const Text('Camera Only · Automatic GPS Location · Automatic Date & Time', style: TextStyle(fontSize: 12, color: InspectionTheme.slate)),
      const SizedBox(height: 8),
      OutlinedButton.icon(
        onPressed: _uploading ? null : () => _captureEvidence(answerId: repeat['id'] as int),
        icon: const Icon(Icons.photo_camera_outlined),
        label: Text(_uploading ? 'Uploading...' : (evidence.isEmpty ? 'Capture Photo' : 'Add Photo')),
      ),
      for (final item in evidence) ...[
        const SizedBox(height: 8),
        if (_thumbs[item['id']] != null) Image.file(_thumbs[item['id']]!, height: 120, fit: BoxFit.cover),
        Text('Captured: ${item['captured_at'] ?? '—'}'),
        Text('GPS: ${item['latitude'] ?? '—'}, ${item['longitude'] ?? '—'}'),
        Wrap(
          spacing: 8,
          children: [
            TextButton(onPressed: () => _viewEvidence(item['id'] as int), child: const Text('View Photo')),
            TextButton(onPressed: _uploading ? null : () => _captureEvidence(replaceEvidenceId: item['id'] as int, answerId: repeat['id'] as int), child: const Text('Retake Photo')),
            TextButton(onPressed: () => _removeEvidence(item['id'] as int), child: const Text('Remove Photo')),
          ],
        ),
      ],
    ];
  }

  Widget _questionCard(Map<String, dynamic> current) {
    final evidence = (current['evidence'] as List? ?? const []).map((item) => Map<String, dynamic>.from(item as Map)).toList();
    final measurable = current['answer_mode'] == 'measurable';
    final allowsPartial = current['allows_partial'] == true;
    final allowsNa = current['allows_na'] == true;
    final requiresYesNo = current['requires_yes_no'] != false;
    final requiresDetails = current['requires_details'] == true;
    final sf = '${current['sf_number'] ?? current['sf_reference'] ?? ''}'.trim();
    final itemNumber = '${current['item_number'] ?? ''}'.trim();
    final unit = '${current['measurement_unit'] ?? ''}'.trim();
    final unitLabel = current['unit_key'] == null || current['unit_key'] == 'centre' || current['unit_key'] == 'scheme' || current['unit_key'] == 'facility'
        ? ''
        : ' · ${current['unit_key']}';
    final showFollowUp = _selectedStatus == 'no' || _selectedStatus == 'partially_available' || _selectedStatus == 'not_applicable';
    final showPhoto = showFollowUp || current['evidence_requirement'] == 'photo' || evidence.isNotEmpty || _pendingPhoto != null;
    final options = (current['selection_options'] as List? ?? const []).map((item) => '$item').where((item) => item.isNotEmpty).toList();
    return Container(
      padding: const EdgeInsets.all(14),
      decoration: BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.circular(12),
        border: Border.all(color: InspectionTheme.navy, width: 1.2),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text('Question ${_index + 1}$unitLabel', style: const TextStyle(fontWeight: FontWeight.w700, color: InspectionTheme.navy)),
          const SizedBox(height: 6),
          Text('${current['question_en'] ?? ''}', style: const TextStyle(fontSize: 16, height: 1.4, color: InspectionTheme.navy, fontWeight: FontWeight.w600)),
          if ('${current['question_mr'] ?? ''}'.trim().isNotEmpty) ...[
            const SizedBox(height: 4),
            Text('${current['question_mr']}', style: const TextStyle(fontFamily: 'NotoSansDevanagari', fontSize: 16, height: 1.45, color: InspectionTheme.navy)),
          ],
          const SizedBox(height: 10),
          Container(
            width: double.infinity,
            padding: const EdgeInsets.all(10),
            decoration: BoxDecoration(
              color: const Color(0xFFEEF3F7),
              borderRadius: BorderRadius.circular(10),
            ),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                const Text('Required SOP Standard', style: TextStyle(fontWeight: FontWeight.w700)),
                Text('${current['required_standard_en'] ?? current['required_standard'] ?? ''}'),
                if ('${current['required_standard_mr'] ?? ''}'.trim().isNotEmpty) ...[
                  const SizedBox(height: 4),
                  Text('${current['required_standard_mr']}', style: const TextStyle(fontFamily: 'NotoSansDevanagari', height: 1.4)),
                ],
                if (sf.isNotEmpty || itemNumber.isNotEmpty)
                  Text('SF No.: ${sf.isEmpty ? '—' : sf}${itemNumber.isEmpty ? '' : ' · Item $itemNumber'}'),
                if ('${current['source_note'] ?? ''}'.trim().isNotEmpty)
                  Text('Source note: ${current['source_note']}', style: const TextStyle(fontSize: 12, color: InspectionTheme.slate)),
              ],
            ),
          ),
          if (requiresDetails || options.isNotEmpty) ...[
            const SizedBox(height: 10),
            if (options.isNotEmpty)
              DropdownButtonFormField<String>(
                initialValue: options.contains(_details.text) ? _details.text : null,
                items: options.map((option) => DropdownMenuItem(value: option, child: Text(option))).toList(),
                onChanged: (value) {
                  _details.text = value ?? '';
                  _scheduleSave();
                },
                decoration: const InputDecoration(labelText: 'Recorded selection', border: OutlineInputBorder(), isDense: true),
              )
            else
              TextField(
                controller: _details,
                minLines: 2,
                maxLines: 4,
                decoration: const InputDecoration(labelText: 'Recorded details', border: OutlineInputBorder(), isDense: true),
                onChanged: (_) => _scheduleSave(),
              ),
          ],
          if (measurable) ...[
            const SizedBox(height: 10),
            if ('${current['required_value'] ?? ''}'.trim().isNotEmpty)
              InputDecorator(
                decoration: InputDecoration(
                  labelText: 'Required as per SOP',
                  border: const OutlineInputBorder(),
                  isDense: true,
                  suffixText: unit.isEmpty ? null : unit,
                ),
                child: Text('${current['required_value']}'),
              )
            else
              TextField(
                controller: _required,
                keyboardType: const TextInputType.numberWithOptions(decimal: true),
                decoration: InputDecoration(
                  labelText: 'Required as per SOP',
                  border: const OutlineInputBorder(),
                  isDense: true,
                  suffixText: unit.isEmpty ? null : unit,
                ),
                onChanged: (_) => _scheduleSave(),
              ),
            const SizedBox(height: 8),
            TextField(
              controller: _actual,
              keyboardType: const TextInputType.numberWithOptions(decimal: true),
              decoration: InputDecoration(
                labelText: 'Actual Available',
                border: const OutlineInputBorder(),
                isDense: true,
                suffixText: unit.isEmpty ? null : unit,
              ),
              onChanged: (_) {
                final expected = _expectedMeasurementStatus(current);
                if (_selectedStatus != null && expected != null && _selectedStatus != expected) {
                  _selectedStatus = null;
                }
                _scheduleSave();
              },
            ),
            if (unit.isNotEmpty) Text('Measuring unit: $unit', style: const TextStyle(fontSize: 12, color: InspectionTheme.slate)),
            if (['sq_ft', 'sq. ft.', 'sq_m'].contains(unit) || '${current['calculation_rule'] ?? ''}'.contains('sqft') || '${current['calculation_rule'] ?? ''}'.contains('area')) ...[
              const SizedBox(height: 8),
              TextField(controller: _length, keyboardType: const TextInputType.numberWithOptions(decimal: true), decoration: const InputDecoration(labelText: 'Length', border: OutlineInputBorder(), isDense: true), onChanged: (_) => _scheduleSave()),
              const SizedBox(height: 8),
              TextField(controller: _width, keyboardType: const TextInputType.numberWithOptions(decimal: true), decoration: const InputDecoration(labelText: 'Width', border: OutlineInputBorder(), isDense: true), onChanged: (_) => _scheduleSave()),
            ],
            if ('${current['calculation_rule'] ?? ''}' == 'functional_minimum') ...[
              const SizedBox(height: 8),
              TextField(controller: _functional, keyboardType: const TextInputType.numberWithOptions(decimal: true), decoration: const InputDecoration(labelText: 'Functional quantity', border: OutlineInputBorder(), isDense: true), onChanged: (_) => _scheduleSave()),
            ],
          ],
          if (requiresYesNo) ...[
            const SizedBox(height: 8),
            const Text('Answer', style: TextStyle(fontWeight: FontWeight.w700)),
            RadioGroup<String>(
              groupValue: _selectedStatus,
              onChanged: (value) {
                if (value != null) _selectStatus(value);
              },
              child: Column(
                children: [
                  const RadioListTile<String>(
                    dense: true,
                    contentPadding: EdgeInsets.zero,
                    value: 'yes',
                    activeColor: Color(0xFF246B47),
                    title: Text('Yes', style: TextStyle(color: Color(0xFF246B47), fontWeight: FontWeight.w700)),
                  ),
                  const RadioListTile<String>(
                    dense: true,
                    contentPadding: EdgeInsets.zero,
                    value: 'no',
                    activeColor: Color(0xFFA63E3E),
                    title: Text('No', style: TextStyle(color: Color(0xFFA63E3E), fontWeight: FontWeight.w700)),
                  ),
                  if (allowsPartial)
                    const RadioListTile<String>(
                      dense: true,
                      contentPadding: EdgeInsets.zero,
                      value: 'partially_available',
                      activeColor: Color(0xFF956820),
                      title: Text('Partially Available', style: TextStyle(color: Color(0xFF956820), fontWeight: FontWeight.w700)),
                    ),
                  if (allowsNa)
                    const RadioListTile<String>(
                      dense: true,
                      contentPadding: EdgeInsets.zero,
                      value: 'not_applicable',
                      title: Text('Not Applicable'),
                    ),
                ],
              ),
            ),
          ],
          if (showFollowUp || (_selectedStatus == 'yes' && requiresYesNo)) ...[
            TextField(
              controller: _remarks,
              focusNode: _remarksFocus,
              minLines: 2,
              maxLines: 4,
              textInputAction: TextInputAction.newline,
              keyboardType: TextInputType.multiline,
              decoration: InputDecoration(
                labelText: showFollowUp ? 'Remarks' : 'Remarks (optional)',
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
              onPressed: _uploading ? null : _captureEvidence,
              icon: const Icon(Icons.photo_camera_outlined),
              label: Text(_uploading ? 'Uploading...' : (evidence.isEmpty ? 'Capture Photo' : 'Add Photo')),
            ),
            if (_pendingPhoto != null) ...[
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
              const Text('Upload status: Successfully stored'),
              Wrap(
                spacing: 8,
                children: [
                  TextButton(onPressed: () => _viewEvidence(item['id'] as int), child: const Text('View Photo')),
                  TextButton(onPressed: _uploading ? null : () => _captureEvidence(replaceEvidenceId: item['id'] as int), child: const Text('Retake Photo')),
                  TextButton(onPressed: () => _removeEvidence(item['id'] as int), child: const Text('Remove Photo')),
                ],
              ),
            ],
          ],
        ],
      ),
    );
  }

  Widget _reviewTile(Map<String, dynamic> answer) {
    return ListTile(
      contentPadding: EdgeInsets.zero,
      title: Text('${answer['code']} · ${answer['question_mr']}', style: const TextStyle(fontFamily: 'NotoSansDevanagari', height: 1.4)),
      subtitle: Text(answer['master_complete'] == true ? 'Complete · ${answer['status']}' : 'Incomplete · ${answer['status']}'),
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
                    await _load(restoreIndex: false);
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
