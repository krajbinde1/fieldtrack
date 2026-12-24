import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';

import '../../../core/design/app_colors.dart';
import '../../../core/widgets/role_shell_widgets.dart';
import '../../auth/providers/auth_controller.dart';
import '../api/expense_api.dart';
import '../widgets/expense_board.dart';
import 'expense_dashboard_screen.dart';

enum ExpenseAudience { team, coordinator, director, admin, finance }

class ExpenseQueueScreen extends StatelessWidget {
  const ExpenseQueueScreen({
    super.key,
    required this.apiPrefix,
    required this.detailPrefix,
    this.showMine = false,
    this.centerId,
    this.audience = ExpenseAudience.team,
    this.auth,
  });

  final String apiPrefix;
  final String detailPrefix;
  final bool showMine;
  final int? centerId;
  final ExpenseAudience audience;
  final AuthController? auth;

  @override
  Widget build(BuildContext context) {
    final team = _teamBoard(embedded: showMine);
    if (!showMine) return team;
    final signedIn = auth;
    if (signedIn == null) return team;

    return DefaultTabController(
      length: 2,
      child: Scaffold(
        backgroundColor: Theme.of(context).brightness == Brightness.dark
            ? const Color(0xFF0B1220)
            : const Color(0xFFF5F7FA),
        appBar: RoleAppBar(
          title: 'Expenses',
          auth: signedIn,
          showBack: true,
          onBack: () => context.pop(),
          bottom: const TabBar(
            isScrollable: true,
            tabAlignment: TabAlignment.start,
            labelColor: AppColors.primary,
            unselectedLabelColor: AppColors.textSecondary,
            indicatorColor: AppColors.primary,
            indicatorWeight: 3,
            labelStyle: TextStyle(fontWeight: FontWeight.w800, fontSize: 13),
            unselectedLabelStyle: TextStyle(fontWeight: FontWeight.w600, fontSize: 13),
            tabs: [
              Tab(text: 'My Expenses'),
              Tab(text: 'Team Approvals'),
            ],
          ),
        ),
        body: TabBarView(
          children: [
            ExpenseDashboardScreen(centerId: centerId, embedded: true, auth: signedIn),
            team,
          ],
        ),
      ),
    );
  }

  Widget _teamBoard({required bool embedded}) {
    return ExpenseBoard(
      title: audience == ExpenseAudience.finance ? 'Center Wallet Settlement' : 'Expense Approval',
      auth: auth,
      welcomeName: auth?.session?.displayName ?? '',
      embedded: embedded,
      detailPrefix: detailPrefix,
      tabs: _tabs,
      reviewTabs: audience == ExpenseAudience.admin || audience == ExpenseAudience.finance ? const {} : const {'pending'},
      paymentTabs: audience == ExpenseAudience.admin || audience == ExpenseAudience.finance ? const {'pending'} : const {},
      load: (tab) async {
        final result = await (await ExpenseApi.create()).queue(apiPrefix, status: tab);
        return ExpenseBoardSnapshot(claims: result.claims, counts: result.counts);
      },
    );
  }

  List<ExpenseBoardTab> get _tabs => switch (audience) {
        ExpenseAudience.admin => const [
            ExpenseBoardTab('pending', 'Pending Payment'),
            ExpenseBoardTab('paid', 'Paid'),
            ExpenseBoardTab('rejected', 'Rejected'),
          ],
        ExpenseAudience.director => const [
            ExpenseBoardTab('pending', 'Pending'),
            ExpenseBoardTab('approved', 'Approved by Me'),
            ExpenseBoardTab('pending_payment', 'Pending Payment'),
            ExpenseBoardTab('paid', 'Paid'),
            ExpenseBoardTab('rejected', 'Rejected'),
          ],
        ExpenseAudience.coordinator || ExpenseAudience.team => const [
            ExpenseBoardTab('pending', 'Pending'),
            ExpenseBoardTab('approved', 'Approved by Me'),
            ExpenseBoardTab('rejected', 'Rejected'),
          ],
        ExpenseAudience.finance => const [
            ExpenseBoardTab('pending', 'Pending Settlement'),
            ExpenseBoardTab('paid', 'Settled/Paid'),
            ExpenseBoardTab('history', 'Settlement History'),
          ],
      };
}
