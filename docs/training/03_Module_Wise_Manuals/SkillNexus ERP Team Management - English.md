# SkillNexus ERP Team Management

**SkillNexus ERP**

*Everything in One Ecosystem.*

Developed by Codevizor Technologies Pvt. Ltd.

Version 1.0 · 17 December 2026

Application reviewed: Mobile 1.0.12 (build 21); web panel on the same source commit

Source commit reviewed: `6ed2ddcf72cb26de649f641b55594b5cacfdc580`

> This training kit uses the SkillNexus ERP name. The installed application still shows the previous product name on many screens. Keep those screenshots as they are. Do not treat the on-screen name as a documentation error.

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
