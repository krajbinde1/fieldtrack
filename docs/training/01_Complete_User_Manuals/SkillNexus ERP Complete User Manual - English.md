# SkillNexus ERP Complete User Manual

**SkillNexus ERP**

*Everything in One Ecosystem.*

Developed by Codevizor Technologies Pvt. Ltd.

Version 1.0 · 17 December 2026

Application reviewed: Mobile 1.0.12 (build 21); web panel on the same source commit

Source commit reviewed: `6ed2ddcf72cb26de649f641b55594b5cacfdc580`

> This training kit uses the SkillNexus ERP name. The installed application still shows the previous product name on many screens. Keep those screenshots as they are. Do not treat the on-screen name as a documentation error.

## How to use this manual

Use the role manual for daily work. Use this complete manual to see how the modules connect. English names of screens, buttons, and fields are the names shown in the application.

## Application map

SkillNexus ERP is the training name. The installed screens may still show the previous product name. Centers contain employees. Employees punch attendance and may submit leave, tasks, expenses, and, for four designations, admissions. Supervisors approve. Admin adds wallet funds. Finance Team records approved expense payments and approved salary, advance, and settlement payments. Payroll never changes the wallet.

> **These items are not separate finished screens in the reviewed source and must not be taught as available buttons: bulk salary payment on the web page, a payroll reopen form, a payroll reversal form, a bank-portal-specific Excel layout, separate statutory, center-wise, employee-wise, pending-payment, and audit report pages beyond Payroll Dashboard, Payroll History, the salary sheet PDF and Excel, Bank Excel, and the Payroll Reports audit list. Food and hostel screens are not in the application. Project Head is not offered in the role list and has no current module. The application does not calculate legal PF, ESIC, Professional Tax, TDS, gratuity, leave encashment, or notice recovery by itself.**

## Notifications

The application sends notifications for attendance, tasks, admissions, expenses, approvals, payments, leave, attendance correction, payroll approval, salary payment, salary slip availability, salary advance, and settlement where those events exist. Open the notification and go to the named screen. Salary notifications do not include the salary amount or the bank account number. A notification is a prompt, not the approval itself.

## Reports that exist

- Attendance history and attendance monitoring screens.
- Admission lists and target achievement.
- Task lists, including overdue after the due date.
- Expense lists and Payment Reports for Finance Team.
- Center Wallet ledger download for Admin, Director, Coordinator, and Center Manager.
- Payroll Dashboard totals, salary sheet PDF, salary sheet Excel, Finance Team Bank Excel, employee slip PDF, and the Payroll Reports audit list.

## Project Head

Project Head remains an old login value. It is not offered in the role picker, it cannot use the mobile app, and it has no current module. Do not train a Project Head operating procedure.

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

## Center management

### Purpose

A center is the workplace boundary for people, attendance, admissions, wallet, and payroll.

### Authorized roles

Admin creates centers and can see every center. Director, Center Coordinator, Center Manager, and Finance Team see only assigned centers.

### Navigation path

Web panel → Organization → Center Dashboard. People → Team Management is the staff list. Admin selects a center before Field Operations menus appear.

### Prerequisites

Admin login.

### Screenshot

> **No application screenshot is embedded in this section. See 08_Screenshots/SCREENSHOT_LOG.md. Do not use a drawn picture as if it were the application.**

### Step-by-step instructions

1. Open Organization → Center Dashboard.
2. Create the center and enter its name and scheme details.
3. Assign the Center Coordinator and Center Manager.
4. Admin must select that center before center-specific menus such as Attendance, Admissions, Leave Requests, and Employee Routes appear.
5. Save and confirm the center appears only for the assigned people.

### Important fields

- Center name
- Scheme
- Coordinator
- Manager

### Expected result

Assigned users see that center. Unassigned users do not.

### Approval workflow

Assignment is done by Admin. It is not an approval chain.

### Important rules

- One user may be limited to one center or assigned to more than one.
- Director is not organization-wide.

### Access restrictions

A coordinator cannot open an unassigned center.

### Common mistakes

- Creating a center and forgetting the coordinator, which later blocks attendance correction.

### Troubleshooting

- If a center is missing from a dashboard, check the assignment before creating a duplicate.

