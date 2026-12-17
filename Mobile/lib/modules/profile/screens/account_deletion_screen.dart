import 'package:flutter/material.dart';
import 'package:url_launcher/url_launcher.dart';

import '../../../core/api/api_config.dart';
import '../../../core/design/app_colors.dart';
import '../../../core/design/app_spacing.dart';
import '../../../core/widgets/design/pg_scaffold.dart';
import '../../auth/providers/auth_controller.dart';

class AccountDeletionScreen extends StatefulWidget {
  const AccountDeletionScreen({super.key, required this.auth});

  final AuthController auth;

  @override
  State<AccountDeletionScreen> createState() => _AccountDeletionScreenState();
}

class _AccountDeletionScreenState extends State<AccountDeletionScreen> {
  bool busy = false;

  Future<void> _submit() async {
    if (busy) return;
    setState(() => busy = true);
    try {
      final message = await widget.auth.requestAccountDeletion();
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(message)));
    } catch (error) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text('$error')));
    } finally {
      if (mounted) setState(() => busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final webRequest = ApiConfig.privacyPolicyUrl.replaceFirst(
      RegExp(r'/privacy$'),
      '/privacy/account-deletion',
    );
    return PgPageScaffold(
      auth: widget.auth,
      title: 'Delete account',
      showBack: true,
      body: ListView(
        padding: const EdgeInsets.all(AppSpacing.screenPadding),
        children: [
          Text(
            'Request deletion of this SkillNexus login.',
            style: Theme.of(context).textTheme.titleMedium?.copyWith(
              color: AppColors.primary,
              fontWeight: FontWeight.w800,
            ),
          ),
          const SizedBox(height: AppSpacing.md),
          const Text(
            'Submitting this request does not immediately delete the login or its records. An administrator reviews it. Payroll, attendance, route history, expenses, admissions, and other financial records are kept where the organization must retain them. The application does not define the legal retention period. That period has to be confirmed by the organization.',
          ),
          const SizedBox(height: AppSpacing.md),
          const Text(
            'हा विनंती पाठवल्याने लॉगिन किंवा नोंदी लगेच हटत नाहीत. प्रशासक ती तपासतो. पगार, उपस्थिती, मार्ग, खर्च आणि आर्थिक नोंदी संस्थेला ठेवाव्या लागतील तिथे ठेवल्या जातात.',
          ),
          const SizedBox(height: AppSpacing.lg),
          FilledButton(
            style: FilledButton.styleFrom(
              backgroundColor: AppColors.primary,
              minimumSize: const Size.fromHeight(48),
            ),
            onPressed: busy ? null : _submit,
            child: Text(busy ? 'Submitting...' : 'Submit deletion request'),
          ),
          const SizedBox(height: AppSpacing.sm),
          TextButton(
            onPressed: () => launchUrl(
              Uri.parse(webRequest),
              mode: LaunchMode.externalApplication,
            ),
            child: const Text('Open the web deletion request'),
          ),
        ],
      ),
    );
  }
}
