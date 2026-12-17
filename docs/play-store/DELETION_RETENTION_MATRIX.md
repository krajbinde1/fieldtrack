# Proposed account deletion and retention matrix

This matrix is for owner approval. The application does not delete the rows marked **Keep**. Deactivating a login is not completed account deletion.

| Record | On an approved deactivation request today | Proposed later action | Owner decision |
| --- | --- | --- | --- |
| Login active flag | Set inactive so the person cannot sign in | Keep inactive unless the organization restores it | Confirm |
| Session tokens | Revoke | Keep revoked | Confirm |
| Firebase device tokens and registered device id | Remove | Keep removed | Confirm |
| Name, Login ID, mobile, email, employee code | Unchanged | Remove or mask only the fields the owner lists | Required before any removal |
| Password hash | Unchanged | Remove only if the login will never be restored | Required |
| Attendance punches and punch photographs | Unchanged | Keep for the period the owner sets | Required: period not defined |
| Route points | Unchanged | Keep with the attendance record | Required: period not defined |
| Payroll, salary, and payment rows | Unchanged | Keep for the legal and accounting period the owner sets | Required: period not defined |
| Bank account details | Unchanged | Keep or restrict to payroll administrators | Required |
| Expenses, receipts, and center-wallet entries | Unchanged | Keep with the financial records | Required: period not defined |
| Admissions and uploaded admission documents | Unchanged | Keep with the center record | Required |
| Leave, tasks, and field-activity records | Unchanged | Keep with the operational history | Required |
| Deletion request and its audit history | Kept, including the reason and the actor | Keep as the record of the decision | Confirm |
| Decision notice to the person | Recorded as not emailed | Send only through a channel the owner confirms | Required |

No statutory period is stated here. Codevizor Technologies Pvt. Ltd. support for questions about this matrix: support@codevizor.com, +91 9145433001, P-701, Oasis Insignia, Near Maldhaka, Chhatrapati Sambhajinagar, Maharashtra, India.
