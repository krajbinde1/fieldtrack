import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';

import '../../../core/api/api_client.dart';
import '../../../core/storage/session_store.dart';
import '../../../core/widgets/design/pg_scaffold.dart';
import '../../auth/providers/auth_controller.dart';
import '../../inspection/inspection_theme.dart';

class AssetRecordsScreen extends StatefulWidget {
  const AssetRecordsScreen({
    super.key,
    required this.auth,
    required this.title,
    required this.endpoint,
    required this.note,
  });

  final AuthController auth;
  final String title;
  final String endpoint;
  final String note;

  @override
  State<AssetRecordsScreen> createState() => _AssetRecordsScreenState();
}

class _AssetRecordsScreenState extends State<AssetRecordsScreen> {
  late Future<List<Map<String, dynamic>>> _future;

  @override
  void initState() {
    super.initState();
    _future = _load();
  }

  Future<List<Map<String, dynamic>>> _load() async {
    final dio = ApiClient(SessionStore(), onUnauthorized: widget.auth.sessionExpired).dio;
    final response = await dio.get(widget.endpoint);
    final data = (response.data as Map)['data'];
    if (data is List) {
      return data.map((item) => Map<String, dynamic>.from(item as Map)).toList();
    }
    if (data is Map && data['assets'] is List) {
      return (data['assets'] as List).map((item) => Map<String, dynamic>.from(item as Map)).toList();
    }
    return const [];
  }

  String _titleFor(Map<String, dynamic> row) {
    final asset = row['asset'];
    if (asset is Map) {
      return '${asset['name'] ?? ''} · ${asset['unique_asset_id'] ?? ''}';
    }
    return '${row['name'] ?? row['unique_asset_id'] ?? row['problem'] ?? row['status'] ?? 'Record'}';
  }

  String _subtitleFor(Map<String, dynamic> row) {
    final parts = <String>[
      if (row['unique_asset_id'] != null) '${row['unique_asset_id']}',
      if (row['centre'] != null) '${row['centre']}',
      if (row['condition'] != null) '${row['condition']}',
      if (row['allocation_status'] != null) 'Allocation ${row['allocation_status']}',
      if (row['status'] != null) '${row['status']}',
      if (row['quantity'] != null) 'Qty ${row['quantity']}',
      if (row['variance'] != null) 'Variance ${row['variance']}',
    ];
    return parts.isEmpty ? widget.note : parts.join(' · ');
  }

  @override
  Widget build(BuildContext context) {
    return PgPageScaffold(
      title: widget.title,
      showBack: true,
      body: SafeArea(
        child: FutureBuilder<List<Map<String, dynamic>>>(
          future: _future,
          builder: (context, snapshot) {
            if (snapshot.connectionState != ConnectionState.done) {
              return const Center(child: CircularProgressIndicator());
            }
            if (snapshot.hasError) {
              return Center(child: Text('Unable to load ${widget.title}.\n${snapshot.error}'));
            }
            final rows = snapshot.data ?? const [];
            return ListView(
              padding: const EdgeInsets.fromLTRB(16, 12, 16, 24),
              children: [
                Text(widget.note, style: const TextStyle(color: InspectionTheme.slate, height: 1.4)),
                const SizedBox(height: 12),
                if (widget.endpoint == '/assets')
                  FilledButton(onPressed: () => context.push('/assets/scan'), child: const Text('Scan Asset QR Code')),
                if (rows.isEmpty) const Padding(padding: EdgeInsets.only(top: 12), child: Text('No authorised records are available.')),
                ...rows.map(
                  (row) => Card(
                    child: ListTile(
                      title: Text(_titleFor(row), style: const TextStyle(height: 1.35)),
                      subtitle: Text(_subtitleFor(row), style: const TextStyle(height: 1.35)),
                    ),
                  ),
                ),
              ],
            );
          },
        ),
      ),
    );
  }
}
