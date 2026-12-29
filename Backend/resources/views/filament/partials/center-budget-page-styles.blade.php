<style>
    .ft-budget-toolbar { display: flex; flex-wrap: wrap; gap: 12px; align-items: flex-end; justify-content: space-between; margin-bottom: 16px; }
    .ft-budget-toolbar label { font-size: 13px; color: #334155; font-weight: 600; }
    .ft-budget-toolbar select, .ft-budget-form input, .ft-budget-form select, .ft-budget-form textarea, .ft-budget-filters input, .ft-budget-filters select { display: block; width: 100%; margin-top: 4px; border: 1px solid #cbd5e1; border-radius: 8px; padding: 8px 10px; font-size: 14px; background: #fff; color: #0f172a; }
    .ft-budget-tabs { display: flex; gap: 4px; overflow-x: auto; margin: 0 0 16px; border-bottom: 1px solid #e2e8f0; }
    .ft-budget-tabs button { flex: 0 0 auto; padding: 10px 14px; color: #64748b; font-size: 14px; font-weight: 600; background: transparent; border: 0; border-bottom: 2px solid transparent; white-space: nowrap; cursor: pointer; }
    .ft-budget-tabs button.is-active { color: #0f766e; border-bottom-color: #0f766e; }
    .ft-budget-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 12px; margin-bottom: 20px; }
    .ft-budget-card { border: 1px solid #e2e8f0; background: #fff; border-radius: 12px; padding: 12px 16px; }
    .ft-budget-card.is-primary { background: #ecfdf5; border-color: #a7f3d0; }
    .ft-budget-card span { display: block; font-size: 12px; letter-spacing: .04em; text-transform: uppercase; color: #64748b; }
    .ft-budget-card strong { display: block; margin-top: 4px; font-size: 18px; color: #0f172a; }
    .ft-budget-note { margin: 0 0 16px; padding: 10px 12px; border: 1px solid #fde68a; background: #fffbeb; border-radius: 10px; color: #92400e; font-size: 13px; }
    .ft-budget-actions { display: flex; flex-wrap: wrap; gap: 8px; margin-bottom: 16px; }
    .ft-budget-button { display: inline-flex; align-items: center; justify-content: center; border-radius: 8px; background: #0f766e; color: #fff; padding: 8px 14px; font-size: 14px; font-weight: 600; text-decoration: none; border: 0; cursor: pointer; }
    .ft-budget-button.is-secondary { background: #fff; color: #0f172a; border: 1px solid #cbd5e1; }
    .ft-budget-button.is-danger { background: #b91c1c; }
    .ft-budget-form, .ft-budget-filters { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 12px; margin-bottom: 16px; padding: 16px; border: 1px solid #e2e8f0; border-radius: 12px; background: #fff; }
    .ft-budget-form .is-wide, .ft-budget-filters .is-wide { grid-column: 1 / -1; }
    .ft-budget-form label, .ft-budget-filters label { font-size: 13px; color: #334155; font-weight: 600; }
    .ft-budget-form-actions { grid-column: 1 / -1; display: flex; flex-wrap: wrap; gap: 8px; }
    .ft-budget-table-wrap { overflow-x: auto; border: 1px solid #e2e8f0; border-radius: 12px; background: #fff; margin-bottom: 16px; }
    .ft-budget-table { width: 100%; border-collapse: collapse; font-size: 14px; }
    .ft-budget-table th, .ft-budget-table td { padding: 8px 12px; text-align: left; border-top: 1px solid #e2e8f0; vertical-align: top; }
    .ft-budget-table th.num, .ft-budget-table td.num { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
    .ft-budget-table thead th { background: #f8fafc; border-top: 0; color: #475569; font-weight: 600; }
    .ft-budget-muted { color: #64748b; font-size: 13px; }
    .ft-budget-status { display: inline-block; padding: 2px 8px; border-radius: 999px; background: #f1f5f9; color: #334155; font-size: 12px; font-weight: 600; }
    .ft-budget-error { color: #b91c1c; font-size: 13px; margin: 0 0 12px; }
    @media (max-width: 720px) {
        .ft-budget-grid { grid-template-columns: 1fr 1fr; }
        .ft-budget-form, .ft-budget-filters { grid-template-columns: 1fr; }
    }
</style>
