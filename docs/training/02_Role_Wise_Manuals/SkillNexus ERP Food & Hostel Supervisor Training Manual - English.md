# SkillNexus ERP Food & Hostel Supervisor Training Manual

**SkillNexus ERP**

*Everything in One Ecosystem.*

Developed by Codevizor Technologies Pvt. Ltd.

Version 1.0 · 17 December 2026

Application reviewed: Mobile 1.0.12 (build 21); web panel on the same source commit

Source commit reviewed: `6ed2ddcf72cb26de649f641b55594b5cacfdc580`

> This training kit uses the SkillNexus ERP name. The installed application still shows the previous product name on many screens. Keep those screenshots as they are. Do not treat the on-screen name as a documentation error.

## Role and responsibilities

Food & Hostel Supervisor is an employee designation. The login role remains Employee. Food expenses, hostel expenses, daily food consumption, and hostel occupancy are reserved labels. They do not have screens in this version. Use attendance, tasks, leave, expenses, and My Salary.

### Where this role signs in

Mobile app. This designation does not use the web payroll or finance pages.

### This role can

- Punch In and Punch Out.
- View own attendance, route, tasks, leave, and expenses.
- View own salary slips and request a salary advance.

### This role cannot

- Open another employee's salary or bank details.
- Approve payroll, expenses, or attendance corrections.
- Add wallet funds or record payments.
- Submit admissions.

## Daily, weekly, and monthly work

### Daily

- Punch In on arrival and Punch Out on leaving.
- Complete tasks due today.
- Reply to a leave or expense question from the supervisor.

### Weekly

- Read your attendance history.
- Submit any missing correction request through the supervisor.
- Check pending tasks.

### Monthly

- Download your own paid salary slip.
- Read any advance recovery on that slip.
- Do not calculate another person's pay.

## Access

Center limits follow the assignment. Admin is the organization-wide user. A Director sees directed centers, a Coordinator sees coordinated centers, a Center Manager sees managed centers, and Finance Team sees finance centers. An employee sees their own salary and not another employee's salary or bank account.

> **Recommended routines in the SOP are office practice. Only the restrictions in this manual are application rules.**

## Login and account

### Purpose

A person enters the application with the Login ID and password issued by Admin or Director. The sign-in box is labeled Login ID on both the phone and the web panel.

### Authorized roles

Every active user. Finance Team uses the web panel only. Employees and Center Managers use the mobile app for Punch In. Admin, Director, Center Coordinator, and Center Manager can also open the web panel.

### Navigation path

Mobile: open the application and stay on the login screen. Web: open the administration address given by your office. Both screens ask for Login ID and Password, then Sign In.

### Prerequisites

An active user record, a Login ID, and a password. The phone needs an internet connection. For a new employee, the Login ID starts as the Mobile Number entered on the employee form. A later edit can change the Login ID.

### Screenshot

> **No application screenshot is embedded in this section. See 08_Screenshots/SCREENSHOT_LOG.md. Do not use a drawn picture as if it were the application.**

### Step-by-step instructions

1. Open the mobile application or the web administration panel.
2. Enter the Login ID. Do not add spaces.
3. Enter the password. The first password is the one given by the office.
4. Press Sign In.
5. If the account requires a password change, set a new password before continuing.
6. Open the account menu for Profile, Account Settings, Change Password, and Logout.
7. Use Logout when you finish, especially on a shared phone.

### Important fields

- Login ID
- Password
- Remember Me on the web sign-in screen

### Expected result

The home dashboard for that role opens. A wrong password stays on the login screen.

### Approval workflow

No approval. Admin or Director creates the login.

### Important rules

- Finance Team cannot sign in on the mobile app.
- A disabled or exited user cannot sign in.
- Do not share the password.

### Access restrictions

Each role sees only its own modules.

### Common mistakes

- Entering a country code in the Login ID when the saved Login ID has only the mobile number.
- Using a password from an old message after it was changed.

### Troubleshooting

