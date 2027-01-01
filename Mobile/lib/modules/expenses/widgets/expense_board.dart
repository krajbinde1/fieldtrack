import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import 'package:intl/intl.dart';

import '../../../core/design/app_colors.dart';
import '../../../core/widgets/design/pg_status_badge.dart';
import '../../../core/widgets/role_shell_widgets.dart';
import '../../auth/providers/auth_controller.dart';
import '../api/expense_api.dart';
import 'expense_reminder_bar.dart';

final _inr = NumberFormat.currency(locale: 'en_IN', symbol: '₹', decimalDigits: 2);
final _when = DateFormat('dd MMM yyyy • hh:mm a');

class ExpenseBoardTab {
  const ExpenseBoardTab(this.key, this.label);

  final String key;
  final String label;
}

class ExpenseBoardSnapshot {
  const ExpenseBoardSnapshot({required this.claims, required this.counts});

  final List<ExpenseRecord> claims;
  final Map<String, int> counts;
}

class ExpenseFilterSelection {
  const ExpenseFilterSelection({
    this.center,
    this.employee,
    this.role,
    this.category,
    this.status,
    this.paymentType,
    this.range,
  });

  final String? center;
  final String? employee;
  final String? role;
  final String? category;
  final String? status;
  final String? paymentType;
  final DateTimeRange? range;

  bool get active =>
      (center ?? '').isNotEmpty ||
      (employee ?? '').isNotEmpty ||
      (role ?? '').isNotEmpty ||
      (category ?? '').isNotEmpty ||
      (status ?? '').isNotEmpty ||
      (paymentType ?? '').isNotEmpty ||
      range != null;

  ExpenseFilterSelection copyWith({
    String? center,
    String? employee,
    String? role,
    String? category,
    String? status,
    String? paymentType,
    DateTimeRange? range,
    bool clearRange = false,
  }) {
    return ExpenseFilterSelection(
      center: center ?? this.center,
      employee: employee ?? this.employee,
      role: role ?? this.role,
      category: category ?? this.category,
      status: status ?? this.status,
      paymentType: paymentType ?? this.paymentType,
      range: clearRange ? null : (range ?? this.range),
    );
  }
}

class ExpenseBoard extends StatefulWidget {
  const ExpenseBoard({
    super.key,
    required this.title,
    required this.tabs,
    required this.load,
    required this.detailPrefix,
    this.auth,
    this.welcomeName = '',
    this.embedded = false,
    this.showAddExpense = false,
    this.centerId,
    this.reviewTabs = const {'pending'},
    this.paymentTabs = const <String>{},
    this.reloadWhenVisible = false,
  });

  final String title;
  final List<ExpenseBoardTab> tabs;
  final Future<ExpenseBoardSnapshot> Function(String tabKey) load;
  final String detailPrefix;
  final AuthController? auth;
  final String welcomeName;
  final bool embedded;
  final bool showAddExpense;
  final int? centerId;
  final Set<String> reviewTabs;
  final Set<String> paymentTabs;
  final bool reloadWhenVisible;

  @override
  State<ExpenseBoard> createState() => _ExpenseBoardState();
}

class _ExpenseBoardState extends State<ExpenseBoard> with SingleTickerProviderStateMixin {
  late final TabController _tabs;
  final _search = TextEditingController();
  ExpenseFilterSelection _filters = const ExpenseFilterSelection();
  bool _loading = true;
  String? _error;
  List<ExpenseRecord> _claims = const [];
  Map<String, int> _counts = const {};
  int _loadedIndex = 0;
  bool _routeCurrent = true;

