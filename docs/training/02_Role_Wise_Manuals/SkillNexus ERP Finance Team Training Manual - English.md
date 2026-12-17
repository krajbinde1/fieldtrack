# SkillNexus ERP Finance Team Training Manual

**SkillNexus ERP**

*Everything in One Ecosystem.*

Developed by Codevizor Technologies Pvt. Ltd.

Version 1.0 · 17 December 2026

Application reviewed: Mobile 1.0.12 (build 21); web panel on the same source commit

Source commit reviewed: `6ed2ddcf72cb26de649f641b55594b5cacfdc580`

> This training kit uses the SkillNexus ERP name. The installed application still shows the previous product name on many screens. Keep those screenshots as they are. Do not treat the on-screen name as a documentation error.

## Role and responsibilities

Finance Team records payments after approval. It does not decide salary amounts and does not operate the Center Wallet.

### Where this role signs in

Web panel only.

### This role can

- Record expense payments.
- Record one salary payment at a time.
- Record advance and settlement payments.
- Download Bank Excel.

### This role cannot

- Sign in on mobile.
- Add wallet funds.
- Approve a salary sheet.
- See a center that is not assigned.

## Daily, weekly, and monthly work

### Daily

- Clear the expense payment queue.
- Record only payments that have a real reference.

### Weekly

- Match payment references to the bank advice.
- Separate wallet expenses from unpaid claims.

### Monthly

- Pay approved salary lines.
- Download Bank Excel.
- Confirm advance recovery appears only after a line is fully paid.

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

## Finance Team responsibilities that exist

Finance Team signs in on the web panel only. The sidebar contains Main Dashboard, Assigned Centers, Expenses, Payment Reports, and Payroll. Finance Team does not punch, does not use the mobile app, does not approve a salary amount, and does not add money to a Center Wallet.

### Expenses

1. Open Expenses after the Director has approved a claim.
2. Check the amount, center, category, and documents.
3. Record the payment with the payment mode and reference.
4. If the expense was already settled from the Center Wallet, do not record a second payment.

### Salary, advance, and settlement

1. Open Payroll. The landing section is Salary Payments.
2. Open an approved run. Status must be approved pending payment or partially paid.
3. Enter Mode, Reference, and Date. Press Record payment on one employee line.
4. Download Bank Excel for the approved run when the bank details are complete. Missing bank details must be completed by Admin or Director before a reliable export.
5. For an approved advance, record the advance payment from Salary Advance. This is not a salary payment and not a wallet debit.
6. For an approved settlement, record the settlement payment from Full & Final Settlement.
7. Open Advance Ledger to see a recovery after the related salary line is fully paid.

> **Recording a payment stores the reference. It does not start a bank transfer. Bulk payment, reopen, and reversal have service support but no dedicated buttons on this web page.**

## What Finance Team does not do

- Add Funds is Admin only. Finance Team cannot open it.
- Center Wallet overview, ledger, transfers, and returns are for Admin, Director, Center Coordinator, and Center Manager.
- Finance Team does not change salary configuration or approve the salary sheet.
- Finance Team does not approve attendance corrections.

## Separation from Center Wallet

Salary payment, salary advance payment, and settlement payment do not change the center wallet balance. Wallet fund allocation is an Admin action under Center Wallet. Expense payment after Director approval is a separate Finance Team action on Expenses. Do not record a salary in the wallet and do not record a wallet expense as salary.

## Payroll calculation used by the application

The server divides the applicable monthly salary by the actual number of calendar days in that month. A payable day counts as 2 half-units. A half day counts as 1 half-unit. If every eligible day in the slice is payable, the result is the full monthly salary, including February, a 30-day month, and a 31-day month. Otherwise the salary is the monthly salary multiplied by payable half-units and divided by calendar days times 2, rounded half up on the smallest currency unit.

Demonstration gross ₹31,000.00 for March 2026, which has 31 days and Sundays on 1, 8, 15, 22 and 29. Weekly off is Sunday unless the center setting says another day. These figures follow that rule. They are training figures, not a live payroll run.

| Example | Payable treatment | Earned | Attendance deduction |
| --- | --- | --- | --- |
| Full month, any length | All eligible days payable | ₹31,000.00 | ₹0.00 |
| March, one absent day | One unpaid day | ₹30,000.00 | ₹1,000.00 |
| March, two absent days | Two unpaid days | ₹29,000.00 | ₹2,000.00 |
| March, one half day | One half-unit unpaid | ₹30,500.00 | ₹500.00 |
| Paid leave on a working day | Paid leave is payable | ₹31,000.00 if nothing else is unpaid | ₹0.00 |
| Unpaid leave | Same as one absent day | ₹30,000.00 | ₹1,000.00 |
| February, 28 days, one absent | One unpaid day in 28 | ₹29,892.86 | ₹1,107.14 |
| Leap February, 29 days, one absent | One unpaid day in 29 | ₹29,931.03 | ₹1,068.97 |
| Joined 16 March, all later days payable | 16 payable days | ₹16,000.00 | Balance of the month is outside employment |
| Last working day 10 March, earlier days payable | 10 payable days | ₹10,000.00 | Days after exit are outside employment |
| Salary ₹20,000.00 from 1 March and ₹40,000.00 from 16 March, all payable | Two slices | ₹30,322.58 | ₹9,677.42 then ₹20,645.16 |

> **Casual, sick, paid, and other leave are treated as paid leave by this payroll. Only unpaid leave is unpaid. This is the application's rule, not a legal opinion. A paid holiday and the weekly off count as payable without a punch. An unpaid holiday is unpaid unless the person actually worked. A future working day is not marked Present. Sunday remains the weekly off even if a punch exists, when Sunday is the configured weekly off.**

A salary advance recovery reduces net pay only up to the outstanding advance and never below zero. Recovery is posted to the advance ledger only when that salary line is fully paid. Employer statutory amounts entered by Admin do not reduce net pay. Employee statutory amounts do. The slip states that the sheet is not a legal compliance certificate. No statutory rate is stored in the application.

## Practical exercise

On a training run, identify Record payment, Mode, Reference, and Date. Stop before saving if the run is production data.

## Frequently asked questions

- Q: Does Record payment send money? A: No. It stores the payment you already made or received instructions to record.
- Q: Can Finance add wallet funds? A: No.
