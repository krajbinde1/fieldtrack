import 'package:flutter/material.dart';

import '../../../core/api/api_client.dart';
import '../../../core/storage/session_store.dart';
import '../../../core/widgets/design/pg_scaffold.dart';
import '../../auth/providers/auth_controller.dart';

class AssetMastersScreen extends StatefulWidget {
  const AssetMastersScreen({super.key, required this.auth});

  final AuthController auth;

  @override
  State<AssetMastersScreen> createState() => _AssetMastersScreenState();
}

class _AssetMastersScreenState extends State<AssetMastersScreen> {
  final _category = TextEditingController();
  final _location = TextEditingController();
  final _jobRole = TextEditingController();
  final _qpCode = TextEditingController();
  final _equipmentName = TextEditingController();
  final _specification = TextEditingController();
  final _requiredQty = TextEditingController();
  final _unit = TextEditingController(text: 'Nos');
  Map<String, dynamic> _dashboard = const {};
  List<Map<String, dynamic>> _categories = const [];
  List<Map<String, dynamic>> _equipment = const [];
  String _locationType = 'classroom';
  int? _centerId;
  String? _message;

  @override
  void initState() {
    super.initState();
    _reload();
  }

  @override
  void dispose() {
    _category.dispose();
    _location.dispose();
    _jobRole.dispose();
    _qpCode.dispose();
    _equipmentName.dispose();
    _specification.dispose();
    _requiredQty.dispose();
    _unit.dispose();
    super.dispose();
  }

  Future<void> _reload() async {
    final dio = ApiClient(SessionStore(), onUnauthorized: widget.auth.sessionExpired).dio;
    final dashboard = await dio.get('/assets/dashboard');
    final categories = await dio.get('/assets/categories');
    final equipment = await dio.get('/assets/equipment-masters');
    final data = Map<String, dynamic>.from((dashboard.data as Map)['data'] as Map);
    final centres = (data['centres'] as List? ?? const []).whereType<Map>().toList();
    setState(() {
      _dashboard = data;
      _categories = ((categories.data as Map)['data'] as List? ?? const []).whereType<Map>().map((row) => Map<String, dynamic>.from(row)).toList();
      _equipment = ((equipment.data as Map)['data'] as List? ?? const []).whereType<Map>().map((row) => Map<String, dynamic>.from(row)).toList();
      if (_centerId == null && (centres.length == 1 || data['selected_center_id'] != null)) {
        _centerId = int.tryParse('${data['selected_center_id'] ?? centres.first['id']}');
      }
    });
  }