  @override
  void initState() {
    super.initState();
    _tabs = TabController(length: widget.tabs.length, vsync: this);
    _tabs.addListener(() {
      if (_tabs.indexIsChanging || _tabs.index == _loadedIndex) return;
      _loadedIndex = _tabs.index;
      _load();
    });
    _load();
  }

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (!widget.reloadWhenVisible) return;
    final current = ModalRoute.of(context)?.isCurrent ?? true;
    if (current && !_routeCurrent) {
      _routeCurrent = true;
      WidgetsBinding.instance.addPostFrameCallback((_) {
        if (mounted) _load();
      });
      return;
    }
    _routeCurrent = current;
  }

  @override
  void dispose() {
    _tabs.dispose();
    _search.dispose();
    super.dispose();
  }

  String get _tabKey => widget.tabs[_tabs.index].key;

  String get _firstName {
    final name = widget.welcomeName.trim();
    if (name.isEmpty) return 'there';
    return name.split(' ').first;
  }

  Future<void> _load() async {
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final snapshot = await widget.load(_tabKey);
      if (!mounted) return;
      setState(() {
        _claims = snapshot.claims;
        _counts = snapshot.counts;
        _loading = false;
      });
    } catch (error) {
      if (!mounted) return;
      setState(() {
        _error = '$error';
        _loading = false;
      });
    }
  }

  List<ExpenseRecord> get _visible {
    final query = _search.text.trim().toLowerCase();
    return _claims.where((claim) {
      if ((_filters.center ?? '').isNotEmpty && claim.centerName != _filters.center) return false;
      if ((_filters.employee ?? '').isNotEmpty && claim.employeeName != _filters.employee) return false;
      if ((_filters.role ?? '').isNotEmpty && claim.employeeRole != _filters.role) return false;
      final category = _category(claim);
      if ((_filters.category ?? '').isNotEmpty && category != _filters.category) return false;
      if ((_filters.status ?? '').isNotEmpty && claim.statusLabel != _filters.status) return false;
      if ((_filters.paymentType ?? '').isNotEmpty && claim.paymentTypeLabel != _filters.paymentType) return false;
      final when = _claimDate(claim);
      final range = _filters.range;
      if (range != null) {
        if (when == null) return false;
        final start = DateTime(range.start.year, range.start.month, range.start.day);
        final end = DateTime(range.end.year, range.end.month, range.end.day, 23, 59, 59);
        if (when.isBefore(start) || when.isAfter(end)) return false;
      }
      if (query.isEmpty) return true;
      final amount = claim.amount.toLowerCase();
      return claim.number.toLowerCase().contains(query) ||
          claim.employeeName.toLowerCase().contains(query) ||
          claim.vendorDisplayName.toLowerCase().contains(query) ||
          _description(claim).toLowerCase().contains(query) ||
          claim.centerName.toLowerCase().contains(query) ||
          category.toLowerCase().contains(query) ||
          claim.paymentTypeLabel.toLowerCase().contains(query) ||
          amount.contains(query) ||
          _inr.format(double.tryParse(claim.amount) ?? 0).toLowerCase().contains(query);
    }).toList();
  }

  Future<void> _openFilters() async {
    final next = await showModalBottomSheet<ExpenseFilterSelection>(
      context: context,
      isScrollControlled: true,
      builder: (context) => _FilterSheet(source: _claims, current: _filters),
    );
    if (next != null && mounted) setState(() => _filters = next);
  }

  Future<void> _open(ExpenseRecord claim) async {
    await context.push('${widget.detailPrefix}/${claim.id}');
    if (mounted) await _load();
  }

  Future<void> _openPayment(ExpenseRecord claim) async {
    await context.push('${widget.detailPrefix}/${claim.id}?pay=1');
    if (mounted) await _load();
  }

  Future<void> _add() async {
    final center = widget.centerId;
    await context.push(center == null ? '/expenses/new' : '/expenses/new?center_id=$center');
    if (mounted) await _load();
  }

  @override
  Widget build(BuildContext context) {
    final dark = Theme.of(context).brightness == Brightness.dark;
    final page = dark ? const Color(0xFF0B1220) : const Color(0xFFF5F7FA);
    final surface = dark ? const Color(0xFF111827) : Colors.white;
    final content = Column(
      children: [
        Material(
          color: surface,
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Padding(
                padding: const EdgeInsets.fromLTRB(16, 4, 16, 0),
                child: Text(
                  'Welcome, $_firstName',
                  style: TextStyle(
                    fontSize: 13,
                    fontWeight: FontWeight.w600,
                    color: Theme.of(context).colorScheme.onSurfaceVariant,
                  ),
                ),
              ),
              TabBar(
                controller: _tabs,
                isScrollable: true,
                tabAlignment: TabAlignment.start,
                labelColor: AppColors.primary,
                unselectedLabelColor: AppColors.textSecondary,
                indicatorColor: AppColors.primary,
                indicatorWeight: 3,
                labelStyle: const TextStyle(fontWeight: FontWeight.w800, fontSize: 13),
                unselectedLabelStyle: const TextStyle(fontWeight: FontWeight.w600, fontSize: 13),
                tabs: [
                  for (final tab in widget.tabs)
                    Tab(text: '${tab.label} (${_counts[tab.key] ?? 0})'),
                ],
              ),
            ],
          ),
        ),
        Expanded(child: _body(page, surface)),
      ],
    );

    if (widget.embedded || widget.auth == null) {
      return ColoredBox(color: page, child: content);
    }

    return Scaffold(
      backgroundColor: page,
      appBar: RoleAppBar(
        title: widget.title,
        auth: widget.auth!,
        showBack: true,
        onBack: () => context.pop(),
      ),
      body: content,
    );
  }

  Widget _body(Color page, Color surface) {
    if (_loading) {
      return const Center(child: CircularProgressIndicator(color: AppColors.primary));
    }
    if (_error != null) {
      return Center(
        child: Padding(
          padding: const EdgeInsets.all(24),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              Text(_error!, textAlign: TextAlign.center),
              const SizedBox(height: 12),
              FilledButton(onPressed: _load, child: const Text('Retry')),
            ],
          ),
        ),
      );
    }

    final items = _visible;
    final amount = items.fold<double>(0, (sum, claim) => sum + (double.tryParse(claim.amount) ?? 0));
    final statusLabel = widget.tabs[_tabs.index].label;

    return RefreshIndicator(
      color: AppColors.primary,
      onRefresh: _load,
      child: CustomScrollView(
        physics: const AlwaysScrollableScrollPhysics(),
        slivers: [
          SliverToBoxAdapter(
            child: Padding(
              padding: const EdgeInsets.fromLTRB(16, 16, 16, 0),
              child: Column(
                children: [
                  _SummaryCard(
                    totalRequests: items.length,
                    totalAmount: amount,
                    statusCount: items.length,
                    statusLabel: statusLabel,
                  ),
                  const SizedBox(height: 12),
                  _SearchRow(
                    controller: _search,
                    filtersActive: _filters.active,
                    onChanged: (_) => setState(() {}),
                    onFilter: _openFilters,
                  ),
                  if (widget.showAddExpense) ...[
                    const SizedBox(height: 10),
                    SizedBox(
                      width: double.infinity,
                      height: 42,
                      child: FilledButton.icon(
                        onPressed: _add,
                        style: FilledButton.styleFrom(
                          backgroundColor: AppColors.primary,
                          foregroundColor: Colors.white,
                          elevation: 0,
                        ),
                        icon: const Icon(Icons.add, size: 18),
                        label: const Text('Add Expense'),
                      ),
                    ),
                  ],
                  const SizedBox(height: 8),
                ],
              ),
            ),
          ),
          if (items.isEmpty)
            const SliverFillRemaining(
              hasScrollBody: false,
              child: Center(child: Text('No expenses in this list.')),
            )
          else
            SliverPadding(
              padding: const EdgeInsets.fromLTRB(16, 8, 16, 24),
              sliver: SliverList.separated(
                itemCount: items.length,
                separatorBuilder: (_, _) => const SizedBox(height: 8),
                itemBuilder: (context, index) {
                  final claim = items[index];
                  return _ExpenseRequestCard(
                    claim: claim,
                    action: _actionLabel,
                    surface: surface,
                    apiPrefix: widget.detailPrefix,
                    onOpen: () => _open(claim),
                    onAction: widget.paymentTabs.contains(_tabKey)
                        ? () => _openPayment(claim)
                        : () => _open(claim),
                    onReminded: (_) => _load(),
                  );
                },
              ),
            ),
        ],
      ),
    );
  }

  String get _actionLabel {
    if (widget.paymentTabs.contains(_tabKey)) return 'Payment Done';
    if (widget.reviewTabs.contains(_tabKey)) return 'Review & Approve';
    return 'View Details';
  }
}

