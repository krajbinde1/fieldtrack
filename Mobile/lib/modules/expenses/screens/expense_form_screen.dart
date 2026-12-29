import 'dart:async';
import 'dart:io';

import 'package:file_picker/file_picker.dart';
import 'package:flutter/material.dart';
import 'package:geocoding/geocoding.dart';
import 'package:go_router/go_router.dart';
import 'package:image_picker/image_picker.dart';
import 'package:open_filex/open_filex.dart';

import '../../../core/design/app_spacing.dart';
import '../../../core/widgets/design/pg_scaffold.dart';
import '../../wallets/api/wallet_api.dart';
import '../../wallets/wallet_money.dart';
import '../api/expense_api.dart';
import '../widgets/expense_category_dropdown.dart';

class ExpenseFormScreen extends StatefulWidget {
  const ExpenseFormScreen({super.key, this.centerId, this.centerManager = false, this.claimId});

  final int? centerId;
  final bool centerManager;
  final int? claimId;

  @override
  State<ExpenseFormScreen> createState() => _ExpenseFormScreenState();
}

class _ChosenStop {
  const _ChosenStop({required this.label, required this.manual});

  final String label;
  final bool manual;
}

class _RouteSuggestion {
  _RouteSuggestion({
    required this.key,
    required this.label,
    required this.named,
    this.latitude,
    this.longitude,
    this.recordedAt = '',
  });

  final String key;
  String label;
  bool named;
  final double? latitude;
  final double? longitude;
  final String recordedAt;

  String? get timeLabel {
    if (recordedAt.length < 16) return null;
    return recordedAt.substring(11, 16);
  }
}

class _ExpenseLine {
  String type = 'travelling';
  String? expenseClassification;
  List<Map<String, dynamic>> catalogCategories = const [];
  bool loadingCatalog = false;
  String? catalogError;
  int catalogGeneration = 0;
  String travelMode = 'self';
  final date = TextEditingController();
  final amount = TextEditingController();
  final description = TextEditingController();
  final from = TextEditingController();
  final to = TextEditingController();
  bool manualFrom = false;
  bool manualTo = false;
  String? gpsFrom;
  String? gpsTo;
  int? itemId;
  final List<_ExpenseAttachment> attachments = [];
  Map<String, dynamic>? quote;
  String? quoteError;
  bool loadingQuote = false;
  int quoteGeneration = 0;
  bool locationsCustomized = false;
  List<_RouteSuggestion> suggestions = [];
  List<_ChosenStop> fromPlaces = [];
  List<_ChosenStop> toPlaces = [];
}

class _ExpenseFormScreenState extends State<ExpenseFormScreen> {
  final _lines = [_ExpenseLine()];
  final _addressCache = <String, String>{};
  bool _saving = false;
  bool _loadingCenters = false;
  String? _centerError;
  List<Map<String, dynamic>> _centers = const [];
  int? _selectedCenterId;
  String _paymentType = 'wallet';
  String? _expenseClassification;
  int? _selectedVendorId;
  List<Map<String, dynamic>> _vendors = const [];
  String? _existingStatus;
  Map<String, dynamic>? _walletBalance;
  String? _walletError;
  bool _legacyReimbursement = false;

  bool get _financialExpenseRequest =>
      _paymentType == 'wallet' || _paymentType == 'vendor_payment';

  bool _lineSupportsCatalog(_ExpenseLine line) =>
      widget.centerManager || (line.type != 'travelling' && _financialExpenseRequest);

  @override
  void initState() {
    super.initState();
    _selectedCenterId = widget.centerId;
    _lines.first.date.text = _today();
    if (widget.claimId != null) {
      _loadExisting();
    } else if (widget.centerManager) {
      _lines.first.type = 'office_expenses';
      _lines.first.expenseClassification = 'operating';
      unawaited(_loadLineCatalog(0));
      _loadCenters();
    } else if (widget.centerId != null) {
      _lines.first
        ..type = 'office_expenses'
        ..expenseClassification = 'operating';
      unawaited(_loadLineCatalog(0));
      unawaited(_loadWalletBalance());
    } else {
      WidgetsBinding.instance.addPostFrameCallback((_) => _loadQuote(0));
    }
  }

