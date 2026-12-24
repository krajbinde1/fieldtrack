import 'package:fieldtrack/core/design/app_theme.dart';
import 'package:fieldtrack/modules/auth/api/auth_api.dart';
import 'package:fieldtrack/modules/auth/models/auth_session.dart';
import 'package:fieldtrack/modules/profile/profile_photo.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  test('profile photo initials use the first and last name letters', () {
    expect(profilePhotoInitials('Emp A'), 'EA');
    expect(profilePhotoInitials('Admin'), 'A');
    expect(profilePhotoInitials('  '), '?');
  });

  test('login payload keeps employee photos for older mobile clients', () {
    final session = AuthSession.fromJson({
      'token': 'token-1',
      'user': {
        'id': 9,
        'employee_id': 4,
        'login_id': '9000000001',
        'name': 'Emp A',
        'role': 'employee',
        'role_label': 'Employee',
        'must_change_password': false,
      },
      'employee': {
        'id': 4,
        'employee_code': 'E1',
        'full_name': 'Emp A',
        'mobile': '9000000001',
        'department': 'Ops',
        'designation': 'Trainer',
        'base_location': 'Pune',
        'profile_photo_url': 'https://skillnexus.codevizor.com/storage/employees/profile-photos/a.jpg?v=1',
        'active': true,
      },
    });

    expect(session.profilePhotoUrl, contains('profile-photos/a.jpg'));
    expect(session.user.profilePhotoUrl, session.employee.profilePhotoUrl);
  });

  test('admin session can store a user profile photo without an employee record', () {
    final session = AuthSession.fromJson({
      'token': 'token-2',
      'user': {
        'id': 1,
        'employee_id': 0,
        'login_id': 'admin',
        'name': 'Admin User',
        'role': 'admin',
        'role_label': 'Admin',
        'must_change_password': false,
        'profile_photo_url': 'https://skillnexus.codevizor.com/storage/employees/profile-photos/admin.jpg?v=2',
      },
      'employee': null,
    });

    expect(session.employee.id, 0);
    expect(session.displayName, 'Admin User');
    expect(session.profilePhotoUrl, contains('admin.jpg'));

    final cleared = session.applyProfilePhoto(profilePhotoUrl: null);
    expect(cleared.profilePhotoUrl, isNull);
  });

  test('photo upload response stays compatible with employee-only payloads', () {
    final payload = ProfilePhotoPayload.fromJson({
      'success': true,
      'message': 'Profile photo updated.',
      'employee': {
        'id': 4,
        'employee_code': 'E1',
        'full_name': 'Emp A',
        'mobile': '9000000001',
        'department': 'Ops',
        'designation': 'Trainer',
        'base_location': 'Pune',
        'profile_photo_url': 'https://example.test/photo.jpg?v=9',
        'active': true,
      },
    });

    expect(payload.employee?.profilePhotoUrl, contains('photo.jpg'));
    expect(payload.profilePhotoUrl, contains('photo.jpg'));
  });

  testWidgets('profile avatar shows initials when no photo is available', (
    tester,
  ) async {
    await tester.pumpWidget(
      MaterialApp(
        theme: AppTheme.light(),
        home: const Scaffold(
          body: ProfilePhotoAvatar(name: 'Center Manager', radius: 32),
        ),
      ),
    );

    expect(find.text('CM'), findsOneWidget);
  });

  testWidgets('profile photo actions include camera gallery crop remove and cancel', (
    tester,
  ) async {
    ProfilePhotoAction? selected;
    await tester.pumpWidget(
      MaterialApp(
        theme: AppTheme.light(),
        home: Scaffold(
          body: Builder(
            builder: (context) => TextButton(
              onPressed: () async {
                selected = await showModalBottomSheet<ProfilePhotoAction>(
                  context: context,
                  builder: (_) => const ProfilePhotoActionSheet(),
                );
              },
              child: const Text('Open actions'),
            ),
          ),
        ),
      ),
    );

    await tester.tap(find.text('Open actions'));
    await tester.pumpAndSettle();

    expect(find.text('Take Photo'), findsOneWidget);
    expect(find.text('Choose from Gallery'), findsOneWidget);
    expect(find.text('Crop Photo'), findsOneWidget);
    expect(find.text('Remove Photo'), findsOneWidget);
    expect(find.text('Cancel'), findsOneWidget);

    await tester.tap(find.text('Choose from Gallery'));
    await tester.pumpAndSettle();
    expect(selected, ProfilePhotoAction.gallery);
  });
}