class _SummaryCard extends StatelessWidget {
  const _SummaryCard({
    required this.totalRequests,
    required this.totalAmount,
    required this.statusCount,
    required this.statusLabel,
  });

  final int totalRequests;
  final double totalAmount;
  final int statusCount;
  final String statusLabel;

  @override
  Widget build(BuildContext context) {
    final dark = Theme.of(context).brightness == Brightness.dark;
    return Container(
      width: double.infinity,
      padding: const EdgeInsets.symmetric(horizontal: 4, vertical: 10),
      decoration: BoxDecoration(
        color: dark ? const Color(0xFF111827) : Colors.white,
        borderRadius: BorderRadius.circular(12),
        border: Border.all(color: AppColors.border.withValues(alpha: 0.65)),
        boxShadow: [
          BoxShadow(color: Colors.black.withValues(alpha: 0.04), blurRadius: 8, offset: const Offset(0, 2)),
        ],
      ),
      child: Row(
        children: [
          Expanded(child: _Metric(icon: Icons.receipt_long_outlined, label: 'Total Requests', value: '$totalRequests')),
          Container(width: 1, height: 36, color: AppColors.border.withValues(alpha: 0.7)),
          Expanded(child: _Metric(icon: Icons.currency_rupee, label: 'Total Amount', value: _inr.format(totalAmount))),
          Container(width: 1, height: 36, color: AppColors.border.withValues(alpha: 0.7)),
          Expanded(
            child: _Metric(
              icon: Icons.hourglass_top_rounded,
              label: statusLabel,
              value: '$statusCount',
              accent: AppColors.warning,
            ),
          ),
        ],
      ),
    );
  }
}