  Future<void> _loadExisting() async {
    try {
      final record = await (await ExpenseApi.create()).show('/expenses', widget.claimId!);
      if (!mounted) return;
      final lines = record.items.map((item) {
        final line = _ExpenseLine()
          ..itemId = int.tryParse('${item['id']}')
          ..type = '${item['type'] ?? 'office_expenses'}'
          ..expenseClassification = item['expense_classification']?.toString()
          ..travelMode = '${item['travel_mode'] ?? 'self'}'
          ..date.text = '${item['expense_date'] ?? ''}'
          ..amount.text = '${item['amount'] ?? ''}'
          ..description.text = '${item['description'] ?? ''}'
          ..from.text = '${item['travel_from'] ?? ''}'
          ..to.text = '${item['travel_to'] ?? ''}';
        final attachments = item['attachments'];
        if (attachments is List) {
          for (final raw in attachments.whereType<Map>()) {
            line.attachments.add(_ExpenseAttachment.saved(
              id: raw['id'],
              name: '${raw['name'] ?? 'Attachment'}',
              mime: raw['mime']?.toString(),
            ));
          }
        }
        return line;
      }).toList();
      setState(() {
        _existingStatus = record.status;
        _paymentType = record.paymentType.isEmpty ? 'wallet' : record.paymentType;
        _legacyReimbursement = record.paymentType == 'reimbursement';
        _expenseClassification = record.json['expense_classification']?.toString();
        _selectedVendorId = int.tryParse('${record.json['vendor_id'] ?? ''}');
        _selectedCenterId = int.tryParse('${record.json['center_id']}') ?? widget.centerId;
        if (lines.isNotEmpty) {
          _lines
            ..clear()
            ..addAll(lines);
        }
      });
      if (widget.centerManager) {
        await _loadCenters();
      }
      if (widget.centerManager || _financialExpenseRequest) {
        for (var i = 0; i < _lines.length; i++) {
          final line = _lines[i];
          if (line.expenseClassification == null && _expenseClassification != null) {
            line.expenseClassification = _expenseClassification;
          }
          if (_lineSupportsCatalog(line)) {
            await _loadLineCatalog(i);
          }
        }
      }
    } catch (error) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text('$error')));
    }
  }

  Future<void> _loadCenters() async {
    setState(() {
      _loadingCenters = true;
      _centerError = null;
    });
    try {
      final rows = await (await ExpenseApi.create()).managedCenters();
      if (!mounted) return;
      final selected = _selectedCenterId;
      final match = rows.where((row) => int.tryParse('${row['id']}') == selected);
      setState(() {
        _centers = rows;
        _loadingCenters = false;
        if (match.isEmpty) {
          _selectedCenterId = rows.length == 1 ? int.tryParse('${rows.first['id']}') : null;
        }
      });
    } catch (error) {
      if (!mounted) return;
      setState(() {
        _loadingCenters = false;
        _centerError = '$error';
      });
    }
  }

  Future<void> _loadLineCatalog(int index) async {
    if (index < 0 || index >= _lines.length) return;
    final line = _lines[index];
    final classification = line.expenseClassification;
    if (classification == null || classification.isEmpty) return;
    final generation = ++line.catalogGeneration;
    setState(() {
      line.loadingCatalog = true;
      line.catalogError = null;
    });
    try {
      final rows = await (await ExpenseApi.create()).expenseCategories(classification);
      if (!mounted || index >= _lines.length || _lines[index].catalogGeneration != generation) return;
      final options = uniqueExpenseCategories(rows);
      setState(() {
        _lines[index].catalogCategories = rows;
        _lines[index].loadingCatalog = false;
        _lines[index].catalogError = null;
        if (selectedExpenseCategory(_lines[index].type, options) == null) {
          _lines[index].type = '';
        }
      });
    } catch (error) {
      if (!mounted || index >= _lines.length || _lines[index].catalogGeneration != generation) return;
      setState(() {
        _lines[index].loadingCatalog = false;
        _lines[index].catalogError = '$error';
        _lines[index].catalogCategories = const [];
      });
    }
  }

  double _lineAmount(_ExpenseLine line) {
    if (line.type == 'travelling' && line.travelMode == 'self') {
      return double.tryParse('${line.quote?['amount'] ?? ''}') ?? 0;
    }
    return double.tryParse(line.amount.text.trim()) ?? 0;
  }

  double get _requestTotal => _lines.fold(0.0, (sum, line) => sum + _lineAmount(line));

  double? get _availableAfterSubmit {
    final balance = _walletBalance;
    if (balance == null || _paymentType != 'wallet') return null;
    final available = parseMoney(balance['available_balance']);
    return available - _requestTotal;
  }

  Future<void> _loadVendors() async {
    final centerId = _selectedCenterId ?? widget.centerId;
    if (centerId == null) return;
    try {
      final rows = await (await ExpenseApi.create()).vendors(centerId: centerId);
      if (!mounted) return;
      setState(() => _vendors = rows);
    } catch (_) {}
  }

  Future<void> _addNewVendor() async {
    final centerId = _selectedCenterId ?? widget.centerId;
    if (centerId == null) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('Select a center before adding a vendor.')),
      );
      return;
    }
    final name = TextEditingController();
    final contact = TextEditingController();
    final mobile = TextEditingController();
    final gstin = TextEditingController();
    final created = await showModalBottomSheet<bool>(
      context: context,
      isScrollControlled: true,
      showDragHandle: true,
      builder: (ctx) => Padding(
        padding: EdgeInsets.fromLTRB(16, 0, 16, 16 + MediaQuery.viewInsetsOf(ctx).bottom),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Text('Add New Vendor', style: Theme.of(ctx).textTheme.titleMedium),
            const SizedBox(height: 12),
            TextField(controller: name, decoration: const InputDecoration(labelText: 'Vendor / Company Name *')),
            TextField(controller: contact, decoration: const InputDecoration(labelText: 'Contact Person')),
            TextField(controller: mobile, decoration: const InputDecoration(labelText: 'Mobile Number'), keyboardType: TextInputType.phone),
            TextField(controller: gstin, decoration: const InputDecoration(labelText: 'GSTIN')),
            const SizedBox(height: 12),
            FilledButton(
              onPressed: () {
                if (name.text.trim().isEmpty) {
                  ScaffoldMessenger.of(ctx).showSnackBar(const SnackBar(content: Text('Vendor name is required.')));
                  return;
                }
                Navigator.pop(ctx, true);
              },
              child: const Text('Save Vendor'),
            ),
          ],
        ),
      ),
    );
    if (created != true || !mounted) return;
    try {
      final api = await ExpenseApi.create();
      final response = await api.createVendor({
        'name': name.text.trim(),
        'contact_person': contact.text.trim(),
        'mobile': mobile.text.trim(),
        'gstin': gstin.text.trim(),
        'center_id': centerId,
      });
      final vendor = response['vendor'] as Map<String, dynamic>? ?? response;
      await _loadVendors();
      if (!mounted) return;
      setState(() => _selectedVendorId = int.tryParse('${vendor['id']}'));
    } catch (error) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text('$error')));
    }
  }

  Future<void> _loadWalletBalance() async {
    if (_paymentType != 'wallet') {
      if (mounted) {
        setState(() {
          _walletBalance = null;
          _walletError = null;
        });
      }
      return;
    }
    final centerId = widget.centerManager ? _selectedCenterId : widget.centerId;
    try {
      final balance = await (await WalletApi.create()).balance(centerId: centerId);
      if (!mounted) return;
      setState(() {
        _walletBalance = balance;
        _walletError = null;
      });
    } catch (error) {
      if (!mounted) return;
      setState(() => _walletError = '$error');
    }
  }

  @override
  void dispose() {
    for (final line in _lines) {
      line.date.dispose();
      line.amount.dispose();
      line.description.dispose();
      line.from.dispose();
      line.to.dispose();
    }
    super.dispose();
  }

  String _today() {
    final now = DateTime.now();
    String two(int value) => value.toString().padLeft(2, '0');
    return '${now.year}-${two(now.month)}-${two(now.day)}';
  }

  Future<void> _pickDate(int index) async {
    final current = DateTime.tryParse(_lines[index].date.text) ?? DateTime.now();
    final picked = await showDatePicker(
      context: context,
      initialDate: current,
      firstDate: DateTime(2020),
      lastDate: DateTime.now(),
    );
    if (picked == null) return;
    String two(int value) => value.toString().padLeft(2, '0');
    setState(() {
      final line = _lines[index];
      line.date.text = '${picked.year}-${two(picked.month)}-${two(picked.day)}';
      line.locationsCustomized = false;
      line.fromPlaces = [];
      line.toPlaces = [];
      line.suggestions = [];
      line.gpsFrom = null;
      line.gpsTo = null;
      line.quote = null;
    });
    await _loadQuote(index);
  }

  Future<String> _address(double latitude, double longitude) async {
    final key = '${latitude.toStringAsFixed(5)},${longitude.toStringAsFixed(5)}';
    final cached = _addressCache[key];
    if (cached != null) return cached;
    try {
      final marks = await placemarkFromCoordinates(latitude, longitude);
      if (marks.isEmpty) return _remember(key, '$latitude, $longitude');
      final mark = marks.first;
      final parts = [mark.name, mark.subLocality, mark.locality]
          .whereType<String>()
          .where((part) => part.trim().isNotEmpty)
          .toSet()
          .join(', ');
      return _remember(key, parts.isEmpty ? '$latitude, $longitude' : parts);
    } catch (_) {
      return _remember(key, '$latitude, $longitude');
    }
  }

  String _remember(String key, String value) {
    _addressCache[key] = value;
    return value;
  }

  bool _quoteIsCurrent(int index, _ExpenseLine line, int generation) {
    return mounted &&
        index < _lines.length &&
        identical(_lines[index], line) &&
        line.quoteGeneration == generation;
  }

  List<_RouteSuggestion> _parseSuggestions(dynamic raw) {
    if (raw is! List) return [];
    final suggestions = <_RouteSuggestion>[];
    for (var i = 0; i < raw.length; i++) {
      final item = raw[i];
      if (item is! Map) continue;
      final map = Map<String, dynamic>.from(item);
      final address = '${map['address'] ?? ''}'.trim();
      final fallback = '${map['label'] ?? ''}'.trim();
      final latitude = double.tryParse('${map['latitude']}');
      final longitude = double.tryParse('${map['longitude']}');
      final label = address.isNotEmpty
          ? address
          : (fallback.isNotEmpty
              ? fallback
              : (latitude != null && longitude != null ? '$latitude, $longitude' : ''));
      if (label.isEmpty) continue;
      suggestions.add(
        _RouteSuggestion(
          key: '${map['id'] ?? 'stop'}|$i|${map['recorded_at'] ?? ''}',
          label: label,
          named: address.isNotEmpty,
          latitude: latitude,
          longitude: longitude,
          recordedAt: '${map['recorded_at'] ?? ''}',
        ),
      );
    }
    return suggestions;
  }

  List<_ChosenStop> _withUpdatedLabel(List<_ChosenStop> stops, String from, String to) {
    if (from == to) return stops;
    return [
      for (final stop in stops)
        !stop.manual && stop.label == from ? _ChosenStop(label: to, manual: false) : stop,
    ];
  }

  void _applyDefaultStops(_ExpenseLine line) {
    if (line.locationsCustomized) return;
    if (line.suggestions.isEmpty) {
      line.fromPlaces = [];
      line.toPlaces = [];
      return;
    }
    line.fromPlaces = [_ChosenStop(label: line.suggestions.first.label, manual: false)];
    line.toPlaces = [_ChosenStop(label: line.suggestions.last.label, manual: false)];
  }

  String _coordinateLabel(Map<String, dynamic>? point) {
    if (point == null) return '';
    final latitude = double.tryParse('${point['latitude']}');
    final longitude = double.tryParse('${point['longitude']}');
    if (latitude == null || longitude == null) return '';
    return '$latitude, $longitude';
  }

  Future<void> _loadQuote(int index) async {
    if (index < 0 || index >= _lines.length) return;
    final line = _lines[index];
    if (line.type != 'travelling' || line.travelMode != 'self' || line.date.text.length != 10) {
      return;
    }
    final generation = ++line.quoteGeneration;
    setState(() {
      line.loadingQuote = true;
      line.quoteError = null;
      line.quote = null;
      line.suggestions = [];
      line.gpsFrom = null;
      line.gpsTo = null;
      if (!line.locationsCustomized) {
        line.fromPlaces = [];
        line.toPlaces = [];
      }
    });
    try {
      final quote = await (await ExpenseApi.create()).selfTravel(line.date.text);
      if (!_quoteIsCurrent(index, line, generation)) return;
      final from = quote['from'] is Map ? Map<String, dynamic>.from(quote['from'] as Map) : null;
      final to = quote['to'] is Map ? Map<String, dynamic>.from(quote['to'] as Map) : null;
      setState(() {
        line.quote = quote;
        line.quoteError = quote['available'] == true ? null : '${quote['message'] ?? 'GPS distance is not available.'}';
        line.suggestions = _parseSuggestions(quote['locations']);
        if (quote['available'] == true) {
          line.amount.text = '${quote['amount']}';
          final start = _coordinateLabel(from);
          final end = _coordinateLabel(to);
          if (start.isNotEmpty) line.gpsFrom = start;
          if (end.isNotEmpty) line.gpsTo = end;
        }
        _applyDefaultStops(line);
      });
      unawaited(_resolveLabels(index, generation, from, to));
    } catch (error) {
      if (_quoteIsCurrent(index, line, generation)) {
        line.quoteError = '$error';
      }
    } finally {
      if (mounted && line.quoteGeneration == generation) {
        setState(() => line.loadingQuote = false);
      }
    }
  }

  Future<void> _resolveLabels(
    int index,
    int generation,
    Map<String, dynamic>? from,
    Map<String, dynamic>? to,
  ) async {
    if (index < 0 || index >= _lines.length) return;
    final line = _lines[index];
    if (!_quoteIsCurrent(index, line, generation)) return;
    Future<void> nameEndpoint(Map<String, dynamic>? point, void Function(String label) apply) async {
      if (point == null) return;
      final latitude = double.tryParse('${point['latitude']}');
      final longitude = double.tryParse('${point['longitude']}');
      if (latitude == null || longitude == null) return;
      final label = await _address(latitude, longitude);
      if (!_quoteIsCurrent(index, line, generation)) return;
      setState(() => apply(label));
    }

    await nameEndpoint(from, (label) => line.gpsFrom = label);
    if (!_quoteIsCurrent(index, line, generation)) return;
    await nameEndpoint(to, (label) => line.gpsTo = label);
    if (!_quoteIsCurrent(index, line, generation)) return;

    for (final suggestion in List<_RouteSuggestion>.from(line.suggestions)) {
      if (suggestion.named || suggestion.latitude == null || suggestion.longitude == null) continue;
      final label = await _address(suggestion.latitude!, suggestion.longitude!);
      if (!_quoteIsCurrent(index, line, generation)) return;
      if (!line.suggestions.any((item) => item.key == suggestion.key)) return;
      setState(() {
        final previous = suggestion.label;
        suggestion.label = label;
        suggestion.named = true;
        if (!line.locationsCustomized) {
          _applyDefaultStops(line);
        } else {
          line.fromPlaces = _withUpdatedLabel(line.fromPlaces, previous, label);
          line.toPlaces = _withUpdatedLabel(line.toPlaces, previous, label);
        }
      });
    }
  }

  static const _maxAttachments = 10;

  Future<void> _addAttachments(int index, List<({String path, String name})> files, {int? replaceAt}) async {
    if (files.isEmpty) return;
    final line = _lines[index];
    final room = _maxAttachments - line.attachments.length + (replaceAt == null ? 0 : 1);
    if (room <= 0) {
      ScaffoldMessenger.of(context).showSnackBar(const SnackBar(content: Text('An expense can have at most 10 attachments.')));
      return;
    }
    final accepted = files.take(room).toList();
    if (accepted.length < files.length && mounted) {
      ScaffoldMessenger.of(context).showSnackBar(const SnackBar(content: Text('Only 10 attachments can be added to one expense.')));
    }
    final slots = <_ExpenseAttachment>[];
    setState(() {
      if (replaceAt != null && replaceAt >= 0 && replaceAt < line.attachments.length) {
        line.attachments.removeAt(replaceAt);
      }
      for (final file in accepted) {
        final slot = _ExpenseAttachment.local(file.path, file.name);
        line.attachments.add(slot);
        slots.add(slot);
      }
    });
    for (final slot in slots) {
      await _uploadAttachment(index, slot);
    }
  }

  Future<void> _uploadAttachment(int index, _ExpenseAttachment slot) async {
    final path = slot.localPath;
    if (path == null) return;
    setState(() => slot.status = 'uploading');
    try {
      final uploaded = await (await ExpenseApi.create()).uploadReceipt(path);
      if (!mounted) return;
      setState(() {
        slot.token = uploaded.token;
        slot.name = uploaded.filename.isEmpty ? slot.name : uploaded.filename;
        slot.status = 'uploaded';
      });
    } catch (_) {
      if (!mounted) return;
      setState(() => slot.status = 'failed');
    }
  }

  Future<void> _chooseAttachments(int index, {int? replaceAt}) async {
    final source = await showModalBottomSheet<String>(
      context: context,
      showDragHandle: true,
      builder: (context) => SafeArea(
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            ListTile(leading: const Icon(Icons.photo_camera_outlined), title: const Text('Camera'), onTap: () => Navigator.pop(context, 'camera')),
            ListTile(leading: const Icon(Icons.photo_library_outlined), title: const Text('Gallery'), onTap: () => Navigator.pop(context, 'gallery')),
            ListTile(leading: const Icon(Icons.description_outlined), title: const Text('Document'), onTap: () => Navigator.pop(context, 'document')),
          ],
        ),
      ),
    );
    if (source == null || !mounted) return;
    if (source == 'camera') {
      final file = await ImagePicker().pickImage(source: ImageSource.camera, imageQuality: 70);
      if (file == null) return;
      await _addAttachments(index, [(path: file.path, name: file.name)], replaceAt: replaceAt);
      return;
    }
    if (source == 'gallery') {
      final files = await ImagePicker().pickMultiImage(imageQuality: 70);
      await _addAttachments(index, files.map((file) => (path: file.path, name: file.name)).toList(), replaceAt: replaceAt);
      return;
    }
    final picked = await FilePicker.pickFiles(
      type: FileType.custom,
      allowedExtensions: const ['jpg', 'jpeg', 'png', 'pdf'],
    );
    if (picked.isEmpty) return;
    final chosen = replaceAt == null ? picked : picked.take(1);
    final files = <({String path, String name})>[];
    for (final file in chosen) {
      final path = file.path;
      if (path == null) continue;
      files.add((path: path, name: file.name));
    }
    await _addAttachments(index, files, replaceAt: replaceAt);
  }

  void _removeAttachment(int index, int attachmentIndex) {
    setState(() => _lines[index].attachments.removeAt(attachmentIndex));
  }

  String _joinStops(List<_ChosenStop> stops) {
    return stops.map((stop) => stop.label.trim()).where((label) => label.isNotEmpty).join(' | ');
  }

  String _stopSource(List<_ChosenStop> stops) {
    return stops.any((stop) => stop.manual) ? 'manual' : 'gps';
  }

  bool _showsQuoteFigures(_ExpenseLine line) {
    final quote = line.quote;
    if (quote == null) return false;
    if (quote['available'] == true) return true;
    const keys = ['recorded_km', 'km_rate', 'monthly_km_used', 'monthly_km_limit', 'remaining_km', 'amount'];
    return keys.any((key) => quote[key] != null && '${quote[key]}'.trim().isNotEmpty && '${quote[key]}' != 'null');
  }

  String _figure(Map<String, dynamic> quote, String key, {String prefix = ''}) {
    final raw = quote[key];
    if (raw == null || '$raw'.trim().isEmpty || '$raw' == 'null') return '—';
    return '$prefix$raw';
  }

  Future<void> _save(String action) async {
    final seen = <String>{};
    for (final line in _lines) {
      if (line.type == 'travelling' && line.travelMode == 'self') {
        if (!seen.add(line.date.text)) {
          ScaffoldMessenger.of(context).showSnackBar(
            SnackBar(content: Text('Self Travelling is already included for ${line.date.text}.')),
          );
          return;
        }
        if (line.quoteError != null || line.quote?['available'] != true) {
          ScaffoldMessenger.of(context).showSnackBar(
            SnackBar(content: Text(line.quoteError ?? 'Self Travelling is not ready for this date.')),
          );
          return;
        }
      }
      if (line.attachments.any((attachment) => attachment.status == 'uploading')) {
        ScaffoldMessenger.of(context).showSnackBar(const SnackBar(content: Text('Wait for the attachment upload to finish.')));
        return;
      }
      if (line.attachments.any((attachment) => attachment.status == 'failed')) {
        ScaffoldMessenger.of(context).showSnackBar(const SnackBar(content: Text('Retry or remove the attachment that failed to upload.')));
        return;
      }
    }

    if (widget.centerManager && _selectedCenterId == null) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('Choose the center this expense belongs to.')),
      );
      return;
    }

    if (_financialExpenseRequest) {
      for (var i = 0; i < _lines.length; i++) {
        final line = _lines[i];
        if (!widget.centerManager && line.type == 'travelling') {
          continue;
        }
        if (_lineSupportsCatalog(line) &&
            (line.expenseClassification == null || line.expenseClassification!.isEmpty)) {
          ScaffoldMessenger.of(context).showSnackBar(
            SnackBar(content: Text('Choose an expense type for expense ${i + 1}.')),
          );
          return;
        }
        if (_lineSupportsCatalog(line) && line.type.trim().isEmpty) {
          ScaffoldMessenger.of(context).showSnackBar(
            SnackBar(content: Text('Choose an expense category for expense ${i + 1}.')),
          );
          return;
        }
        if (line.description.text.trim().isEmpty || (_lineAmount(line) <= 0 && line.type != 'travelling')) {
          ScaffoldMessenger.of(context).showSnackBar(
            SnackBar(content: Text('Complete date, amount and description for expense ${i + 1}.')),
          );
          return;
        }
      }
      if (_paymentType == 'vendor_payment' && _selectedVendorId == null) {
        ScaffoldMessenger.of(context).showSnackBar(const SnackBar(content: Text('Select a vendor for vendor payment.')));
        return;
      }
      if (action == 'submit' && _paymentType == 'wallet' && _availableAfterSubmit != null && _availableAfterSubmit! < -0.009) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(content: Text('Total ${_requestTotal.toStringAsFixed(2)} exceeds available wallet balance after pending expenses.')),
        );
        return;
      }
    }

    setState(() => _saving = true);
    try {
      final items = _lines.map((line) {
        final self = line.type == 'travelling' && line.travelMode == 'self';
        return {
          if (line.itemId != null) 'id': line.itemId,
          'expense_date': line.date.text.trim(),
          'type': line.type,
          if (line.expenseClassification != null && line.expenseClassification!.isNotEmpty)
            'expense_classification': line.expenseClassification,
          if (line.type == 'travelling') 'travel_mode': line.travelMode,
          'amount': line.amount.text.trim(),
          'description': line.description.text.trim(),
          'travel_from': self ? _joinStops(line.fromPlaces) : line.from.text.trim(),
          'travel_to': self ? _joinStops(line.toPlaces) : line.to.text.trim(),
          'travel_from_source': self ? _stopSource(line.fromPlaces) : (line.manualFrom ? 'manual' : 'gps'),
          'travel_to_source': self ? _stopSource(line.toPlaces) : (line.manualTo ? 'manual' : 'gps'),
          if (line.gpsFrom != null) 'gps_from_address': line.gpsFrom,
          if (line.gpsTo != null) 'gps_to_address': line.gpsTo,
          'keep_attachment_ids': [
            for (final attachment in line.attachments)
              if (attachment.id != null) attachment.id,
          ],
          'attachment_tokens': [
            for (final attachment in line.attachments)
              if (attachment.token != null) attachment.token,
          ],
        };
      }).toList();
      final editingSubmitted = widget.claimId != null && _existingStatus != null && _existingStatus != 'draft';
      await (await ExpenseApi.create()).save(
        action: editingSubmitted ? 'save' : action,
        items: items,
        receipts: List<String?>.filled(_lines.length, null),
        id: widget.claimId,
        centerId: widget.centerManager ? _selectedCenterId : widget.centerId,
        paymentType: _paymentType,
        vendorId: _paymentType == 'vendor_payment' ? _selectedVendorId : null,
      );
      if (mounted) context.pop();
    } catch (error) {
      if (mounted) {
        final message = '$error';
        ScaffoldMessenger.of(context).showSnackBar(SnackBar(
          content: Text(message),
          action: message.contains('Insufficient center budget')
              ? SnackBarAction(label: 'Request Fund', onPressed: () => context.push('/center-budget'))
              : null,
        ));
      }
    } finally {
      if (mounted) setState(() => _saving = false);
    }
  }

  Widget _field(Widget child) {
    return Padding(
      padding: const EdgeInsets.only(bottom: 16),
      child: child,
    );
  }

  InputDecoration _decoration(String label) {
    return InputDecoration(
      labelText: label,
      floatingLabelBehavior: FloatingLabelBehavior.auto,
      contentPadding: const EdgeInsets.fromLTRB(16, 20, 16, 16),
    );
  }

  @override
  Widget build(BuildContext context) {
    return PgPageScaffold(
      title: widget.claimId == null ? 'Add Expense' : 'Edit Expense',
      showBack: true,
      body: ListView(
        padding: const EdgeInsets.all(AppSpacing.screenPadding),
        children: [
          if (widget.centerManager) ...[
            if (_loadingCenters)
              const Padding(
                padding: EdgeInsets.only(bottom: 16),
                child: LinearProgressIndicator(),
              )
            else if (_centerError != null)
              Padding(
                padding: const EdgeInsets.only(bottom: 16),
                child: Text(_centerError!, style: TextStyle(color: Theme.of(context).colorScheme.error)),
              )
            else if (_centers.isEmpty)
              const Padding(
                padding: EdgeInsets.only(bottom: 16),
                child: Text('No center is assigned to this account.'),
              )
            else if (_centers.length == 1)
              _field(
                InputDecorator(
                  decoration: _decoration('Center'),
                  child: Text('${_centers.first['name'] ?? 'Assigned center'}'),
                ),
              )
            else
              _field(
                DropdownButtonFormField<int>(
                  initialValue: _selectedCenterId,
                  isExpanded: true,
                  decoration: _decoration('Center'),
                  items: [
                    for (final center in _centers)
                      DropdownMenuItem(
                        value: int.tryParse('${center['id']}'),
                        child: Text('${center['name'] ?? 'Center'}'),
                      ),
                  ],
                  onChanged: (value) {
                    setState(() => _selectedCenterId = value);
                    _loadWalletBalance();
                  },
                ),
              ),
          ],
          _field(
            DropdownButtonFormField<String>(
              key: ValueKey(_paymentType),
              initialValue: _paymentType,
              isExpanded: true,
              decoration: _decoration('Suggested payment method'),
              items: [
                const DropdownMenuItem(value: 'wallet', child: Text('Center Wallet / Petty Cash')),
                const DropdownMenuItem(value: 'vendor_payment', child: Text('Vendor Payment')),
                if (_legacyReimbursement)
                  const DropdownMenuItem(value: 'reimbursement', child: Text('Reimbursement (historical)')),
              ],
              onChanged: (value) {
                setState(() => _paymentType = value ?? 'wallet');
                if (_paymentType == 'vendor_payment') {
                  unawaited(_loadVendors());
                }
                _loadWalletBalance();
              },
            ),
          ),
          if (_paymentType == 'vendor_payment' && (widget.centerManager || widget.centerId != null)) ...[
            _field(
              DropdownButtonFormField<int>(
                key: ValueKey('vendor-${_vendors.map((vendor) => vendor['id']).join(',')}'),
                initialValue: _vendors.any((vendor) => int.tryParse('${vendor['id']}') == _selectedVendorId)
                    ? _selectedVendorId
                    : null,
                isExpanded: true,
                decoration: _decoration('Vendor'),
                items: [
                  for (final vendor in _vendors)
                    if (int.tryParse('${vendor['id']}') != null)
                      DropdownMenuItem(
                        value: int.tryParse('${vendor['id']}'),
                        child: Text('${vendor['name']}'),
                      ),
                ],
                onChanged: (value) => setState(() => _selectedVendorId = value),
              ),
            ),
            Align(
              alignment: Alignment.centerLeft,
              child: TextButton.icon(
                onPressed: _addNewVendor,
                icon: const Icon(Icons.add_business_outlined, size: 18),
                label: const Text('Add New Vendor'),
              ),
            ),
          ],
          if (_paymentType == 'wallet')
            _field(
              InputDecorator(
                decoration: _decoration('Available after pending expenses'),
                child: Text(
                  _walletError ??
                      (_walletBalance == null
                          ? 'Checking center wallet…'
                          : formatInr(_walletBalance!['available_balance'])),
                ),
              ),
            ),
          for (var index = 0; index < _lines.length; index++) ...[
            Row(
              children: [
                Expanded(
                  child: Text('Expense ${index + 1}', style: Theme.of(context).textTheme.titleSmall),
                ),
                if (_lines.length > 1)
                  TextButton.icon(
                    onPressed: () {
                      setState(() => _lines.removeAt(index));
                    },
                    icon: const Icon(Icons.remove_circle_outline, size: 18),
                    label: const Text('Remove'),
                  ),
              ],
            ),
            const SizedBox(height: 8),
            if (_lineSupportsCatalog(_lines[index])) ...[
              _field(
                DropdownButtonFormField<String>(
                  initialValue: _lines[index].expenseClassification,
                  isExpanded: true,
                  decoration: _decoration('Expense Type'),
                  items: const [
                    DropdownMenuItem(value: 'asset', child: Text('Asset / Capital Expense')),
                    DropdownMenuItem(value: 'operating', child: Text('Revenue / Operating Expense')),
                  ],
                  onChanged: (value) async {
                    setState(() {
                      _lines[index].expenseClassification = value;
                      _lines[index].catalogCategories = const [];
                      _lines[index].catalogError = null;
                      _lines[index].type = '';
                    });
                    if (value != null) await _loadLineCatalog(index);
                  },
                ),
              ),
            ],
            if (_lineSupportsCatalog(_lines[index]))
              _field(
                ExpenseCategoryDropdown(
                  categories: uniqueExpenseCategories(_lines[index].catalogCategories),
                  value: _lines[index].type,
                  loading: _lines[index].loadingCatalog,
                  error: _lines[index].catalogError,
                  decoration: _decoration('Expense Category'),
                  onRetry: () => _loadLineCatalog(index),
                  onChanged: (value) => setState(() => _lines[index].type = value ?? ''),
                ),
              )
            else
              _field(
                DropdownButtonFormField<String>(
                  initialValue: const {'travelling', 'hotel', 'food', 'other'}.contains(_lines[index].type)
                      ? _lines[index].type
                      : 'other',
                  isExpanded: true,
                  decoration: _decoration('Type'),
                  items: const [
                    DropdownMenuItem(value: 'travelling', child: Text('Travelling')),
                    DropdownMenuItem(value: 'hotel', child: Text('Hotel')),
                    DropdownMenuItem(value: 'food', child: Text('Food')),
                    DropdownMenuItem(value: 'other', child: Text('Other')),
                  ],
                  onChanged: (value) {
                    setState(() => _lines[index].type = value ?? 'other');
                    _loadQuote(index);
                  },
                ),
              ),
            if (_lines[index].type == 'travelling')
              _field(
                DropdownButtonFormField<String>(
                  initialValue: _lines[index].travelMode,
                  isExpanded: true,
                  decoration: _decoration('Travelling type'),
                  items: const [
                    DropdownMenuItem(value: 'self', child: Text('Self Travelling')),
                    DropdownMenuItem(value: 'public', child: Text('Public Transport')),
                  ],
                  onChanged: (value) {
                    setState(() => _lines[index].travelMode = value ?? 'self');
                    _loadQuote(index);
                  },
                ),
              ),
            _field(
              TextField(
                controller: _lines[index].date,
                readOnly: true,
                decoration: _decoration('Expense Date'),
                onTap: () => _pickDate(index),
              ),
            ),
            if (_lines[index].type == 'travelling' && _lines[index].travelMode == 'self') ...[
              if (_lines[index].loadingQuote)
                const Padding(
                  padding: EdgeInsets.only(bottom: 16),
                  child: LinearProgressIndicator(),
                ),
              if (_lines[index].quoteError != null)
                Padding(
                  padding: const EdgeInsets.only(bottom: 12),
                  child: Text(
                    _lines[index].quoteError!,
                    style: TextStyle(color: Theme.of(context).colorScheme.error),
                  ),
                ),
              if (_lines[index].quote?['warning'] != null)
                Padding(
                  padding: const EdgeInsets.only(bottom: 12),
                  child: Text('${_lines[index].quote!['warning']}'),
                ),
              if (_showsQuoteFigures(_lines[index])) ...[
                Padding(
                  padding: const EdgeInsets.only(bottom: 12),
                  child: Text(
                    'Taken from this date\'s GPS route. These values cannot be edited.',
                    style: Theme.of(context).textTheme.bodySmall,
                  ),
                ),
                _ReadOnlyField(label: 'Recorded KM', value: _figure(_lines[index].quote!, 'recorded_km')),
                _ReadOnlyField(label: 'KM Rate', value: _figure(_lines[index].quote!, 'km_rate', prefix: '₹')),
                _ReadOnlyField(label: 'Monthly KM Used', value: _figure(_lines[index].quote!, 'monthly_km_used')),
                _ReadOnlyField(label: 'Monthly KM Limit', value: _figure(_lines[index].quote!, 'monthly_km_limit')),
                _ReadOnlyField(label: 'Remaining KM', value: _figure(_lines[index].quote!, 'remaining_km')),
                _ReadOnlyField(
                  label: 'Calculated Amount',
                  value: _figure(_lines[index].quote!, 'amount', prefix: '₹'),
                ),
              ],
              _LocationEditor(
                key: ValueKey('from-$index'),
                label: 'Travel From',
                places: _lines[index].fromPlaces,
                suggestions: _lines[index].suggestions,
                onChanged: (stops) {
                  setState(() {
                    _lines[index].locationsCustomized = true;
                    _lines[index].fromPlaces = stops;
                  });
                },
              ),
              const SizedBox(height: 16),
              _LocationEditor(
                key: ValueKey('to-$index'),
                label: 'Travel To',
                places: _lines[index].toPlaces,
                suggestions: _lines[index].suggestions,
                onChanged: (stops) {
                  setState(() {
                    _lines[index].locationsCustomized = true;
                    _lines[index].toPlaces = stops;
                  });
                },
              ),
              const SizedBox(height: 16),
            ],
            if (!(_lines[index].type == 'travelling' && _lines[index].travelMode == 'self'))
              _field(
                TextField(
                  controller: _lines[index].amount,
                  keyboardType: TextInputType.number,
                  decoration: _decoration('Amount'),
                  onChanged: (_) => setState(() {}),
                ),
              ),
            _field(
              TextField(
                controller: _lines[index].description,
                decoration: _decoration('Description'),
              ),
            ),
            if (_lines[index].type == 'travelling' && _lines[index].travelMode != 'self') ...[
              _field(
                TextField(
                  controller: _lines[index].from,
                  decoration: _decoration('Travel from'),
                ),
              ),
              _field(
                TextField(
                  controller: _lines[index].to,
                  decoration: _decoration('Travel to'),
                ),
              ),
            ],
            _SupportingDocuments(
              line: _lines[index],
              onAdd: () => _chooseAttachments(index),
              onReplace: (attachmentIndex) => _chooseAttachments(index, replaceAt: attachmentIndex),
              onRemove: (attachmentIndex) => _removeAttachment(index, attachmentIndex),
              onRetry: (attachmentIndex) => _uploadAttachment(index, _lines[index].attachments[attachmentIndex]),
            ),
            const Divider(height: 32),
          ],
          TextButton.icon(
            onPressed: () {
              final line = _ExpenseLine()..date.text = _today();
              if (widget.centerManager || _financialExpenseRequest) {
                line
                  ..type = 'office_expenses'
                  ..expenseClassification = 'operating';
              }
              setState(() => _lines.add(line));
              final newIndex = _lines.length - 1;
              if (widget.centerManager || _financialExpenseRequest) {
                unawaited(_loadLineCatalog(newIndex));
              } else {
                _loadQuote(newIndex);
              }
            },
            icon: const Icon(Icons.add),
            label: const Text('Add Another Expense'),
          ),
          if (_financialExpenseRequest) ...[
            const SizedBox(height: 16),
            Card(
              child: Padding(
                padding: const EdgeInsets.all(16),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text('Request summary', style: Theme.of(context).textTheme.titleSmall),
                    const SizedBox(height: 8),
                    Text('Expense items: ${_lines.length}'),
                    Text('Total amount: ${formatInr(_requestTotal)}'),
                    if (_paymentType == 'wallet' && _walletBalance != null) ...[
                      const SizedBox(height: 4),
                      Text('Available after pending: ${formatInr(_walletBalance!['available_balance'])}'),
                      Text(
                        'Projected after submission: ${formatInr(_availableAfterSubmit)}',
                        style: TextStyle(
                          fontWeight: FontWeight.w700,
                          color: (_availableAfterSubmit ?? 0) < 0 ? Theme.of(context).colorScheme.error : null,
                        ),
                      ),
                    ],
                  ],
                ),
              ),
            ),
          ],
          const SizedBox(height: 12),
          if (widget.claimId != null && _existingStatus != null && _existingStatus != 'draft')
            FilledButton(
              onPressed: _saving ? null : () => _save('save'),
              child: const Text('Save Changes'),
            )
          else ...[
            OutlinedButton(
              onPressed: _saving ? null : () => _save('draft'),
              child: const Text('Save Draft'),
            ),
            const SizedBox(height: 8),
            FilledButton(
              onPressed: _saving ? null : () => _save('submit'),
              child: Text(_lines.length > 1 ? 'Submit All Expenses' : 'Submit'),
            ),
          ],
        ],
      ),
    );
  }
}

