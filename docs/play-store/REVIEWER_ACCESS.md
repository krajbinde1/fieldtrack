# Google Play app access instructions

SkillNexus has no public sign-up. Reviewers use Login ID and password accounts in the fictional SkillNexus Demo Training Center.

Create or refresh those accounts on the server that the Play build calls:

```bash
php artisan skillnexus:play-review-demo --confirm-play-review
```

The command prints each Login ID and password once in the terminal. It does not write passwords into this repository. Set `SKILLNEXUS_REVIEW_MANAGER_PASSWORD`, `SKILLNEXUS_REVIEW_COORDINATOR_PASSWORD`, `SKILLNEXUS_REVIEW_DIRECTOR_PASSWORD`, `SKILLNEXUS_REVIEW_EMPLOYEE_PASSWORD`, or `SKILLNEXUS_REVIEW_FINANCE_PASSWORD` beforehand when a chosen password should be kept. Pass `--reset-passwords` to replace a password that was not supplied in the environment.

On production the command stops unless `--confirm-play-review` is present. It updates only the reserved review logins and the `PLAYREVIEW` center.

| Login ID | Role | Mobile app |
| --- | --- | --- |
| playreview.employee | Employee / Mobilizer | Yes. Punch, location disclosure, route tracking, profile, tasks, expenses, admissions, and the employee salary screen |
| playreview.manager | Center Manager | Yes. Team attendance, routes, admissions, expenses, and tasks for the demo center |
| playreview.coordinator | Center Coordinator | Yes. Assigned demo center only |
| playreview.director | Director | Yes. Assigned demo center only, including when the account is also attached to another center |
| playreview.finance | Finance Team | Yes. Assigned demo center only. Pending payments are PLAY-REVIEW-FINANCE-1, PLAY-REVIEW-FINANCE-2, and PLAY-REVIEW-FINANCE-3 |

Do not give the reviewer a production administrator password or a login that can see live centers, employees, payroll, or bank records.

## Reviewer steps

1. Install the Play build. The sign-in screen asks for Login ID and password. There is no registration button.
2. Sign in as the synthetic employee.
3. Open Attendance, read the English and Marathi location disclosure, and use **Continue without route tracking** once so the decline path is visible.
4. Punch out if that test punch succeeded, then punch in again and choose **Allow route tracking**. Grant precise location, notifications, and background location.
5. Confirm the route-tracking notification. Punch out and confirm it stops.
6. Open Profile. Open Privacy Policy. Submit an account deletion request. Explain in the review notes that an administrator may later deactivate the login, and that deactivation does not delete payroll or attendance records. The public form is https://fieldtrack.paramsocialfoundation.org/privacy/account-deletion after deployment. Support is support@codevizor.com and +91 9145433001.
7. Sign in as the center manager or director and open the same employee's route. The route should be visible only inside the demonstration center.
8. Sign in as playreview.finance. Open the finance dashboard and confirm the only center is SkillNexus Demo Training Center. Open PLAY-REVIEW-FINANCE-1, PLAY-REVIEW-FINANCE-2, or PLAY-REVIEW-FINANCE-3. Each one is already approved by the director and is waiting for payment. Record a payment with a date, mode, UTR or reference, and remarks. The same expense cannot be paid a second time. PLAY-REVIEW-MANAGER, PLAY-REVIEW-COORDINATOR, and PLAY-REVIEW-DIRECTOR stay in their earlier approval queues.
9. Notifications depend on the device allowing notifications and on Firebase being configured for `com.codevizor.skillnexus`. If a message does not arrive, say that delivery was not part of the recorded check.

## What not to give the reviewer

- Production employee names, photographs, routes, expenses, or salary figures.
- A login that can change bank details for every center.
- The private APK update flow. The Play build opens the Play Store instead of installing an APK.

Enter the Login IDs and the passwords printed by the server command in the Play Console App access form. Do not paste those passwords into this repository.
