# Device integration tests (isolated backend)

Run against a **staging or local** API only. Do not point demos at production.

```bash
cd Mobile
flutter pub get
flutter test integration_test -d <device_id> \
  --dart-define=API_BASE_URL=http://10.0.2.2:8000/api
```

Samsung SM S928B (when connected via USB debugging):

```bash
flutter devices
flutter test integration_test -d RZCY81VWFMF --dart-define=API_BASE_URL=<isolated-api>/api
```

Screenshots are written under the device app documents directory when tests call `binding.takeScreenshot`.

Restore `dart_defines/dev.json` to the live USB debug API after isolated runs.