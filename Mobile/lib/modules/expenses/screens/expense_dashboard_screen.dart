import 'package:flutter/material.dart';

import '../../auth/providers/auth_controller.dart';
import '../api/expense_api.dart';
import '../widgets/expense_board.dart';

class ExpenseDashboardScreen extends StatelessWidget {
  const ExpenseDashboardScreen({
    super.key,
    this.centerId,
    this.embedded = false,
    this.auth,
  });

  final int? centerId;
  final bool embedded;
  final AuthController? auth;

  @override
  Widget build(BuildContext context) {
    return ExpenseBoard(
      title: 'My Expenses',
      auth: auth,
      welcomeName: auth?.session?.displayName ?? '',
      embedded: embedded,
      showAddExpense: true,
      centerId: centerId,
      detailPrefix: '/expenses',
      reviewTabs: const {},
      tabs: const [
        ExpenseBoardTab('pending', 'Pending'),
        ExpenseBoardTab('approved', 'Approved'),
        ExpenseBoardTab('pending_payment', 'Pending Payment'),
        ExpenseBoardTab('paid', 'Paid'),
        ExpenseBoardTab('rejected', 'Rejected'),
      ],
      load: (tab) async {
        final data = await (await ExpenseApi.create()).mine();
        final counts = {
          for (final key in const ['pending', 'approved', 'pending_payment', 'paid', 'rejected'])
            key: data.claims.where((claim) => mineTabMatches(key, claim)).length,
        };
        return ExpenseBoardSnapshot(
          claims: data.claims.where((claim) => mineTabMatches(tab, claim)).toList(),
          counts: counts,
        );
      },
    );
  }
}

bool mineTabMatches(String key, ExpenseRecord claim) {
  final paid = claim.paymentStatus == 'paid';
  final approvedUnpaid = claim.status == 'approved' && !paid;
  return switch (key) {
    'pending' => claim.status.startsWith('pending') || claim.status == 'needs_resolution',
    'approved' || 'pending_payment' => approvedUnpaid,
    'paid' => paid,
    'rejected' => claim.status == 'rejected',
    _ => false,
  };
}
