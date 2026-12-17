# SkillNexus ERP Leave Management

**SkillNexus ERP**

*Everything in One Ecosystem.*

Developed by Codevizor Technologies Pvt. Ltd.

Version 1.0 · 17 December 2026

Application reviewed: Mobile 1.0.12 (build 21); web panel on the same source commit

Source commit reviewed: `6ed2ddcf72cb26de649f641b55594b5cacfdc580`

> This training kit uses the SkillNexus ERP name. The installed application still shows the previous product name on many screens. Keep those screenshots as they are. Do not treat the on-screen name as a documentation error.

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