- If the credentials are rejected, ask Admin to confirm the Login ID. The employee password reset on the employee screen sets the password to the last 4 digits of the current mobile number and does not change the Login ID.
- If the phone has no internet, connect and try again.
- If location permission is later refused, Punch In cannot store a location. Allow location for the application.

### Practical exercise

Log in with the training user, change the password, log out, and log in with the new password.

### Frequently asked questions

- Q: Can I use someone else's phone? A: Only after logging out the previous person.
- Q: Does Finance Team use the phone app? A: No. Finance Team uses the web panel.

## Attendance

### Purpose

The application records Punch In, Punch Out, and the working duration. Status is calculated by the server.

### Authorized roles

Employee and Center Manager can punch. Admin, Director, and Center Coordinator can monitor attendance for the centers they are allowed to see. Finance Team does not punch.

### Navigation path

Mobile dashboard → Attendance. Web panel → Attendance for monitoring.

### Prerequisites

An active employee or Center Manager, location permission, and GPS.

### Screenshot

> **No application screenshot is embedded in this section. See 08_Screenshots/SCREENSHOT_LOG.md. Do not use a drawn picture as if it were the application.**

### Step-by-step instructions

1. Open Attendance.
2. At the start of work tap Punch In. Allow location.
3. At the end of work tap Punch Out.
4. Read the status and the duration. Do not calculate Present yourself.
5. Open attendance history for earlier days.

### Important fields

- Punch In
- Punch Out
- Duration
- Status: Punched In, Present, Half Day, Absent, Leave, Weekly Off

### Expected result

A punch is stored with the time and, when permitted, the location. The status follows the duration rule after Punch Out.

### Approval workflow

A normal punch needs no approval. A wrong or missing punch is handled only through Attendance Correction.

### Important rules

- Punch In only, before Punch Out, shows Punched In.
- Duration of 8 hours or more (480 minutes) becomes Present.
- Duration of at least 4 hours and less than 8 hours (240 to 479 minutes) becomes Half Day.
- Less than 4 hours, or no punch on a closed working day, becomes Absent.
- Leave and Weekly Off already stored on the day are kept.
- A day is closed only when its date is before today in India time. Today is not yet a final absent day.
- Center Manager cannot edit the original attendance row. Use Attendance Correction.

### Access restrictions

A person sees attendance allowed by their center assignment. An employee does not edit another person's attendance.

### Common mistakes

- Punching out and expecting the status to ignore the hours.
- Refusing location and then reporting that the route is missing.

### Troubleshooting

- If Punch In fails, check internet and location permission.
- If the status looks wrong after the day is closed, submit Attendance Correction. Do not ask someone to overwrite the punch.

### Practical exercise

On a training phone, Punch In, wait, Punch Out, and read the status.

### Frequently asked questions

- Q: Is 7 hours Present? A: No. Present starts at 8 hours.
- Q: Is 4 hours Half Day? A: Yes. Half Day starts at 4 hours and stays Half Day until 8 hours.

## My Salary

Open the mobile dashboard tile My Salary. You can see your own paid slips, download a slip, request an advance, and read your own advance status. You cannot see another employee's salary, bank account, or the center payroll.

1. Open My Salary.
2. Select a paid month and open the slip.
3. Read earnings, attendance deduction, advance recovery, and net salary.
4. To request an advance, open Request Advance, enter the amount and reason, and submit.
5. Read the status in My Advance. You do not approve your own request.

Food expenses, hostel expenses, daily food consumption, and hostel occupancy are reserved labels. They do not have screens in this version. Use attendance, tasks, leave, expenses, and My Salary.

> **Casual, sick, paid, and other leave do not reduce salary in this application. Unpaid leave and absence do. A half day reduces half of one day's salary.**

## Practical exercise

Log in, punch in and out, complete one task, and open My Salary. If this designation submits admissions, save one draft.

## Frequently asked questions

- Q: Is my designation a separate login? A: No. It is Employee.
- Q: Can I see the center salary sheet? A: No.
