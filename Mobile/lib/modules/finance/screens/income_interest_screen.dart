import 'dart:io';

import 'package:dio/dio.dart';
import 'package:file_picker/file_picker.dart';
import 'package:flutter/material.dart';
import 'package:path_provider/path_provider.dart';

import '../../../core/api/api_client.dart';
import '../../../core/storage/session_store.dart';
import '../../../core/widgets/design/pg_scaffold.dart';
import '../../auth/providers/auth_controller.dart';

class IncomeInterestScreen extends StatefulWidget {
  const IncomeInterestScreen({super.key, required this.auth, this.readOnly = false});

  final AuthController auth;
  final bool readOnly;

  @override
  State<IncomeInterestScreen> createState() => _IncomeInterestScreenState();
}

class _PendingIncomeFile {
  const _PendingIncomeFile({required this.path, required this.name});

  final String path;
  final String name;
}

class _IncomeInterestScreenState extends State<IncomeInterestScreen> {
  List<Map<String, dynamic>> _centers = [];
  int? _centerId;
  Map<String, dynamic> _income = const {};
  List<Map<String, dynamic>> _eligible = [];
  List<Map<String, dynamic>> _paid = [];
  List<Map<String, dynamic>> _history = [];
  List<Map<String, dynamic>> _paidHistory = [];
  final Map<int, TextEditingController> _amounts = {};
  final List<_PendingIncomeFile> _attachments = [];
  int? _incomeId;
  String _effectiveDate = DateTime.now().toIso8601String().substring(0, 10);
  String _section = 'receipts';
  String? _error;
  bool _loading = true;
  bool _confirming = false;
  Map<String, dynamic>? _preview;

  final _amount = TextEditingController();
  final _source = TextEditingController();
  final _reference = TextEditingController();
  final _remarks = TextEditingController();
  final _autoAmount = TextEditingController();
  final _reversalReason = TextEditingController();
  final _rate = TextEditingController(text: '2.00');
  final _rateReason = TextEditingController();
  String _incomeDate = DateTime.now().toIso8601String().substring(0, 10);
  String _reversalDate = DateTime.now().toIso8601String().substring(0, 10);
  String _rateDate = DateTime.now().toIso8601String().substring(0, 10);
  int? _paidClaimId;
  int? _reversalLineId;
  final _paidReason = TextEditingController();
  String _paidDate = DateTime.now().toIso8601String().substring(0, 10);

  bool get _canRecord => !widget.readOnly;
  bool get _canAuthorize => widget.auth.userRole.isDirector || widget.auth.userRole.isAdmin;
  bool get _canChangeRate => widget.auth.userRole.isDirector || widget.auth.userRole.isAdmin;

  @override
  void initState() {
    super.initState();
    _loadCenters();
  }

  @override
  void dispose() {
    _amount.dispose();
    _source.dispose();
    _reference.dispose();
    _remarks.dispose();
    _autoAmount.dispose();
    _paidReason.dispose();
    _reversalReason.dispose();
    _rate.dispose();
    _rateReason.dispose();
    for (final controller in _amounts.values) {
      controller.dispose();
    }
    super.dispose();
  }

  Future<void> _loadCenters() async {
    final dio = ApiClient(SessionStore(), onUnauthorized: widget.auth.sessionExpired).dio;
    try {
      final response = await dio.get('/interest/centers');
      final rows = (response.data['data'] as List? ?? const [])
          .whereType<Map>()
          .map((row) => Map<String, dynamic>.from(row))
          .toList();
      setState(() {
        _centers = rows;
        if (rows.length == 1) {
          _centerId = int.tryParse('${rows.first['id']}');
        }
      });
      if (_centerId != null) {
        await _reload();
      } else {
        setState(() => _loading = false);
      }
    } catch (error) {
      setState(() {
        _error = 'Could not load centers.';
        _loading = false;
      });
    }
  }

