# SkillNexus ERP Expense Management

**SkillNexus ERP**

*Everything in One Ecosystem.*

Developed by Codevizor Technologies Pvt. Ltd.

Version 1.0 · 17 December 2026

Application reviewed: Mobile 1.0.12 (build 21); web panel on the same source commit

Source commit reviewed: `6ed2ddcf72cb26de649f641b55594b5cacfdc580`

> This training kit uses the SkillNexus ERP name. The installed application still shows the previous product name on many screens. Keep those screenshots as they are. Do not treat the on-screen name as a documentation error.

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
