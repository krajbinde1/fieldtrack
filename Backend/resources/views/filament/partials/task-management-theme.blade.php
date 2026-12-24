<style>
    .sn-task { display: flex; flex-direction: column; gap: 16px; color: #0f172a; }
    .sn-task-kpis { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 16px; }
    .sn-task-kpi { display: flex; flex-direction: column; gap: 8px; min-height: 148px; padding: 18px 20px; border-radius: 16px; text-decoration: none; color: inherit; border: 1px solid transparent; }
    .sn-task-kpi-icon { width: 36px; height: 36px; border-radius: 10px; display: inline-flex; align-items: center; justify-content: center; color: #fff; font-weight: 800; }
    .sn-task-kpi--blue .sn-task-kpi-icon { background: #2563EB; }
    .sn-task-kpi--orange .sn-task-kpi-icon { background: #D97706; }
    .sn-task-kpi--green .sn-task-kpi-icon { background: #15803D; }
    .sn-task-kpi--red .sn-task-kpi-icon { background: #B91C1C; }
    .sn-task-kpi strong { font-size: 30px; font-weight: 700; line-height: 1.3; font-variant-numeric: tabular-nums; }
    .sn-task-kpi span { font-size: 14px; font-weight: 700; color: #334155; }
    .sn-task-kpi--blue { background: #E7F0FF; }
    .sn-task-kpi--blue strong { color: #2563EB; }
    .sn-task-kpi--orange { background: #FFF1DF; }
    .sn-task-kpi--orange strong { color: #D97706; }
    .sn-task-kpi--green { background: #E8F6E9; }
    .sn-task-kpi--green strong { color: #15803D; }
    .sn-task-kpi--red { background: #FEE2E2; }
    .sn-task-kpi--red strong { color: #B91C1C; }
    .sn-task-nav { display: flex; flex-wrap: wrap; gap: 10px; }
    .sn-task-nav a { background: #15336B; color: #fff; text-decoration: none; border-radius: 12px; padding: 0.55rem 0.9rem; font-weight: 700; font-size: 0.84rem; }
    .sn-task-card, .sn-task-panel { background: #fff; border: 1px solid #E4EAF3; border-radius: 16px; padding: 16px 18px; }
    .sn-task-filters { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 12px; }
    .sn-task-filters label { display: flex; flex-direction: column; gap: 0.3rem; font-size: 0.74rem; font-weight: 700; color: #475569; }
    .sn-task-filters input, .sn-task-filters select, .sn-task-form input, .sn-task-form select, .sn-task-form textarea {
        width: 100%; min-height: 42px; border: 1px solid #d7e0ee; border-radius: 12px; padding: 0.45rem 0.75rem; background: #fff; color: #0f172a; font: inherit;
    }
    .sn-task-chiprow { display: flex; flex-wrap: wrap; gap: 8px; }
    .sn-task-chip { border: 1px solid #d7e0ee; background: #fff; color: #334155; border-radius: 999px; padding: 0.35rem 0.75rem; font-size: 0.82rem; font-weight: 700; cursor: pointer; }
    .sn-task-chip.is-on { background: #15336B; border-color: #15336B; color: #fff; }
    .sn-task-list { display: flex; flex-direction: column; gap: 12px; }
    .sn-task-item { display: flex; flex-direction: column; gap: 10px; }
    .sn-task-item-head { display: flex; justify-content: space-between; gap: 12px; align-items: flex-start; }
    .sn-task-item h3 { margin: 0; font-size: 1rem; font-weight: 750; }
    .sn-task-meta { display: grid; grid-template-columns: 1fr auto 1fr; gap: 12px; align-items: center; }
    .sn-task-person { display: flex; gap: 10px; align-items: center; min-width: 0; }
    .sn-task-avatar { width: 36px; height: 36px; border-radius: 999px; background: #15336B; color: #fff; display: inline-flex; align-items: center; justify-content: center; font-size: 0.72rem; font-weight: 800; overflow: hidden; flex: 0 0 auto; }
    .sn-task-avatar img { width: 100%; height: 100%; object-fit: cover; }
    .sn-task-person small { display: block; color: #64748B; font-size: 0.75rem; }
    .sn-task-arrow { color: #94a3b8; font-weight: 800; }
    .sn-task-status { font-size: 0.75rem; font-weight: 800; border-radius: 999px; padding: 0.15rem 0.5rem; background: #f1f5f9; }
    .sn-task-status.is-overdue { background: #fee2e2; color: #B91C1C; }
    .sn-task-status.is-completed { background: #dcfce7; color: #15803D; }
    .sn-task-status.is-pending { background: #ffedd5; color: #D97706; }
    .sn-task-progress { height: 6px; border-radius: 999px; background: #e2e8f0; overflow: hidden; margin-top: 6px; }
    .sn-task-progress span { display: block; height: 100%; background: #15803D; }
    .sn-task-step { display: flex; flex-direction: column; gap: 8px; padding: 10px 0; border-top: 1px solid #E4EAF3; }
    .sn-task-step small { display: block; color: #64748B; font-size: 0.75rem; }
    .sn-task-step-actions { display: flex; flex-wrap: wrap; gap: 6px; }
    .sn-task-form { display: grid; grid-template-columns: 1fr 1fr; gap: 14px; }
    .sn-task-form .full { grid-column: 1 / -1; }
    .sn-task-form label { display: flex; flex-direction: column; gap: 0.3rem; font-size: 0.78rem; font-weight: 800; color: #475569; }
    .sn-task-actions { display: flex; gap: 10px; flex-wrap: wrap; }
    .sn-task-actions button, .sn-task-btn { border: 0; border-radius: 12px; background: #15336B; color: #fff; font-weight: 800; padding: 0.65rem 1rem; cursor: pointer; }
    .sn-task-btn.secondary { background: #fff; color: #15336B; border: 1px solid #d7e0ee; }
    .sn-task-muted { color: #64748B; font-size: 0.84rem; }
    @media (max-width: 1024px) {
        .sn-task-kpis, .sn-task-filters, .sn-task-form { grid-template-columns: 1fr 1fr; }
        .sn-task-meta { grid-template-columns: 1fr; }
    }
    @media (max-width: 640px) {
        .sn-task-kpis, .sn-task-filters, .sn-task-form { grid-template-columns: 1fr; }
    }
    html.dark .sn-task-card, html.dark .sn-task-panel, html.dark .sn-task-filters input, html.dark .sn-task-filters select { background: #0f172a; color: #e2e8f0; border-color: #334155; }
</style>