  Future<void> _reload() async {
    if (_centerId == null) return;
    setState(() {
      _loading = true;
      _error = null;
    });
    final dio = ApiClient(SessionStore(), onUnauthorized: widget.auth.sessionExpired).dio;
    try {
      final income = await dio.get('/interest/incomes', queryParameters: {'center_id': _centerId});
      final eligible = await dio.get('/interest/eligible', queryParameters: {'center_id': _centerId});
      final paid = await dio.get('/interest/paid-dates', queryParameters: {'center_id': _centerId});
      final history = await dio.get('/interest/adjustments', queryParameters: {'center_id': _centerId});
      setState(() {
        _income = Map<String, dynamic>.from(income.data['data'] as Map? ?? const {});
        _eligible = (eligible.data['data'] as List? ?? const []).whereType<Map>().map((row) => Map<String, dynamic>.from(row)).toList();
        _paid = (paid.data['data'] as List? ?? const []).whereType<Map>().map((row) => Map<String, dynamic>.from(row)).toList();
        _history = (history.data['data'] as List? ?? const []).whereType<Map>().map((row) => Map<String, dynamic>.from(row)).toList();
        _loading = false;
      });
    } catch (_) {
      setState(() {
        _error = 'Could not load income and interest.';
        _loading = false;
      });
    }
  }

  List<Map<String, dynamic>> _lines() {
    final lines = <Map<String, dynamic>>[];
    for (final expense in _eligible) {
      final id = int.tryParse('${expense['expense_claim_id']}') ?? 0;
      final amount = _amounts[id]?.text.trim() ?? '';
      if (amount.isEmpty || amount == '0' || amount == '0.00') continue;
      lines.add({'expense_claim_id': id, 'amount': amount});
    }
    return lines;
  }

  Future<void> _loadPreview({bool auto = false, bool confirm = true}) async {
    final dio = ApiClient(SessionStore(), onUnauthorized: widget.auth.sessionExpired).dio;
    try {
      final response = await dio.post('/interest/adjustments/preview', data: {
        'center_id': _centerId,
        'income_id': _incomeId,
        'effective_date': _effectiveDate,
        'mode': auto ? 'auto' : 'manual',
        if (auto) 'total_amount': _autoAmount.text.trim(),
        if (!auto) 'lines': _lines(),
      });
      final preview = Map<String, dynamic>.from(response.data['data'] as Map);
      if (auto) {
        for (final line in (preview['lines'] as List? ?? const []).whereType<Map>()) {
          final id = int.tryParse('${line['expense_claim_id']}') ?? 0;
          _amounts.putIfAbsent(id, TextEditingController.new).text = '${line['amount']}';
        }
      }
      setState(() {
        _preview = preview;
        _confirming = confirm;
        _error = null;
      });
    } catch (error) {
      setState(() => _error = 'Check the allocation amounts and dates.');
    }
  }

  Future<void> _confirm() async {
    final dio = ApiClient(SessionStore(), onUnauthorized: widget.auth.sessionExpired).dio;
    try {
      await dio.post('/interest/adjustments', data: {
        'center_id': _centerId,
        'income_id': _incomeId,
        'effective_date': _effectiveDate,
        'mode': 'manual',
        'lines': _lines(),
        'idempotency_key': 'mobile-${DateTime.now().microsecondsSinceEpoch}',
      });
      _confirming = false;
      _preview = null;
      await _reload();
    } catch (_) {
      setState(() => _error = 'The adjustment could not be saved.');
    }
  }

  Future<void> _updatePaidDate() async {
    if (_paidClaimId == null) return;
    final dio = ApiClient(SessionStore(), onUnauthorized: widget.auth.sessionExpired).dio;
    try {
      await dio.post('/interest/paid-dates/$_paidClaimId', data: {
        'actual_paid_date': _paidDate,
        'reason': _paidReason.text.trim(),
      });
      _paidReason.clear();
      await _reload();
      await _loadPaidHistory(_paidClaimId!);
    } catch (_) {
      setState(() => _error = 'The paid date could not be updated.');
    }
  }

