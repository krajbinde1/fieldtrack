import 'package:fieldtrack/core/api/api_config.dart';
import 'package:fieldtrack/core/updates/app_version_info.dart';
import 'package:fieldtrack/core/utils/public_media_url.dart';
import 'package:fieldtrack/modules/auth/models/auth_session.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  test('uses the SkillNexus Cloud API and privacy pages', () {
    expect(ApiConfig.baseUrl, 'https://skillnexus.codevizor.com/api');
    expect(ApiConfig.privacyPolicyUrl, 'https://skillnexus.codevizor.com/privacy');
    expect(
      AppVersionInfo.permanentApkUrl,
      'https://skillnexus.codevizor.com/apk/paramfieldtrack-latest.apk',
    );
  });

  test('moves old production URLs to the new host and keeps others', () {
    expect(
      ApiConfig.migrateLegacyUrl(
        'https://fieldtrack.paramsocialfoundation.org/storage/employees/a.jpg?v=3',
      ),
      'https://skillnexus.codevizor.com/storage/employees/a.jpg?v=3',
    );
    expect(
      ApiConfig.migrateLegacyUrl('https://tile.openstreetmap.org/1/2/3.png'),
      'https://tile.openstreetmap.org/1/2/3.png',
    );
    expect(ApiConfig.migrateLegacyUrl(null), isNull);
    expect(ApiConfig.migrateLegacyUrl(''), '');
  });

  test('media, saved profile photos, and update links use the new host', () {
    expect(
      resolvePublicMediaUrl('https://fieldtrack.paramsocialfoundation.org/storage/attendance/in.jpg'),
      'https://skillnexus.codevizor.com/storage/attendance/in.jpg',
    );
    expect(
      resolvePublicMediaUrl('attendance/in.jpg'),
      'https://skillnexus.codevizor.com/storage/attendance/in.jpg',
    );

    final profile = EmployeeProfile.fromJson({
      'id': 1,
      'full_name': 'Demo',
      'profile_photo_url': 'https://fieldtrack.paramsocialfoundation.org/storage/p.jpg?v=1',
    });
    expect(profile.profilePhotoUrl, 'https://skillnexus.codevizor.com/storage/p.jpg?v=1');

    final update = AppVersionInfo.fromJson({
      'latest_version': '1.0.12',
      'latest_build': 22,
      'apk_url': 'https://fieldtrack.paramsocialfoundation.org/apk/paramfieldtrack-latest.apk',
      'force_update': true,
    });
    expect(update.apkUrl, 'https://skillnexus.codevizor.com/apk/paramfieldtrack-latest.apk');
  });
}