class _Metric extends StatelessWidget {
  const _Metric({required this.icon, required this.label, required this.value, this.accent});

  final IconData icon;
  final String label;
  final String value;
  final Color? accent;

  @override
  Widget build(BuildContext context) {
    final color = accent ?? AppColors.primary;
    return Padding(
      padding: const EdgeInsets.symmetric(horizontal: 4),
      child: Column(
        children: [
          Icon(icon, size: 18, color: color),
          const SizedBox(height: 6),
          Text(
            label,
            maxLines: 2,
            overflow: TextOverflow.ellipsis,
            textAlign: TextAlign.center,
            style: const TextStyle(fontSize: 10, height: 1.15, fontWeight: FontWeight.w600, color: AppColors.textSecondary),
          ),
          const SizedBox(height: 4),
          FittedBox(
            fit: BoxFit.scaleDown,
            child: Text(
              value,
              maxLines: 1,
              textAlign: TextAlign.center,
              style: TextStyle(
                fontSize: 13,
                fontWeight: FontWeight.w800,
                color: accent ?? Theme.of(context).colorScheme.onSurface,
              ),
            ),
          ),
        ],
      ),
    );
  }
}

class _SearchRow extends StatelessWidget {
  const _SearchRow({
    required this.controller,
    required this.filtersActive,
    required this.onChanged,
    required this.onFilter,
  });

  final TextEditingController controller;
  final bool filtersActive;
  final ValueChanged<String> onChanged;
  final VoidCallback onFilter;