### Practical exercise

Create a training center and assign one coordinator and one manager.

### Frequently asked questions

- Q: Can a manager see every center? A: No, only managed centers.

## Team management

### Purpose

Employees are created once and then given a designation and a center.

### Authorized roles

Admin and Director create and edit employees. Center Manager can view the team for the managed center. The manager cannot set salary.

### Navigation path

Web panel → Team Management → Employees. Mobile team tiles are for viewing the assigned team.

### Prerequisites

A center exists.

### Screenshot

> **No application screenshot is embedded in this section. See 08_Screenshots/SCREENSHOT_LOG.md. Do not use a drawn picture as if it were the application.**

### Step-by-step instructions

1. Create the employee with name, Mobile Number, designation, and center. The first Login ID is that Mobile Number.
2. Set the login to active and share the first password through the office process.
3. A password reset on this screen sets the password to the last 4 digits of the current mobile number. It does not change the Login ID.
4. To stop access, mark the person inactive. Do not delete a person who has attendance or payroll history.
5. Set Last Working Date when the person exits.

### Important fields

- Full name
- Mobile number
- Designation
- Center
- Status
- Last Working Date

### Expected result

The person can sign in and sees the employee app. Designation does not create a second login role.

### Approval workflow

No separate approval. Salary is a different Admin or Director action.

### Important rules

- Designations are Trainer, Mobilizer, Food & Hostel Supervisor, Housekeeper, Q Team, Counsellor, Receptionist, MIS, Placement Officer, Warden, and Watchman.
- Only Trainer, Mobilizer, Housekeeper, and MIS can submit admissions.
- Food and hostel permissions are reserved. Those screens are not available.

### Access restrictions

An employee cannot open Team Management administration.

### Common mistakes

- Treating a designation as a different password role.
- Deleting history.

### Troubleshooting

- If login fails, confirm the user is active and the mobile number matches.

### Practical exercise

Create a fictional training employee and sign in as that employee.

### Frequently asked questions

- Q: Does Counsellor submit admissions? A: No.

## Routes and live tracking

### Purpose

While an employee is punched in, the mobile app can send location points for the active route.

### Authorized roles

The employee uses the phone. Supervisors open Active Routes and history for their centers.

### Navigation path

Mobile → Active Routes or the tracking screen shown after Punch In. Web or supervisor views → route history and playback.

### Prerequisites

Punch In, GPS, and location permission, including background location where the phone asks for it.

### Screenshot

> **No application screenshot is embedded in this section. See 08_Screenshots/SCREENSHOT_LOG.md. Do not use a drawn picture as if it were the application.**

### Step-by-step instructions

1. Punch In.
2. Keep location permission allowed.
3. The supervisor opens the active route and reads the last known location.
4. After Punch Out, open Route History and use playback speed only to review the stored points.

### Important fields

- Active route
- Last known location
- Playback speed

### Expected result

Stored points can be reviewed. The map cannot show a point that the phone did not send.

### Approval workflow

No approval.

### Important rules

- Tracking depends on the phone permission and network.
- Do not expect a route for a person who has not punched in.

### Access restrictions

Supervisors see assigned centers only.

### Common mistakes

- Turning off GPS and expecting a live dot.

### Troubleshooting

- If the last point is old, ask the employee to check permission and network. Do not invent a location.

### Practical exercise

Punch In on a training phone outdoors and confirm a point appears for the supervisor.

### Frequently asked questions

- Q: Can playback create missing points? A: No.

## Leave

### Purpose

An employee asks for leave. The supervisor approves or rejects it. Approved leave is stored on attendance.

### Authorized roles

Employee submits. Center Manager and the assigned supervisors decide according to the leave screen.

### Navigation path

Mobile → Leave.

### Prerequisites

An active employee.

### Screenshot

> **No application screenshot is embedded in this section. See 08_Screenshots/SCREENSHOT_LOG.md. Do not use a drawn picture as if it were the application.**

### Step-by-step instructions

1. Open Leave.
2. Choose the type: Casual, Sick, Paid, Unpaid, or Other.
3. Enter the dates and reason and submit.
4. The approver approves or rejects.
5. The employee reads the status in leave history.

### Important fields

- Leave type
- Dates
- Reason
- Status