class _ReadOnlyField extends StatelessWidget {
  const _ReadOnlyField({required this.label, required this.value});

  final String label;
  final String value;

  @override
  Widget build(BuildContext context) {
    final scheme = Theme.of(context).colorScheme;
    return Padding(
      padding: const EdgeInsets.only(bottom: 12),
      child: Semantics(
        readOnly: true,
        label: label,
        value: value,
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Text(label, style: Theme.of(context).textTheme.labelLarge),
            const SizedBox(height: 6),
            DecoratedBox(
              decoration: BoxDecoration(
                color: scheme.surface,
                borderRadius: BorderRadius.circular(AppSpacing.radiusSm),
                border: Border.all(color: scheme.outline),
              ),
              child: Padding(
                padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 14),
                child: Text(value, style: Theme.of(context).textTheme.bodyLarge),
              ),
            ),
          ],
        ),
      ),
    );
  }
}

class _LocationEditor extends StatefulWidget {
  const _LocationEditor({
    super.key,
    required this.label,
    required this.places,
    required this.suggestions,
    required this.onChanged,
  });

  final String label;
  final List<_ChosenStop> places;
  final List<_RouteSuggestion> suggestions;
  final ValueChanged<List<_ChosenStop>> onChanged;

  @override
  State<_LocationEditor> createState() => _LocationEditorState();
}