  @override
  Widget build(BuildContext context) {
    final dark = Theme.of(context).brightness == Brightness.dark;
    final fill = dark ? const Color(0xFF111827) : Colors.white;
    return SizedBox(
      height: 42,
      child: Row(
        children: [
          Expanded(
            child: TextField(
              controller: controller,
              onChanged: onChanged,
              style: const TextStyle(fontSize: 13),
              decoration: InputDecoration(
                isDense: true,
                hintText: 'Search ID, vendor, description, employee, center',
                hintStyle: const TextStyle(fontSize: 12, color: AppColors.textSecondary),
                prefixIcon: const Icon(Icons.search, size: 20, color: AppColors.textSecondary),
                filled: true,
                fillColor: fill,
                contentPadding: const EdgeInsets.symmetric(horizontal: 10, vertical: 10),
                border: OutlineInputBorder(borderRadius: BorderRadius.circular(10)),
                enabledBorder: OutlineInputBorder(
                  borderRadius: BorderRadius.circular(10),
                  borderSide: BorderSide(color: AppColors.border.withValues(alpha: 0.8)),
                ),
                focusedBorder: OutlineInputBorder(
                  borderRadius: BorderRadius.circular(10),
                  borderSide: const BorderSide(color: AppColors.primary, width: 1.4),
                ),
              ),
            ),
          ),
          const SizedBox(width: 8),
          Material(
            color: filtersActive ? AppColors.primary.withValues(alpha: 0.12) : fill,
            borderRadius: BorderRadius.circular(10),
            child: InkWell(
              onTap: onFilter,
              borderRadius: BorderRadius.circular(10),
              child: Container(
                width: 42,
                height: 42,
                alignment: Alignment.center,
                decoration: BoxDecoration(
                  borderRadius: BorderRadius.circular(10),
                  border: Border.all(color: filtersActive ? AppColors.primary : AppColors.border.withValues(alpha: 0.8)),
                ),
                child: Icon(Icons.tune_rounded, size: 20, color: filtersActive ? AppColors.primary : AppColors.textSecondary),
              ),
            ),
          ),
        ],
      ),
    );
  }
}

class _ExpenseRequestCard extends StatelessWidget {
  const _ExpenseRequestCard({
    required this.claim,
    required this.action,
    required this.surface,
    required this.apiPrefix,
    required this.onOpen,
    required this.onAction,
    required this.onReminded,
  });

  final ExpenseRecord claim;
  final String action;
  final Color surface;
  final String apiPrefix;
  final VoidCallback onOpen;
  final VoidCallback onAction;
  final ValueChanged<ExpenseRecord> onReminded;