### Expected result

Approved leave appears on attendance. Payroll treats Casual, Sick, Paid, and Other as paid, and Unpaid as unpaid.

### Approval workflow

Submission then approval.

### Important rules

- Do not describe this as a statutory leave balance. The application stores the request and the decision.

### Access restrictions

An employee sees their own requests.

### Common mistakes

- Choosing Paid when the day should be unpaid.

### Troubleshooting

- If the day still shows Absent, confirm the leave was approved for that date.

### Practical exercise

Submit one unpaid and one paid training request and compare the payroll effect on paper using the examples.

### Frequently asked questions

- Q: Does sick leave reduce salary in this application? A: No. Only Unpaid leave is unpaid in payroll.

## Admissions

### Purpose

Selected designations submit a learner admission. A reviewer confirms, rejects, or reverts it.

### Authorized roles

Trainer, Mobilizer, Housekeeper, and MIS can submit. Other designations cannot. Review is done by the center supervisors who have the admissions screens.

### Navigation path

Mobile → Admissions. Web admissions screens are available to the roles that already manage admissions.

### Prerequisites

The designation must be allowed to submit, and the center must be assigned.

### Screenshot

> **No application screenshot is embedded in this section. See 08_Screenshots/SCREENSHOT_LOG.md. Do not use a drawn picture as if it were the application.**

### Step-by-step instructions

1. Open a new admission.
2. Complete the form. A draft can be saved before submission.
3. Submit.
4. The reviewer confirms, rejects, or reverts.
5. Track the status. Upload only the documents the form asks for.

### Important fields

- Learner details
- Center
- Draft
- Submitted
- Confirmed
- Rejected
- Reverted

### Expected result

A confirmed admission counts for the center and the employee who submitted it.

### Approval workflow

Submit, then review.

### Important rules

- Counsellor, Receptionist, Q Team, Placement Officer, Warden, Watchman, and Food & Hostel Supervisor do not submit admissions.

### Access restrictions

Center-wise lists follow the user's centers.

### Common mistakes

- Submitting from a designation that the server rejects.

### Troubleshooting

- If Submit is refused, check the designation before repeating the form.

### Practical exercise

Submit one training admission as Mobilizer and confirm it as the assigned reviewer.

### Frequently asked questions

- Q: Can every employee admit a learner? A: No.

## Admission targets

### Purpose

Supervisors assign a monthly target. The application can show the weekly split and achievement.

### Authorized roles

Director, Center Coordinator, and Center Manager for their centers.

### Navigation path

Admissions → Targets.

### Prerequisites

The employee and center exist.

### Screenshot

> **No application screenshot is embedded in this section. See 08_Screenshots/SCREENSHOT_LOG.md. Do not use a drawn picture as if it were the application.**

### Step-by-step instructions

1. Open targets.
2. Select the month, center, and employee.
3. Enter the monthly target.
4. Save and review achievement against confirmed admissions.

### Important fields

- Month
- Employee
- Target
- Achievement

### Expected result

The target is visible to the assigned supervisors and can be compared with admissions.

### Approval workflow

Assignment by the supervisor. It is not a learner approval.

### Important rules

- Use the target already shown by the screen. Do not invent an extra weekly rule.

### Access restrictions

Employees see their own target where the app shows it. They do not assign targets.

### Common mistakes

- Assigning a target to a person in another center.

### Troubleshooting

- If the employee is missing, check the center assignment.

### Practical exercise

Assign a small training target and compare it with one confirmed admission.

### Frequently asked questions

- Q: Does a target confirm an admission? A: No.

## Tasks

### Purpose

A supervisor assigns work and the assigned person completes it.

### Authorized roles

Director assigns to Center Managers of directed centers. Center Coordinator assigns to Center Managers of coordinated centers. Center Manager assigns to employees of the managed center. The assigned person completes the task. Admin does not have the task assignment pages.

### Navigation path

Mobile → Tasks, My Tasks, or Assign Task. The same names appear in the web task pages for roles that have them.

### Prerequisites

The assignee belongs to the center.

### Screenshot

> **No application screenshot is embedded in this section. See 08_Screenshots/SCREENSHOT_LOG.md. Do not use a drawn picture as if it were the application.**

