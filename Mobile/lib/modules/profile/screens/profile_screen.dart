import 'dart:io';

import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import 'package:image_picker/image_picker.dart';
import 'package:url_launcher/url_launcher.dart';
import '../../../core/api/api_config.dart';
import '../../../core/brand/brand.dart';
import '../../../core/design/app_colors.dart';
import '../../../core/design/app_spacing.dart';
import '../../../core/widgets/app_version_label.dart';
import '../../../core/widgets/design/pg_brand.dart';
import '../../../core/widgets/design/pg_card.dart';
import '../../../core/widgets/design/pg_scaffold.dart';
import '../../auth/models/auth_session.dart';
import '../../auth/providers/auth_controller.dart';
import '../../auth/widgets/account_switch_sheet.dart';
import '../profile_photo.dart';
import 'profile_photo_crop_screen.dart';

class ProfileScreen extends StatefulWidget {
  const ProfileScreen({super.key, required this.auth});
  final AuthController auth;

  @override
  State<ProfileScreen> createState() => _ProfileScreenState();
}

class _ProfileScreenState extends State<ProfileScreen> {
  String? _draftPath;

  bool get _busy => widget.auth.loading || widget.auth.photoBusy;

  Future<void> _openPhotoActions() async {
    if (_busy) return;
    final action = await showModalBottomSheet<ProfilePhotoAction>(
      context: context,
      showDragHandle: true,
      builder: (context) => const ProfilePhotoActionSheet(),
    );
    if (!mounted || action == null || action == ProfilePhotoAction.cancel) return;
    switch (action) {
      case ProfilePhotoAction.camera:
        await _pickAndPreview(ImageSource.camera);
      case ProfilePhotoAction.gallery:
        await _pickAndPreview(ImageSource.gallery);
      case ProfilePhotoAction.crop:
        await _cropCurrent();
      case ProfilePhotoAction.remove:
        await _removePhoto();
      case ProfilePhotoAction.cancel:
        break;
    }
  }