class _LocationEditorState extends State<_LocationEditor> {
  final _query = TextEditingController();
  final _focus = FocusNode();

  @override
  void initState() {
    super.initState();
    _focus.addListener(_onFocus);
  }

  void _onFocus() {
    if (mounted) setState(() {});
  }

  @override
  void dispose() {
    _focus.removeListener(_onFocus);
    _query.dispose();
    _focus.dispose();
    super.dispose();
  }

  List<_RouteSuggestion> _matches() {
    final query = _query.text.trim().toLowerCase();
    if (query.isEmpty) return widget.suggestions;
    return widget.suggestions.where((item) => item.label.toLowerCase().contains(query)).toList();
  }

  void _addSuggestion(_RouteSuggestion suggestion) {
    widget.onChanged([
      ...widget.places,
      _ChosenStop(label: suggestion.label, manual: false),
    ]);
    _query.clear();
    _focus.unfocus();
  }

  void _addManual() {
    final text = _query.text.trim();
    if (text.isEmpty) return;
    widget.onChanged([
      ...widget.places,
      _ChosenStop(label: text, manual: true),
    ]);
    _query.clear();
    _focus.unfocus();
  }

  void _move(int from, int to) {
    final next = [...widget.places];
    final item = next.removeAt(from);
    next.insert(to, item);
    widget.onChanged(next);
  }

