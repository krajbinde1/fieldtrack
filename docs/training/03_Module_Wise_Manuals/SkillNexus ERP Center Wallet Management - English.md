# SkillNexus ERP Center Wallet Management

**SkillNexus ERP**

*Everything in One Ecosystem.*

Developed by Codevizor Technologies Pvt. Ltd.

Version 1.0 · 17 December 2026

Application reviewed: Mobile 1.0.12 (build 21); web panel on the same source commit

Source commit reviewed: `6ed2ddcf72cb26de649f641b55594b5cacfdc580`

> This training kit uses the SkillNexus ERP name. The installed application still shows the previous product name on many screens. Keep those screenshots as they are. Do not treat the on-screen name as a documentation error.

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