  @override
  Widget build(BuildContext context) {
    final title = Theme.of(context).colorScheme.onSurface;
    final muted = Theme.of(context).colorScheme.onSurfaceVariant;
    final category = _category(claim);
    final description = _description(claim);
    final when = _formatWhen(claim);
    return Material(
      color: surface,
      borderRadius: BorderRadius.circular(12),
      child: InkWell(
        onTap: onOpen,
        borderRadius: BorderRadius.circular(12),
        child: Ink(
          decoration: BoxDecoration(
            color: surface,
            borderRadius: BorderRadius.circular(12),
            border: Border.all(color: AppColors.border.withValues(alpha: 0.65)),
            boxShadow: [
              BoxShadow(color: Colors.black.withValues(alpha: 0.05), blurRadius: 8, offset: const Offset(0, 2)),
            ],
          ),
          child: Padding(
            padding: const EdgeInsets.fromLTRB(14, 12, 12, 12),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Row(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Expanded(
                      child: Text(
                        claim.number,
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        style: TextStyle(fontSize: 13, fontWeight: FontWeight.w700, color: title),
                      ),
                    ),
                    const SizedBox(width: 8),
                    PgStatusBadge(label: _shortBadge(claim), tone: _tone(claim)),
                  ],
                ),
                const SizedBox(height: 6),
                Text(
                  claim.vendorDisplayName,
                  style: TextStyle(fontSize: 16, fontWeight: FontWeight.w800, height: 1.2, color: title),
                ),
                if (description.isNotEmpty) ...[
                  const SizedBox(height: 4),
                  Text(
                    description,
                    style: TextStyle(fontSize: 13, height: 1.3, color: title),
                  ),
                ],
                const SizedBox(height: 6),
                if (category.isNotEmpty)
                  Text(category, style: TextStyle(fontSize: 12, color: muted)),
                Text(
                  claim.centerName.isEmpty ? 'Center' : claim.centerName,
                  style: TextStyle(fontSize: 12, color: muted),
                ),
                Text(
                  _submittedBy(claim),
                  style: TextStyle(fontSize: 11, height: 1.25, color: muted),
                ),
                Text(when, style: TextStyle(fontSize: 12, color: muted)),
                const SizedBox(height: 2),
                Text(
                  claim.statusLabel,
                  style: const TextStyle(fontSize: 12, fontWeight: FontWeight.w600, color: AppColors.primary),
                ),
                const SizedBox(height: 8),
                Row(
                  crossAxisAlignment: CrossAxisAlignment.end,
                  children: [
                    const Spacer(),
                    Column(
                      crossAxisAlignment: CrossAxisAlignment.end,
                      children: [
                        Text(
                          _inr.format(double.tryParse(claim.amount) ?? 0),
                          style: TextStyle(fontSize: 18, fontWeight: FontWeight.w800, color: title),
                        ),
                        const SizedBox(height: 8),
                        Row(
                          mainAxisSize: MainAxisSize.min,
                          children: [
                            if (claim.canSendReminder) ...[
                              ExpenseReminderIconButton(
                                claim: claim,
                                apiPrefix: apiPrefix,
                                onUpdated: onReminded,
                              ),
                              const SizedBox(width: 8),
                            ],
                            FilledButton(
                              onPressed: onAction,
                              style: FilledButton.styleFrom(
                                backgroundColor: AppColors.primary,
                                foregroundColor: Colors.white,
                                elevation: 0,
                                padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
                                minimumSize: const Size(0, 34),
                                tapTargetSize: MaterialTapTargetSize.shrinkWrap,
                                textStyle: const TextStyle(fontSize: 12, fontWeight: FontWeight.w700),
                              ),
                              child: Text(action),
                            ),
                          ],
                        ),
                      ],
                    ),
                  ],
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}

class _FilterSheet extends StatefulWidget {
  const _FilterSheet({required this.source, required this.current});

  final List<ExpenseRecord> source;
  final ExpenseFilterSelection current;

  @override
  State<_FilterSheet> createState() => _FilterSheetState();
}

class _FilterSheetState extends State<_FilterSheet> {
  late String? _center = widget.current.center;
  late String? _employee = widget.current.employee;
  late String? _role = widget.current.role;
  late String? _categoryName = widget.current.category;
  late String? _status = widget.current.status;
  late String? _paymentType = widget.current.paymentType;
  late DateTimeRange? _range = widget.current.range;

  @override
  Widget build(BuildContext context) {
    final centers = _unique(widget.source.map((claim) => claim.centerName));
    final employees = _unique(widget.source.map((claim) => claim.employeeName));
    final roles = _unique(widget.source.map((claim) => claim.employeeRole));
    final categories = _unique(widget.source.map(_category));
    final statuses = _unique(widget.source.map((claim) => claim.statusLabel));
    final paymentTypes = _unique(widget.source.map((claim) => claim.paymentTypeLabel));
    return SafeArea(
      child: Padding(
        padding: const EdgeInsets.fromLTRB(16, 12, 16, 16),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            const Text('Filters', style: TextStyle(fontSize: 16, fontWeight: FontWeight.w800)),
            const SizedBox(height: 12),
            _drop('Center', _center, centers, (value) => setState(() => _center = value)),
            _drop('Employee', _employee, employees, (value) => setState(() => _employee = value)),
            _drop('Employee Role', _role, roles, (value) => setState(() => _role = value)),
            _drop('Expense Category', _categoryName, categories, (value) => setState(() => _categoryName = value)),
            _drop('Expense Status', _status, statuses, (value) => setState(() => _status = value)),
            _drop('Payment Type', _paymentType, paymentTypes, (value) => setState(() => _paymentType = value)),
            const SizedBox(height: 8),
            OutlinedButton(
              onPressed: () async {
                final picked = await showDateRangePicker(
                  context: context,
                  firstDate: DateTime(2020),
                  lastDate: DateTime.now().add(const Duration(days: 1)),
                  initialDateRange: _range,
                );
                if (picked != null) setState(() => _range = picked);
              },
              child: Text(_range == null ? 'Date range' : '${_date(_range!.start)} – ${_date(_range!.end)}'),
            ),
            const SizedBox(height: 12),
            Row(
              children: [
                TextButton(
                  onPressed: () => Navigator.pop(context, const ExpenseFilterSelection()),
                  child: const Text('Clear'),
                ),
                const Spacer(),
                FilledButton(
                  onPressed: () => Navigator.pop(
                    context,
                    ExpenseFilterSelection(
                      center: _center,
                      employee: _employee,
                      role: _role,
                      category: _categoryName,
                      status: _status,
                      paymentType: _paymentType,
                      range: _range,
                    ),
                  ),
                  child: const Text('Apply'),
                ),
              ],
            ),
          ],
        ),
      ),
    );
  }

  Widget _drop(String label, String? value, List<String> options, ValueChanged<String?> onChanged) {
    if (options.isEmpty) {
      return const SizedBox.shrink();
    }
    return Padding(
      padding: const EdgeInsets.only(bottom: 8),
      child: DropdownButtonFormField<String>(
        initialValue: options.contains(value) ? value : null,
        isExpanded: true,
        decoration: InputDecoration(labelText: label, isDense: true),
        items: [
          for (final option in options) DropdownMenuItem(value: option, child: Text(option, overflow: TextOverflow.ellipsis)),
        ],
        onChanged: onChanged,
      ),
    );
  }
}

String _category(ExpenseRecord claim) {
  final labels = <String>[];
  for (final item in claim.items) {
    final label = '${item['type_label'] ?? ''}'.trim();
    if (label.isNotEmpty && !labels.contains(label)) labels.add(label);
  }
  return labels.join(', ');
}

String _description(ExpenseRecord claim) {
  final lines = <String>[];
  for (final item in claim.items) {
    final text = '${item['description'] ?? ''}'.trim();
    if (text.isNotEmpty && !lines.contains(text)) lines.add(text);
  }
  return lines.join('\n');
}

String _submittedBy(ExpenseRecord claim) {
  final name = claim.employeeName.trim();
  final designation = claim.designation.trim();
  if (name.isEmpty && designation.isEmpty) return 'Submitted by: —';
  if (designation.isEmpty) return 'Submitted by: $name';
  if (name.isEmpty) return 'Submitted by: $designation';
  return 'Submitted by: $name · $designation';
}

DateTime? _claimDate(ExpenseRecord claim) {
  final raw = claim.submittedAt.isNotEmpty
      ? claim.submittedAt
      : (claim.items.isEmpty ? '' : '${claim.items.first['expense_date'] ?? ''}');
  return DateTime.tryParse(raw);
}

String _formatWhen(ExpenseRecord claim) {
  final date = _claimDate(claim);
  if (date == null) return '—';
  return _when.format(date.toLocal());
}

String _date(DateTime value) => DateFormat('dd MMM yyyy').format(value);

List<String> _unique(Iterable<String> values) {
  final seen = <String>{};
  for (final value in values) {
    final text = value.trim();
    if (text.isNotEmpty) seen.add(text);
  }
  final list = seen.toList()..sort();
  return list;
}

String _shortBadge(ExpenseRecord claim) => claim.paymentBadgeLabel;

PgStatusTone _tone(ExpenseRecord claim) {
  if (claim.isPaid) return PgStatusTone.paid;
  if (claim.status == 'rejected') return PgStatusTone.rejected;
  if (claim.isPartiallyPaid || claim.status == 'approved') return PgStatusTone.info;
  return PgStatusTone.pending;
}
