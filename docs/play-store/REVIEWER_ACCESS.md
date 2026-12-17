# Google Play app access instructions

Draft only. Do not paste these notes into Play Console until the owner creates the demonstration accounts. Do not use a production administrator password or production employee, payroll, or bank records.

SkillNexus has no public sign-up. Reviewers need Login IDs created in a demonstration center with synthetic data.

## Accounts to create

Create these on a non-production SkillNexus server, or on a demonstration center that contains only synthetic people:

| Login | Role | Why the reviewer needs it |
| --- | --- | --- |
| Synthetic employee | Employee | Punch in, location disclosure, route tracking, profile, notifications, leave, expense, and the employee payroll screen |
| Synthetic center manager | Center Manager | Team attendance and route view for that center, employee creation, and the manager's own punch if an attendance profile exists |
| Synthetic coordinator or director | Center Coordinator or Director | Route and attendance view limited to the assigned demonstration center |
| Do not provide | Finance Team, production Admin | Finance is web-only. An unrestricted administrator can see every center and financial record |

Give each demonstration user a password that is not a production password. Enter those credentials in the Play Console App access form, not in this repository.

## Reviewer steps

1. Install the Play build. The sign-in screen asks for Login ID and password. There is no registration button.
2. Sign in as the synthetic employee.
3. Open Attendance, read the English and Marathi location disclosure, and use **Continue without route tracking** once so the decline path is visible.
4. Punch out if that test punch succeeded, then punch in again and choose **Allow route tracking**. Grant precise location, notifications, and background location.
5. Confirm the route-tracking notification. Punch out and confirm it stops.
6. Open Profile. Open Privacy Policy. Submit an account deletion request. Explain in the review notes that an administrator may later deactivate the login, and that deactivation does not delete payroll or attendance records. The public form is https://fieldtrack.paramsocialfoundation.org/privacy/account-deletion after deployment. Support is support@codevizor.com and +91 9145433001.
7. Sign in as the center manager or director and open the same employee's route. The route should be visible only inside the demonstration center.
8. Notifications depend on the device allowing notifications and on Firebase being configured for `com.codevizor.skillnexus`. If a message does not arrive, say that delivery was not part of the recorded check.

## What not to give the reviewer

- Production employee names, photographs, routes, expenses, or salary figures.
- A login that can change bank details for every center.
- The private APK update flow. The Play build opens the Play Store instead of installing an APK.

The credentials for this review have not been created as part of this source change.
