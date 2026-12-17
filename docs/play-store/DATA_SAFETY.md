# SkillNexus Data Safety worksheet

Draft for the Play Console Data safety form. Do not submit this form until the owner has answered the questions marked **Owner**. Nothing here has been submitted.

Source reviewed: application commit on `main` after the Play preparation changes. Android application ID `com.codevizor.skillnexus`. Server data is stored by SkillNexus ERP. The phone collects or displays the items below and sends them to that server over HTTPS.

Encryption in transit: yes, for traffic to the SkillNexus server (HTTPS, cleartext disabled). Encryption at rest: **not claimed**. The reviewed application does not implement database encryption.

Deletion: a signed-in person can submit an account deletion request in the app and, after the page is deployed, on `/privacy/account-deletion`. The request does not automatically delete the login or historical records. An administrator reviews it. See the privacy policy draft.

| Data type | Collected by the app or server | Shared | Purpose | Required or optional | Processing and retention | Notes |
| --- | --- | --- | --- | --- | --- | --- |
| Name | Yes, server profile | With the organization's SkillNexus server only | Account and workforce administration | Required for a staff profile | Kept until an administrator changes it. No automatic period in source. | Not sent to an advertising SDK |
| Phone number | Yes, employee mobile on the server | Same | Account and contact inside the organization | Required on employee records that use the mobile number as Login ID | Same as name | |
| Email address | Only when the profile has one | Same | Account administration | Optional | Same | |
| User IDs | Login ID, employee code, server user id | Same | Authentication and records | Required | Same | |
| Password | Entered on the phone, stored only as a server hash | Hash stays on the server | Authentication | Required | Hash retained with the login | The app does not store the password after sign-in |
| Precise location | Yes | SkillNexus server | Attendance punch and field route | Required to punch. Background route tracking can be declined | Points remain until an administrator removes them. No automatic period in source. | Background only during an open punch. Not used for ads |
| Photos | Yes | SkillNexus server | Punch photo, profile photo, expense receipt, admission or payroll attachment, field-activity photo | Required for punch. Optional for profile and some uploads | Stored with the related record. No automatic period in source. | Punch uses the camera, not the gallery |
| Files and docs | Yes, when the user selects one | SkillNexus server | Admissions, leave, expenses, wallet attachments | Optional except where a workflow requires a file | Same | The system picker is used. `READ_MEDIA_IMAGES` is removed |
| Financial info | Displayed from the server for permitted roles. Calculated on the server | SkillNexus server | Payroll, expenses, center wallet | Required for those workflows | **Owner:** confirm statutory retention for wages and accounts | The phone does not calculate salary |
| Bank account details | Stored on the server. Edited by admin or director | SkillNexus server | Salary payment | Required only when the organization records them | **Owner:** confirm retention and who may export them | The mobile app has no bank-details editor |
| Device or other IDs | App-generated installation id and FCM token | SkillNexus server. FCM token is also processed by Firebase to deliver a message | Security (one device per mobile login) and operational notifications | Device id is required for mobile sign-in. Notifications can be denied | Token can be removed by the existing device-token delete API and by device reset | Not IMEI. No advertising use found |
| App activity | Attendance, route, leave, expense, task, admission, and payroll actions the user submits | SkillNexus server | App functionality | Required for the feature the person uses | Same as the related record | |
| Crash or diagnostics | No separate crash SDK was found in `pubspec.yaml` | No | — | — | — | Do not declare a crash SDK unless one is added |

## Shared with third parties

Declare sharing as **yes** only for these processors, not for sale of data:

- The organization's SkillNexus server, which is the app's backend.
- Google Firebase Cloud Messaging, for delivery of a notification to the device token. No Firebase Analytics dependency was found in the Flutter `pubspec.yaml`.
- Google Play, for a Play-distributed build, when the person opens the store listing to update. The Play build does not download an APK.

Do not declare advertising sharing. No ads SDK was found.

## Data the server holds that the phone does not collect itself

Payroll calculations, bank-detail edits, center-wallet ledgers, and role assignments are server functions. Declare them in Data safety because the app can display them to an authorized user. Mark them as collected by the app if Play Console treats display of server data as collection. **Owner:** confirm the Play Console definition the account will use. This worksheet treats data shown in the app as collected.

## Owner questions

1. What is the confirmed public contact email and phone for the privacy policy and the store listing?
2. Which wage, tax, and attendance records must be retained, and for how long?
3. After a deletion request is approved, which profile fields may be removed and which financial records must stay?
4. Is the production database encrypted at rest by the host? The application source does not show that.
5. Should Firebase Analytics or any other Google SDK be declared? Only `firebase_core` and `firebase_messaging` are in the Flutter dependencies.
