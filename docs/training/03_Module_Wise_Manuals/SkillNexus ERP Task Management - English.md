# SkillNexus ERP Task Management

**SkillNexus ERP**

*Everything in One Ecosystem.*

Developed by Codevizor Technologies Pvt. Ltd.

Version 1.0 · 17 December 2026

Application reviewed: Mobile 1.0.12 (build 21); web panel on the same source commit

Source commit reviewed: `6ed2ddcf72cb26de649f641b55594b5cacfdc580`

> This training kit uses the SkillNexus ERP name. The installed application still shows the previous product name on many screens. Keep those screenshots as they are. Do not treat the on-screen name as a documentation error.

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
