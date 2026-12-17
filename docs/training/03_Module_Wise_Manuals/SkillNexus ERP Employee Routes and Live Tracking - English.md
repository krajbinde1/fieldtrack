# SkillNexus ERP Employee Routes and Live Tracking

**SkillNexus ERP**

*Everything in One Ecosystem.*

Developed by Codevizor Technologies Pvt. Ltd.

Version 1.0 · 17 December 2026

Application reviewed: Mobile 1.0.12 (build 21); web panel on the same source commit

Source commit reviewed: `6ed2ddcf72cb26de649f641b55594b5cacfdc580`

> This training kit uses the SkillNexus ERP name. The installed application still shows the previous product name on many screens. Keep those screenshots as they are. Do not treat the on-screen name as a documentation error.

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
