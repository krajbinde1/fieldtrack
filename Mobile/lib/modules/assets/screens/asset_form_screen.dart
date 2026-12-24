import 'dart:io';

import 'package:dio/dio.dart';
import 'package:file_picker/file_picker.dart';
import 'package:flutter/material.dart';
import 'package:image_picker/image_picker.dart';

import '../../../core/api/api_client.dart';
import '../../../core/storage/session_store.dart';
import '../../../core/widgets/design/pg_scaffold.dart';
import '../../auth/providers/auth_controller.dart';

class AssetFormScreen extends StatefulWidget {
  const AssetFormScreen({super.key, required this.auth});

  final AuthController auth;

  @override
  State<AssetFormScreen> createState() => _AssetFormScreenState();
}

class _AssetFormScreenState extends State<AssetFormScreen> {
  final _name = TextEditingController();
  final _brand = TextEditingController();
  final _model = TextEditingController();
  final _serial = TextEditingController();
  final _serials = TextEditingController();
  final _amount = TextEditingController();
  final _supplier = TextEditingController();
  final _invoiceRef = TextEditingController();
  final _remarks = TextEditingController();
  Map<String, dynamic> _dashboard = const {};
  List<Map<String, dynamic>> _claims = const [];
  String _source = 'manual';
  String _tracking = 'individual';
  String _condition = 'working';
  String _sop = '';
  int? _centerId;
  int? _categoryId;
  int? _locationId;
  int? _claimId;
  int _quantity = 1;
  int _working = 1;
  int _nonWorking = 0;
  int _underRepair = 0;
  String? _purchasedOn;
  String? _warranty;
  String? _message;
  bool _saving = false;
  XFile? _photo;
  PlatformFile? _invoice;

  @override
  void initState() {
    super.initState();
    _load();
  }

  @override
  void dispose() {
    for (final controller in [_name, _brand, _model, _serial, _serials, _amount, _supplier, _invoiceRef, _remarks]) {
      controller.dispose();
    }
    super.dispose();
  }

  Future<void> _load() async {
    final dio = ApiClient(SessionStore(), onUnauthorized: widget.auth.sessionExpired).dio;
    final response = await dio.get('/assets/dashboard');
    final data = Map<String, dynamic>.from((response.data as Map)['data'] as Map);
    final centres = (data['centres'] as List? ?? const []).whereType<Map>().toList();
    setState(() {
      _dashboard = data;
      if (centres.length == 1 || data['selected_center_id'] != null) {
        _centerId = int.tryParse('${data['selected_center_id'] ?? centres.first['id']}');
      }
    });
    if (_source == 'expense') {
      await _loadClaims();
    }
  }

  Future<void> _loadClaims() async {
    final dio = ApiClient(SessionStore(), onUnauthorized: widget.auth.sessionExpired).dio;
    final response = await dio.get('/assets/expense-claims', queryParameters: {if (_centerId != null) 'center_id': _centerId});
    setState(() {
      _claims = ((response.data as Map)['data'] as List? ?? const []).whereType<Map>().map((row) => Map<String, dynamic>.from(row)).toList();
    });
  }

