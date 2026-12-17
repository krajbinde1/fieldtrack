# SkillNexus Google Play listing draft

This file is local preparation only. Nothing in it has been published to Google Play Console.

## Listing

- Application name: SkillNexus
- Package name: com.codevizor.skillnexus
- Previous package name: com.param.fieldtrack
- Category recommendation: Business
- Short description (80 characters maximum): Workforce attendance, payroll and center operations in one app.
- Full description:

SkillNexus is the mobile application for SkillNexus ERP, an integrated skill development and workforce management system from Codevizor Technologies Pvt. Ltd.

Staff sign in with a Login ID issued by their organization. The screens a person sees depend on the role already stored on the server. Finance Team users do not use this mobile application.

The application supports attendance with punch photos, employee route tracking while a route session is active, admissions, admission targets, tasks, leave, expenses, and the payroll screens already available to that role. Salary slips, when the role is allowed to open them, are downloaded from the existing server.

SkillNexus ERP is the software name. Salary slips continue to show the legal employer configured for the center.

## Assets

The approved artwork supplied with this change is:

- `branding/SkillNexus ERP Corporate Ecosystem Logo.png` — 1774 by 887 pixels, white background, full corporate logo.
- `branding/SkillNexus ERP Branding Asset Board.png` — 1536 by 1024 pixels, a contact sheet.

The contact sheet is not large enough to extract a clean 512 by 512 app icon, adaptive icon, favicon, white logo, or 1024 by 500 feature graphic without enlarging a small cell. Those separate exports are still required before Play submission. Do not upload the contact sheet as a store asset.

The web and mobile apps use the full corporate logo file directly. It is shown on a white panel because the file has no transparency.

## Support contact

No verified public support email or phone number is stored in the application source. Do not invent one for the store listing. Use the contact already verified for Codevizor Technologies Pvt. Ltd.

## Privacy policy draft requirements

A public privacy policy URL is still required before publishing. The policy should be written from the behavior below, not from a generic template that adds features this application does not have.

The current application:

- Collects Login ID and password to create a server session.
- Stores the session token on the device.
- Shows employee profile fields returned by the server, including name, mobile number, employee code, designation, and center.
- Can store a profile photo chosen from the camera or gallery.
- Records attendance punch time, punch photo, and precise location when the user punches.
- Records route points, including precise location, while route tracking is running, including in the background with a persistent notification.
- Uploads admission documents and expense or payroll supporting files that the user selects.
- Shows salary slip content and, for roles allowed to open bank details, bank account data returned by the server. The mobile application does not calculate salary.
- Sends and receives in-app notifications. Push delivery depends on a device token when one has been registered.
- Can request permission to install an application update package.

The application does not, in the reviewed source, sell personal data or send it to an advertising network.

## Data safety checklist from the current source

Declare only what the build actually does:

- Personal info: name, phone number, employee identifier, and account Login ID. Collected for account and workforce administration. Stored on the organization's server.
- Photos: attendance punch photos, profile photos, and uploaded supporting images. Camera and gallery access are requested for those features.
- Location: precise location for attendance and route tracking. Background location is requested for route tracking while the foreground location service is running.
- Files: documents uploaded with admissions, expenses, attendance corrections, and payroll records.
- Financial info: salary slip amounts and bank details are shown only through existing role checks. They are stored on the server, not calculated on the phone.
- Device identifiers: the existing device registration used to keep a session on one phone.
- App activity: attendance, route, leave, expense, task, and payroll actions the user submits.

Data is shared with the organization's SkillNexus ERP server. No additional third-party advertising SDK was found in the Flutter dependencies.

## Permission declarations to review against the current Play policy

The manifest requests:

- CAMERA
- ACCESS_FINE_LOCATION
- ACCESS_COARSE_LOCATION
- ACCESS_BACKGROUND_LOCATION
- READ_EXTERNAL_STORAGE up to Android 12
- READ_MEDIA_IMAGES
- FOREGROUND_SERVICE
- FOREGROUND_SERVICE_LOCATION
- POST_NOTIFICATIONS
- VIBRATE
- WAKE_LOCK
- RECEIVE_BOOT_COMPLETED
- INTERNET
- ACCESS_NETWORK_STATE
- REQUEST_INSTALL_PACKAGES
- REQUEST_IGNORE_BATTERY_OPTIMIZATIONS

Background location requires a prominent disclosure and a Play Console declaration that matches route tracking. The in-app disclosure text is the route-tracking permission message. Confirm the current Play form still asks for a video or declaration for background location before submitting.

REQUEST_INSTALL_PACKAGES is used for the in-app APK update flow. Google Play may restrict this permission for apps distributed through Play. Review that permission before a Play release. This change does not remove it, because the existing update flow still uses it.

## Firebase

The Android project has no google-services.json and the Flutter app does not include a Firebase client plugin. The server can send Firebase Cloud Messaging HTTP v1 messages to tokens already stored for the old application. A new Android application id will not receive those messages until com.codevizor.skillnexus is registered in the existing Firebase project and a matching client configuration is added. That registration was not created here.