  void _remove(int index) {
    final next = [...widget.places]..removeAt(index);
    widget.onChanged(next);
  }

  @override
  Widget build(BuildContext context) {
    final scheme = Theme.of(context).colorScheme;
    final matches = _matches();
    final showSuggestions = _focus.hasFocus || _query.text.trim().isNotEmpty;
    final typed = _query.text.trim();
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Text(widget.label, style: Theme.of(context).textTheme.titleSmall),
        const SizedBox(height: 4),
        Text(
          'Add stops in travel order. Search this date\'s route, or type a location.',
          style: Theme.of(context).textTheme.bodySmall,
        ),
        const SizedBox(height: 8),
        if (widget.places.isEmpty)
          Padding(
            padding: const EdgeInsets.only(bottom: 8),
            child: Text('No locations yet.', style: Theme.of(context).textTheme.bodyMedium),
          ),
        for (var index = 0; index < widget.places.length; index++)
          Padding(
            padding: const EdgeInsets.only(bottom: 8),
            child: DecoratedBox(
              decoration: BoxDecoration(
                color: scheme.surface,
                borderRadius: BorderRadius.circular(AppSpacing.radiusSm),
                border: Border.all(color: scheme.outline),
              ),
              child: Padding(
                padding: const EdgeInsets.only(left: 12),
                child: Row(
                  children: [
                    SizedBox(
                      width: 28,
                      child: Text('${index + 1}.', style: Theme.of(context).textTheme.titleSmall),
                    ),
                    Expanded(
                      child: Text(
                        widget.places[index].label,
                        maxLines: 3,
                        overflow: TextOverflow.ellipsis,
                      ),
                    ),
                    IconButton(
                      tooltip: 'Move earlier',
                      visualDensity: VisualDensity.compact,
                      onPressed: index == 0 ? null : () => _move(index, index - 1),
                      icon: const Icon(Icons.keyboard_arrow_up),
                    ),
                    IconButton(
                      tooltip: 'Move later',
                      visualDensity: VisualDensity.compact,
                      onPressed: index == widget.places.length - 1 ? null : () => _move(index, index + 1),
                      icon: const Icon(Icons.keyboard_arrow_down),
                    ),
                    IconButton(
                      tooltip: 'Remove',
                      visualDensity: VisualDensity.compact,
                      onPressed: () => _remove(index),
                      icon: const Icon(Icons.close),
                    ),
                  ],
                ),
              ),
            ),
          ),
        TextField(
          controller: _query,
          focusNode: _focus,
          textInputAction: TextInputAction.done,
          decoration: const InputDecoration(
            labelText: 'Search or type a location',
            contentPadding: EdgeInsets.fromLTRB(16, 20, 16, 16),
          ),
          onChanged: (_) => setState(() {}),
          onSubmitted: (_) => _addManual(),
        ),
        if (showSuggestions) ...[
          const SizedBox(height: 8),
          DecoratedBox(
            decoration: BoxDecoration(
              color: scheme.surface,
              borderRadius: BorderRadius.circular(AppSpacing.radiusSm),
              border: Border.all(color: scheme.outline),
            ),
            child: matches.isEmpty
                ? Padding(
                    padding: const EdgeInsets.all(12),
                    child: Text(
                      widget.suggestions.isEmpty
                          ? 'No GPS stops for this date. Type a location and add it.'
                          : 'No matching stops on this date.',
                      style: Theme.of(context).textTheme.bodyMedium,
                    ),
                  )
                : ConstrainedBox(
                    constraints: const BoxConstraints(maxHeight: 180),
                    child: ListView.builder(
                      shrinkWrap: true,
                      primary: false,
                      padding: EdgeInsets.zero,
                      itemCount: matches.length,
                      itemBuilder: (context, index) {
                        final suggestion = matches[index];
                        final time = suggestion.timeLabel;
                        return ListTile(
                          dense: true,
                          title: Text(suggestion.label, maxLines: 2, overflow: TextOverflow.ellipsis),
                          subtitle: time == null ? null : Text(time),
                          onTap: () => _addSuggestion(suggestion),
                        );
                      },
                    ),
                  ),
          ),
        ],
        const SizedBox(height: 8),
        Align(
          alignment: Alignment.centerLeft,
          child: OutlinedButton(
            style: OutlinedButton.styleFrom(
              visualDensity: VisualDensity.compact,
              padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
            ),
            onPressed: typed.isEmpty ? null : _addManual,
            child: const Text('Add typed location'),
          ),
        ),
      ],
    );
  }
}

