import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';

import '../../../core/api/api_client.dart';
import '../../../core/storage/session_store.dart';
import '../../../core/widgets/dashboard/dashboard_layout.dart';
import '../../../core/widgets/dashboard/executive_dashboard.dart';
import '../../../core/widgets/design/pg_scaffold.dart';
import '../../auth/providers/auth_controller.dart';
class ProjectManagerDashboardScreen extends StatefulWidget {
  const ProjectManagerDashboardScreen({super.key, required this.auth});

  final AuthController auth;

  @override
  State<ProjectManagerDashboardScreen> createState() =>
      _ProjectManagerDashboardScreenState();
}

class _ProjectManagerDashboardScreenState
    extends State<ProjectManagerDashboardScreen> {
  late Future<Map<String, dynamic>> _future;
  @override
  void initState() {
    super.initState();
    _future = _load();
  }

  Future<Map<String, dynamic>> _load() async {
    final dio = ApiClient(
      SessionStore(),
      onUnauthorized: widget.auth.sessionExpired,
    ).dio;
    try {
      final response = await dio.get('/dashboard');
      final body = response.data;
      if (body is Map && body['data'] is Map) {
        return Map<String, dynamic>.from(body['data'] as Map);
      }
    } catch (_) {}
    return const {};
  }

  Future<void> _refresh() async {
    final next = _load();
    setState(() => _future = next);
    await next;
  }

  Future<void> _open(String path) async {
    await context.push(path);
    if (!mounted) return;
    await _refresh();
  }

  @override
  Widget build(BuildContext context) {
    return PgPageScaffold(
      auth: widget.auth,
      body: FutureBuilder<Map<String, dynamic>>(
        future: _future,
        builder: (context, snapshot) {
          final data = snapshot.data ?? const <String, dynamic>{};

          return RefreshIndicator(
            onRefresh: _refresh,
            child: ExecutiveDashboardBody(
              auth: widget.auth,
              data: data,
              onOpen: _open,
              padding: dashboardScrollPadding(context),
            ),
          );
        },
      ),
    );
  }
}