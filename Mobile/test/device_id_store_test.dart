import 'package:fieldtrack/core/storage/device_id_store.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:shared_preferences/shared_preferences.dart';

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();

  setUp(() {
    SharedPreferences.setMockInitialValues({});
    FlutterSecureStorage.setMockInitialValues({});
  });

  test('android identity prefers the stable id and keeps the legacy uuid', () async {
    FlutterSecureStorage.setMockInitialValues({
      'paramgold_installation_id': 'legacy-installation-uuid',
    });
    final store = DeviceIdStore(
      androidIdReader: () async => 'A1B2C3D4E5F60718',
    );

    final identity = await store.identity();
    expect(identity.primary, 'aid:a1b2c3d4e5f60718');
    expect(identity.stable, 'aid:a1b2c3d4e5f60718');
    expect(identity.legacy, 'legacy-installation-uuid');
    expect(identity.loginFields['legacy_device_id'], 'legacy-installation-uuid');
  });

  test('the same android id is reused after a simulated restart', () async {
    final store = DeviceIdStore(
      androidIdReader: () async => 'a1b2c3d4e5f60718',
    );
    final first = await store.identity();
    final second = DeviceIdStore(
      androidIdReader: () async => 'a1b2c3d4e5f60718',
    );
    expect((await second.identity()).primary, first.primary);
  });

  test('buggy or missing android ids fall back to the stored installation id', () async {
    FlutterSecureStorage.setMockInitialValues({
      'paramgold_installation_id': 'legacy-installation-uuid',
    });
    final store = DeviceIdStore(
      androidIdReader: () async => '9774d56d682e549c',
    );

    final identity = await store.identity();
    expect(identity.primary, 'legacy-installation-uuid');
    expect(identity.stable, isNull);
  });
}