class _ExpenseAttachment {
  _ExpenseAttachment.local(this.localPath, String filename)
      : name = filename,
        status = 'uploading';

  _ExpenseAttachment.saved({required this.id, required this.name, this.mime}) : status = 'saved';

  Object? id;
  String? localPath;
  String? token;
  String name;
  String? mime;
  String status;

  bool get isPdf => name.toLowerCase().endsWith('.pdf') || mime == 'application/pdf';
  bool get isImage => !isPdf && (mime?.startsWith('image/') == true || _imageName(name));

  static bool _imageName(String name) {
    final lower = name.toLowerCase();
    return lower.endsWith('.jpg') || lower.endsWith('.jpeg') || lower.endsWith('.png');
  }
}

class _SupportingDocuments extends StatelessWidget {
  const _SupportingDocuments({
    required this.line,
    required this.onAdd,
    required this.onReplace,
    required this.onRemove,
    required this.onRetry,
  });

  final _ExpenseLine line;
  final VoidCallback onAdd;
  final ValueChanged<int> onReplace;
  final ValueChanged<int> onRemove;
  final ValueChanged<int> onRetry;

  @override
  Widget build(BuildContext context) {
    final scheme = Theme.of(context).colorScheme;
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text('Supporting Documents', style: Theme.of(context).textTheme.titleSmall),
        const SizedBox(height: 4),
        Text('${line.attachments.length} attachment${line.attachments.length == 1 ? '' : 's'}', style: TextStyle(color: scheme.onSurfaceVariant, fontSize: 12)),
        const SizedBox(height: 8),
        for (var index = 0; index < line.attachments.length; index++)
          _AttachmentTile(
            attachment: line.attachments[index],
            onReplace: () => onReplace(index),
            onRemove: () => onRemove(index),
            onRetry: () => onRetry(index),
          ),
        OutlinedButton.icon(
          onPressed: onAdd,
          icon: const Icon(Icons.attach_file),
          label: Text(line.attachments.isEmpty ? 'Add attachments' : 'Add more attachments'),
        ),
      ],
    );
  }
}