### Step-by-step instructions

1. Open Assign Task.
2. Enter title, description, employee, due date, and priority.
3. Save.
4. The employee opens My Tasks and marks the task complete.
5. Overdue starts after the due date. A task due today is not overdue.

### Important fields

- Title
- Description
- Assigned by
- Assigned employee
- Due date
- Priority
- Status

### Expected result

The assignee sees the task and the assigner sees its status.

### Approval workflow

No second approval after completion.

### Important rules

- Only the assignee completes the task.
- Admin is not part of this chain.

### Access restrictions

A task does not cross into an unassigned center.

### Common mistakes

- Completing a task for someone else.
- Treating today as overdue.

### Troubleshooting

- If the employee cannot see the task, confirm it was assigned to that person.

### Practical exercise

Assign one task and complete it from the employee login.

### Frequently asked questions

- Q: Can a manager assign a task to any center? A: No, only the managed center.

## Expenses

### Purpose

A claim moves from the employee to the Center Manager, then the Center Coordinator, then the Director. Finance Team records payment after Director approval.

### Authorized roles

Employee or Mobilizer submits. Center Manager, Center Coordinator, and Director approve in that order. Finance Team pays. Admin does not replace Finance Team for the payment.

### Navigation path

Web → Expenses. The list tabs are Pending Payment, Approved, Rejected, Paid, and History. Mobile uses the Expenses tile.

### Prerequisites

A center and a category.

### Screenshot

> **No application screenshot is embedded in this section. See 08_Screenshots/SCREENSHOT_LOG.md. Do not use a drawn picture as if it were the application.**

### Step-by-step instructions

1. Create the expense with category, amount, and documents.
2. Submit.
3. Center Manager approves or rejects.
4. Center Coordinator approves or rejects.
5. Director approves or rejects.
6. Finance Team records the payment reference.
7. If the expense uses the wallet, the wallet settlement is the payment. Do not pay it again.

### Important fields

- Category
- Amount
- Documents
- Status
- Payment reference

### Expected result

The claim ends as paid or rejected. The wallet balance changes only when the expense is a wallet expense.

### Approval workflow

Employee → Center Manager → Center Coordinator → Director → Finance Team payment.

### Important rules

- Do not skip an approver.
- A rejected claim needs a new submission or the correction path the screen provides.

### Access restrictions

Approvers see their centers. An employee sees their own claims.

### Common mistakes

- Asking Finance Team to pay before Director approval.
- Paying a wallet expense a second time.

### Troubleshooting

- If the claim is not in the finance queue, read the current status. It may still be with a manager, coordinator, or director.

### Practical exercise

Submit a small training expense and walk it through each approval without using production money.

### Frequently asked questions

- Q: Can Finance Team approve the amount? A: Finance Team records payment after approval. Finance Team is not the amount approver.

## Center Wallet

### Purpose

The wallet holds center funds. Available balance is posted money. Pending expenses are not yet posted. The ledger shows posted credits and debits.

### Authorized roles

Admin adds funds. Director, Center Coordinator, and Center Manager can view the wallet for their centers. Finance Team has no wallet pages.

### Navigation path

Web → Center Wallet. The page tabs are Overview, Add Funds, Fund Transfer History, Fund Returns, Wallet Ledger, and Wallet Reports. Add Funds is shown to Admin.

### Prerequisites

A center exists. Admin is required to add funds.

### Screenshot

> **No application screenshot is embedded in this section. See 08_Screenshots/SCREENSHOT_LOG.md. Do not use a drawn picture as if it were the application.**

### Step-by-step instructions

1. Admin opens Add Funds, selects the center, amount, date, mode, and reference, then saves.
2. The overview shows the available balance.
3. Pending expenses are shown separately from the posted balance.
4. Open Wallet Ledger to read each posted credit or debit, including UTR or reference.
5. Download the ledger from the ledger page.
6. A reversal is an authorized correction of a posted wallet entry. It is not a salary action.

### Important fields

- Available balance
- Pending expenses
- Balance after pending expenses
- Last fund received
- UTR
- Ledger

### Expected result

A posted credit increases the wallet. A posted expense debit decreases it. A pending expense does not decrease the posted balance until it is posted.

### Approval workflow

