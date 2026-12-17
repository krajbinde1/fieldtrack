# SkillNexus Privacy Policy

Draft for review. This page is prepared in the application source and has not been published to https://codevizor.com/ or to the production server.

**Product:** SkillNexus  
**System:** SkillNexus ERP  
**Android application ID:** com.codevizor.skillnexus  
**Developer:** Codevizor Technologies Pvt. Ltd.

A verified public support email address or telephone number is not stored in the application source. Do not treat any address on this page as a published contact until the organization confirms it. The proposed public website is https://codevizor.com/. Publishing this policy there, or on the SkillNexus server, requires separate authorization.

## Who this policy covers

SkillNexus is a workforce application. People do not create a personal consumer account from the sign-in screen. An authorized person in the organization issues a Login ID. A Center Manager can also create an employee login from inside the mobile application. Finance Team and Project Manager logins are not accepted by the mobile sign-in API.

## Information the application and server handle

The statements below describe the source that was reviewed. They are not a claim that every optional field is filled for every person.

### Account and profile

- Login ID and password. The password is checked by the server and stored as a hash. The mobile application does not keep the password after sign-in.
- Session token, stored on the device to keep the person signed in.
- Name, mobile number, email when present, employee code, designation, department, reporting manager, base location, joining date, center, and active status, as returned by the server.
- Profile photo, when the person chooses a camera or gallery photo.

### Device

- An application-generated installation identifier used to bind one mobile login to one phone. This is not an IMEI, IMSI, or SIM serial number.
- Firebase Cloud Messaging registration token, when the person allows notifications and the application registers the device. The token is stored on the SkillNexus server so the server can ask Firebase to deliver operational messages such as attendance, leave, admission, and payroll notices.
- The notification itself is not a separate advertising profile. Message text is produced by the SkillNexus server.

### Location

SkillNexus collects location data to enable attendance punch recording and field route tracking even when the app is closed or not in use.

- Precise location at punch-in and punch-out, together with a camera photo taken at that time. Gallery photos are not accepted for attendance punches.
- Precise location while route tracking is running. Route tracking is available to Employee and Center Manager logins that have an employee attendance profile.
- Background location only during an open attendance session: after a successful punch-in and before punch-out. A persistent notification states that route tracking is active. If the person does not accept the in-app location disclosure, the foreground location service is not started.
- Punch-out, loss of the active attendance session, or stopping the service ends collection. Reopening the application does not start background tracking unless the disclosure was accepted and the server still has an open punch-in.
- Field-activity capture can take a camera photo and a foreground location when an Employee submits that activity. That capture is not the background route service.
- Location is not used for advertising. The reviewed application does not sell personal data and does not include an advertising SDK.

### Attendance, admissions, tasks, leave, and expenses

- Punch time, attendance status, remarks, and punch photos.
- Route points recorded during an active session, including coordinates, accuracy, time, and related presence events the application already sends.
- Admission records and documents the user selects and uploads.
- Tasks, leave requests, and leave documents.
- Expense claims, amounts, and receipt images or files the user selects.

### Payroll, bank details, and center wallet

- Salary figures, advances, deductions, and slips are calculated and stored on the server. The mobile application displays what that person's role is already allowed to open. It does not calculate payroll.
- Bank details are maintained on the server. Changing bank details is limited to an administrator or director. The mobile application does not contain its own bank-details editor.
- Center wallet entries, fund additions, and fund returns, including files a permitted user attaches, are organization financial records on the server.

## Why the information is used

- To authenticate the login and keep the session on the registered device.
- To operate attendance, route review, admissions, tasks, leave, expenses, payroll, notifications, and center wallet functions that the role is allowed to use.
- To tell the person when a newer application version is required. A privately distributed build can download an APK from the organization's server. A Google Play build does not install replacement APK files. It sends the person to the Play Store listing. The server version check remains the same.

## Who can see it

Access is role-based and, for center-scoped roles, limited to the centers assigned to that login.

- An Employee sees the employee's own attendance, route session, admissions, tasks, leave, expenses, and the payroll screens that role can open.
- A Center Manager sees employees and records in the manager's visible scope, and can punch in when a center-manager attendance profile exists.
- A Center Coordinator, Director, or Administrator sees route, attendance, and related records inside the center scope the server already enforces. Administrator access is organization-wide when no center limit is applied.
- Finance Team users work in the web application. They are not signed in by the mobile API. Their web access follows the center assignments already stored for that login.
- Location and route records are not shown to a role merely because that person has the application installed. The server checks the existing organization access rules before returning a route.

## Third-party services

- **The organization's SkillNexus server.** Account, attendance, route, admission, expense, payroll, wallet, and notification data are sent to this server over HTTPS.
- **Firebase Cloud Messaging.** Used to deliver notification messages to a registered device token. Google processes the token and message for delivery. The application does not use Firebase for advertising or analytics in the reviewed source.
- **Google Play**, only for a Play-distributed build, when the person opens the store to install an update.

No advertising network was found in the Flutter dependencies.

## Security

- The Android application disallows cleartext traffic and uses the network security configuration already in the project.
- API calls use HTTPS.
- Passwords are stored as hashes.
- Session tokens are stored in the device's secure storage used by the application.
- The reviewed source does not implement a separate application-level encryption-at-rest product for the server database. Do not describe the database as encrypted unless the organization confirms that the server disk or database encryption is actually enabled.

## Retention

The application does not contain an automatic deletion schedule for attendance, route points, admissions, expenses, payroll, bank details, or wallet records. Those records remain until an authorized administrator changes or removes them, or until a retention rule the organization confirms is applied outside this application.

Any statutory retention period for wages, attendance, tax, or accounting records is **not defined in this source** and must be confirmed by the business owner and the organization's legal adviser before this policy is published.

## Correction and deletion

- A person can ask an administrator to correct profile information. Some fields are maintained by the organization rather than edited on the phone.
- From the profile screen, a signed-in person can submit an account deletion request. The same request can be submitted on the web form at the server path `/privacy/account-deletion` after that page is deployed.
- A request does not by itself delete the login or the historical records. An administrator reviews it in SkillNexus under Account Deletion Requests.
- Payroll, attendance, route history, and financial records are not deleted automatically. The organization must decide, under the legal requirements it confirms, which of those records have to be kept and which profile or login data can be removed.
- This policy does not create a self-service right that the application does not implement. It also does not waive any right a person has under law that applies to the organization. Those legal rights have to be identified by the organization. They are not invented here.

## Children

SkillNexus is a staff application. It is not directed at children, and the reviewed sign-in flow does not offer a child account.

## Changes

The organization should replace this draft with the published policy and should change the published copy when the application's data practices change.
