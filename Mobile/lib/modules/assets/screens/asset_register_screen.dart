import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';

import '../../../core/api/api_client.dart';
import '../../../core/storage/session_store.dart';
import '../../../core/widgets/design/pg_scaffold.dart';
import '../../auth/providers/auth_controller.dart';
import '../../inspection/inspection_theme.dart';

class AssetRegisterScreen extends StatefulWidget {
  const AssetRegisterScreen({super.key, required this.auth});

  final AuthController auth;

  @override
  State<AssetRegisterScreen> createState() => _AssetRegisterScreenState();
}

class _AssetRegisterScreenState extends State<AssetRegisterScreen> {
  final _search = TextEditingController();
  Map<String, dynamic> _dashboard = const {};
  List<Map<String, dynamic>> _assets = const [];
  String? _error;
  bool _loading = true;
  int? _centerId;
  int? _categoryId;
  int? _locationId;
  String _condition = '';

  @override
  void initState() {
    super.initState();
    _reload();
  }

  @override
  void dispose() {
    _search.dispose();
    super.dispose();
  }

  Future<void> _reload() async {
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final dio = ApiClient(SessionStore(), onUnauthorized: widget.auth.sessionExpired).dio;
      final dashboard = await dio.get('/assets/dashboard');
      final data = Map<String, dynamic>.from((dashboard.data as Map)['data'] as Map);
      final centres = (data['centres'] as List? ?? const []).whereType<Map>().toList();
      if (_centerId == null && (centres.length == 1 || data['selected_center_id'] != null)) {
        _centerId = int.tryParse('${data['selected_center_id'] ?? centres.first['id']}');
      }
      final response = await dio.get('/assets', queryParameters: {
        if (_search.text.trim().isNotEmpty) 'search': _search.text.trim(),
        if (_centerId != null) 'center_id': _centerId,
        if (_categoryId != null) 'asset_category_id': _categoryId,
        if (_locationId != null) 'asset_location_id': _locationId,
        if (_condition.isNotEmpty) 'condition': _condition,
      });
      final rows = ((response.data as Map)['data'] as List? ?? const [])
          .whereType<Map>()
          .map((row) => Map<String, dynamic>.from(row))
          .toList();
      if (!mounted) return;
      setState(() {
        _dashboard = data;
        _assets = rows;
        _loading = false;
      });
    } catch (error) {
      if (!mounted) return;
      setState(() {
        _error = 'Unable to load the asset register.\n$error';
        _loading = false;
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    final centres = (_dashboard['centres'] as List? ?? const []).whereType<Map>().toList();
    final categories = (_dashboard['categories'] as List? ?? const []).whereType<Map>().toList();
    final locations = (_dashboard['locations'] as List? ?? const [])
        .whereType<Map>()
        .where((row) => _centerId == null || '${row['center_id']}' == '$_centerId')
        .toList();
    final canManage = _dashboard['can_manage'] == true;
    return PgPageScaffold(
      title: 'Asset Register',
      showBack: true,
      body: SafeArea(
        child: _loading
            ? const Center(child: CircularProgressIndicator())
            : _error != null
                ? Center(child: Text(_error!))
                : ListView(
                    padding: const EdgeInsets.fromLTRB(16, 12, 16, 24),
                    children: [
                      if (canManage)
                        FilledButton(onPressed: () async {
                          await context.push('/assets/register/create');
                          await _reload();
                        }, child: const Text('Add Asset')),
                      const SizedBox(height: 8),
                      OutlinedButton(onPressed: () => context.push('/assets/scan'), child: const Text('Scan or Search Asset')),
                      const SizedBox(height: 12),
                      TextField(
                        controller: _search,
                        decoration: const InputDecoration(labelText: 'Search Asset ID, name or location', border: OutlineInputBorder()),
                        onSubmitted: (_) => _reload(),
                      ),
                      const SizedBox(height: 8),
                      DropdownButtonFormField<int?>(
                        value: _centerId,
                        decoration: const InputDecoration(labelText: 'Centre', border: OutlineInputBorder()),
                        items: [
                          const DropdownMenuItem<int?>(value: null, child: Text('All assigned centres')),
                          ...centres.map((row) => DropdownMenuItem<int?>(value: int.tryParse('${row['id']}'), child: Text('${row['name']}'))),
                        ],
                        onChanged: (value) {
                          setState(() {
                            _centerId = value;
                            _locationId = null;
                          });
                          _reload();
                        },
                      ),
                      const SizedBox(height: 8),
                      DropdownButtonFormField<int?>(
                        value: _categoryId,
                        decoration: const InputDecoration(labelText: 'Category', border: OutlineInputBorder()),
                        items: [
                          const DropdownMenuItem<int?>(value: null, child: Text('All categories')),
                          ...categories.map((row) => DropdownMenuItem<int?>(value: int.tryParse('${row['id']}'), child: Text('${row['name']}'))),
                        ],
                        onChanged: (value) {
                          setState(() => _categoryId = value);
                          _reload();
                        },
                      ),
                      const SizedBox(height: 8),
                      DropdownButtonFormField<int?>(
                        value: _locationId,
                        decoration: const InputDecoration(labelText: 'Location', border: OutlineInputBorder()),
                        items: [
                          const DropdownMenuItem<int?>(value: null, child: Text('All locations')),
                          ...locations.map((row) => DropdownMenuItem<int?>(value: int.tryParse('${row['id']}'), child: Text('${row['name']}'))),
                        ],
                        onChanged: (value) {
                          setState(() => _locationId = value);
                          _reload();
                        },
                      ),
                      const SizedBox(height: 8),
                      DropdownButtonFormField<String>(
                        value: _condition,
                        decoration: const InputDecoration(labelText: 'Condition', border: OutlineInputBorder()),
                        items: const [
                          DropdownMenuItem(value: '', child: Text('All conditions')),
                          DropdownMenuItem(value: 'working', child: Text('Working')),
                          DropdownMenuItem(value: 'non_working', child: Text('Non-Working')),
                          DropdownMenuItem(value: 'under_repair', child: Text('Under Repair')),
                        ],
                        onChanged: (value) {
                          setState(() => _condition = value ?? '');
                          _reload();
                        },
                      ),
                      const SizedBox(height: 12),
                      if (_dashboard['can_configure'] == true || _dashboard['can_manage_locations'] == true)
                        OutlinedButton(onPressed: () => context.push('/assets/masters'), child: const Text('Category and Location Master')),
                      const SizedBox(height: 12),
                      if (_assets.isEmpty) const Text('No authorised assets are available.'),
                      ..._assets.map((asset) => Card(
                            child: ListTile(
                              title: Text('${asset['name']} · ${asset['unique_asset_id']}', style: const TextStyle(height: 1.35, fontWeight: FontWeight.w700)),
                              subtitle: Text(
                                '${asset['category'] ?? '—'} · Qty ${asset['quantity']} · ${asset['centre'] ?? ''} · ${asset['location'] ?? '—'} · ${asset['condition']}'
                                '${asset['purchase_amount'] != null ? ' · ₹${asset['purchase_amount']}' : ''}',
                                style: const TextStyle(height: 1.35, color: InspectionTheme.slate),
                              ),
                              trailing: const Icon(Icons.qr_code_2),
                              onTap: () => context.push('/assets/scan?token=${asset['unique_asset_id']}'),
                            ),
                          )),
                    ],
                  ),
      ),
    );
  }
}
