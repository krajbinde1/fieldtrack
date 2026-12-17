import 'package:flutter/material.dart';
import 'package:shared_preferences/shared_preferences.dart';

import '../../../core/design/app_colors.dart';
import '../../../core/design/app_spacing.dart';

enum LocationDisclosureChoice { allowTracking, continueWithoutTracking }

/// Prominent disclosure shown before SkillNexus requests background location.
class LocationDisclosureCopy {
  static const version = 1;

  static const trackingOffMessage =
      'Route tracking is off until you allow location tracking.';

  static const englishTitle = 'Location tracking';

  static const englishBody =
      'SkillNexus collects location data to enable attendance punch recording and field route tracking even when the app is closed or not in use.\n\n'
      'Precise location is used for the punch photo and for the route. Background location is used only while you are punched in, so the route can continue when the app is closed or not on screen. Tracking starts after punch-in and stops after punch-out. It does not run when there is no open attendance. It is not used for advertising.\n\n'
      'The location is stored on your organization\'s SkillNexus server. Center Managers, Center Coordinators, Directors, and Administrators can open route records only for the centers and employees their login is already allowed to see. SkillNexus does not sell location data.\n\n'
      'You can decline route tracking. The punch can still be saved with the location of that punch. You can stop tracking by punching out, or by turning off location permission for SkillNexus in Android settings.';

  static const marathiTitle = 'स्थान ट्रॅकिंग';

  static const marathiBody =
      'SkillNexus तुमचे स्थान गोळा करते, जेणेकरून उपस्थितीची नोंद आणि फील्ड मार्ग ट्रॅकिंग करता येईल, अगदी अ‍ॅप बंद असताना किंवा वापरात नसतानाही.\n\n'
      'पंच फोटोसाठी आणि मार्गासाठी अचूक स्थान वापरले जाते. पार्श्वभूमी स्थान फक्त तुम्ही पंच इन केलेले असताना वापरले जाते, म्हणजे अ‍ॅप बंद किंवा स्क्रीनवर नसतानाही मार्ग सुरू राहू शकतो. ट्रॅकिंग पंच इन नंतर सुरू होते आणि पंच आउट नंतर थांबते. उघडी उपस्थिती नसेल तेव्हा ते चालत नाही. जाहिरातींसाठी स्थान वापरले जात नाही.\n\n'
      'हे स्थान तुमच्या संस्थेच्या SkillNexus सर्व्हरवर साठवले जाते. सेंटर मॅनेजर, सेंटर कोऑर्डिनेटर, डायरेक्टर आणि अ‍ॅडमिन फक्त त्या सेंटर आणि कर्मचाऱ्यांचे मार्ग पाहू शकतात, जे त्यांच्या लॉगिनला आधीच पाहण्याची परवानगी आहे. SkillNexus स्थान डेटा विकत नाही.\n\n'
      'तुम्ही मार्ग ट्रॅकिंग नाकारू शकता. त्या पंचचे स्थान घेऊन पंच जतन होऊ शकतो. पंच आउट केल्यावर ट्रॅकिंग थांबते. Android सेटिंग्समधून SkillNexus ची स्थान परवानगी बंद करता येते.';
}

class LocationDisclosureStore {
  static const _versionKey = 'location_disclosure_version';
  static const _choiceKey = 'location_disclosure_choice';

  static Future<bool> hasAccepted() async {
    final prefs = await SharedPreferences.getInstance();
    return prefs.getInt(_versionKey) == LocationDisclosureCopy.version &&
        prefs.getString(_choiceKey) ==
            LocationDisclosureChoice.allowTracking.name;
  }

  static Future<void> save(LocationDisclosureChoice choice) async {
    final prefs = await SharedPreferences.getInstance();
    await prefs.setInt(_versionKey, LocationDisclosureCopy.version);
    await prefs.setString(_choiceKey, choice.name);
  }
}

class LocationDisclosurePage extends StatelessWidget {
  const LocationDisclosurePage({super.key});

  static Future<LocationDisclosureChoice?> open(BuildContext context) {
    return Navigator.of(context).push<LocationDisclosureChoice>(
      MaterialPageRoute(
        fullscreenDialog: true,
        builder: (_) => const LocationDisclosurePage(),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    return PopScope(
      canPop: false,
      child: Scaffold(
        backgroundColor: AppColors.background,
        body: SafeArea(
          child: Column(
            children: [
              Expanded(
                child: SingleChildScrollView(
                  padding: const EdgeInsets.all(AppSpacing.xl),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                    Text(
                      LocationDisclosureCopy.englishTitle,
                      style: Theme.of(context).textTheme.headlineSmall
                          ?.copyWith(
                            color: AppColors.primary,
                            fontWeight: FontWeight.w800,
                          ),
                    ),
                    const SizedBox(height: AppSpacing.md),
                    Text(
                      LocationDisclosureCopy.englishBody,
                      style: Theme.of(context).textTheme.bodyLarge?.copyWith(
                        color: AppColors.textPrimary,
                        height: 1.45,
                      ),
                    ),
                    const SizedBox(height: AppSpacing.xl),
                    const Divider(),
                    const SizedBox(height: AppSpacing.lg),
                    Text(
                      key: const Key('location-disclosure-marathi'),
                      LocationDisclosureCopy.marathiTitle,
                      style: Theme.of(context).textTheme.headlineSmall
                          ?.copyWith(
                            color: AppColors.primary,
                            fontWeight: FontWeight.w800,
                          ),
                    ),
                    const SizedBox(height: AppSpacing.md),
                    Text(
                      LocationDisclosureCopy.marathiBody,
                      style: Theme.of(context).textTheme.bodyLarge?.copyWith(
                        color: AppColors.textPrimary,
                        height: 1.45,
                      ),
                    ),
                    ],
                  ),
                ),
              ),
              Padding(
                padding: const EdgeInsets.fromLTRB(
                  AppSpacing.xl,
                  AppSpacing.sm,
                  AppSpacing.xl,
                  AppSpacing.lg,
                ),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    FilledButton(
                      key: const Key('location-disclosure-allow'),
                      style: FilledButton.styleFrom(
                        backgroundColor: AppColors.primary,
                        minimumSize: const Size.fromHeight(52),
                      ),
                      onPressed: () => Navigator.of(context).pop(
                        LocationDisclosureChoice.allowTracking,
                      ),
                      child: const Text('Allow route tracking'),
                    ),
                    const SizedBox(height: AppSpacing.sm),
                    OutlinedButton(
                      key: const Key('location-disclosure-decline'),
                      style: OutlinedButton.styleFrom(
                        minimumSize: const Size.fromHeight(52),
                      ),
                      onPressed: () => Navigator.of(context).pop(
                        LocationDisclosureChoice.continueWithoutTracking,
                      ),
                      child: const Text('Continue without route tracking'),
                    ),
                  ],
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}
