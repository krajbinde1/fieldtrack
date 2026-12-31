<style>
    .ft-budget-toolbar { display: flex; flex-wrap: wrap; gap: 12px; align-items: flex-end; justify-content: space-between; margin-bottom: 14px; overflow: visible; }
    .ft-budget-toolbar label { font-size: 13px; color: #334155; font-weight: 600; }
    .ft-budget-toolbar select, .ft-budget-form input, .ft-budget-form select, .ft-budget-form textarea, .ft-budget-filters input, .ft-budget-filters select, .ft-budget-modal input, .ft-budget-modal select, .ft-budget-modal textarea { display: block; width: 100%; margin-top: 4px; border: 1px solid #cbd5e1; border-radius: 8px; padding: 8px 10px; font-size: 14px; background: #fff; color: #0f172a; }
    .ft-budget-tabs { display: flex; gap: 4px; overflow-x: auto; margin: 0 0 14px; border-bottom: 1px solid #e2e8f0; }
    .ft-budget-tabs button { flex: 0 0 auto; padding: 10px 14px; color: #64748b; font-size: 14px; font-weight: 600; background: transparent; border: 0; border-bottom: 2px solid transparent; white-space: nowrap; cursor: pointer; }
    .ft-budget-tabs button.is-active { color: #0f766e; border-bottom-color: #0f766e; }
    .ft-budget-badge { display: inline-flex; min-width: 18px; height: 18px; margin-left: 6px; padding: 0 6px; align-items: center; justify-content: center; border-radius: 999px; background: #0f766e; color: #fff; font-size: 11px; }
    .ft-budget-hero { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px; margin-bottom: 12px; }
    .ft-budget-card { border: 1px solid #e2e8f0; background: #fff; border-radius: 14px; padding: 16px 18px; box-shadow: 0 8px 24px rgba(15, 23, 42, .04); }
    button.ft-budget-card { width: 100%; text-align: left; cursor: pointer; position: relative; padding-right: 36px; }
    .ft-budget-card.is-available { background: linear-gradient(180deg, #ecfdf5 0%, #ffffff 100%); border-color: #86efac; }
    .ft-budget-card.is-available.is-negative { background: linear-gradient(180deg, #fef2f2 0%, #ffffff 100%); border-color: #fca5a5; }
    .ft-budget-card.is-principal { background: linear-gradient(180deg, #0f2744 0%, #16375f 100%); border-color: #0f2744; }
    .ft-budget-card span { display: block; font-size: 12px; letter-spacing: .04em; text-transform: uppercase; color: #64748b; }
    .ft-budget-card strong { display: block; margin-top: 6px; font-size: 24px; color: #0f172a; }
    .ft-budget-card.is-available strong { color: #047857; }
    .ft-budget-card.is-available.is-negative strong, .ft-budget-amount.is-negative { color: #b91c1c; }
    .ft-budget-card.is-principal span, .ft-budget-card.is-principal strong { color: #f8fafc; }
    .ft-budget-card.is-debt { background: linear-gradient(180deg, #fef2f2 0%, #ffffff 100%); border-color: #fca5a5; }
    .ft-budget-card.is-debt span, .ft-budget-card.is-debt strong { color: #b91c1c; }
    .ft-budget-card .as-on { display: block; margin-top: 2px; font-size: 11px; font-weight: 600; letter-spacing: 0; text-transform: none; color: inherit; opacity: .85; }
    .ft-budget-summary { border: 1px solid #e2e8f0; background: #fff; border-radius: 14px; overflow: hidden; margin-bottom: 14px; }
    .ft-budget-summary button { display: flex; width: 100%; justify-content: space-between; align-items: center; gap: 12px; padding: 11px 16px; border: 0; border-top: 1px solid #f1f5f9; background: #fff; color: #0f172a; font-size: 14px; cursor: pointer; text-align: left; }
    .ft-budget-summary button:first-child { border-top: 0; }
    .ft-budget-summary button:hover { background: #f8fafc; }
    .ft-budget-summary span { color: #475569; }
    .ft-budget-summary strong { font-variant-numeric: tabular-nums; display: inline-flex; align-items: center; gap: 6px; }
    .ft-budget-has-chevron { position: relative; }
    .ft-budget-chevron { display: inline-block; width: 7px; height: 7px; border-right: 2px solid currentColor; border-top: 2px solid currentColor; transform: rotate(45deg); opacity: .7; flex: 0 0 auto; }
    button.ft-budget-card .ft-budget-chevron { position: absolute; right: 16px; top: 50%; margin-top: -4px; }
    .ft-budget-card.is-principal .ft-budget-chevron { border-color: #f8fafc; }
    .ft-budget-card.is-debt .ft-budget-chevron { border-color: #b91c1c; }
    .ft-budget-note { margin: 0 0 14px; padding: 10px 12px; border: 1px solid #fde68a; background: #fffbeb; border-radius: 10px; color: #92400e; font-size: 13px; }
    .ft-budget-actions { display: flex; flex-wrap: wrap; gap: 8px; margin-bottom: 14px; position: relative; overflow: visible; }
    .ft-budget-button { display: inline-flex; align-items: center; justify-content: center; border-radius: 8px; background: #0f766e; color: #fff; padding: 8px 14px; font-size: 14px; font-weight: 600; text-decoration: none; border: 0; cursor: pointer; }
    .ft-budget-button.is-secondary { background: #fff; color: #0f172a; border: 1px solid #cbd5e1; }
    .ft-budget-button.is-danger { background: #b91c1c; }
    .ft-budget-menu-wrap { position: relative; display: inline-flex; max-width: 100%; }
    .ft-budget-menu { position: absolute; top: calc(100% + 6px); right: 0; left: auto; z-index: 30; min-width: 180px; width: max-content; max-width: min(240px, calc(100vw - 24px)); padding: 6px; border: 1px solid #e2e8f0; border-radius: 10px; background: #fff; box-shadow: 0 12px 30px rgba(15, 23, 42, .12); }
    .ft-budget-menu button { display: block; width: 100%; padding: 8px 10px; border: 0; background: transparent; text-align: left; border-radius: 8px; cursor: pointer; white-space: nowrap; }
    .ft-budget-menu button:hover { background: #f8fafc; }
    .ft-budget-review { display: inline-flex; align-items: center; gap: 6px; }
    .ft-budget-form, .ft-budget-filters { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 12px; margin-bottom: 14px; padding: 14px; border: 1px solid #e2e8f0; border-radius: 12px; background: #fff; }
    .ft-budget-form .is-wide, .ft-budget-filters .is-wide, .ft-budget-modal .is-wide { grid-column: 1 / -1; }
    .ft-budget-form label, .ft-budget-filters label, .ft-budget-modal label { font-size: 13px; color: #334155; font-weight: 600; }
    .ft-budget-form-actions { grid-column: 1 / -1; display: flex; flex-wrap: wrap; gap: 8px; }
    .ft-budget-table-wrap { overflow-x: auto; border: 1px solid #e2e8f0; border-radius: 12px; background: #fff; margin-bottom: 14px; }
    .ft-budget-table { width: 100%; border-collapse: collapse; font-size: 14px; }
    .ft-budget-table th, .ft-budget-table td { padding: 8px 12px; text-align: left; border-top: 1px solid #e2e8f0; vertical-align: top; }
    .ft-budget-table th.num, .ft-budget-table td.num { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
    .ft-budget-table thead th { background: #f8fafc; border-top: 0; color: #475569; font-weight: 600; }
    .ft-budget-muted { color: #64748b; font-size: 13px; }
    .ft-budget-status { display: inline-block; padding: 2px 8px; border-radius: 999px; background: #f1f5f9; color: #334155; font-size: 12px; font-weight: 600; }
    .ft-budget-error { color: #b91c1c; font-size: 13px; margin: 0 0 12px; }
    .ft-budget-overlay { position: fixed; inset: 0; z-index: 40; display: flex; align-items: center; justify-content: center; padding: 16px; background: rgba(15, 23, 42, .45); }
    .ft-budget-modal { width: min(560px, 100%); max-height: calc(100vh - 32px); overflow: auto; padding: 16px; border-radius: 14px; background: #fff; box-shadow: 0 24px 60px rgba(15, 23, 42, .2); }
    .ft-budget-modal h3 { margin: 0 0 12px; font-size: 16px; }
    .ft-budget-modal-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px; }
    .ft-budget-center-lock { margin: 0 0 12px; font-size: 13px; color: #334155; }
    .ft-budget-interest { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 12px; margin-bottom: 14px; }
    .ft-budget-expense-grid { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 10px; margin-bottom: 14px; }
    .ft-budget-expense-grid.is-three { grid-template-columns: repeat(3, minmax(0, 1fr)); }
    .ft-budget-expense-grid button { border: 1px solid #e2e8f0; background: #fff; border-radius: 12px; padding: 12px 14px; text-align: left; cursor: pointer; }
    .ft-budget-expense-grid span { display: block; font-size: 12px; font-weight: 700; letter-spacing: .03em; text-transform: uppercase; color: #64748b; }
    .ft-budget-expense-grid strong { display: block; margin-top: 6px; font-size: 18px; color: #0f172a; font-variant-numeric: tabular-nums; }
    .ft-budget-ledger-cards { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 8px; margin-bottom: 8px; }
    .ft-budget-ledger-cards article { border: 1px solid #e2e8f0; background: #fff; border-radius: 10px; padding: 8px 10px; }
    .ft-budget-ledger-cards span { display: block; font-size: 11px; font-weight: 700; letter-spacing: .03em; text-transform: uppercase; color: #64748b; }
    .ft-budget-ledger-cards strong { display: block; margin-top: 2px; font-size: 15px; color: #0f172a; font-variant-numeric: tabular-nums; }
    .ft-budget-ledger-meta, .ft-budget-ledger-totals { display: flex; flex-wrap: wrap; gap: 8px 14px; margin: 0 0 8px; font-size: 12px; color: #475569; }
    .ft-budget-ledger-meta strong, .ft-budget-ledger-totals strong { color: #0f172a; font-variant-numeric: tabular-nums; }
    .ft-budget-ledger-table { font-size: 12px; }
    .ft-budget-ledger-table th, .ft-budget-ledger-table td { padding: 5px 7px; white-space: nowrap; }
    .ft-budget-ledger-table td:nth-child(2) { white-space: nowrap; }
    .ft-budget-link { border: 0; background: transparent; color: #0f766e; font-weight: 700; cursor: pointer; padding: 0; }
    .ft-budget-status.is-active { background: #ecfdf5; color: #047857; }
    .ft-budget-status.is-settled_period { background: #eff6ff; color: #1d4ed8; }
    .ft-budget-status.is-interest_pending { background: #fffbeb; color: #b45309; }
    .ft-budget-status.is-paid, .ft-budget-status.is-received { background: #f0fdf4; color: #166534; }
    .ft-budget-status.is-closed { background: #f1f5f9; color: #475569; }
    .ft-budget-hero { margin-bottom: 8px; }
    .ft-budget-hero .ft-budget-card { padding: 10px 12px; }
    .ft-budget-hero .ft-budget-card strong { font-size: 18px; margin-top: 4px; }
    @media (max-width: 980px) {
        .ft-budget-expense-grid, .ft-budget-expense-grid.is-three { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    }
    @media (max-width: 720px) {
        .ft-budget-hero, .ft-budget-interest, .ft-budget-modal-grid, .ft-budget-form, .ft-budget-filters, .ft-budget-expense-grid, .ft-budget-ledger-cards { grid-template-columns: 1fr; }
        .ft-budget-menu { right: 0; left: auto; }
        .ft-budget-card strong { font-size: 20px; }
    }
</style>