  Future<void> _pickAndPreview(ImageSource source) async {
    try {
      final image = await ImagePicker().pickImage(
        source: source,
        imageQuality: 90,
        maxWidth: 1800,
      );
      if (image == null || !mounted) return;
      await _previewAndSave(image.path);
    } catch (_) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          content: Text(
            source == ImageSource.camera
                ? 'Unable to open the camera.'
                : 'Unable to open the gallery.',
          ),
        ),
      );
    }
  }

  Future<void> _cropCurrent() async {
    final path = _draftPath;
    if (path == null) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(
          content: Text('Take or choose a photo first, then crop it.'),
        ),
      );
      return;
    }
    await _previewAndSave(path, cropFirst: true);
  }

  Future<void> _previewAndSave(String path, {bool cropFirst = false}) async {
    var currentPath = path;
    if (cropFirst) {
      final cropped = await Navigator.push<String>(
        context,
        MaterialPageRoute(
          builder: (_) => ProfilePhotoCropScreen(imagePath: currentPath),
        ),
      );
      if (cropped == null || !mounted) return;
      currentPath = cropped;
    }

    setState(() => _draftPath = currentPath);
    final action = await showDialog<String>(
      context: context,
      builder: (context) => AlertDialog(
        title: const Text('Preview photo'),
        content: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            ClipOval(
              child: Image.file(
                File(currentPath),
                width: 160,
                height: 160,
                fit: BoxFit.cover,
              ),
            ),
            const SizedBox(height: 12),
            const Text('Save this photo to your profile?'),
          ],
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(context, 'cancel'),
            child: const Text('Cancel'),
          ),
          TextButton(
            onPressed: () => Navigator.pop(context, 'crop'),
            child: const Text('Crop Photo'),
          ),
          FilledButton(
            onPressed: () => Navigator.pop(context, 'save'),
            child: const Text('Save'),
          ),
        ],
      ),
    );
    if (!mounted) return;
    if (action == 'crop') {
      await _previewAndSave(currentPath, cropFirst: true);
      return;
    }
    if (action != 'save') {
      setState(() => _draftPath = null);
      return;
    }

    final success = await widget.auth.updateProfilePhoto(currentPath);
    if (!mounted) return;
    setState(() => _draftPath = null);
    ScaffoldMessenger.of(context).showSnackBar(
      SnackBar(
        content: Text(
          success
              ? 'Profile photo updated.'
              : (widget.auth.message ?? 'Unable to update profile photo.'),
        ),
      ),
    );
  }

  Future<void> _removePhoto() async {
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: const Text('Remove photo'),
        content: const Text('Remove your profile photo?'),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(context, false),
            child: const Text('Cancel'),
          ),
          FilledButton(
            onPressed: () => Navigator.pop(context, true),
            child: const Text('Remove Photo'),
          ),
        ],
      ),
    );
    if (confirmed != true || !mounted) return;
    final success = await widget.auth.removeProfilePhoto();
    if (!mounted) return;
    ScaffoldMessenger.of(context).showSnackBar(
      SnackBar(
        content: Text(
          success
              ? 'Profile photo removed.'
              : (widget.auth.message ?? 'Unable to remove profile photo.'),
        ),
      ),
    );
  }

  Widget _photoHeader({
    required String name,
    required String role,
    required String? photoUrl,
  }) {
    final busy = _busy;
    return Column(
      children: [
        Center(
          child: GestureDetector(
            onTap: busy ? null : _openPhotoActions,
            child: Stack(
              alignment: Alignment.bottomRight,
              children: [
                Container(
                  decoration: BoxDecoration(
                    shape: BoxShape.circle,
                    border: Border.all(
                      color: AppColors.primary.withValues(alpha: 0.3),
                      width: 3,
                    ),
                  ),
                  child: ProfilePhotoAvatar(
                    name: name,
                    photoUrl: photoUrl,
                    radius: 52,
                  ),
                ),
                Container(
                  width: 36,
                  height: 36,
                  decoration: BoxDecoration(
                    color: AppColors.primary,
                    shape: BoxShape.circle,
                    border: Border.all(color: Colors.white, width: 2),
                  ),
                  child: const Icon(
                    Icons.camera_alt_rounded,
                    size: 18,
                    color: Colors.white,
                  ),
                ),
              ],
            ),
          ),
        ),
        if (busy) ...[
          const SizedBox(height: AppSpacing.sm),
          Padding(
            padding: const EdgeInsets.symmetric(horizontal: 48),
            child: LinearProgressIndicator(
              value: widget.auth.photoProgress,
            ),
          ),
          const SizedBox(height: 6),
          Text(
            widget.auth.photoProgress == null
                ? 'Updating photo...'
                : 'Uploading ${(widget.auth.photoProgress! * 100).clamp(0, 100).toStringAsFixed(0)}%',
            style: Theme.of(context).textTheme.bodySmall,
          ),
        ],
        const SizedBox(height: AppSpacing.sm),
        Center(
          child: TextButton(
            onPressed: busy ? null : _openPhotoActions,
            child: const Text('Change photo'),
          ),
        ),
        Center(
          child: Text(
            name,
            textAlign: TextAlign.center,
            style: Theme.of(context).textTheme.headlineSmall?.copyWith(
              fontWeight: FontWeight.w800,
            ),
          ),
        ),
        Center(
          child: Text(
            role,
            style: Theme.of(context).textTheme.bodyMedium?.copyWith(
              color: AppColors.textSecondary,
            ),
          ),
        ),
      ],
    );
  }

  @override
  Widget build(BuildContext context) {
    return ListenableBuilder(
      listenable: widget.auth,
      builder: (context, _) {
        final employee = widget.auth.session?.employee;
        final user = widget.auth.session?.user;
        if (employee == null || employee.id == 0) {
          return _settingsProfile(context, user);
        }

        final rows = <(String, String)>[
          ('Employee Code', employee.employeeCode),
          ('Full Name', employee.fullName),
          ('Mobile Number', employee.mobile),
          ('Email', employee.email ?? '—'),
          ('Department', employee.department),
          ('Designation', employee.designation),
          if (employee.staffRoleLabel != null &&
              employee.staffRoleLabel!.trim().isNotEmpty)
            ('Login Role', employee.staffRoleLabel!),
          ('Reporting Manager', employee.reportingManager ?? '—'),
          ('Base Location', employee.baseLocation),
          ('Joining Date', employee.joiningDate ?? '—'),
          ('Active Status', employee.active ? 'Active' : 'Inactive'),
        ];
        final displayName = widget.auth.session?.displayName.trim().isNotEmpty == true
            ? widget.auth.session!.displayName
            : employee.fullName;
        final roleLabel = (employee.staffRoleLabel ?? '').trim().isNotEmpty
            ? employee.staffRoleLabel!
            : widget.auth.userRole.label;

        return PgPageScaffold(
          auth: widget.auth,
          title: 'My Profile',
          showBack: false,
          body: ListView(
            padding: const EdgeInsets.all(AppSpacing.screenPadding),
            children: [
              _photoHeader(
                name: displayName,
                role: roleLabel,
                photoUrl: widget.auth.session?.profilePhotoUrl,
              ),
              const SizedBox(height: AppSpacing.lg),
              PgCard(
                padding: EdgeInsets.zero,
                child: Column(
                  children: rows.map((row) {
                    return ListTile(
                      title: Text(
                        row.$1,
                        style: Theme.of(context).textTheme.labelMedium
                            ?.copyWith(color: AppColors.textSecondary),
                      ),
                      subtitle: Text(
                        row.$2,
                        style: Theme.of(context).textTheme.bodyLarge?.copyWith(
                          fontWeight: FontWeight.w600,
                        ),
                      ),
                    );
                  }).toList(),
                ),
              ),
              const SizedBox(height: AppSpacing.lg),
              OutlinedButton.icon(
                icon: const Icon(Icons.password_outlined),
                label: const Text('Change Password'),
                onPressed: () => context.push('/change-password'),
              ),
              const SizedBox(height: AppSpacing.sm),
              const _PrivacyActions(),
              const SizedBox(height: AppSpacing.sm),
              _AccountManagementActions(auth: widget.auth),
              const SizedBox(height: AppSpacing.lg),
              const _AboutApplication(),
              const SizedBox(height: AppSpacing.sm),
              const AppVersionLabel(),
            ],
          ),
        );
      },
    );
  }

  Widget _settingsProfile(BuildContext context, AuthUser? user) {
    final displayName = widget.auth.session?.displayName.trim() ?? '';
    final name = displayName.isNotEmpty
        ? displayName
        : (user?.name?.trim().isNotEmpty == true
            ? user!.name!.trim()
            : widget.auth.userRole.label);
    final rows = <(String, String)>[
      ('Full Name', name),
      ('Login ID', user?.loginId ?? '—'),
      ('Role', widget.auth.userRole.label),
    ];

    return PgPageScaffold(
      auth: widget.auth,
      title: 'My Profile',
      showBack: false,
      body: ListView(
        padding: const EdgeInsets.all(AppSpacing.screenPadding),
        children: [
          _photoHeader(
            name: name,
            role: widget.auth.userRole.label,
            photoUrl: widget.auth.session?.profilePhotoUrl,
          ),
          const SizedBox(height: AppSpacing.lg),
          PgCard(
            padding: EdgeInsets.zero,
            child: Column(
              children: rows.map((row) {
                return ListTile(
                  title: Text(
                    row.$1,
                    style: Theme.of(context).textTheme.labelMedium
                        ?.copyWith(color: AppColors.textSecondary),
                  ),
                  subtitle: Text(
                    row.$2,
                    style: Theme.of(context).textTheme.bodyLarge?.copyWith(
                          fontWeight: FontWeight.w600,
                        ),
                  ),
                );
              }).toList(),
            ),
          ),
          const SizedBox(height: AppSpacing.lg),
          OutlinedButton.icon(
            icon: const Icon(Icons.password_outlined),
            label: const Text('Change Password'),
            onPressed: () => context.push('/change-password'),
          ),
          const SizedBox(height: AppSpacing.sm),
          const _PrivacyActions(),
          const SizedBox(height: AppSpacing.sm),
          _AccountManagementActions(auth: widget.auth),
          const SizedBox(height: AppSpacing.lg),
          const _AboutApplication(),
          const SizedBox(height: AppSpacing.sm),
          const AppVersionLabel(),
        ],
      ),
    );
  }
}

