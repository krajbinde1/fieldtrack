# SkillNexus ERP Role and Permission Matrix

**SkillNexus ERP**

*Everything in One Ecosystem.*

Developed by Codevizor Technologies Pvt. Ltd.

Version 1.0 · 17 December 2026

Application reviewed: Mobile 1.0.12 (build 21); web panel on the same source commit

Source commit reviewed: `6ed2ddcf72cb26de649f641b55594b5cacfdc580`

> This training kit uses the SkillNexus ERP name. The installed application still shows the previous product name on many screens. Keep those screenshots as they are. Do not treat the on-screen name as a documentation error.

## Permission matrix

| Action | Admin | Director | Coordinator | Center Manager | Finance | Employee |
| --- | --- | --- | --- | --- | --- | --- |
| All centers | Yes | No | No | No | No | No |
| Assigned centers only | No | Yes | Yes | Yes | Yes | Own work |
| Mobile app | Yes | Yes | Yes | Yes | No | Yes |
| Punch | No | No | No | Yes | No | Yes |
| Add Funds | Yes | No | No | No | No | No |
| View wallet | Yes | Yes | Yes | Yes | No | No |
| Submit admission | No | No | No | Review | No | Four designations |
| Assign task | No | To managers | To managers | To employees | No | Completes own |
| Expense approve | No | Final | Second | First | Pays | Submits |
| Salary configuration | Yes | Yes | No | No | No | No |
| Generate payroll | Yes | No | No | Yes | No | No |
| Approve payroll | Can open | Final | Verify | Submits | No | No |
| Record salary payment | No | No | No | No | Yes | No |
| Own slip | No | No | No | Own if employee flow | No | Yes |

These items are not separate finished screens in the reviewed source and must not be taught as available buttons: bulk salary payment on the web page, a payroll reopen form, a payroll reversal form, a bank-portal-specific Excel layout, separate statutory, center-wise, employee-wise, pending-payment, and audit report pages beyond Payroll Dashboard, Payroll History, the salary sheet PDF and Excel, Bank Excel, and the Payroll Reports audit list. Food and hostel screens are not in the application. Project Head is not offered in the role list and has no current module. The application does not calculate legal PF, ESIC, Professional Tax, TDS, gratuity, leave encashment, or notice recovery by itself.
