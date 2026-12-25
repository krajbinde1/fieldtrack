import 'package:flutter/material.dart';

import '../../../core/api/api_client.dart';
import '../../../core/storage/session_store.dart';
import '../../../core/widgets/design/pg_scaffold.dart';
import '../../auth/providers/auth_controller.dart';
import '../../inspection/inspection_theme.dart';

class AssetReportsScreen extends StatefulWidget {
  const AssetReportsScreen({super.key, required this.auth});

  final AuthController auth;

  @override
  State<AssetReportsScreen> createState() => _AssetReportsScreenState();
}

class _AssetReportsScreenState extends State<AssetReportsScreen> {
  String _report = 'register';
  List<Map<String, dynamic>> _rows = const [];
  String? _error;
  bool _loading = true;

  static const _reports = {
    'register': 'General Asset Register',
    'domain_lab': 'Domain Lab Equipment Report',
    'shortage': 'Equipment Shortage Report',
    'non_working': 'Non-Working Equipment Report',
    'repair': 'Repair & Maintenance Report',
    'verification': 'Stock Verification Report',
  };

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
      late final List<Map<String, dynamic>> rows;
      if (_report == 'register') {
        final response = await dio.get('/assets');
        rows = ((response.data as Map)['data'] as List? ?? const []).whereType<Map>().map((row) => Map<String, dynamic>.from(row)).toList();
      } else if (_report == 'repair') {
        final response = await dio.get('/assets/repairs');
        rows = ((response.data as Map)['data'] as List? ?? const []).whereType<Map>().map((row) => Map<String, dynamic>.from(row)).toList();
      } else if (_report == 'verification') {
        final response = await dio.get('/assets/verifications');
        rows = ((response.data as Map)['data'] as List? ?? const []).whereType<Map>().map((row) => Map<String, dynamic>.from(row)).toList();
      } else {
        final response = await dio.get('/assets/domain-lab');
        rows = ((response.data as Map)['data'] as List? ?? const [])
            .whereType<Map>()
            .map((row) => Map<String, dynamic>.from(row))
            .where((row) {
              if (_report == 'shortage') {
                return (int.tryParse('${row['physical_shortage']}') ?? 0) > 0 || (int.tryParse('${row['working_shortage']}') ?? 0) > 0;
              }
              if (_report == 'non_working') {
                return (int.tryParse('${row['non_working_quantity']}') ?? 0) > 0;
              }
              return true;
            })
            .toList();
      }
      setState(() {
        _rows = rows;
        _loading = false;
      });
    } catch (error) {
      setState(() {
        _error = '$error';
        _loading = false;
      });
    }
  }

  String _line(Map<String, dynamic> row) {
    if (_report == 'register') {
      return '${row['name']} · ${row['unique_asset_id']} · ${row['centre'] ?? ''} · Qty ${row['quantity']} · ${row['condition']}';
    }
    if (_report == 'repair') {
      return '${(row['asset'] as Map?)?['name'] ?? row['asset_id']} · ${row['problem'] ?? ''} · ${row['status'] ?? ''}';
    }
    if (_report == 'verification') {
      return '${(row['asset'] as Map?)?['name'] ?? row['asset_id']} · Physical ${row['physical_quantity']} · ${row['discrepancy_status'] ?? ''}';
    }
    return '${row['equipment_name']} · ${row['job_role']} · Required ${row['required_quantity']} · Actual ${row['actual_quantity']} · Working ${row['working_quantity']} · ${row['status']}';
  }

  @override
  Widget build(BuildContext context) {
    return PgPageScaffold(
      title: 'Asset Reports',
      showBack: true,
      body: SafeArea(
        child: ListView(
          padding: const EdgeInsets.fromLTRB(16, 12, 16, 24),
          children: [
            DropdownButtonFormField<String>(
              value: _report,
              decoration: const InputDecoration(labelText: 'Report', border: OutlineInputBorder()),
              items: _reports.entries.map((entry) => DropdownMenuItem(value: entry.key, child: Text(entry.value))).toList(),
              onChanged: (value) {
                setState(() => _report = value ?? 'register');
                _reload();
              },
            ),
            const SizedBox(height: 12),
            if (_loading) const Center(child: CircularProgressIndicator()),
            if (_error != null) Text(_error!, style: const TextStyle(color: Color(0xFFA63E3E))),
            if (!_loading && _rows.isEmpty) const Text('No records are available for this report.'),
            ..._rows.map((row) => Card(
                  child: ListTile(
                    title: Text(_line(row), style: const TextStyle(height: 1.35, color: InspectionTheme.navy)),
                  ),
                )),
          ],
        ),
      ),
    );
  }
}
