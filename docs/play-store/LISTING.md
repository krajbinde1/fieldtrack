# SkillNexus Google Play listing draft

This file is local preparation only. Nothing in it has been published to Google Play Console.

## Listing

- Application name: SkillNexus
- Package name: com.codevizor.skillnexus
- Developer: Codevizor Technologies Pvt. Ltd.
- Category: Business
- Short description (80 characters maximum): Workforce attendance, payroll and center operations in one app.
- Full description:

SkillNexus is the mobile application for SkillNexus ERP, an integrated skill development and workforce management system from Codevizor Technologies Pvt. Ltd.

Staff sign in with a Login ID issued by their organization. The screens a person sees depend on the role already stored on the server. Finance Team users do not use this mobile application.

The application supports attendance with punch photos, employee route tracking while a person is punched in, admissions, admission targets, tasks, leave, expenses, and the payroll screens already available to that role. Salary slips, when the role is allowed to open them, are downloaded from the existing server.

SkillNexus collects location data to record an attendance punch and to track a field route even when the app is closed or not in use. Route tracking runs only during an open punch, shows a notification, and stops at punch-out. It is not used for advertising.

SkillNexus ERP is the software name. Salary slips continue to show the legal employer configured for the center.

## Assets

The official kit is `branding/SkillNexus_Official_Branding_Kit`. Nothing in it has been published.

Preserved for later Play submission, unchanged:

- `03_Google_Play/SkillNexus_Play_Icon_512.png` — 512 by 512 pixels, alphabet-free.
- `03_Google_Play/SkillNexus_Feature_Graphic_1024x500.png` — 1024 by 500 pixels.

The launcher, adaptive icon, splash, and favicon use the alphabet-free ecosystem icon.

## Support contact

- Developer: Codevizor Technologies Pvt. Ltd.
- Email: support@codevizor.com
- Phone: +91 9145433001
- Address: P-701, Oasis Insignia, Near Maldhaka, Chhatrapati Sambhajinagar, Maharashtra, India

## Privacy policy URL

Prepared in the application. It is not deployed by this change.

After an authorized deployment, use:

- https://fieldtrack.paramsocialfoundation.org/privacy
- https://fieldtrack.paramsocialfoundation.org/privacy/account-deletion

Do not enter either URL in Play Console until that deployment is live.

## Screenshots

Do not invent screenshots. Capture them on a device after a build exists: sign-in, employee home, the English and Marathi location disclosure, attendance with the route notification, a synthetic manager or director route, and the profile privacy and deletion actions. Add tablet screenshots only if the Play form still requires them. This source has no separate tablet layout.

## Play build notes

The Play flavor does not request `REQUEST_INSTALL_PACKAGES` and does not install an APK. The private flavor still does. `READ_MEDIA_IMAGES` is removed so gallery selection uses the Android photo picker. Background location is explained in the app before it is requested. See `BACKGROUND_LOCATION.md` and `DATA_SAFETY.md`.

## Firebase

`google-services.json` for `com.codevizor.skillnexus` is in the Android app, and the Flutter app includes Firebase Cloud Messaging. Do not commit the Firebase service-account JSON. Do not claim a notification reached a device until that is tested.

## Review instructions

See `REVIEWER_ACCESS.md`. Use synthetic demonstration accounts. Do not provide a production administrator login.
