/// Production API base URL used by release builds and debug builds without an override.
const String productionApiBaseUrl = 'https://skillnexus.codevizor.com/api';

/// Set only for local/device debugging, e.g.
/// `--dart-define=SKILLNEXUS_API_BASE_URL=http://127.0.0.1:8000/api`
/// (with USB: `adb reverse tcp:8000 tcp:8000` and Laravel on 127.0.0.1:8000)
/// or `--dart-define-from-file=dart_defines/dev.json`.
const String _apiBaseFromEnvironment = String.fromEnvironment(
  'SKILLNEXUS_API_BASE_URL',
  defaultValue: '',
);

/// True for USB side-by-side debug (`com.param.fieldtrack.dev`) via `dev.json`.
const String _usbDebugFromEnvironment = String.fromEnvironment(
  'SKILLNEXUS_USB_DEBUG',
  defaultValue: '',
);

/// Earlier production hosts. Sessions and queued records saved by older builds
/// can still hold absolute URLs on these hosts.
const Set<String> legacyProductionHosts = {
  'fieldtrack.paramsocialfoundation.org',
};

class ApiConfig {
  /// Production unless [SKILLNEXUS_API_BASE_URL] is passed at compile time (debug only).
  static String get baseUrl {
    final override = _apiBaseFromEnvironment.trim();
    if (override.isNotEmpty) {
      return override;
    }
    return productionApiBaseUrl;
  }

  /// True when a non-production API host was compiled in (local backend configs).
  static bool get usesDevelopmentApi =>
      _apiBaseFromEnvironment.trim().isNotEmpty &&
      baseUrl != productionApiBaseUrl;

  /// USB debug install; keeps Firebase off for `.dev` unless registered in Firebase.
  static bool get isUsbDebugBuild =>
      const {'true', '1', 'yes'}.contains(
        _usbDebugFromEnvironment.trim().toLowerCase(),
      );

  /// Privacy page on the same server as the API. Not the proposed public site.
  static String get privacyPolicyUrl {
    final api = baseUrl;
    final origin = api.endsWith('/api') ? api.substring(0, api.length - 4) : api;
    return '$origin/privacy';
  }

  /// Moves an absolute URL on a legacy production host to the current API host.
  static String? migrateLegacyUrl(String? raw) {
    final value = raw?.trim();
    if (value == null || value.isEmpty) return raw;
    final uri = Uri.tryParse(value);
    if (uri == null || !legacyProductionHosts.contains(uri.host.toLowerCase())) {
      return raw;
    }
    final api = Uri.parse(baseUrl);
    return uri
        .replace(scheme: api.scheme, host: api.host, port: api.hasPort ? api.port : null)
        .toString();
  }
}
