import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';

import '../../../core/api/api_client.dart';
import '../../../core/storage/session_store.dart';
import '../../../core/widgets/design/pg_scaffold.dart';
import '../../auth/providers/auth_controller.dart';
import '../../inspection/inspection_theme.dart';

class AssetHubScreen extends StatefulWidget {
  const AssetHubScreen({super.key, required this.auth});

  final AuthController auth;

  @override
  State<AssetHubScreen> createState() => _AssetHubScreenState();
}

class _AssetHubScreenState extends State<AssetHubScreen> {
  late Future<Map<String, dynamic>> _future;

  @override
  void initState() {
    super.initState();
    _future = _load();
  }

  Future<Map<String, dynamic>> _load() async {
    final dio = ApiClient(SessionStore(), onUnauthorized: widget.auth.sessionExpired).dio;
    final response = await dio.get('/assets/dashboard');
    final body = response.data;
    if (body is Map && body['data'] is Map) {
      return Map<String, dynamic>.from(body['data'] as Map);
    }
    return const {};
  }

  @override
  Widget build(BuildContext context) {
    return PgPageScaffold(
      title: 'Asset & Equipment Management',
      showBack: true,
      body: SafeArea(
        child: FutureBuilder<Map<String, dynamic>>(
          future: _future,
          builder: (context, snapshot) {
            if (snapshot.connectionState != ConnectionState.done) {
              return const Center(child: CircularProgressIndicator());
            }
            if (snapshot.hasError) {
              return Center(child: Text('Unable to load asset dashboard.\n${snapshot.error}'));
            }
            final data = snapshot.data ?? const {};
            final metrics = Map<String, dynamic>.from(data['metrics'] as Map? ?? {});
            return ListView(
              padding: const EdgeInsets.fromLTRB(16, 12, 16, 24),
              children: [
                Card(
                  child: Padding(
                    padding: const EdgeInsets.all(14),
                    child: Wrap(
                      spacing: 16,
                      runSpacing: 10,
                      children: [
                        _metric('Total Asset Units', '${metrics['total_units'] ?? 0}'),
                        _metric('Working', '${metrics['working'] ?? 0}'),
                        _metric('Non-Working', '${metrics['non_working'] ?? 0}'),
                        _metric('Under Repair', '${metrics['under_repair'] ?? 0}'),
                      ],
                    ),
                  ),
                ),
                if (data['can_register'] == true) ...[
                  const SizedBox(height: 12),
                  FilledButton(
                    onPressed: () => context.push('/assets/register/create'),
                    child: const Text('+ Add Asset'),
                  ),
                ],
                const SizedBox(height: 12),
                _option(context, 'Domain Lab Equipment', '/assets/domain-lab'),
                _option(context, 'Asset Register', '/assets/register'),
                _option(context, 'Asset Allocation', '/assets/allocation'),
                _option(context, 'Asset Transfer', '/assets/transfer'),
                _option(context, 'Repair & Maintenance', '/assets/repair'),
                _option(context, 'Stock Verification', '/assets/verification'),
                _option(context, 'Asset Reports', '/assets/reports'),
              ],
            );
          },
        ),
      ),
    );
  }

  Widget _metric(String label, String value) {
    return SizedBox(
      width: 140,
      child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Text(label, style: const TextStyle(color: InspectionTheme.slate, height: 1.3)),
        Text(value, style: const TextStyle(fontSize: 18, fontWeight: FontWeight.w700, color: InspectionTheme.navy)),
      ]),
    );
  }

  Widget _option(BuildContext context, String label, String path) {
    return Card(
      child: ListTile(
        title: Text(label, style: const TextStyle(height: 1.35)),
        trailing: const Icon(Icons.chevron_right),
        onTap: () => context.push(path),
      ),
    );
  }
}
