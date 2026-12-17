# SkillNexus ERP Payroll and Salary Management

**SkillNexus ERP**

*Everything in One Ecosystem.*

Developed by Codevizor Technologies Pvt. Ltd.

Version 1.0 · 17 December 2026

Application reviewed: Mobile 1.0.12 (build 21); web panel on the same source commit

Source commit reviewed: `6ed2ddcf72cb26de649f641b55594b5cacfdc580`

> This training kit uses the SkillNexus ERP name. The installed application still shows the previous product name on many screens. Keep those screenshots as they are. Do not treat the on-screen name as a documentation error.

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