  @override
  Widget build(BuildContext context) {
    final centres = (_dashboard['centres'] as List? ?? const []).whereType<Map>().toList();
    final locations = (_dashboard['locations'] as List? ?? const []).whereType<Map>().where((row) => _centerId == null || '${row['center_id']}' == '$_centerId').toList();
    final types = Map<String, dynamic>.from(_dashboard['location_types'] as Map? ?? {});
    return PgPageScaffold(
      title: 'Asset Masters',
      showBack: true,
      body: SafeArea(
        child: ListView(
          padding: const EdgeInsets.fromLTRB(16, 12, 16, 24),
          children: [
            if (_dashboard['can_configure'] == true) ...[
              const Text('Asset Category Master', style: TextStyle(fontWeight: FontWeight.w700)),
              TextField(controller: _category, decoration: const InputDecoration(labelText: 'Category Name', border: OutlineInputBorder())),
              FilledButton(
                onPressed: () async {
                  try {
                    final dio = ApiClient(SessionStore(), onUnauthorized: widget.auth.sessionExpired).dio;
                    await dio.post('/assets/categories', data: {'name': _category.text.trim()});
                    _category.clear();
                    await _reload();
                  } catch (error) {
                    setState(() => _message = '$error');
                  }
                },
                child: const Text('Add Category'),
              ),
              ..._categories.map((row) => ListTile(
                    title: Text('${row['name']}'),
                    subtitle: Text(row['is_active'] == true || row['is_active'] == 1 ? 'Active' : 'Inactive'),
                    trailing: row['is_active'] == true || row['is_active'] == 1
                        ? TextButton(
                            onPressed: () async {
                              final dio = ApiClient(SessionStore(), onUnauthorized: widget.auth.sessionExpired).dio;
                              await dio.post('/assets/categories/${row['id']}', data: {'is_active': false});
                              await _reload();
                            },
                            child: const Text('Deactivate'),
                          )
                        : null,
                  )),
            ],
            if (_dashboard['can_manage_locations'] == true) ...[
              const SizedBox(height: 16),
              const Text('Centre Location Master', style: TextStyle(fontWeight: FontWeight.w700)),
              DropdownButtonFormField<int?>(
                value: _centerId,
                decoration: const InputDecoration(labelText: 'Centre', border: OutlineInputBorder()),
                items: centres.map((row) => DropdownMenuItem<int?>(value: int.tryParse('${row['id']}'), child: Text('${row['name']}'))).toList(),
                onChanged: (value) => setState(() => _centerId = value),
              ),
              const SizedBox(height: 8),
              DropdownButtonFormField<String>(
                value: _locationType,
                decoration: const InputDecoration(labelText: 'Location Type', border: OutlineInputBorder()),
                items: types.entries.map((entry) => DropdownMenuItem(value: entry.key, child: Text('${entry.value}'))).toList(),
                onChanged: (value) => setState(() => _locationType = value ?? 'classroom'),
              ),
              const SizedBox(height: 8),
              TextField(controller: _location, decoration: const InputDecoration(labelText: 'Location Name', border: OutlineInputBorder())),
              FilledButton(
                onPressed: () async {
                  try {
                    final dio = ApiClient(SessionStore(), onUnauthorized: widget.auth.sessionExpired).dio;
                    await dio.post('/assets/locations', data: {
                      'center_id': _centerId,
                      'location_type': _locationType,
                      'name': _location.text.trim(),
                    });
                    _location.clear();
                    await _reload();
                  } catch (error) {
                    setState(() => _message = '$error');
                  }
                },
                child: const Text('Save Location'),
              ),
              ...locations.map((row) => ListTile(title: Text('${row['name']}'), subtitle: Text('${row['location_type_label']}'))),
            ],
            if (_dashboard['can_configure'] == true) ...[
              const SizedBox(height: 16),
              const Text('Domain Lab Equipment Master', style: TextStyle(fontWeight: FontWeight.w700)),
              TextField(controller: _jobRole, decoration: const InputDecoration(labelText: 'Job Role / Trade', border: OutlineInputBorder())),
              const SizedBox(height: 8),
              TextField(controller: _qpCode, decoration: const InputDecoration(labelText: 'QP Code', border: OutlineInputBorder())),
              const SizedBox(height: 8),
              TextField(controller: _equipmentName, decoration: const InputDecoration(labelText: 'Equipment Name', border: OutlineInputBorder())),
              const SizedBox(height: 8),
              TextField(controller: _specification, decoration: const InputDecoration(labelText: 'Equipment Specification', border: OutlineInputBorder())),
              const SizedBox(height: 8),
              TextField(controller: _requiredQty, keyboardType: TextInputType.number, decoration: const InputDecoration(labelText: 'Required Quantity', border: OutlineInputBorder())),
              const SizedBox(height: 8),
              TextField(controller: _unit, decoration: const InputDecoration(labelText: 'Unit', border: OutlineInputBorder())),
              FilledButton(
                onPressed: () async {
                  try {
                    final dio = ApiClient(SessionStore(), onUnauthorized: widget.auth.sessionExpired).dio;
                    await dio.post('/assets/equipment-masters', data: {
                      'job_role': _jobRole.text.trim(),
                      'qp_code': _qpCode.text.trim(),
                      'equipment_name': _equipmentName.text.trim(),
                      'specification': _specification.text.trim(),
                      'required_quantity': int.tryParse(_requiredQty.text.trim()) ?? 0,
                      'unit': _unit.text.trim(),
                    });
                    _equipmentName.clear();
                    _requiredQty.clear();
                    await _reload();
                  } catch (error) {
                    setState(() => _message = '$error');
                  }
                },
                child: const Text('Add Equipment'),
              ),
              ..._equipment.map((row) => ListTile(
                    title: Text('${row['equipment_name']}'),
                    subtitle: Text('${row['job_role']} · Required ${row['required_quantity']} ${row['unit'] ?? ''}'),
                    trailing: row['is_active'] == true || row['is_active'] == 1
                        ? TextButton(
                            onPressed: () async {
                              final dio = ApiClient(SessionStore(), onUnauthorized: widget.auth.sessionExpired).dio;
                              await dio.post('/assets/equipment-masters/${row['id']}', data: {'is_active': false});
                              await _reload();
                            },
                            child: const Text('Deactivate'),
                          )
                        : const Text('Inactive'),
                  )),
            ],
            if (_message != null) Text(_message!, style: const TextStyle(color: Color(0xFFA63E3E))),
          ],
        ),
      ),
    );
  }
}
