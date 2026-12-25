import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:image_picker/image_picker.dart';

import '../../../core/api/api_client.dart';
import '../../../core/storage/session_store.dart';
import '../../../core/widgets/design/pg_scaffold.dart';
import '../../auth/providers/auth_controller.dart';
import '../../inspection/inspection_theme.dart';

class AssetVerificationScreen extends StatefulWidget {
  const AssetVerificationScreen({super.key, required this.auth});

  final AuthController auth;

  @override
  State<AssetVerificationScreen> createState() => _AssetVerificationScreenState();
}

class _AssetVerificationScreenState extends State<AssetVerificationScreen> {
  Map<String, dynamic> _dashboard = const {};
  List<Map<String, dynamic>> _assets = const [];
  List<Map<String, dynamic>> _records = const [];
  int? _assetId;
  int _physical = 0;
  int _working = 0;
  int _nonWorking = 0;
  int _underRepair = 0;
  final _remarks = TextEditingController();
  XFile? _photo;
  String? _message;
  bool _loading = true;

  @override
  void initState() {
    super.initState();
    _reload();
  }

  @override
  void dispose() {
    _remarks.dispose();
    super.dispose();
  }

  Future<void> _reload() async {
    setState(() => _loading = true);
    try {
      final dio = ApiClient(SessionStore(), onUnauthorized: widget.auth.sessionExpired).dio;
      final dashboard = await dio.get('/assets/dashboard');
      final assets = await dio.get('/assets');
      final records = await dio.get('/assets/verifications');
      setState(() {
        _dashboard = Map<String, dynamic>.from((dashboard.data as Map)['data'] as Map);
        _assets = ((assets.data as Map)['data'] as List? ?? const []).whereType<Map>().map((row) => Map<String, dynamic>.from(row)).toList();
        _records = ((records.data as Map)['data'] as List? ?? const []).whereType<Map>().map((row) => Map<String, dynamic>.from(row)).toList();
        _loading = false;
      });
    } catch (error) {
      setState(() {
        _message = '$error';
        _loading = false;
      });
    }
  }

  Future<void> _save() async {
    try {
      final dio = ApiClient(SessionStore(), onUnauthorized: widget.auth.sessionExpired).dio;
      final form = FormData.fromMap({
        'asset_id': _assetId,
        'physical_quantity': _physical,
        'working_quantity': _working,
        'non_working_quantity': _nonWorking,
        'under_repair_quantity': _underRepair,
        'remarks': _remarks.text.trim(),
        if (_photo != null) 'photo': await MultipartFile.fromFile(_photo!.path, filename: _photo!.name),
      });
      await dio.post('/assets/verifications', data: form);
      _remarks.clear();
      setState(() => _photo = null);
      await _reload();
    } catch (error) {
      setState(() => _message = '$error');
    }
  }

  @override
  Widget build(BuildContext context) {
    return PgPageScaffold(
      title: 'Stock Verification',
      showBack: true,
      body: SafeArea(
        child: _loading
            ? const Center(child: CircularProgressIndicator())
            : ListView(
                padding: const EdgeInsets.fromLTRB(16, 12, 16, 24),
                children: [
                  if (_dashboard['can_verify'] == true) ...[
                    DropdownButtonFormField<int?>(
                      value: _assetId,
                      decoration: const InputDecoration(labelText: 'Asset', border: OutlineInputBorder()),
                      items: _assets.map((row) => DropdownMenuItem<int?>(value: int.tryParse('${row['id']}'), child: Text('${row['name']} · ${row['unique_asset_id']}'))).toList(),
                      onChanged: (value) => setState(() => _assetId = value),
                    ),
                    const SizedBox(height: 8),
                    TextFormField(initialValue: '$_physical', keyboardType: TextInputType.number, decoration: const InputDecoration(labelText: 'Actual Quantity', border: OutlineInputBorder()), onChanged: (value) => _physical = int.tryParse(value) ?? 0),
                    const SizedBox(height: 8),
                    TextFormField(initialValue: '$_working', keyboardType: TextInputType.number, decoration: const InputDecoration(labelText: 'Working Quantity', border: OutlineInputBorder()), onChanged: (value) => _working = int.tryParse(value) ?? 0),
                    const SizedBox(height: 8),
                    TextFormField(initialValue: '$_nonWorking', keyboardType: TextInputType.number, decoration: const InputDecoration(labelText: 'Non-Working Quantity', border: OutlineInputBorder()), onChanged: (value) => _nonWorking = int.tryParse(value) ?? 0),
                    const SizedBox(height: 8),
                    TextFormField(initialValue: '$_underRepair', keyboardType: TextInputType.number, decoration: const InputDecoration(labelText: 'Under Repair Quantity', border: OutlineInputBorder()), onChanged: (value) => _underRepair = int.tryParse(value) ?? 0),
                    const SizedBox(height: 8),
                    TextField(controller: _remarks, decoration: const InputDecoration(labelText: 'Remarks', border: OutlineInputBorder())),
                    const SizedBox(height: 8),
                    OutlinedButton(
                      onPressed: () async {
                        final photo = await ImagePicker().pickImage(source: ImageSource.camera);
                        if (photo != null) setState(() => _photo = photo);
                      },
                      child: Text(_photo == null ? 'Capture Photo Evidence' : 'Photo selected'),
                    ),
                    FilledButton(onPressed: _save, child: const Text('Record Verification')),
                  ],
                  if (_message != null) Padding(padding: const EdgeInsets.only(top: 8), child: Text(_message!, style: const TextStyle(color: Color(0xFFA63E3E)))),
                  const SizedBox(height: 12),
                  ..._records.map((row) => Card(
                        child: ListTile(
                          title: Text('${(row['asset'] as Map?)?['name'] ?? 'Asset'}', style: const TextStyle(fontWeight: FontWeight.w700)),
                          subtitle: Text(
                            'Physical ${row['physical_quantity']} · Working ${row['working_quantity']} · ${row['verified_at'] ?? row['verified_on'] ?? ''} · ${row['remarks'] ?? ''}',
                            style: const TextStyle(height: 1.35, color: InspectionTheme.slate),
                          ),
                        ),
                      )),
                ],
              ),
      ),
    );
  }
}