class _AccountManagementActions extends StatelessWidget {
  const _AccountManagementActions({required this.auth});

  final AuthController auth;

  @override
  Widget build(BuildContext context) {
    final multi = auth.canShowAccountSwitcher;
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        if (multi) ...[
          OutlinedButton.icon(
            icon: const Icon(Icons.switch_account_rounded),
            label: const Text('Switch Account'),
            onPressed: () => showAccountSwitchSheet(context, auth),
          ),
          const SizedBox(height: AppSpacing.sm),
          if (auth.canAddFinanceAccount)
            OutlinedButton.icon(
              icon: const Icon(Icons.person_add_alt_1_rounded),
              label: const Text('Add Account'),
              onPressed: () => showAddFinanceAccountDialog(context, auth),
            ),
          if (auth.canAddFinanceAccount) const SizedBox(height: AppSpacing.sm),
          if (auth.hasAdditionalAccount)
            OutlinedButton.icon(
              icon: const Icon(Icons.person_remove_outlined),
              label: const Text('Remove Additional Account'),
              onPressed: auth.loading
                  ? null
                  : () async {
                      await auth.removeAdditionalAccount();
                      if (context.mounted) context.go('/dashboard');
                    },
            ),
          if (auth.hasAdditionalAccount) const SizedBox(height: AppSpacing.sm),
        ],
        FilledButton.icon(
          style: FilledButton.styleFrom(backgroundColor: AppColors.error),
          icon: const Icon(Icons.logout_rounded),
          label: Text(multi ? 'Logout Current Account' : 'Logout'),
          onPressed: auth.loading ? null : () async => auth.logout(),
        ),
        if (multi) ...[
          const SizedBox(height: AppSpacing.sm),
          OutlinedButton.icon(
            icon: const Icon(Icons.logout_rounded),
            label: const Text('Logout All Accounts'),
            onPressed: auth.loading ? null : () async => auth.logoutAll(),
          ),
        ],
      ],
    );
  }
}

