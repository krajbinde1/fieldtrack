import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';

import '../../../core/api/api_client.dart';
import '../../../core/storage/session_store.dart';
import '../../../core/widgets/design/pg_scaffold.dart';
import '../../auth/providers/auth_controller.dart';
import '../../inspection/inspection_theme.dart';

class AssetDomainLabScreen extends StatefulWidget {
  const AssetDomainLabScreen({super.key, required this.auth});

  final AuthController auth;

  @override
  State<AssetDomainLabScreen> createState() => _AssetDomainLabScreenState();
}

class _AssetDomainLabScreenState extends State<AssetDomainLabScreen> {
  Map<String, dynamic> _dashboard = const {};
  List<Map<String, dynamic>> _rows = const [];
  List<Map<String, dynamic>> _jobRoles = const [];
  int? _centerId;
  String _jobRole = '';
  String? _error;
  bool _loading = true;

  @override
  void initState() {
    super.initState();
    _reload();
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
      _centerId ??= int.tryParse('${data['selected_center_id'] ?? (centres.length == 1 ? centres.first['id'] : '')}');
      if (_centerId != null) {
        final roles = await dio.get('/assets/job-roles', queryParameters: {'center_id': _centerId});
        _jobRoles = ((roles.data as Map)['data'] as List? ?? const []).whereType<Map>().map((row) => Map<String, dynamic>.from(row)).toList();
      }
      final response = await dio.get('/assets/domain-lab', queryParameters: {
        if (_centerId != null) 'center_id': _centerId,
        if (_jobRole.isNotEmpty) 'job_role': _jobRole,
      });
      setState(() {
        _dashboard = data;
        _rows = ((response.data as Map)['data'] as List? ?? const []).whereType<Map>().map((row) => Map<String, dynamic>.from(row)).toList();
        _loading = false;
      });
    } catch (error) {
      setState(() {
        _error = '$error';
        _loading = false;
      });
    }
  }

  Future<void> _update(Map<String, dynamic> row) async {
    final actual = TextEditingController(text: '${row['actual_quantity'] ?? 0}');
    final working = TextEditingController(text: '${row['working_quantity'] ?? 0}');
    final nonWorking = TextEditingController(text: '${row['non_working_quantity'] ?? 0}');
    final underRepair = TextEditingController(text: '${row['under_repair_quantity'] ?? 0}');
    final saved = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: Text('${row['equipment_name']}'),
        content: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            TextField(controller: actual, keyboardType: TextInputType.number, decoration: const InputDecoration(labelText: 'Actual Available Quantity')),
            TextField(controller: working, keyboardType: TextInputType.number, decoration: const InputDecoration(labelText: 'Working Quantity')),
            TextField(controller: nonWorking, keyboardType: TextInputType.number, decoration: const InputDecoration(labelText: 'Non-Working Quantity')),
            TextField(controller: underRepair, keyboardType: TextInputType.number, decoration: const InputDecoration(labelText: 'Under Repair Quantity')),
          ],
        ),
        actions: [
          TextButton(onPressed: () => Navigator.pop(context, false), child: const Text('Cancel')),
          FilledButton(onPressed: () => Navigator.pop(context, true), child: const Text('Update Quantity and Condition')),
        ],
      ),
    );
    if (saved != true) return;
    final dio = ApiClient(SessionStore(), onUnauthorized: widget.auth.sessionExpired).dio;
    await dio.post('/assets/domain-lab/${row['id']}', data: {
      'quantity': int.tryParse(actual.text) ?? 0,
      'working_quantity': int.tryParse(working.text) ?? 0,
      'non_working_quantity': int.tryParse(nonWorking.text) ?? 0,
      'under_repair_quantity': int.tryParse(underRepair.text) ?? 0,
    });
    await _reload();
  }

  @override
  Widget build(BuildContext context) {
    final centres = (_dashboard['centres'] as List? ?? const []).whereType<Map>().toList();
    final hideCentre = _dashboard['hide_center_dropdown'] == true || centres.length == 1;
    return PgPageScaffold(
      title: 'Domain Lab Equipment',
      showBack: true,
      body: SafeArea(
        child: _loading
            ? const Center(child: CircularProgressIndicator())
            : _error != null
                ? Center(child: Text(_error!))
                : ListView(
                    padding: const EdgeInsets.fromLTRB(16, 12, 16, 24),
                    children: [
                      if (_dashboard['can_register'] == true)
                        FilledButton(
                          onPressed: () async {
                            await context.push('/assets/register/create?kind=domain_lab');
                            await _reload();
                          },
                          child: const Text('+ Add Asset'),
                        ),
                      if (!hideCentre) ...[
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
                              _jobRole = '';
                            });
                            _reload();
                          },
                        ),
                      ],
                      const SizedBox(height: 8),
                      DropdownButtonFormField<String>(
                        value: _jobRole,
                        decoration: const InputDecoration(labelText: 'Job Role', border: OutlineInputBorder()),
                        items: [
                          const DropdownMenuItem(value: '', child: Text('All Job Roles')),
                          ..._jobRoles.map((row) => DropdownMenuItem(value: '${row['job_role']}', child: Text('${row['job_role']}'))),
                        ],
                        onChanged: (value) {
                          setState(() => _jobRole = value ?? '');
                          _reload();
                        },
                      ),
                      const SizedBox(height: 12),
                      if (_rows.isEmpty) const Text('No Domain Lab Equipment is registered for the selected centre.'),
                      ..._rows.map((row) => Card(
                            child: Padding(
                              padding: const EdgeInsets.all(12),
                              child: Column(
                                crossAxisAlignment: CrossAxisAlignment.start,
                                children: [
                                  Text('${row['equipment_name']}', style: const TextStyle(fontWeight: FontWeight.w700, color: InspectionTheme.navy)),
                                  Text('${row['centre'] ?? ''} · ${row['job_role'] ?? ''} · ${row['status'] ?? ''}', style: const TextStyle(color: InspectionTheme.slate, height: 1.35)),
                                  Text('Required ${row['required_quantity']} · Actual ${row['actual_quantity']} · Working ${row['working_quantity']}'),
                                  Text('Non-Working ${row['non_working_quantity']} · Under Repair ${row['under_repair_quantity']}'),
                                  Text('Physical Shortage ${row['physical_shortage']} · Working Shortage ${row['working_shortage']}'),
                                  Text('Last Verified: ${row['last_verified_at'] ?? '—'}'),
                                  if (_dashboard['can_update_physical'] == true)
                                    TextButton(onPressed: () => _update(row), child: const Text('Update Quantity and Condition')),
                                ],
                              ),
                            ),
                          )),
                    ],
                  ),
      ),
    );
  }
}
