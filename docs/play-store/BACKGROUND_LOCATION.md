# Background location declaration draft

Not submitted to Google Play. Answers below match the reviewed SkillNexus source. Official requirements used: [Understanding location in the background](https://support.google.com/googleplay/android-developer/answer/9799150) and the prominent-disclosure section of [User Data](https://support.google.com/googleplay/android-developer/answer/10144311).

## What the app does

- Permissions in the manifest: `ACCESS_FINE_LOCATION`, `ACCESS_COARSE_LOCATION`, `ACCESS_BACKGROUND_LOCATION`, `FOREGROUND_SERVICE`, `FOREGROUND_SERVICE_LOCATION`, and `POST_NOTIFICATIONS`.
- People who can be tracked: an Employee login, and a Center Manager login that has an attendance profile. Other mobile roles can sign in but the attendance routes are limited to those two. Finance Team and Project Manager cannot sign in to the mobile API.
- Tracking starts only after punch-in, only after the person accepts the in-app disclosure, and only after Android grants precise location, notifications, and background location. Approximate location alone does not start tracking.
- Tracking stops on punch-out. If the server shows the person has punched out, the service stops. If the disclosure was not accepted, cold start and attendance recovery do not start the service.
- The foreground service shows a persistent notification while it runs. It can continue after the app is closed or removed from recent apps during that open attendance session. After reboot, the service is allowed to restart only when a previous session was active, and the task handler stops itself when the session is inactive.
- Location is uploaded to the SkillNexus server as route points for that attendance record.
- Authorized viewers: Center Manager for employees in that manager's visible scope; Admin, Director, and Center Coordinator through the existing center-scoped route APIs and the web live-route check. The app does not sell location and does not use it for advertising.

## In-app disclosure

Shown full screen, in English and Marathi, before punch-in requests route-tracking permission, and again from Attendance while the person is punched in and tracking is off.

The English text includes: "SkillNexus collects location data to enable attendance punch recording and field route tracking even when the app is closed or not in use."

Buttons: **Allow route tracking** and **Continue without route tracking**. Closing the screen without one of those buttons does not count as consent and does not complete punch-in. Decline still allows punch-in, including the one-time punch location, and does not request background location.

## Suggested Play Console answers

Use these only as a draft. The owner must match them to the live form.

1. **Does your app access location in the background?** Yes.
2. **What is the core feature?** Field route tracking for staff who are punched in to attendance.
3. **Why is background access needed?** The route has to keep recording when the staff member leaves the SkillNexus screen or closes the app during an open punch. Foreground-only location would stop when the app is not on screen.
4. **What does the user see?** A persistent notification, "SkillNexus route tracking is active", and the in-app disclosure before permission is requested.
5. **Can the user turn it off?** Yes. Decline the disclosure, punch out, or revoke location permission in Android settings.
6. **Is location used for ads?** No.

## Demonstration video checklist

Record on a physical Android phone with a Play build or a build that shows the same disclosure. Use a synthetic employee in a demonstration center. Do not record production staff or real salary data.

1. Start signed out. Sign in as the synthetic employee.
2. Open Attendance and tap Punch In. Show the full disclosure, including the English sentence "even when the app is closed or not in use" and the Marathi text, without scrolling past either language so fast that it cannot be read.
3. Tap **Continue without route tracking**. Complete the punch. Show that no background-location system dialog appears and that route tracking stays off.
4. Punch out.
5. Punch in again. Tap **Allow route tracking**. Show the system dialogs in order: location while in use, notifications if asked, then background location ("Allow all the time").
6. Show the persistent route-tracking notification.
7. Leave the app and show the notification still present. Return and show the attendance screen still punched in.
8. Punch out and show the notification gone.
9. From a Center Manager or Director demonstration login, open that employee's route and show the points belong to the punched-in session.
10. Do not show a flow that tracks a person who has not punched in.

The video was not recorded in this preparation because no authorized device session was run for this declaration.
