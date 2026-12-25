import 'dart:io';

import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:image_picker/image_picker.dart';

import '../../../core/api/api_client.dart';
import '../../../core/storage/session_store.dart';
import '../../../core/widgets/design/pg_scaffold.dart';
import '../../auth/providers/auth_controller.dart';

class AssetFormScreen extends StatefulWidget {
  const AssetFormScreen({super.key, required this.auth, this.initialKind});

  final AuthController auth;
  final String? initialKind;

  @override
  State<AssetFormScreen> createState() => _AssetFormScreenState();
}

class _AssetFormScreenState extends State<AssetFormScreen> {
  final _name = TextEditingController();
  final _brand = TextEditingController();
  final _model = TextEditingController();
  final _serial = TextEditingController();
  final _serials = TextEditingController();
  final _remarks = TextEditingController();
  Map<String, dynamic> _dashboard = const {};
  List<Map<String, dynamic>> _jobRoles = const [];
  List<Map<String, dynamic>> _equipment = const [];
  String _kind = '';
  String _tracking = 'individual';
  String _condition = 'working';
  String _jobRole = '';
  int? _centerId;
  int? _categoryId;
  int? _locationId;
  int? _equipmentId;
  int _quantity = 1;
  int _required = 0;
  int _actual = 0;
  int _working = 1;
  int _nonWorking = 0;
  int _underRepair = 0;
  String? _message;
  bool _saving = false;
  XFile? _photo;

  @override
  void initState() {
    super.initState();
    _kind = widget.initialKind ?? '';
    _load();
  }

