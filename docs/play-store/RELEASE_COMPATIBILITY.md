# Android release compatibility

Checked against the Google Play target API requirement published by Google: from 31 August 2026, new apps and updates must target Android 16 (API 36). An extension to 1 November 2026 can be requested in Play Console. Source: [Target API level requirements](https://support.google.com/googleplay/android-developer/answer/11926878). Today in this review is 17 December 2026, so API 36 applies to a new SkillNexus submission unless an extension is granted.

No APK or AAB was built. Signing keys were not created or replaced. Version `1.0.12+21` was not changed. Application ID `com.codevizor.skillnexus` was not changed.

| Check | Result |
| --- | --- |
| Target SDK | The app uses `flutter.targetSdkVersion`. The installed Flutter SDK sets that to **36**. The Gradle file does not lower it. |
| Compile SDK | The same Flutter SDK sets compile SDK **36**. |
| Minimum SDK | `maxOf(23, flutter.minSdkVersion)`. Flutter's current minimum is **24**, so the app minimum is 24. |
| Android Gradle Plugin | 8.9.1 |
| Gradle | 8.11.1 |
| Kotlin | 2.2.20 |
| Java | 17 |
| Architectures | No `abiFilters` or `ndk.abiFilters` override. Flutter's default release set applies. This was not confirmed by an AAB. |
| 16 KB page size | Flutter's NDK version in this SDK is **28.2.13676358**. NDK r28 aligns native libraries for 16 KB pages by default. `useLegacyPackaging` is set to false. Alignment was **not** verified by building an app bundle. |
| Firebase | `google-services.json` is present for `com.codevizor.skillnexus`. `firebase_core` and `firebase_messaging` are Flutter dependencies. The service-account JSON is not in git. |
| Application ID | `com.codevizor.skillnexus` on both the `private` and `play` flavors. |
| Release signing | The release build type still uses the **debug** signing config. A Play upload needs an upload key that the owner authorizes. This preparation does not generate one. |
| Version code | Remains **21** (`1.0.12+21`). If this application ID has never been uploaded, 21 can be the first Play version code. The next upload after that must use a higher version code. Do not reuse a code already uploaded. |
| Play update behavior | Flavor `play` removes `REQUEST_INSTALL_PACKAGES` and will not install an APK. Update Now opens `https://play.google.com/store/apps/details?id=com.codevizor.skillnexus`. The server `/api/app-version` check is unchanged, so a forced update still blocks the app until the installed build number catches up. |
| Private update behavior | Flavor `private`, used by `build_apk.ps1`, keeps `REQUEST_INSTALL_PACKAGES` and the existing APK download. Build with `--flavor private --dart-define=SKILLNEXUS_DISTRIBUTION=private`. |

## Build commands, not run in this task

Private distribution:

`flutter build apk --flavor private --dart-define=SKILLNEXUS_DISTRIBUTION=private --release`

Play bundle, only after a release keystore is authorized:

`flutter build appbundle --flavor play --dart-define=SKILLNEXUS_DISTRIBUTION=play --release`

## Blockers before a signed Play bundle

1. Replace debug release signing with an owner-supplied upload keystore. Do not commit the keystore or passwords.
2. Build the app bundle and check Play Console's pre-launch report, 16 KB alignment, and the background-location declaration.
3. Deploy the privacy policy before entering a Play Console URL. The prepared addresses, after that deployment, are https://fieldtrack.paramsocialfoundation.org/privacy and https://fieldtrack.paramsocialfoundation.org/privacy/account-deletion.
4. Create synthetic reviewer accounts. Do not send production admin credentials.
5. Confirm Data safety answers that are marked for the owner, especially retention and encryption at rest.
