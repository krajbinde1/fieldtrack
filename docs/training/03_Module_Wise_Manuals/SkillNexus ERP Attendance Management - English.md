# SkillNexus ERP Attendance Management

**SkillNexus ERP**

*Everything in One Ecosystem.*

Developed by Codevizor Technologies Pvt. Ltd.

Version 1.0 · 17 December 2026

Application reviewed: Mobile 1.0.12 (build 21); web panel on the same source commit

Source commit reviewed: `6ed2ddcf72cb26de649f641b55594b5cacfdc580`

> This training kit uses the SkillNexus ERP name. The installed application still shows the previous product name on many screens. Keep those screenshots as they are. Do not treat the on-screen name as a documentation error.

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
