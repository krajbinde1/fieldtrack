import 'dart:convert';

import 'package:fieldtrack/core/updates/app_update_store.dart';
import 'package:fieldtrack/core/updates/app_version_info.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:shared_preferences/shared_preferences.dart';

void main() {
  test('reads the /api/app-version payload', () {
    final info = AppVersionInfo.fromJson({
      'success': true,
      'latest_version': '1.0.13',
      'latest_build': 22,
      'apk_url': 'https://skillnexus.codevizor.com/apk/paramfieldtrack-latest.apk',
      'force_update': true,
      'message': 'Please update.',
    });

    expect(info.latestVersion, '1.0.13');
    expect(info.latestBuild, 22);
    expect(info.forceUpdate, isTrue);
    expect(info.message, 'Please update.');
    expect(info.apkUrl, 'https://skillnexus.codevizor.com/apk/paramfieldtrack-latest.apk');
    expect(AppVersionInfo.permanentApkUrl, 'https://skillnexus.codevizor.com/apk/skillnexus-latest.apk');
    expect(AppVersionInfo.legacyApkUrl, 'https://skillnexus.codevizor.com/apk/paramfieldtrack-latest.apk');
  });

  test('accepts nested data, string builds, and missing apk urls', () {
    final info = AppVersionInfo.fromJson({
      'data': {
        'latest_version': '1.0.13',
        'latest_build': '22',
        'apk_url': '',
        'force_update': '1',
      },
    });

    expect(info.latestBuild, 22);
    expect(info.forceUpdate, isTrue);
    expect(info.apkUrl, AppVersionInfo.permanentApkUrl);
    expect(AppVersionInfo.fromJson({'force_update': 0}).forceUpdate, isFalse);
  });

  test('a force update saved by an older build is read with the new download host', () async {
    SharedPreferences.setMockInitialValues({
      'paramfieldtrack_confirmed_app_update': jsonEncode({
        'latest_version': '1.0.11',
        'latest_build': 17,
        'apk_url': 'https://fieldtrack.paramsocialfoundation.org/apk/paramfieldtrack-latest.apk',
        'force_update': true,
        'message': 'Please update.',
      }),
      'paramfieldtrack_skipped_app_update_build': 16,
    });
    final store = AppUpdateStore();

    final confirmed = await store.readConfirmed();
    expect(confirmed, isNotNull);
    expect(confirmed!.latestBuild, 17);
    expect(confirmed.forceUpdate, isTrue);
    expect(confirmed.apkUrl, 'https://skillnexus.codevizor.com/apk/paramfieldtrack-latest.apk');
    expect(await store.readSkippedBuild(), 16);

    await store.saveConfirmed(confirmed);
    final again = await store.readConfirmed();
    expect(again!.toJson(), confirmed.toJson());
  });
}
