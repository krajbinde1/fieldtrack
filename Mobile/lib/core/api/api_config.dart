/// Production API base URL used by all builds (debug and release).
const String productionApiBaseUrl = 'https://skillnexus.codevizor.com/api';

/// Earlier production hosts. Sessions and queued records saved by older builds
/// can still hold absolute URLs on these hosts.
const Set<String> legacyProductionHosts = {
  'fieldtrack.paramsocialfoundation.org',
};

class ApiConfig {
  /// Always the live production API — no local/LAN/debug host switching.
  static String get baseUrl => productionApiBaseUrl;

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
