import 'package:cached_network_image/cached_network_image.dart';
import 'package:flutter/material.dart';

import '../../core/api/api_config.dart';
import '../../core/design/app_colors.dart';

String profilePhotoInitials(String name) {
  final parts = name
      .trim()
      .split(RegExp(r'\s+'))
      .where((part) => part.isNotEmpty)
      .toList();
  if (parts.isEmpty) return '?';
  if (parts.length == 1) {
    return parts.first.substring(0, 1).toUpperCase();
  }
  return (parts.first.substring(0, 1) + parts.last.substring(0, 1)).toUpperCase();
}

enum ProfilePhotoAction { camera, gallery, crop, remove, cancel }

class ProfilePhotoActionSheet extends StatelessWidget {
  const ProfilePhotoActionSheet({super.key});

  @override
  Widget build(BuildContext context) {
    return SafeArea(
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          ListTile(
            leading: const Icon(Icons.photo_camera_outlined),
            title: const Text('Take Photo'),
            onTap: () => Navigator.pop(context, ProfilePhotoAction.camera),
          ),
          ListTile(
            leading: const Icon(Icons.photo_library_outlined),
            title: const Text('Choose from Gallery'),
            onTap: () => Navigator.pop(context, ProfilePhotoAction.gallery),
          ),
          ListTile(
            leading: const Icon(Icons.crop_rounded),
            title: const Text('Crop Photo'),
            onTap: () => Navigator.pop(context, ProfilePhotoAction.crop),
          ),
          ListTile(
            leading: const Icon(Icons.delete_outline_rounded),
            title: const Text('Remove Photo'),
            onTap: () => Navigator.pop(context, ProfilePhotoAction.remove),
          ),
          ListTile(
            leading: const Icon(Icons.close_rounded),
            title: const Text('Cancel'),
            onTap: () => Navigator.pop(context, ProfilePhotoAction.cancel),
          ),
        ],
      ),
    );
  }
}

String? normalizeProfilePhotoUrl(String? raw) {
  final migrated = ApiConfig.migrateLegacyUrl(raw?.trim());
  if (migrated == null || migrated.trim().isEmpty) return null;
  return migrated.trim();
}

class ProfilePhotoAvatar extends StatelessWidget {
  const ProfilePhotoAvatar({
    super.key,
    required this.name,
    this.photoUrl,
    this.radius = 24,
    this.backgroundColor,
    this.foregroundColor,
  });

  final String name;
  final String? photoUrl;
  final double radius;
  final Color? backgroundColor;
  final Color? foregroundColor;

  @override
  Widget build(BuildContext context) {
    final url = normalizeProfilePhotoUrl(photoUrl);
    final initials = profilePhotoInitials(name);
    final bg = backgroundColor ?? AppColors.primary.withValues(alpha: 0.12);
    final fg = foregroundColor ?? AppColors.primary;

    return CircleAvatar(
      radius: radius,
      backgroundColor: bg,
      child: url == null
          ? Text(
              initials,
              style: TextStyle(
                color: fg,
                fontWeight: FontWeight.w700,
                fontSize: radius * 0.72,
              ),
            )
          : ClipOval(
              child: CachedNetworkImage(
                imageUrl: url,
                cacheKey: url,
                width: radius * 2,
                height: radius * 2,
                fit: BoxFit.cover,
                placeholder: (_, _) => Text(
                  initials,
                  style: TextStyle(
                    color: fg,
                    fontWeight: FontWeight.w700,
                    fontSize: radius * 0.72,
                  ),
                ),
                errorWidget: (_, _, _) => Text(
                  initials,
                  style: TextStyle(
                    color: fg,
                    fontWeight: FontWeight.w700,
                    fontSize: radius * 0.72,
                  ),
                ),
              ),
            ),
    );
  }
}
