import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';

import '../../../core/design/app_colors.dart';

const String dashboardModuleGroupPath = '/dashboard/group';

const String centerInspectionGroupTitle = 'Center Inspection';
const String centerInspectionGroupSubtitle = '2 Inspection Modules';

bool inspectionModuleVisible(Map<String, dynamic> data) {
  final value = data['inspection_module_visible'];
  if (value == null) {
    return true;
  }
  if (value is bool) {
    return value;
  }
  final normalized = value.toString().toLowerCase();
  return normalized != 'false' && normalized != '0';
}

const List<DashboardModuleLink> centerInspectionGroupLinks = [
  DashboardModuleLink(
    icon: Icon(Icons.fact_check_outlined),
    label: 'Pre-Training Readiness',
    path: '/inspections/pre-training',
    color: Color(0xFF18374D),
    background: Color(0xFFE8EEF2),
  ),
  DashboardModuleLink(
    icon: Icon(Icons.assignment_turned_in_outlined),
    label: 'Regular Centre Inspection',
    path: '/inspections?type=regular',
    color: Color(0xFF18374D),
    background: Color(0xFFE8EEF2),
  ),
];

const List<DashboardModuleLink> preTrainingInspectionLinks = [
  DashboardModuleLink(
    icon: Icon(Icons.account_balance_outlined),
    label: 'Project Execution Readiness (PER)',
    path: '/inspections?type=per',
    color: Color(0xFF18374D),
    background: Color(0xFFE8EEF2),
  ),
  DashboardModuleLink(
    icon: Icon(Icons.apartment_outlined),
    label: 'Due Diligence of Training Centre',
    path: '/inspections?type=training_centre_dd',
    color: Color(0xFF18374D),
    background: Color(0xFFE8EEF2),
  ),
  DashboardModuleLink(
    icon: Icon(Icons.hotel_outlined),
    label: 'Due Diligence of Residential Facilities',
    path: '/inspections?type=residential_dd',
    color: Color(0xFF18374D),
    background: Color(0xFFE8EEF2),
  ),
];

class DashboardModuleLink {
  const DashboardModuleLink({
    required this.icon,
    required this.label,
    required this.path,
    required this.color,
    this.subtitle,
    this.background,
  });

  final Widget icon;
  final String label;
  final String? subtitle;
  final String path;
  final Color color;
  final Color? background;
}

class DashboardModuleGroupArgs {
  const DashboardModuleGroupArgs({
    required this.title,
    required this.links,
  });

  final String title;
  final List<DashboardModuleLink> links;
}

/// Returns [parent] when at least two existing modules can be grouped.
/// A single module stays as it is. An empty list stays empty.
List<T> groupedDashboardModules<T>(
  List<T> members,
  T Function(List<T> members) parent,
) {
  if (members.length >= 2) return [parent(members)];
  return members;
}

class DashboardModuleGroupScreen extends StatelessWidget {
  const DashboardModuleGroupScreen({
    super.key,
    required this.title,
    required this.links,
    this.onOpen,
  });

  final String title;
  final List<DashboardModuleLink> links;
  final ValueChanged<String>? onOpen;

  void _back(BuildContext context) {
    final router = GoRouter.maybeOf(context);
    if (router != null && router.canPop()) {
      router.pop();
      return;
    }
    Navigator.of(context).maybePop();
  }

  void _open(BuildContext context, DashboardModuleLink link) {
    final opener = onOpen;
    if (opener != null) {
      opener(link.path);
      return;
    }
    if (link.label == 'Center Inspection') {
      context.push(
        dashboardModuleGroupPath,
        extra: const DashboardModuleGroupArgs(
          title: centerInspectionGroupTitle,
          links: centerInspectionGroupLinks,
        ),
      );
      return;
    }
    context.push(link.path);
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      backgroundColor: const Color(0xFFF3F7FA),
      appBar: AppBar(
        title: Text(title),
        automaticallyImplyLeading: false,
        leading: IconButton(
          icon: const Icon(Icons.arrow_back_rounded),
          onPressed: () => _back(context),
        ),
      ),
      body: links.isEmpty
          ? const Center(child: Text('No modules in this group.'))
          : ListView.separated(
              padding: const EdgeInsets.fromLTRB(16, 16, 16, 28),
              itemCount: links.length,
              separatorBuilder: (_, _) => const SizedBox(height: 12),
              itemBuilder: (context, index) {
                final link = links[index];
                return _GroupModuleCard(
                  link: link,
                  onTap: () => _open(context, link),
                );
              },
            ),
    );
  }
}

class _GroupModuleCard extends StatelessWidget {
  const _GroupModuleCard({required this.link, required this.onTap});

  final DashboardModuleLink link;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final tint = link.background ??
        Color.alphaBlend(link.color.withValues(alpha: 0.12), Colors.white);
    return Material(
      color: Colors.transparent,
      child: InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(22),
        child: Ink(
          decoration: BoxDecoration(
            color: tint,
            borderRadius: BorderRadius.circular(22),
            boxShadow: [
              BoxShadow(
                color: link.color.withValues(alpha: 0.08),
                blurRadius: 14,
                offset: const Offset(0, 5),
              ),
            ],
          ),
          child: Padding(
            padding: const EdgeInsets.fromLTRB(12, 14, 8, 14),
            child: Row(
              children: [
                Container(
                  width: 44,
                  height: 44,
                  decoration: BoxDecoration(
                    color: link.color,
                    borderRadius: BorderRadius.circular(14),
                  ),
                  child: IconTheme(
                    data: const IconThemeData(color: Colors.white, size: 22),
                    child: Center(child: link.icon),
                  ),
                ),
                const SizedBox(width: 10),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        link.label,
                        maxLines: 2,
                        overflow: TextOverflow.ellipsis,
                        style: Theme.of(context).textTheme.titleSmall?.copyWith(
                              fontWeight: FontWeight.w800,
                              height: 1.1,
                            ),
                      ),
                      if (link.subtitle != null && link.subtitle!.isNotEmpty) ...[
                        const SizedBox(height: 2),
                        Text(
                          link.subtitle!,
                          maxLines: 2,
                          overflow: TextOverflow.ellipsis,
                          style: Theme.of(context).textTheme.bodySmall?.copyWith(
                                fontSize: 11,
                                height: 1.2,
                                color: AppColors.textSecondary,
                              ),
                        ),
                      ],
                    ],
                  ),
                ),
                const Icon(Icons.chevron_right_rounded, color: AppColors.textMuted, size: 18),
              ],
            ),
          ),
        ),
      ),
    );
  }
}