  Future<void> _save() async {
    setState(() {
      _saving = true;
      _message = null;
    });
    try {
      final dio = ApiClient(SessionStore(), onUnauthorized: widget.auth.sessionExpired).dio;
      final form = FormData.fromMap({
        'asset_source': _source,
        if (_claimId != null) 'expense_claim_id': _claimId,
        'center_id': _centerId,
        'asset_category_id': _categoryId,
        if (_locationId != null) 'asset_location_id': _locationId,
        'tracking_mode': _tracking,
        'name': _name.text.trim(),
        'quantity': _quantity,
        'brand': _brand.text.trim(),
        'model': _model.text.trim(),
        'serial_number': _serial.text.trim(),
        'serial_numbers': _serials.text.trim(),
        if (_purchasedOn != null) 'purchased_on': _purchasedOn,
        if (_amount.text.trim().isNotEmpty) 'purchase_amount': _amount.text.trim(),
        'supplier': _supplier.text.trim(),
        'invoice_reference': _invoiceRef.text.trim(),
        if (_warranty != null) 'warranty_expires_on': _warranty,
        'condition': _condition,
        'working_quantity': _working,
        'non_working_quantity': _nonWorking,
        'under_repair_quantity': _underRepair,
        if (_sop.isNotEmpty) 'sop_form': _sop,
        'remarks': _remarks.text.trim(),
        if (_photo != null) 'photo': await MultipartFile.fromFile(_photo!.path, filename: _photo!.name),
        if (_invoice?.path != null) 'invoice': await MultipartFile.fromFile(_invoice!.path!, filename: _invoice!.name),
      });
      await dio.post('/assets', data: form);
      if (mounted) Navigator.of(context).pop(true);
    } catch (error) {
      setState(() => _message = '$error');
    } finally {
      if (mounted) setState(() => _saving = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final centres = (_dashboard['centres'] as List? ?? const []).whereType<Map>().toList();
    final categories = (_dashboard['categories'] as List? ?? const []).whereType<Map>().toList();
    final locations = (_dashboard['locations'] as List? ?? const []).whereType<Map>().where((row) => _centerId == null || '${row['center_id']}' == '$_centerId').toList();
    return PgPageScaffold(
      title: 'Add Asset',
      showBack: true,
      body: SafeArea(
        child: ListView(
          padding: const EdgeInsets.fromLTRB(16, 12, 16, 24),
          children: [
            DropdownButtonFormField<String>(
              value: _source,
              decoration: const InputDecoration(labelText: 'Asset Source', border: OutlineInputBorder()),
              items: const [
                DropdownMenuItem(value: 'manual', child: Text('Existing Asset / Manual Entry')),
                DropdownMenuItem(value: 'expense', child: Text('From Expense Claim')),
              ],
              onChanged: (value) async {
                setState(() => _source = value ?? 'manual');
                if (_source == 'expense') await _loadClaims();
              },
            ),
            if (_source == 'expense') ...[
              const SizedBox(height: 8),
              DropdownButtonFormField<int?>(
                value: _claimId,
                decoration: const InputDecoration(labelText: 'Paid or Settled Asset Expense Claim', border: OutlineInputBorder()),
                items: _claims.map((claim) => DropdownMenuItem<int?>(value: int.tryParse('${claim['id']}'), child: Text('${claim['claim_number']} · Remaining ₹${claim['remaining_amount']}'))).toList(),
                onChanged: (value) {
                  final claim = _claims.cast<Map<String, dynamic>?>().firstWhere((row) => '${row?['id']}' == '$value', orElse: () => null);
                  setState(() {
                    _claimId = value;
                    if (claim != null) {
                      _centerId = int.tryParse('${claim['center_id']}');
                      _amount.text = '${claim['remaining_amount'] ?? ''}';
                      _purchasedOn = claim['purchased_on']?.toString();
                      _supplier.text = '${claim['supplier'] ?? ''}';
                      _invoiceRef.text = '${claim['claim_number'] ?? ''}';
                      if (_name.text.trim().isEmpty) _name.text = '${claim['claim_number']} asset';
                    }
                  });
                },
              ),
            ],
            const SizedBox(height: 8),
            DropdownButtonFormField<int?>(
              value: _centerId,
              decoration: const InputDecoration(labelText: 'Centre', border: OutlineInputBorder()),
              items: centres.map((row) => DropdownMenuItem<int?>(value: int.tryParse('${row['id']}'), child: Text('${row['name']}'))).toList(),
              onChanged: (value) => setState(() {
                _centerId = value;
                _locationId = null;
              }),
            ),
            const SizedBox(height: 8),
            DropdownButtonFormField<int?>(
              value: _categoryId,
              decoration: const InputDecoration(labelText: 'Asset Category', border: OutlineInputBorder()),
              items: categories.map((row) => DropdownMenuItem<int?>(value: int.tryParse('${row['id']}'), child: Text('${row['name']}'))).toList(),
              onChanged: (value) => setState(() => _categoryId = value),
            ),
            const SizedBox(height: 8),
            TextField(controller: _name, decoration: const InputDecoration(labelText: 'Asset Name', border: OutlineInputBorder())),
            const SizedBox(height: 8),
            DropdownButtonFormField<int?>(
              value: _locationId,
              decoration: const InputDecoration(labelText: 'Location', border: OutlineInputBorder()),
              items: locations.map((row) => DropdownMenuItem<int?>(value: int.tryParse('${row['id']}'), child: Text('${row['name']}'))).toList(),
              onChanged: (value) => setState(() => _locationId = value),
            ),
            const SizedBox(height: 8),
            DropdownButtonFormField<String>(
              value: _tracking,
              decoration: const InputDecoration(labelText: 'Tracking Type', border: OutlineInputBorder()),
              items: const [
                DropdownMenuItem(value: 'individual', child: Text('Individually Tracked')),
                DropdownMenuItem(value: 'bulk', child: Text('Bulk Quantity')),
              ],
              onChanged: (value) => setState(() => _tracking = value ?? 'individual'),
            ),
            const SizedBox(height: 8),
            TextFormField(
              initialValue: '$_quantity',
              keyboardType: TextInputType.number,
              decoration: const InputDecoration(labelText: 'Quantity', border: OutlineInputBorder()),
              onChanged: (value) => _quantity = int.tryParse(value) ?? 1,
            ),
            const SizedBox(height: 8),
            TextField(controller: _brand, decoration: const InputDecoration(labelText: 'Brand', border: OutlineInputBorder())),
            const SizedBox(height: 8),
            TextField(controller: _model, decoration: const InputDecoration(labelText: 'Model', border: OutlineInputBorder())),
            if (_tracking == 'individual' && _quantity <= 1) ...[
              const SizedBox(height: 8),
              TextField(controller: _serial, decoration: const InputDecoration(labelText: 'Serial Number', border: OutlineInputBorder())),
            ],
            if (_tracking == 'individual' && _quantity > 1) ...[
              const SizedBox(height: 8),
              TextField(controller: _serials, maxLines: 3, decoration: const InputDecoration(labelText: 'Serial Numbers, one per line', border: OutlineInputBorder())),
            ],
            if (_source == 'manual') ...[
              const SizedBox(height: 8),
              TextField(controller: _amount, keyboardType: TextInputType.number, decoration: const InputDecoration(labelText: 'Total Purchase Amount', border: OutlineInputBorder())),
              const SizedBox(height: 8),
              TextField(controller: _supplier, decoration: const InputDecoration(labelText: 'Supplier', border: OutlineInputBorder())),
              const SizedBox(height: 8),
              TextField(controller: _invoiceRef, decoration: const InputDecoration(labelText: 'Invoice / Expense Claim Reference', border: OutlineInputBorder())),
            ],
            if (_tracking == 'bulk') ...[
              const SizedBox(height: 8),
              TextFormField(initialValue: '$_working', keyboardType: TextInputType.number, decoration: const InputDecoration(labelText: 'Working Quantity', border: OutlineInputBorder()), onChanged: (value) => _working = int.tryParse(value) ?? 0),
              const SizedBox(height: 8),
              TextFormField(initialValue: '$_nonWorking', keyboardType: TextInputType.number, decoration: const InputDecoration(labelText: 'Non-Working Quantity', border: OutlineInputBorder()), onChanged: (value) => _nonWorking = int.tryParse(value) ?? 0),
              const SizedBox(height: 8),
              TextFormField(initialValue: '$_underRepair', keyboardType: TextInputType.number, decoration: const InputDecoration(labelText: 'Under Repair Quantity', border: OutlineInputBorder()), onChanged: (value) => _underRepair = int.tryParse(value) ?? 0),
            ] else ...[
              const SizedBox(height: 8),
              DropdownButtonFormField<String>(
                value: _condition,
                decoration: const InputDecoration(labelText: 'Asset Condition', border: OutlineInputBorder()),
                items: const [
                  DropdownMenuItem(value: 'working', child: Text('Working')),
                  DropdownMenuItem(value: 'non_working', child: Text('Non-Working')),
                  DropdownMenuItem(value: 'under_repair', child: Text('Under Repair')),
                ],
                onChanged: (value) => setState(() => _condition = value ?? 'working'),
              ),
            ],
            const SizedBox(height: 8),
            DropdownButtonFormField<String>(
              value: _sop,
              decoration: const InputDecoration(labelText: 'SOP Reference', border: OutlineInputBorder()),
              items: const [
                DropdownMenuItem(value: '', child: Text('Select if applicable')),
                DropdownMenuItem(value: 'sf_4_2af', child: Text('SF 4.2AF – Training Centre Equipment')),
                DropdownMenuItem(value: 'sf_4_2ag', child: Text('SF 4.2AG – Residential Accommodation Equipment')),
              ],
              onChanged: (value) => setState(() => _sop = value ?? ''),
            ),
            const SizedBox(height: 8),
            TextField(controller: _remarks, decoration: const InputDecoration(labelText: 'Remarks', border: OutlineInputBorder())),
            const SizedBox(height: 8),
            OutlinedButton(
              onPressed: () async {
                final photo = await ImagePicker().pickImage(source: ImageSource.camera);
                if (photo != null) setState(() => _photo = photo);
              },
              child: Text(_photo == null ? 'Capture Asset Photo' : 'Photo selected'),
            ),
            OutlinedButton(
              onPressed: () async {
                final picked = await FilePicker.pickFiles(
                  type: FileType.custom,
                  allowedExtensions: const ['jpg', 'jpeg', 'png', 'pdf'],
                );
                if (picked.isEmpty) return;
                setState(() => _invoice = picked.first);
              },
              child: Text(_invoice == null ? 'Attach Invoice' : _invoice!.name),
            ),
            if (_message != null) Padding(padding: const EdgeInsets.only(top: 8), child: Text(_message!, style: const TextStyle(color: Color(0xFFA63E3E)))),
            const SizedBox(height: 12),
            FilledButton(onPressed: _saving ? null : _save, child: Text(_saving ? 'Saving...' : 'Save Asset')),
            if (_photo != null) Padding(padding: const EdgeInsets.only(top: 8), child: Image.file(File(_photo!.path), height: 120)),
          ],
        ),
      ),
    );
  }
}