  @override
  void dispose() {
    for (final controller in [_name, _brand, _model, _serial, _serials, _remarks]) {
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
    if (_centerId != null) {
      await _loadJobRoles();
    }
  }

  Future<void> _loadJobRoles() async {
    if (_centerId == null) return;
    final dio = ApiClient(SessionStore(), onUnauthorized: widget.auth.sessionExpired).dio;
    final response = await dio.get('/assets/job-roles', queryParameters: {'center_id': _centerId});
    setState(() {
      _jobRoles = ((response.data as Map)['data'] as List? ?? const []).whereType<Map>().map((row) => Map<String, dynamic>.from(row)).toList();
    });
  }

  Future<void> _loadEquipment() async {
    if (_centerId == null || _jobRole.isEmpty) return;
    final dio = ApiClient(SessionStore(), onUnauthorized: widget.auth.sessionExpired).dio;
    final response = await dio.get('/assets/domain-lab/approved', queryParameters: {
      'center_id': _centerId,
      'job_role': _jobRole,
    });
    setState(() {
      _equipment = ((response.data as Map)['data'] as List? ?? const []).whereType<Map>().map((row) => Map<String, dynamic>.from(row)).toList();
    });
  }

  Future<void> _save() async {
    setState(() {
      _saving = true;
      _message = null;
    });
    try {
      final dio = ApiClient(SessionStore(), onUnauthorized: widget.auth.sessionExpired).dio;
      if (_kind == 'domain_lab') {
        final form = FormData.fromMap({
          'center_id': _centerId,
          'job_role': _jobRole,
          'domain_lab_equipment_id': _equipmentId,
          if (_locationId != null) 'asset_location_id': _locationId,
          'quantity': _actual,
          'working_quantity': _working,
          'non_working_quantity': _nonWorking,
          'under_repair_quantity': _underRepair,
          'remarks': _remarks.text.trim(),
          if (_photo != null) 'photo': await MultipartFile.fromFile(_photo!.path, filename: _photo!.name),
        });
        await dio.post('/assets/domain-lab', data: form);
      } else {
        final form = FormData.fromMap({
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
          'condition': _condition,
          'working_quantity': _working,
          'non_working_quantity': _nonWorking,
          'under_repair_quantity': _underRepair,
          'remarks': _remarks.text.trim(),
          if (_photo != null) 'photo': await MultipartFile.fromFile(_photo!.path, filename: _photo!.name),
        });
        await dio.post('/assets', data: form);
      }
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
    final hideCentre = _dashboard['hide_center_dropdown'] == true || centres.length == 1;
    final categories = (_dashboard['categories'] as List? ?? const []).whereType<Map>().where((row) => '${row['code']}' != 'LAB').toList();
    final locations = (_dashboard['locations'] as List? ?? const []).whereType<Map>().where((row) => _centerId == null || '${row['center_id']}' == '$_centerId').toList();
    return PgPageScaffold(
      title: 'Add Asset',
      showBack: true,
      body: SafeArea(
        child: ListView(
          padding: const EdgeInsets.fromLTRB(16, 12, 16, 24),
          children: [
            if (_kind.isEmpty) ...[
              FilledButton(onPressed: () => setState(() => _kind = 'general'), child: const Text('General Asset')),
              const SizedBox(height: 8),
              FilledButton(onPressed: () => setState(() => _kind = 'domain_lab'), child: const Text('Domain Lab Equipment')),
            ] else ...[
              if (!hideCentre)
                DropdownButtonFormField<int?>(
                  value: _centerId,
                  decoration: const InputDecoration(labelText: 'Centre', border: OutlineInputBorder()),
                  items: centres.map((row) => DropdownMenuItem<int?>(value: int.tryParse('${row['id']}'), child: Text('${row['name']}'))).toList(),
                  onChanged: (value) async {
                    setState(() {
                      _centerId = value;
                      _locationId = null;
                      _jobRole = '';
                      _equipmentId = null;
                    });
                    await _loadJobRoles();
                  },
                ),
              if (_kind == 'general') ...[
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
                    DropdownMenuItem(value: 'individual', child: Text('Individual')),
                    DropdownMenuItem(value: 'bulk', child: Text('Bulk')),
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
                    decoration: const InputDecoration(labelText: 'Condition', border: OutlineInputBorder()),
                    items: const [
                      DropdownMenuItem(value: 'working', child: Text('Working')),
                      DropdownMenuItem(value: 'non_working', child: Text('Non-Working')),
                      DropdownMenuItem(value: 'under_repair', child: Text('Under Repair')),
                    ],
                    onChanged: (value) => setState(() => _condition = value ?? 'working'),
                  ),
                ],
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
              ] else ...[
                const SizedBox(height: 8),
                DropdownButtonFormField<String>(
                  value: _jobRole.isEmpty ? null : _jobRole,
                  decoration: const InputDecoration(labelText: 'Job Role', border: OutlineInputBorder()),
                  items: _jobRoles.map((row) => DropdownMenuItem<String>(value: '${row['job_role']}', child: Text('${row['job_role']}'))).toList(),
                  onChanged: (value) async {
                    setState(() {
                      _jobRole = value ?? '';
                      _equipmentId = null;
                    });
                    await _loadEquipment();
                  },
                ),
                const SizedBox(height: 8),
                DropdownButtonFormField<int?>(
                  value: _equipmentId,
                  decoration: const InputDecoration(labelText: 'Equipment', border: OutlineInputBorder()),
                  items: _equipment
                      .where((row) => row['already_registered'] != true)
                      .map((row) => DropdownMenuItem<int?>(value: int.tryParse('${row['id']}'), child: Text('${row['equipment_name']}')))
                      .toList(),
                  onChanged: (value) {
                    final row = _equipment.cast<Map<String, dynamic>?>().firstWhere((item) => '${item?['id']}' == '$value', orElse: () => null);
                    setState(() {
                      _equipmentId = value;
                      _required = int.tryParse('${row?['required_quantity'] ?? 0}') ?? 0;
                    });
                  },
                ),
                const SizedBox(height: 8),
                Text('Required Quantity: $_required'),
                const SizedBox(height: 8),
                TextFormField(initialValue: '$_actual', keyboardType: TextInputType.number, decoration: const InputDecoration(labelText: 'Actual Available Quantity', border: OutlineInputBorder()), onChanged: (value) => _actual = int.tryParse(value) ?? 0),
                const SizedBox(height: 8),
                TextFormField(initialValue: '$_working', keyboardType: TextInputType.number, decoration: const InputDecoration(labelText: 'Working Quantity', border: OutlineInputBorder()), onChanged: (value) => _working = int.tryParse(value) ?? 0),
                const SizedBox(height: 8),
                TextFormField(initialValue: '$_nonWorking', keyboardType: TextInputType.number, decoration: const InputDecoration(labelText: 'Non-Working Quantity', border: OutlineInputBorder()), onChanged: (value) => _nonWorking = int.tryParse(value) ?? 0),
                const SizedBox(height: 8),
                TextFormField(initialValue: '$_underRepair', keyboardType: TextInputType.number, decoration: const InputDecoration(labelText: 'Under Repair Quantity', border: OutlineInputBorder()), onChanged: (value) => _underRepair = int.tryParse(value) ?? 0),
                const SizedBox(height: 8),
                DropdownButtonFormField<int?>(
                  value: _locationId,
                  decoration: const InputDecoration(labelText: 'Lab Location', border: OutlineInputBorder()),
                  items: locations.map((row) => DropdownMenuItem<int?>(value: int.tryParse('${row['id']}'), child: Text('${row['name']}'))).toList(),
                  onChanged: (value) => setState(() => _locationId = value),
                ),
              ],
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
              if (_message != null) Padding(padding: const EdgeInsets.only(top: 8), child: Text(_message!, style: const TextStyle(color: Color(0xFFA63E3E)))),
              const SizedBox(height: 12),
              FilledButton(onPressed: _saving ? null : _save, child: Text(_saving ? 'Saving...' : 'Save Asset')),
              if (_photo != null) Padding(padding: const EdgeInsets.only(top: 8), child: Image.file(File(_photo!.path), height: 120)),
            ],
          ],
        ),
      ),
    );
  }
}
