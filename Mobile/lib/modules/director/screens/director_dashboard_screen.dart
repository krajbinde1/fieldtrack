import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';

import '../../../core/api/api_client.dart';
import '../../../core/auth/user_role.dart';
import '../../../core/design/app_design_tokens.dart';
import '../../../core/design/app_spacing.dart';
import '../../../core/storage/session_store.dart';
import '../../../core/widgets/design/pg_scaffold.dart';
import '../../auth/providers/auth_controller.dart';
import '../../dashboard/screens/dashboard_module_group_screen.dart';
import '../../../core/widgets/dashboard/dashboard_layout.dart';
import '../../../core/widgets/dashboard/executive_dashboard.dart';

class DirectorDashboardScreen extends StatefulWidget {
  const DirectorDashboardScreen({super.key, required this.auth});

  final AuthController auth;

  @override
  State<DirectorDashboardScreen> createState() =>
      _DirectorDashboardScreenState();
}

class _DirectorDashboardScreenState extends State<DirectorDashboardScreen> {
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

  Future<void> _openGroup(DashboardModuleGroupArgs group) async {
    await context.push(dashboardModuleGroupPath, extra: group);
    if (!mounted) return;
    await _refresh();
  }

  Future<void> _open(String path) async {
    await context.push(path);
    if (!mounted) return;
    await _refresh();
  }

  @override
  Widget build(BuildContext context) {
    final session = widget.auth.session;
    final displayName = session?.displayName.trim() ?? '';
    final name = displayName.isNotEmpty ? displayName : widget.auth.userRole.label;

    return PgPageScaffold(
      auth: widget.auth,
      body: FutureBuilder<Map<String, dynamic>>(
        future: _future,
        builder: (context, snapshot) {
          return RefreshIndicator(
            onRefresh: _refresh,
            child: DirectorDashboardView(
              name: name,
              role: widget.auth.userRole,
              data: snapshot.data ?? const {},
              auth: widget.auth,
              onOpen: _open,
              onOpenGroup: _openGroup,
            ),
          );
        },
      ),
    );
  }
}

class DirectorDashboardView extends StatelessWidget {
  const DirectorDashboardView({
    super.key,
    required this.name,
    required this.role,
    required this.data,
    required this.onOpen,
    this.onOpenGroup,
    this.centerId,
    this.centerName,
    this.centerManagerName,
    this.schemeName,
    this.auth,
    this.financialRefreshSignal = 0,
    this.financialApiPrefix = 'director',
  });

  final String name;
  final UserRole role;
  final Map<String, dynamic> data;
  final int? centerId;
  final String? centerName;
  final String? centerManagerName;
  final String? schemeName;
  final AuthController? auth;
  final int financialRefreshSignal;
  final String financialApiPrefix;
  final ValueChanged<String> onOpen;
  final ValueChanged<DashboardModuleGroupArgs>? onOpenGroup;

  bool get _centerScoped => centerId != null;

  @override
  Widget build(BuildContext context) {
    final controller = auth;
    if (controller == null) {
      return const SizedBox.shrink();
    }
    return ExecutiveDashboardBody(
      auth: controller,
      data: data,
      centerId: centerId,
      onOpen: onOpen,
      onOpenGroup: onOpenGroup,
      showWelcome: !_centerScoped,
      header: _centerScoped
          ? _DirectorCenterHeader(
              centerName: centerName ?? 'Center',
              schemeName: schemeName,
              managerName: centerManagerName,
            )
          : null,
      padding: _centerScoped
          ? const EdgeInsets.fromLTRB(
              AppSpacing.screenPadding,
              AppSpacing.sm,
              AppSpacing.screenPadding,
              AppSpacing.xl,
            )
          : dashboardScrollPadding(context),
    );
  }
}

class _DirectorCenterHeader extends StatelessWidget {
  const _DirectorCenterHeader({
    required this.centerName,
    this.schemeName,
    this.managerName,
  });

  final String centerName;
  final String? schemeName;
  final String? managerName;

  @override
  Widget build(BuildContext context) {
    final scheme = schemeName?.trim() ?? '';
    final manager = managerName?.trim() ?? '';
    return Container(
      width: double.infinity,
      padding: const EdgeInsets.fromLTRB(20, 20, 20, 20),
      decoration: BoxDecoration(
        gradient: AppDesignTokens.welcomeCardGradient,
        borderRadius: BorderRadius.circular(16),
        border: Border.all(color: AppDesignTokens.cardBorder),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(
            'Selected Center',
            style: Theme.of(context).textTheme.labelMedium?.copyWith(
                  color: AppDesignTokens.secondaryText,
                  fontWeight: FontWeight.w600,
                ),
          ),
          const SizedBox(height: 4),
          Text(
            centerName,
            style: Theme.of(context).textTheme.headlineSmall?.copyWith(
                  color: AppDesignTokens.primaryText,
                  fontWeight: FontWeight.w800,
                  height: 1.15,
                ),
          ),
          if (scheme.isNotEmpty) ...[
            const SizedBox(height: 4),
            Text(
              scheme,
              style: Theme.of(context).textTheme.bodyMedium?.copyWith(
                    color: AppDesignTokens.secondaryText,
                    fontWeight: FontWeight.w600,
                  ),
            ),
          ],
          const SizedBox(height: 12),
          Container(
            width: double.infinity,
            padding: const EdgeInsets.fromLTRB(12, 10, 12, 10),
            decoration: BoxDecoration(
              color: Colors.white.withValues(alpha: 0.7),
              borderRadius: BorderRadius.circular(14),
            ),
            child: Row(
              children: [
                const Icon(Icons.badge_rounded, color: AppDesignTokens.primaryBlueAccent, size: 20),
                const SizedBox(width: 8),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        'Center Manager',
                        style: Theme.of(context).textTheme.labelSmall?.copyWith(
                              color: AppDesignTokens.secondaryText,
                              fontWeight: FontWeight.w600,
                            ),
                      ),
                      Text(
                        manager.isEmpty ? 'Not assigned' : manager,
                        maxLines: 2,
                        overflow: TextOverflow.ellipsis,
                        style: Theme.of(context).textTheme.titleSmall?.copyWith(
                              color: AppDesignTokens.primaryText,
                              fontWeight: FontWeight.w800,
                            ),
                      ),
                    ],
                  ),
                ),
              ],
            ),
          ),
        ],
      ),
    );
  }
}