Admin posts funds. Expense approval is a different workflow. Director can view but cannot add funds.

### Important rules

- Salary never debits this wallet.
- Do not teach Finance Team as the fund allocator.

### Access restrictions

Users see assigned centers only. Admin sees all.

### Common mistakes

- Treating pending expenses as already deducted from the posted balance.
- Recording salary in the wallet.

### Troubleshooting

- If the balance looks short, open the ledger and separate pending rows from posted rows.

### Practical exercise

On a training center, read the overview and download the ledger. Do not add production funds.

### Frequently asked questions

- Q: Who presses Add Funds? A: Admin.

## Who uses payroll

| Screen | Who can open it | What they may do |
| --- | --- | --- |
| Payroll Dashboard | Admin, Director, Center Coordinator, Center Manager | See totals for allowed centers and the selected month |
| Payroll Settings | Admin, Director | Choose Simple or Professional structure for a center and an effective month |
| Employee Salary | Admin, Director | Enter or revise salary. Center Manager cannot |
| Bank Details | Admin, Director, Finance Team | Store account details. Employees do not see other people's accounts |
| Holiday Calendar | Admin, Director, Center Coordinator, Center Manager | Add a center holiday |
| Attendance Correction | All payroll roles except Finance Team | Request or decide, according to role |
| Generate Monthly Payroll | Center Manager and Admin | Build the draft for a finished month |
| Salary Approvals | Center Coordinator, Director, Admin | Verify or give final approval |
| Salary Payments | Finance Team records payment. Admin and Director can open the list | Only Finance Team can press Record payment successfully |
| Salary Advance | Employee, Center Manager, Center Coordinator, Director, Admin, Finance Team | Request, approve, or pay according to role |
| Advance Ledger | Roles other than the ordinary employee viewing only their own advance | See recovery entries |
| Full & Final Settlement | Center Manager or Coordinator starts it; Coordinator and Director decide; Finance Team pays | Amounts for gratuity, leave, and notice stay zero until entered |
| Payroll Reports | Everyone who can open Payroll | The screen shows an audit list, not a set of separate report pages |
| My Salary on mobile | Employee | Own slips and own advance only |

> **These items are not separate finished screens in the reviewed source and must not be taught as available buttons: bulk salary payment on the web page, a payroll reopen form, a payroll reversal form, a bank-portal-specific Excel layout, separate statutory, center-wise, employee-wise, pending-payment, and audit report pages beyond Payroll Dashboard, Payroll History, the salary sheet PDF and Excel, Bank Excel, and the Payroll Reports audit list. Food and hostel screens are not in the application. Project Head is not offered in the role list and has no current module. The application does not calculate legal PF, ESIC, Professional Tax, TDS, gratuity, leave encashment, or notice recovery by itself.**

## Payroll Dashboard

Web: Payroll Management → Payroll → Payroll Dashboard. Choose the month and year. The dashboard shows employee counts, missing salary configuration, gross, attendance deductions, advance recovery, net payable, pending corrections, pending approvals, approved and paid amounts, pending payments, and outstanding advances for the centers that person may see. Director is limited to directed centers. Admin sees the organization. Finance Team does not get this dashboard; Finance Team lands on Salary Payments.

## Center payroll settings

1. Sign in as Admin or Director.
2. Open Payroll → Payroll Settings, or open the center and use Payroll Settings.
3. Select the center. A director must be assigned to that center.
4. Choose Simple Salary Structure or Professional Salary Structure.
5. Set the effective month. Earlier approved payroll is not rewritten.
6. Set the weekly off. Sunday is the default.
7. Enter the legal employer name. The application rejects the old product name as the employer name.
8. Save. Each center can use a different structure.

Simple structure uses one monthly gross. Professional structure uses Basic Salary, HRA, Special Allowance, and other allowance fields. Those components must add up to the monthly gross. Statutory boxes are amounts entered for the month. They are not rates and they are not a compliance certificate.

## Employee salary and bank details

1. Open Team Management → Users / Employees → Edit.
2. Use Salary Details. This action is for Admin and Director.
3. Enter the monthly salary or the professional components, the effective date, and the reason for a revision.
4. Save. The old salary row remains for earlier dates.
5. Use Bank Details for account holder, bank name, account number, confirm account number, IFSC, and branch.
6. The account number is masked outside payment and export.

