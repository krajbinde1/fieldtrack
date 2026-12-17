# SkillNexus privacy policy

**Codevizor Technologies Pvt. Ltd.** provides SkillNexus ERP and the SkillNexus mobile application (`com.codevizor.skillnexus`).

Support: support@codevizor.com · +91 9145433001

Office: P-701, Oasis Insignia, Near Maldhaka, Chhatrapati Sambhajinagar, Maharashtra, India

After an authorized deployment, this policy is available without a login at https://fieldtrack.paramsocialfoundation.org/privacy. Account deletion requests are available at https://fieldtrack.paramsocialfoundation.org/privacy/account-deletion. This document describes behavior found in the application source. Items marked **Owner approval** are not decided in the source.

## Who this covers

Staff use a Login ID issued by their organization. The application does not offer public self-registration. A Center Manager can create an employee login from the mobile application. Finance Team and Project Manager users do not sign in to the mobile API.

## Personal and employee information

The server stores the staff profile used to operate a center: name, Login ID, role, center assignment, employee code, designation, mobile number, and email when one is recorded. The mobile application displays the profile of the signed-in person and, for authorized roles, the staff in that person's scope.

## Account and authentication information

Sign-in uses the Login ID and password. The server stores the password only as a hash. After sign-in, the mobile application keeps the session token in secure device storage. A mobile login is limited to one registered device. The application generates an installation identifier for that device. It does not read the phone's IMEI.

## Attendance and punch photographs

An attendance punch sends the time, a precise location, an address, and a photograph taken with the camera. The photograph is stored with that attendance record. Punch-in can proceed if the person declines route tracking. The punch itself still requires the one-time location and photograph already used by that screen.

## Precise and approximate location

The application declares precise and approximate location permissions because Android presents both. Attendance punch and route tracking require precise location. If Android grants only approximate location, route tracking does not start.

## Background location during active attendance

Background location is used only to record a field route while the person is punched in. It does not start at install, at sign-in, or while the person is punched out.

Before the permission request, SkillNexus shows a full-screen disclosure in English and Marathi. The English text includes: "SkillNexus collects location data to enable attendance punch recording and field route tracking even when the app is closed or not in use."

The person must choose **Allow route tracking**. **Continue without route tracking**, or leaving the screen without that choice, is not consent. After that in-app choice, Android must still grant precise location, notifications, and background location. The route runs in a foreground service with the notification "SkillNexus route tracking is active". It can continue while the application is closed during that open punch. Punch-out stops it. Location is not used for advertising.

## Employee route tracking

Route points are stored against the open attendance record and uploaded to the SkillNexus server. A Center Manager can see routes for employees in that manager's scope. Admin, Director, and Center Coordinator can see routes through the existing center-scoped web and API checks. Finance Team users do not use the mobile application.

## Camera and document uploads

The camera is used for the punch photograph, field-activity photographs, and other captures the person starts. Gallery and document selection uses the system picker. The application does not request broad photo-library permission. Selected files can include expense receipts, admission documents, leave attachments, profile photographs, and payroll attachments where that workflow asks for a file.

## Admissions information

Authorized roles can create and update admission records, including the applicant's identity and contact details, course or batch information, and documents uploaded for that admission. Those records are stored on the SkillNexus server for the center that owns the admission.

## Payroll and salary information

Payroll is calculated on the server. The mobile application shows salary information only to a role that already has access to it, and salary slips are downloaded from the server. The phone does not calculate pay.

## Bank account information

Bank details used for salary payment are stored on the server. In the reviewed source, only an admin or director can change them. The mobile application does not include a bank-details editor.

## Expenses and financial records

Expense claims, receipts, approvals, and center-wallet entries are stored on the server. The mobile application submits and displays the records the signed-in role is allowed to use.

## Firebase Cloud Messaging

The application uses Firebase Cloud Messaging to deliver operational notifications to the device token. The token is stored on the SkillNexus server with the user and installation identifier. No Firebase Analytics dependency is declared in the mobile application. The Firebase service-account file is kept outside this repository.

## Device identifiers

The application stores an app-generated installation identifier and the Firebase Cloud Messaging token. These identify the registered phone for the one-device sign-in rule and for notification delivery. They are removed when an administrator resets the device or deactivates the login after an approved deletion request.

## Why data is collected

The data above is used to authenticate staff, record attendance, track a consented field route, operate admissions, leave, tasks, and expenses, calculate and display payroll for authorized roles, send operational notifications, and keep the login bound to one device.

## Sharing and authorized access

Data is available to staff whose role and center scope already allow that screen. The application does not include an advertising SDK and does not sell personal information.

Processors identified in the source:

- The organization's SkillNexus server receives the data the application submits.
- Google Firebase Cloud Messaging processes the device token to deliver a notification.
- A Play Store build opens the Google Play listing when the person chooses to update. That build does not download an APK.

**Owner approval:** confirm whether any other processor, including a hosting provider, backup vendor, or SMS or email provider, should be named. None is declared beyond the items above.

## Security

Traffic to the SkillNexus server uses HTTPS. The Android application does not permit cleartext traffic. Session tokens are stored with the platform secure-storage mechanism. Passwords are stored as hashes.

Encryption of the server database at rest is **not claimed**. The reviewed application source does not implement database encryption.

## Data retention

The source does not delete attendance, route points, payroll, expenses, admissions, or bank details on a schedule. No retention period is defined in the application.

**Owner approval:** set the retention period for each category, including any period required for wages, tax, or accounting. Do not enter a period in the Play Data safety form until that decision is recorded.

## Account deletion

A signed-in person can submit a deletion request from the profile screen. A person who is not signed in can submit the public form with a Login ID and the mobile number or email registered on that account. The public result does not say whether an account was found and does not show employee information.

An administrator reviews the request. A request is ready for a deactivation decision only when the signed-in session matches the login, or the public contact matches the registered mobile number or email. The administrator records a reason to approve or reject it.

Approval deactivates the login, revokes its sessions, and removes its device notification tokens. The person cannot sign in while the login stays inactive. Approval does not delete payroll, attendance, route, admission, bank, or other financial records. Deactivation is not completed account deletion.

The server records the decision in an audit history. It does not send the decision by email, because outbound mail for this notice is not configured as a confirmed delivery channel. Questions about a request go to support@codevizor.com or +91 9145433001.

**Owner approval:** decide which personal fields, if any, may be removed after deactivation, and which records must be kept. The proposed matrix is `docs/play-store/DELETION_RETENTION_MATRIX.md`. The application does not perform that removal.

## User rights

A person can ask Codevizor Technologies Pvt. Ltd. to review, correct, or stop using information that is wrong, or to review a deletion request. The organization using SkillNexus ERP remains responsible for the employment, attendance, and financial records it asks the software to keep. Access inside the application follows the role already assigned to the login.

**Owner approval:** confirm the correction and appeal steps the organization will actually follow. The source provides profile display, administrator-managed employee records, and the deletion-request workflow described above.

## Contact and grievances

Codevizor Technologies Pvt. Ltd.

P-701, Oasis Insignia, Near Maldhaka, Chhatrapati Sambhajinagar, Maharashtra, India

Email: support@codevizor.com

Phone: +91 9145433001

Use the same contact for a privacy question or a grievance about this application.
