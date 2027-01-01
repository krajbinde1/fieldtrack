import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';

import '../../../core/design/app_colors.dart';
import '../../../core/design/app_spacing.dart';
import '../../profile/profile_photo.dart';
import '../models/auth_session.dart';
import '../providers/auth_controller.dart';

Future<void> showAccountSwitchSheet(
  BuildContext context,
  AuthController auth,
) {
  return showModalBottomSheet<void>(
    context: context,
    showDragHandle: true,
    isScrollControlled: true,
    builder: (sheetContext) => AccountSwitchSheet(
      auth: auth,
      parentContext: context,
    ),
  );
}

class AccountSwitchButton extends StatelessWidget {
  const AccountSwitchButton({super.key, required this.auth});

  final AuthController auth;

  @override
  Widget build(BuildContext context) {
    if (!auth.canShowAccountSwitcher) return const SizedBox.shrink();
    return IconButton(
      tooltip: 'Switch Account',
      onPressed: () => showAccountSwitchSheet(context, auth),
      icon: const Icon(Icons.switch_account_rounded, color: Color(0xFF163D70)),
    );
  }
}

class AccountSwitchSheet extends StatelessWidget {
  const AccountSwitchSheet({
    super.key,
    required this.auth,
    required this.parentContext,
  });

  final AuthController auth;
  final BuildContext parentContext;

  @override
  Widget build(BuildContext context) {
    return ListenableBuilder(
      listenable: auth,
      builder: (context, _) {
        final accounts = auth.savedAccountSessions;
        return SafeArea(
          child: Padding(
            padding: const EdgeInsets.fromLTRB(
              AppSpacing.lg,
              0,
              AppSpacing.lg,
              AppSpacing.lg,
            ),
            child: Column(
              mainAxisSize: MainAxisSize.min,
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                Text(
                  'Switch Account',
                  style: Theme.of(context).textTheme.titleMedium?.copyWith(
                        fontWeight: FontWeight.w800,
                      ),
                ),
                const SizedBox(height: AppSpacing.sm),
                ...accounts.map(
                  (session) => _AccountTile(
                    session: session,
                    active: auth.session?.user.id == session.user.id,
                    expired: auth.isAccountExpired(session.user.id),
                    onTap: () async {
                      final router = GoRouter.of(parentContext);
                      Navigator.pop(context);
                      if (auth.isAccountExpired(session.user.id)) {
                        if (parentContext.mounted) {
                          await showReauthenticateAccountDialog(
                            parentContext,
                            auth,
                            session,
                          );
                        }
                        return;
                      }
                      final switched = await auth.switchAccount(session.user.id);
                      if (switched) {
                        router.go('/dashboard');
                      }
                    },
                  ),
                ),
                if (auth.canAddFinanceAccount) ...[
                  const SizedBox(height: AppSpacing.sm),
                  OutlinedButton.icon(
                    icon: const Icon(Icons.person_add_alt_1_rounded),
                    label: const Text('Add Account'),
                    onPressed: () async {
                      Navigator.pop(context);
                      if (parentContext.mounted) {
                        await showAddFinanceAccountDialog(parentContext, auth);
                      }
                    },
                  ),
                ],
                if (auth.hasAdditionalAccount) ...[
                  const SizedBox(height: AppSpacing.sm),
                  TextButton.icon(
                    icon: const Icon(Icons.person_remove_outlined),
                    label: const Text('Remove Additional Account'),
                    onPressed: auth.loading
                        ? null
                        : () async {
                            final router = GoRouter.of(parentContext);
                            Navigator.pop(context);
                            await auth.removeAdditionalAccount();
                            router.go('/dashboard');
                          },
                  ),
                ],
              ],
            ),
          ),
        );
      },
    );
  }
}

class _AccountTile extends StatelessWidget {
  const _AccountTile({
    required this.session,
    required this.active,
    required this.expired,
    required this.onTap,
  });

  final AuthSession session;
  final bool active;
  final bool expired;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final name = session.displayName.trim().isNotEmpty
        ? session.displayName
        : session.user.roleLabel;
    return ListTile(
      contentPadding: EdgeInsets.zero,
      leading: ProfilePhotoAvatar(
        name: name,
        photoUrl: session.profilePhotoUrl,
        radius: 22,
      ),
      title: Text(name, maxLines: 1, overflow: TextOverflow.ellipsis),
      subtitle: Text(
        expired ? '${session.user.roleLabel} · Sign in required' : session.user.roleLabel,
      ),
      trailing: active
          ? const Icon(Icons.check_circle_rounded, color: AppColors.primary)
          : const Icon(Icons.chevron_right_rounded),
      onTap: active ? null : onTap,
    );
  }
}

Future<void> showReauthenticateAccountDialog(
  BuildContext context,
  AuthController auth,
  AuthSession session,
) async {
  final password = TextEditingController();
  final confirmed = await showDialog<bool>(
    context: context,
    builder: (context) {
      return AlertDialog(
        title: Text('Sign in to ${session.user.roleLabel}'),
        content: TextField(
          controller: password,
          obscureText: true,
          decoration: const InputDecoration(labelText: 'Password'),
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(context, false),
            child: const Text('Cancel'),
          ),
          FilledButton(
            onPressed: () => Navigator.pop(context, true),
            child: const Text('Sign In'),
          ),
        ],
      );
    },
  );
  final secret = password.text;
  password.dispose();
  if (confirmed != true || !context.mounted) return;
  final ok = await auth.reauthenticateAccount(session.user.id, secret);
  if (!context.mounted) return;
  ScaffoldMessenger.maybeOf(context)?.showSnackBar(
    SnackBar(
      content: Text(
        ok
            ? 'Account signed in.'
            : (auth.message ?? 'Unable to sign in to that account.'),
      ),
    ),
  );
  if (ok) context.go('/dashboard');
}

Future<void> showAddFinanceAccountDialog(
  BuildContext context,
  AuthController auth,
) async {
  final loginId = TextEditingController();
  final password = TextEditingController();
  final added = await showDialog<bool>(
    context: context,
    builder: (context) {
      return AlertDialog(
        title: const Text('Add Finance Account'),
        content: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            TextField(
              controller: loginId,
              decoration: const InputDecoration(labelText: 'Finance Login ID'),
              textInputAction: TextInputAction.next,
            ),
            const SizedBox(height: 12),
            TextField(
              controller: password,
              obscureText: true,
              decoration: const InputDecoration(labelText: 'Password'),
            ),
          ],
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(context, false),
            child: const Text('Cancel'),
          ),
          FilledButton(
            onPressed: () => Navigator.pop(context, true),
            child: const Text('Add Account'),
          ),
        ],
      );
    },
  );
  final id = loginId.text.trim();
  final secret = password.text;
  loginId.dispose();
  password.dispose();
  if (added != true || !context.mounted) return;
  final ok = await auth.addFinanceAccount(id, secret);
  if (!context.mounted) return;
  final messenger = ScaffoldMessenger.maybeOf(context);
  messenger?.showSnackBar(
    SnackBar(
      content: Text(
        ok
            ? 'Finance account added.'
            : (auth.message ?? 'Unable to add the Finance account.'),
      ),
    ),
  );
}