> **Center Manager cannot add or edit salary configuration. Training documents use fictional banks only.**

## Attendance correction

Path on the web: Payroll → Attendance Correction. The mobile path is Payroll Management → Attendance Correction, and the mobile button is Submit yesterday as present. The mobile screen sends yesterday as Present with 09:00 and 18:00. Use the web form when the date, status, or punch times must be chosen.

1. Center Manager selects the employee, date, requested status, corrected Punch In, corrected Punch Out, and reason. The Center Manager cannot edit the original attendance.
2. The request waits for the Center Coordinator. If the center has no coordinator, the application stops. It does not skip to the Director.
3. The Coordinator verifies and approves or rejects.
4. The Director gives the final approval or rejects.
5. An approved correction is kept beside the original attendance. The original punch is not replaced.
6. The Center Manager's own correction is started by the Center Coordinator.
7. A person cannot approve their own request.
8. After payroll for that month is approved, the correction cannot be used to change that locked payroll.

## Generate the monthly salary sheet

1. Center Manager opens Generate Monthly Payroll and selects the center, month, and year. On mobile the button Calculate last month draft uses the previous month.
2. Resolve missing salary configuration and pending attendance corrections. Final submission is blocked while those remain.
3. Generate the draft. Review each employee, payable days, attendance deduction, earnings, advance recovery, deductions, and net payable.
4. The configured monthly salary is read-only on this screen.
5. Recalculate while the run is still a draft if attendance or a correction changed.
6. Submit. The status becomes pending coordinator.
7. A draft can be prepared before month end, but final submission of an open month needs a Director early-submission reason.

## Approval and payment

Statuses shown on screen, with underscores turned into spaces: draft, pending coordinator, pending director, approved pending payment, partially paid, paid, rejected, returned.

1. Center Coordinator opens Salary Approvals, checks the sheet, and approves or returns it.
2. Director opens Salary Approvals and gives the final approval or returns it.
3. Approved payroll is locked as a snapshot. Paid payroll is not overwritten.
4. Finance Team opens Salary Payments, enters Mode, Reference, and Date, and presses Record payment for one employee.
5. The payment cannot exceed the outstanding approved net. A repeated reference for the same line does not create a second payment.
6. Zero net needs no payment.
7. There is no Select all button for bulk payment on the web page. Bulk payment exists in the service used by the finance API and must be taught as unavailable on the current web screen.
8. Bank Excel is available to Finance Team from the approved run. It is a generic sheet with holder, account, IFSC, and amount. It does not send money to a bank.
9. Admin or Director may see Record payment on Salary Payments. The server accepts the payment only from Finance Team.

## Salary slip

After the salary line is paid, the employee opens My Salary on the mobile app, selects the month, and can view or download the slip. The slip shows earnings, attendance deduction, advance recovery, statutory amounts that were entered, other deductions, and net salary. An employee cannot open another employee's slip.

## Salary advance

The employee submits the amount and reason. Center Manager approves the team request, then Center Coordinator, then Director. Finance Team records the payment with a reference. Recovery begins in the selected month, either in full or in installments. A Center Manager's own request skips the manager step and starts with the Coordinator. The approved amount and the recovery plan are fixed at approval. Proposed recovery is not the same as money already recovered. The ledger receives a recovery entry only when the related salary is fully paid.

Training examples, using the recovery rule and not a live payment: a ₹5,000.00 advance recovered in one month deducts ₹5,000.00 from that month if net pay can cover it. A ₹10,000.00 advance in four installments deducts ₹2,500.00 a month. If net pay can cover only ₹800.00, ₹800.00 is recovered and ₹1,700.00 of that installment stays outstanding. On exit, the outstanding advance is a deduction on the settlement only when the settlement includes it.

## Full and final settlement

Center Manager starts Full & Final Settlement with the employee, last working date, and reason. Center Coordinator verifies. Director approves. Finance Team records the payment. The Center Manager's own settlement is started by the Coordinator. Pending salary can be included. Gratuity, leave encashment, and notice recovery stay zero until an authorized person enters an amount. They are not automatic. The old salary and attendance history remains.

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