  Future<void> _loadPaidHistory(int claimId) async {
    final dio = ApiClient(SessionStore(), onUnauthorized: widget.auth.sessionExpired).dio;
    try {
      final response = await dio.get('/interest/paid-dates/$claimId/history');
      setState(() {
        _paidHistory = (response.data['data'] as List? ?? const []).whereType<Map>().map((row) => Map<String, dynamic>.from(row)).toList();
      });
    } catch (_) {
      setState(() => _error = 'Could not load paid date history.');
    }
  }

  Future<void> _pickDocuments() async {
    final picked = await FilePicker.pickFiles(
      type: FileType.custom,
      allowedExtensions: const ['pdf', 'jpg', 'jpeg', 'png'],
    );
    if (picked.isEmpty) return;
    final next = <_PendingIncomeFile>[];
    for (final file in picked) {
      var path = file.path;
      if (path == null) {
        final bytes = await file.readAsBytes();
        final dir = await getTemporaryDirectory();
        final tmp = File('${dir.path}/${file.name}');
        await tmp.writeAsBytes(bytes, flush: true);
        path = tmp.path;
      }
      next.add(_PendingIncomeFile(path: path, name: file.name));
    }
    if (!mounted) return;
    setState(() {
      final remaining = 10 - _attachments.length;
      _attachments.addAll(next.take(remaining < 0 ? 0 : remaining));
    });
  }

  Future<void> _saveIncome() async {
    final dio = ApiClient(SessionStore(), onUnauthorized: widget.auth.sessionExpired).dio;
    try {
      final form = FormData.fromMap({
        'center_id': _centerId,
        'amount': _amount.text.trim(),
        'income_date': _incomeDate,
        'source': _source.text.trim(),
        'reference': _reference.text.trim(),
        'remarks': _remarks.text.trim(),
        'idempotency_key': 'mobile-income-${DateTime.now().microsecondsSinceEpoch}',
      });
      for (final file in _attachments) {
        form.files.add(MapEntry('documents[]', await MultipartFile.fromFile(file.path, filename: file.name)));
      }
      await dio.post('/interest/incomes', data: form);
      _amount.clear();
      _reference.clear();
      _attachments.clear();
      await _reload();
    } catch (_) {
      setState(() => _error = 'The income receipt could not be saved.');
    }
  }

  Future<void> _requestReversal() async {
    if (_reversalLineId == null) return;
    final dio = ApiClient(SessionStore(), onUnauthorized: widget.auth.sessionExpired).dio;
    try {
      await dio.post('/interest/reversals', data: {
        'line_id': _reversalLineId,
        'effective_date': _reversalDate,
        'reason': _reversalReason.text.trim(),
      });
      _reversalReason.clear();
      _reversalLineId = null;
      await _reload();
    } catch (_) {
      setState(() => _error = 'The reversal could not be requested.');
    }
  }

  Future<void> _authorizeReversal(int reversalId) async {
    final dio = ApiClient(SessionStore(), onUnauthorized: widget.auth.sessionExpired).dio;
    try {
      await dio.post('/interest/reversals/$reversalId/authorize');
      await _reload();
    } catch (_) {
      setState(() => _error = 'The reversal could not be authorized.');
    }
  }

  Future<void> _executeReversal(int reversalId) async {
    final dio = ApiClient(SessionStore(), onUnauthorized: widget.auth.sessionExpired).dio;
    try {
      await dio.post('/interest/reversals/$reversalId/execute');
      await _reload();
    } catch (_) {
      setState(() => _error = 'The reversal could not be executed.');
    }
  }