class _AttachmentTile extends StatelessWidget {
  const _AttachmentTile({
    required this.attachment,
    required this.onReplace,
    required this.onRemove,
    required this.onRetry,
  });

  final _ExpenseAttachment attachment;
  final VoidCallback onReplace;
  final VoidCallback onRemove;
  final VoidCallback onRetry;

  @override
  Widget build(BuildContext context) {
    final scheme = Theme.of(context).colorScheme;
    final status = switch (attachment.status) {
      'uploading' => 'Uploading',
      'uploaded' => 'Uploaded',
      'failed' => 'Upload failed',
      _ => 'Saved',
    };
    final path = attachment.localPath;
    return Card(
      margin: const EdgeInsets.only(bottom: 8),
      color: scheme.surface,
      child: Padding(
        padding: const EdgeInsets.all(8),
        child: Row(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            if (attachment.isImage && path != null)
              ClipRRect(
                borderRadius: BorderRadius.circular(8),
                child: Image.file(File(path), height: 56, width: 56, fit: BoxFit.cover),
              )
            else
              Icon(attachment.isPdf ? Icons.picture_as_pdf_outlined : Icons.insert_drive_file_outlined, color: scheme.primary),
            const SizedBox(width: 10),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(attachment.name, maxLines: 2, overflow: TextOverflow.ellipsis),
                  Text(status, style: TextStyle(fontSize: 12, color: attachment.status == 'failed' ? scheme.error : scheme.onSurfaceVariant)),
                  Wrap(
                    spacing: 4,
                    children: [
                      if (path != null)
                        TextButton(onPressed: () => OpenFilex.open(path), child: const Text('Preview')),
                      TextButton(onPressed: onReplace, child: const Text('Replace')),
                      TextButton(onPressed: onRemove, child: const Text('Remove')),
                      if (attachment.status == 'failed') TextButton(onPressed: onRetry, child: const Text('Retry')),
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
}
