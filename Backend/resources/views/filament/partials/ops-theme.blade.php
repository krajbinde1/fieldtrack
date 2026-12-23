<style>
    .ops-wrap { font-family: 'Noto Sans Devanagari', Poppins, sans-serif; color: #18374D; }
    .ops-kpis { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 12px; }
    .ops-kpi, .ops-card { background: #fff; border: 1px solid #E4E8EC; border-radius: 16px; padding: 16px; }
    .ops-kpi strong { display: block; font-size: 1.3rem; }
    .ops-note { background: #F7F8F5; border-radius: 12px; padding: 12px; margin: 12px 0; color: #64748B; }
    .ops-badge { display: inline-flex; align-items: center; gap: 6px; padding: 6px 10px; border-radius: 999px; font-weight: 700; white-space: normal; }
    .ops-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 12px; margin-top: 16px; }
    .ops-form { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 12px; margin: 16px 0; }
    .ops-form label { display: block; font-size: 0.85rem; color: #64748B; margin-bottom: 4px; }
    .ops-form input, .ops-form select, .ops-form textarea { width: 100%; border: 1px solid #D7DEE6; border-radius: 10px; padding: 8px 10px; }
    .ops-form button, .ops-actions button, .ops-actions a { background: #18374D; color: #fff; border: 0; border-radius: 10px; padding: 10px 14px; text-decoration: none; display: inline-block; }
    .ops-error { color: #A63E3E; margin: 8px 0; }
    .ops-ok { color: #327565; margin: 8px 0; }
    .ops-section { margin-top: 18px; }
    .ops-section h2 { font-size: 1.05rem; margin: 0 0 8px; }
    .ops-table { width: 100%; border-collapse: collapse; background: #fff; }
    .ops-table th, .ops-table td { border: 1px solid #E4E8EC; padding: 8px; text-align: left; }
    .ops-check { display: flex; gap: 8px; align-items: flex-start; margin: 6px 0; }
    @media (max-width: 900px) { .ops-kpis { grid-template-columns: 1fr 1fr; } }
    @media print { .fi-sidebar, .fi-topbar, .ops-form, .ops-actions { display: none !important; } }
</style>
