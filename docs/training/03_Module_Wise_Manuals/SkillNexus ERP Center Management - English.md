# SkillNexus ERP Center Management

**SkillNexus ERP**

*Everything in One Ecosystem.*

Developed by Codevizor Technologies Pvt. Ltd.

Version 1.0 · 17 December 2026

Application reviewed: Mobile 1.0.12 (build 21); web panel on the same source commit

Source commit reviewed: `6ed2ddcf72cb26de649f641b55594b5cacfdc580`

> This training kit uses the SkillNexus ERP name. The installed application still shows the previous product name on many screens. Keep those screenshots as they are. Do not treat the on-screen name as a documentation error.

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
