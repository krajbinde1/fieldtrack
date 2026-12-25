<style>
    .ft-wallet-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 12px; margin-bottom: 20px; }
    .ft-wallet-card { border: 1px solid #e2e8f0; background: #fff; border-radius: 12px; padding: 12px 16px; }
    .ft-wallet-card span { display: block; font-size: 12px; letter-spacing: .04em; text-transform: uppercase; color: #64748b; }
    .ft-wallet-card strong { display: block; margin-top: 4px; font-size: 18px; color: #0f172a; }
    .ft-wallet-filters { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 12px; margin-bottom: 16px; padding: 16px; border: 1px solid #e2e8f0; border-radius: 12px; background: #fff; }
    .ft-wallet-filters label { font-size: 13px; color: #334155; }
    .ft-wallet-filters input, .ft-wallet-filters select { display: block; width: 100%; margin-top: 4px; border: 1px solid #cbd5e1; border-radius: 8px; padding: 8px 10px; font-size: 14px; background: #fff; }
    .ft-wallet-actions { display: flex; flex-wrap: wrap; gap: 8px; margin-bottom: 16px; }
    .ft-wallet-actions a, .ft-wallet-button { display: inline-block; border-radius: 8px; background: #0f766e; color: #fff; padding: 8px 14px; font-size: 14px; font-weight: 600; text-decoration: none; border: 0; cursor: pointer; }
    .ft-wallet-table-wrap { overflow-x: auto; border: 1px solid #e2e8f0; border-radius: 12px; background: #fff; }
    .ft-wallet-table { width: 100%; border-collapse: collapse; font-size: 14px; }
    .ft-wallet-table th, .ft-wallet-table td { padding: 8px 12px; text-align: left; border-top: 1px solid #e2e8f0; }
    .ft-wallet-table th.num, .ft-wallet-table td.num { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
    .ft-wallet-table thead th { background: #f8fafc; border-top: 0; color: #475569; font-weight: 600; }
    .ft-wallet-credit { color: #047857; font-weight: 600; }
    .ft-wallet-debit { color: #b91c1c; font-weight: 600; }
    .ft-wallet-muted { color: #64748b; }
    .ft-wallet-support { margin-top: 4px; font-size: 12px; color: #64748b; font-weight: 400; }
    .ft-wallet-wrap { max-width: 240px; white-space: normal; word-break: break-word; }
    .ft-wallet-tabs { display: flex; gap: 4px; overflow-x: auto; margin: 0 0 16px; border-bottom: 1px solid #e2e8f0; }
    .ft-wallet-tabs a { flex: 0 0 auto; padding: 10px 14px; color: #64748b; font-size: 14px; font-weight: 600; text-decoration: none; border-bottom: 2px solid transparent; white-space: nowrap; }
    .ft-wallet-tabs a.is-active { color: #0f766e; border-bottom-color: #0f766e; }
</style>