  Future<void> _saveRate() async {
    final dio = ApiClient(SessionStore(), onUnauthorized: widget.auth.sessionExpired).dio;
    try {
      await dio.post('/interest/rates', data: {
        'monthly_rate': _rate.text.trim(),
        'effective_date': _rateDate,
        'reason': _rateReason.text.trim(),
      });
      _rateReason.clear();
      await _reload();
    } catch (_) {
      setState(() => _error = 'The interest rate could not be saved.');
    }
  }

  Future<void> _pickDate(String current, ValueChanged<String> onPicked) async {
    final picked = await showDatePicker(
      context: context,
      initialDate: DateTime.tryParse(current) ?? DateTime.now(),
      firstDate: DateTime(2020),
      lastDate: DateTime.now(),
    );
    if (picked != null) {
      onPicked(picked.toIso8601String().substring(0, 10));
    }
  }

  @override
  Widget build(BuildContext context) {
    return PgPageScaffold(
      auth: widget.auth,
      title: 'Income & Interest',
      body: _loading
          ? const Center(child: CircularProgressIndicator())
          : ListView(
              padding: const EdgeInsets.all(16),
              children: [
                if (_error != null) Text(_error!, style: const TextStyle(color: Colors.red)),
                InputDecorator(
                  decoration: const InputDecoration(labelText: 'Center'),
                  child: DropdownButtonHideUnderline(
                    child: DropdownButton<int>(
                      isExpanded: true,
                      value: _centerId,
                      items: [
                        for (final center in _centers)
                          DropdownMenuItem(value: int.tryParse('${center['id']}'), child: Text('${center['name']}')),
                      ],
                      onChanged: (value) {
                        setState(() => _centerId = value);
                        _reload();
                      },
                    ),
                  ),
                ),
                const SizedBox(height: 12),
                Text('Income received ₹${_income['total_income_received'] ?? '0.00'}'),
                Text('Adjusted ₹${_income['total_adjusted_income'] ?? '0.00'}'),
                Text('Available ₹${_income['available_unadjusted_income'] ?? '0.00'}'),
                const SizedBox(height: 12),
                Wrap(
                  spacing: 8,
                  children: [
                    for (final section in const [
                      ['receipts', 'Income Receipts'],
                      ['adjust', 'Interest Adjustment'],
                      ['history', 'Adjustment History'],
                      ['dates', 'Paid Date Verification'],
                    ])
                      ChoiceChip(
                        label: Text(section[1]),
                        selected: _section == section[0],
                        onSelected: (_) => setState(() => _section = section[0]),
                      ),
                  ],
                ),
                const SizedBox(height: 12),
                if (_section == 'receipts') ...[
                  if (_canRecord) ...[
                    TextField(controller: _amount, decoration: const InputDecoration(labelText: 'Income amount')),
                    TextField(controller: _source, decoration: const InputDecoration(labelText: 'Income source')),
                    TextField(controller: _reference, decoration: const InputDecoration(labelText: 'Payment reference / UTR')),
                    TextField(controller: _remarks, decoration: const InputDecoration(labelText: 'Remarks')),
                    ListTile(
                      contentPadding: EdgeInsets.zero,
                      title: Text('Income received date: $_incomeDate'),
                      onTap: () => _pickDate(_incomeDate, (value) => setState(() => _incomeDate = value)),
                    ),
                    TextButton(onPressed: _pickDocuments, child: const Text('Add supporting documents')),
                    for (final file in _attachments) Text(file.name),
                    FilledButton(onPressed: _saveIncome, child: const Text('Save income receipt')),
                  ],
                  for (final receipt in (_income['receipts'] as List? ?? const []).whereType<Map>())
                    ListTile(
                      title: Text('${receipt['source']} · ₹${receipt['amount']}'),
                      subtitle: Text(
                        '${receipt['income_date']} · Available ₹${receipt['available_amount']}'
                        '${((receipt['documents'] as List?) ?? const []).isEmpty ? '' : ' · ${(receipt['documents'] as List).length} document(s)'}',
                      ),
                    ),
                ],
                if (_section == 'adjust') ...[
                  InputDecorator(
                    decoration: const InputDecoration(labelText: 'Income receipt'),
                    child: DropdownButtonHideUnderline(
                      child: DropdownButton<int>(
                        isExpanded: true,
                        value: _incomeId,
                        items: [
                          for (final receipt in (_income['receipts'] as List? ?? const []).whereType<Map>())
                            DropdownMenuItem(
                              value: int.tryParse('${receipt['id']}'),
                              child: Text('${receipt['income_date']} · ₹${receipt['available_amount']}'),
                            ),
                        ],
                        onChanged: (value) {
                          String? incomeDate;
                          for (final receipt in (_income['receipts'] as List? ?? const []).whereType<Map>()) {
                            if (int.tryParse('${receipt['id']}') == value) {
                              incomeDate = '${receipt['income_date']}';
                            }
                          }
                          setState(() {
                            _incomeId = value;
                            if (incomeDate != null && incomeDate.isNotEmpty) {
                              _effectiveDate = incomeDate;
                            }
                            _confirming = false;
                          });
                        },
                      ),
                    ),
                  ),
                  ListTile(
                    contentPadding: EdgeInsets.zero,
                    title: Text('Adjustment date: $_effectiveDate'),
                    onTap: () => _pickDate(_effectiveDate, (value) => setState(() {
                          _effectiveDate = value;
                          _confirming = false;
                        })),
                  ),
                  if (_canRecord) ...[
                    TextField(controller: _autoAmount, decoration: const InputDecoration(labelText: 'Auto adjustment amount')),
                    TextButton(onPressed: () => _loadPreview(auto: true), child: const Text('Auto Adjustment (Oldest Expense First)')),
                  ],
                  for (final expense in _eligible)
                    Card(
                      child: Padding(
                        padding: const EdgeInsets.all(12),
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Text('${expense['claim_number']} · ${expense['title']}', style: const TextStyle(fontWeight: FontWeight.w700)),
                            Text('Paid ${expense['actual_paid_date']} · ₹${expense['original_paid_amount']}'),
                            Text('Adjusted ₹${expense['adjusted_principal']} · Active ₹${expense['active_principal']}'),
                            Text('Interest ₹${expense['accrued_interest']} · ${expense['interest_status_label']}'),
                            TextField(
                              controller: _amounts.putIfAbsent(int.tryParse('${expense['expense_claim_id']}') ?? 0, TextEditingController.new),
                              enabled: _canRecord,
                              decoration: const InputDecoration(labelText: 'Adjustment amount'),
                              onChanged: (_) {
                                setState(() => _confirming = false);
                                if (_incomeId != null) {
                                  _loadPreview(confirm: false);
                                }
                              },
                            ),
                          ],
                        ),
                      ),
                    ),
                  if (_preview != null) ...[
                    Text('Total selected adjustment ₹${_preview!['total_selected_adjustment']}'),
                    Text('Remaining unadjusted income ₹${_preview!['remaining_unadjusted_income']}'),
                    Text('Remaining interest-active principal ₹${_preview!['remaining_interest_active_principal']}'),
                    Text('Revised monthly interest ₹${_preview!['revised_monthly_interest']}'),
                  ],
                  if (_canRecord && !_confirming)
                    FilledButton(onPressed: () => _loadPreview(), child: const Text('Review adjustment')),
                  if (_canRecord && _confirming)
                    FilledButton(onPressed: _confirm, child: const Text('Confirm and save')),
                ],
                if (_section == 'history') ...[
                  for (final row in _history)
                    Card(
                      child: Padding(
                        padding: const EdgeInsets.all(12),
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Text('${row['reference']} · ₹${row['total_amount']}', style: const TextStyle(fontWeight: FontWeight.w700)),
                            Text('${row['effective_date']} · ${row['created_by'] ?? ''}'),
                            for (final line in (row['lines'] as List? ?? const []).whereType<Map>()) ...[
                              Text('${line['claim_number']} · ₹${line['amount']} · ${line['income_reference'] ?? 'Income #${line['income_id']}'}'),
                              if (line['reversal'] is Map) Text('Reversal ${(line['reversal'] as Map)['status']}'),
                              if (_canRecord && line['reversal'] == null)
                                TextButton(
                                  onPressed: () => setState(() => _reversalLineId = int.tryParse('${line['id']}')),
                                  child: const Text('Request reversal'),
                                ),
                              if (_canAuthorize && line['reversal'] is Map && '${(line['reversal'] as Map)['status']}' == 'requested')
                                TextButton(
                                  onPressed: () => _authorizeReversal(int.tryParse('${(line['reversal'] as Map)['id']}') ?? 0),
                                  child: const Text('Authorize reversal'),
                                ),
                              if (_canRecord && line['reversal'] is Map && '${(line['reversal'] as Map)['status']}' == 'authorized')
                                TextButton(
                                  onPressed: () => _executeReversal(int.tryParse('${(line['reversal'] as Map)['id']}') ?? 0),
                                  child: const Text('Execute reversal'),
                                ),
                            ],
                          ],
                        ),
                      ),
                    ),
                  if (_canRecord && _reversalLineId != null) ...[
                    ListTile(
                      contentPadding: EdgeInsets.zero,
                      title: Text('Reversal date: $_reversalDate'),
                      onTap: () => _pickDate(_reversalDate, (value) => setState(() => _reversalDate = value)),
                    ),
                    TextField(controller: _reversalReason, decoration: const InputDecoration(labelText: 'Reversal reason')),
                    FilledButton(onPressed: _requestReversal, child: const Text('Request reversal')),
                  ],
                  if (_canChangeRate) ...[
                    TextField(controller: _rate, decoration: const InputDecoration(labelText: 'Monthly interest rate')),
                    ListTile(
                      contentPadding: EdgeInsets.zero,
                      title: Text('Rate effective date: $_rateDate'),
                      onTap: () => _pickDate(_rateDate, (value) => setState(() => _rateDate = value)),
                    ),
                    TextField(controller: _rateReason, decoration: const InputDecoration(labelText: 'Rate change reason')),
                    FilledButton(onPressed: _saveRate, child: const Text('Save interest rate')),
                  ],
                ],
                if (_section == 'dates') ...[
                  for (final row in _paid)
                    ListTile(
                      title: Text('${row['claim_number']} · ${row['center_name'] ?? ''}'),
                      subtitle: Text(row['paid_date_verified'] == true
                          ? 'Actual paid date ${row['actual_paid_date']}'
                          : 'Paid Date Verification Pending'),
                      onTap: () {
                        final id = int.tryParse('${row['id']}');
                        setState(() {
                          _paidClaimId = id;
                          _paidDate = '${row['actual_paid_date'] ?? row['recorded_paid_date'] ?? _paidDate}';
                        });
                        if (id != null) {
                          _loadPaidHistory(id);
                        }
                      },
                    ),
                  for (final audit in _paidHistory)
                    Text('${audit['updated_at']} · ${audit['updated_by']} · ${audit['previous_paid_date'] ?? 'Pending'} → ${audit['actual_paid_date']} · ${audit['reason']}'),
                  if (_canRecord && _paidClaimId != null) ...[
                    ListTile(
                      contentPadding: EdgeInsets.zero,
                      title: Text('Actual paid date: $_paidDate'),
                      onTap: () => _pickDate(_paidDate, (value) => setState(() => _paidDate = value)),
                    ),
                    TextField(controller: _paidReason, decoration: const InputDecoration(labelText: 'Reason for correction')),
                    FilledButton(onPressed: _updatePaidDate, child: const Text('Update Paid Date')),
                  ],
                ],
              ],
            ),
    );
  }
}