class _PrivacyActions extends StatelessWidget {
  const _PrivacyActions();

  @override
  Widget build(BuildContext context) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        OutlinedButton.icon(
          icon: const Icon(Icons.privacy_tip_outlined),
          label: const Text('Privacy Policy'),
          onPressed: () => launchUrl(
            Uri.parse(ApiConfig.privacyPolicyUrl),
            mode: LaunchMode.externalApplication,
          ),
        ),
        const SizedBox(height: AppSpacing.sm),
        OutlinedButton.icon(
          icon: const Icon(Icons.person_remove_outlined),
          label: const Text('Request account deletion'),
          onPressed: () => context.push('/profile/account-deletion'),
        ),
      ],
    );
  }
}

class _AboutApplication extends StatelessWidget {
  const _AboutApplication();

  @override
  Widget build(BuildContext context) {
    return PgCard(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          const PgBrandMark(size: 48, showShadow: false),
          const SizedBox(height: 8),
          Text(Brand.productName, style: Theme.of(context).textTheme.titleMedium),
          const SizedBox(height: 4),
          Text(Brand.tagline),
          const SizedBox(height: 4),
          Text(Brand.description, style: Theme.of(context).textTheme.bodySmall),
          const SizedBox(height: 4),
          Text(Brand.developer, style: Theme.of(context).textTheme.bodySmall),
          const SizedBox(height: 8),
          Text('Support: ${Brand.supportEmail}', style: Theme.of(context).textTheme.bodySmall),
          Text(Brand.supportPhone, style: Theme.of(context).textTheme.bodySmall),
          Text(Brand.officeAddress, style: Theme.of(context).textTheme.bodySmall),
        ],
      ),
    );
  }
}
