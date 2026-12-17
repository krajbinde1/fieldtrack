/// Production API base URL used by all builds (debug and release).
const String productionApiBaseUrl =
    'https://fieldtrack.paramsocialfoundation.org/api';

class ApiConfig {
  /// Always the live production API — no local/LAN/debug host switching.
  static String get baseUrl => productionApiBaseUrl;

  /// Privacy page on the same server as the API. Not the proposed public site.
  static String get privacyPolicyUrl {
    final api = baseUrl;
    final origin = api.endsWith('/api') ? api.substring(0, api.length - 4) : api;
    return '$origin/privacy';
  }
}
