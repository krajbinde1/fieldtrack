import 'package:url_launcher/url_launcher.dart';

/// Private sideload builds install an APK. Play builds only open the store listing.
class DistributionChannel {
  static const environmentName = String.fromEnvironment(
    'SKILLNEXUS_DISTRIBUTION',
    defaultValue: 'private',
  );

  static const playStoreListing =
      'https://play.google.com/store/apps/details?id=com.codevizor.skillnexus';

  static bool get environmentIsPlay => environmentName == 'play';

  static bool installsApk({required bool playStore}) => !playStore;

  static Future<bool> openPlayStoreListing() {
    return launchUrl(
      Uri.parse(playStoreListing),
      mode: LaunchMode.externalApplication,
    );
  }
}
