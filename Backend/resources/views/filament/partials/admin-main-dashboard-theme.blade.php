<style>
    html.fieldtrack-admin .sn-admin-dash {
        display: flex;
        flex-direction: column;
        gap: 0.9rem;
        position: relative;
        color: var(--ft-text, #0f172a);
    }
    html.fieldtrack-admin .sn-admin-dash-loading {
        display: none;
        position: absolute;
        inset: 0;
        z-index: 3;
        align-items: center;
        justify-content: center;
        background: rgba(244, 246, 251, 0.72);
        font-size: 0.85rem;
        font-weight: 600;
        color: #0B2D6B;
    }
    html.fieldtrack-admin .sn-admin-dash.is-loading .sn-admin-dash-loading { display: flex; }
    html.fieldtrack-admin .sn-admin-dash-error,
    html.fieldtrack-admin .sn-admin-empty {
        padding: 0.85rem 1rem;
        border-radius: 12px;
        background: #fff1f2;
        color: #9f1239;
        font-size: 0.85rem;
    }
    html.fieldtrack-admin .sn-admin-empty {
        background: #f8fafc;
        color: #64748b;
    }
    html.fieldtrack-admin .sn-admin-welcome {
        padding: 0.95rem 1.05rem;
        border-radius: 16px;
        background: linear-gradient(135deg, #0B2D6B 0%, #0D6EFD 62%, #00C2A8 100%);
        color: #fff;
    }
    html.fieldtrack-admin .sn-admin-welcome h2 {
        margin: 0.15rem 0 0;
        font-size: 1.25rem;
        font-weight: 700;
        color: #fff;
    }
    html.fieldtrack-admin .sn-admin-kicker {
        margin: 0;
        font-size: 0.72rem;
        letter-spacing: 0.04em;
        text-transform: uppercase;
        color: #CCFBF1;
        font-weight: 700;
    }
    html.fieldtrack-admin .sn-admin-welcome-meta {
        margin: 0.3rem 0 0;
        font-size: 0.82rem;
        color: #e2e8f0;
    }
    html.fieldtrack-admin .sn-admin-filters {
        display: grid;
        grid-template-columns: repeat(5, minmax(0, 1fr));
        gap: 0.55rem;
        align-items: end;
    }
    html.fieldtrack-admin .sn-admin-filters label {
        display: flex;
        flex-direction: column;
        gap: 0.25rem;
        min-width: 0;
        font-size: 0.72rem;
        font-weight: 700;
        color: #475569;
    }
    html.fieldtrack-admin .sn-admin-filters select,
    html.fieldtrack-admin .sn-admin-table-head input {
        width: 100%;
        min-height: 2.15rem;
        border: 1px solid #dbe3f0;
        border-radius: 10px;
        padding: 0.35rem 0.6rem;
        background: #fff;
        color: #0f172a;
        font: inherit;
    }
    html.fieldtrack-admin .sn-admin-reset,
    html.fieldtrack-admin .sn-admin-actions a,
    html.fieldtrack-admin .sn-cctv-grid-options button,
    html.fieldtrack-admin .sn-admin-pager button {
        min-height: 2.15rem;
        border: 0;
        border-radius: 10px;
        padding: 0.4rem 0.75rem;
        background: #0B2D6B;
        color: #fff;
        font-weight: 650;
        font-size: 0.78rem;
        cursor: pointer;
        text-decoration: none;
        display: inline-flex;
        align-items: center;
        justify-content: center;
    }
    html.fieldtrack-admin .sn-admin-section-title {
        margin: 0 0 0.5rem;
        font-size: 0.92rem;
        font-weight: 700;
        color: #0B2D6B;
    }
    html.fieldtrack-admin .sn-admin-kpi-grid,
    html.fieldtrack-admin .sn-admin-finance-grid {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 0.65rem;
    }
    html.fieldtrack-admin .sn-admin-kpi,
    html.fieldtrack-admin .sn-admin-finance {
        display: flex;
        gap: 0.7rem;
        align-items: flex-start;
        min-height: 5.6rem;
        padding: 0.75rem 0.8rem;
        border-radius: 14px;
        border: 1px solid transparent;
        text-decoration: none;
        color: inherit;
        text-align: left;
        width: 100%;
        cursor: pointer;
        background: #fff;
    }
    html.fieldtrack-admin .sn-admin-kpi-icon {
        width: 2.1rem;
        height: 2.1rem;
        border-radius: 0.7rem;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        background: rgba(255,255,255,0.75);
        flex: 0 0 auto;
        color: #0B2D6B;
    }
    html.fieldtrack-admin .sn-admin-kpi-icon svg { width: 1.1rem; height: 1.1rem; }
    html.fieldtrack-admin .sn-admin-kpi-copy { display: flex; flex-direction: column; gap: 0.12rem; min-width: 0; }
    html.fieldtrack-admin .sn-admin-kpi-label { font-size: 0.72rem; font-weight: 700; color: #475569; }
    html.fieldtrack-admin .sn-admin-kpi-value { font-size: 1.2rem; font-weight: 800; color: #0f172a; line-height: 1.15; }
    html.fieldtrack-admin .sn-admin-kpi-hint { font-size: 0.68rem; color: #64748b; }
    html.fieldtrack-admin .sn-admin-progress {
        display: block;
        height: 0.38rem;
        border-radius: 999px;
        background: rgba(15, 23, 42, 0.08);
        overflow: hidden;
        margin-top: 0.25rem;
    }
    html.fieldtrack-admin .sn-admin-progress span {
        display: block;
        height: 100%;
        background: #00C2A8;
    }
    html.fieldtrack-admin .sn-admin-kpi--navy { background: #E0F2FE; border-color: #bfdbfe; }
    html.fieldtrack-admin .sn-admin-kpi--royal { background: #e8f3fe; border-color: #d7e9fd; }
    html.fieldtrack-admin .sn-admin-kpi--teal { background: #CCFBF1; border-color: #99f6e4; }
    html.fieldtrack-admin .sn-admin-kpi--sky { background: #eaf2ff; border-color: #d9e6ff; }
    html.fieldtrack-admin .sn-admin-kpi--mint { background: #e9f8f1; border-color: #d5f0e3; }
    html.fieldtrack-admin .sn-admin-kpi--slate { background: #f1f5f9; border-color: #e2e8f0; }
    html.fieldtrack-admin .sn-admin-finance {
        flex-direction: column;
        min-height: 4.4rem;
        gap: 0.25rem;
    }
    html.fieldtrack-admin .sn-admin-finance span { font-size: 0.72rem; font-weight: 700; color: #475569; }
    html.fieldtrack-admin .sn-admin-finance strong { font-size: 1.02rem; color: #0f172a; }
    html.fieldtrack-admin .sn-admin-finance--peach { background: #fff1e8; }
    html.fieldtrack-admin .sn-admin-finance--amber { background: #fef6e4; }
    html.fieldtrack-admin .sn-admin-finance--teal { background: #CCFBF1; }
    html.fieldtrack-admin .sn-admin-finance--navy { background: #E0F2FE; }
    html.fieldtrack-admin .sn-admin-finance--mint { background: #e9f8f1; }
    html.fieldtrack-admin .sn-admin-finance--royal { background: #e8f3fe; }
    html.fieldtrack-admin .sn-admin-split {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 0.7rem;
    }
    html.fieldtrack-admin .sn-admin-panel {
        background: #fff;
        border: 1px solid #e8ecf4;
        border-radius: 14px;
        padding: 0.8rem 0.9rem;
    }
    html.fieldtrack-admin .sn-admin-pending { list-style: none; margin: 0; padding: 0; display: flex; flex-direction: column; gap: 0.35rem; }
    html.fieldtrack-admin .sn-admin-pending a {
        display: flex;
        justify-content: space-between;
        gap: 0.75rem;
        padding: 0.5rem 0.6rem;
        border-radius: 10px;
        background: #f8fafc;
        color: inherit;
        text-decoration: none;
        font-size: 0.82rem;
    }
    html.fieldtrack-admin .sn-admin-att-chart { display: flex; flex-direction: column; gap: 0.4rem; }
    html.fieldtrack-admin .sn-admin-att-row {
        display: grid;
        grid-template-columns: 4.6rem 1fr 2rem;
        gap: 0.45rem;
        align-items: center;
        font-size: 0.78rem;
    }
    html.fieldtrack-admin .sn-admin-att-track { height: 0.5rem; background: #e2e8f0; border-radius: 999px; overflow: hidden; }
    html.fieldtrack-admin .sn-admin-att-fill { height: 100%; }
    html.fieldtrack-admin .sn-admin-trend {
        display: grid;
        grid-template-columns: repeat(6, minmax(0, 1fr));
        gap: 0.5rem;
        align-items: end;
    }
    html.fieldtrack-admin .sn-admin-trend-col { display: flex; flex-direction: column; align-items: center; gap: 0.35rem; min-width: 0; }
    html.fieldtrack-admin .sn-admin-trend-bar-wrap {
        width: 100%;
        height: 8.5rem;
        display: flex;
        align-items: flex-end;
        background: #f8fafc;
        border-radius: 8px;
        overflow: hidden;
    }
    html.fieldtrack-admin .sn-admin-trend-bar {
        width: 100%;
        max-height: 8.5rem;
        border-radius: 8px 8px 4px 4px;
        background: linear-gradient(180deg, #0D6EFD 0%, #0B2D6B 100%);
    }
    html.fieldtrack-admin .sn-admin-trend-col span { font-size: 0.68rem; color: #64748b; text-align: center; }
    html.fieldtrack-admin .sn-admin-table-head {
        display: flex;
        justify-content: space-between;
        gap: 0.75rem;
        align-items: center;
        margin-bottom: 0.5rem;
    }
    html.fieldtrack-admin .sn-admin-table-head input { max-width: 16rem; }
    html.fieldtrack-admin .sn-admin-table-wrap { overflow-x: auto; }
    html.fieldtrack-admin .sn-admin-table { width: 100%; border-collapse: collapse; font-size: 0.78rem; }
    html.fieldtrack-admin .sn-admin-table th,
    html.fieldtrack-admin .sn-admin-table td { padding: 0.45rem 0.5rem; border-bottom: 1px solid #eef2f7; text-align: left; white-space: nowrap; }
    html.fieldtrack-admin .sn-admin-table th button {
        background: none;
        border: 0;
        padding: 0;
        font: inherit;
        font-weight: 700;
        color: #475569;
        cursor: pointer;
    }
    html.fieldtrack-admin .sn-admin-link {
        background: none;
        border: 0;
        color: #0D6EFD;
        font-weight: 700;
        cursor: pointer;
        padding: 0;
    }
    html.fieldtrack-admin .sn-admin-pager { display: flex; gap: 0.6rem; align-items: center; margin-top: 0.6rem; font-size: 0.78rem; }
    html.fieldtrack-admin .sn-admin-actions { display: flex; flex-wrap: wrap; gap: 0.5rem; }
    html.fieldtrack-admin .sn-cctv-grid-options { display: flex; gap: 0.35rem; }
    html.fieldtrack-admin .sn-cctv-grid-options button { background: #e2e8f0; color: #0B2D6B; }
    html.fieldtrack-admin .sn-cctv-grid-options button.is-active { background: #0B2D6B; color: #fff; }
    html.fieldtrack-admin .sn-cctv-grid { display: grid; gap: 0.5rem; margin: 0.8rem 0; }
    html.fieldtrack-admin .sn-cctv-grid--4 { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    html.fieldtrack-admin .sn-cctv-grid--9 { grid-template-columns: repeat(3, minmax(0, 1fr)); }
    html.fieldtrack-admin .sn-cctv-grid--16 { grid-template-columns: repeat(4, minmax(0, 1fr)); }
    html.fieldtrack-admin .sn-cctv-tile {
        min-height: 5.5rem;
        border-radius: 12px;
        background: #e2e8f0;
        border: 1px dashed #94a3b8;
    }
    html.fieldtrack-admin .sn-cctv-empty {
        text-align: center;
        padding: 1.2rem;
        border-radius: 14px;
        background: #f8fafc;
        color: #0f172a;
    }
    html.fieldtrack-admin .sn-cctv-empty h2 { margin: 0.6rem 0 0.25rem; font-size: 1rem; }
    html.fieldtrack-admin .sn-cctv-empty p { margin: 0; color: #64748b; font-size: 0.85rem; }
    html.fieldtrack-admin body.sn-admin-dash-page .fi-header { display: none; }

    html.fieldtrack-admin.dark .sn-admin-panel,
    html.fieldtrack-admin.dark .sn-admin-filters select,
    html.fieldtrack-admin.dark .sn-admin-table-head input {
        background: #0f172a;
        color: #e2e8f0;
        border-color: #334155;
    }
    html.fieldtrack-admin.dark .sn-admin-section-title,
    html.fieldtrack-admin.dark .sn-admin-kpi-value,
    html.fieldtrack-admin.dark .sn-admin-finance strong { color: #f8fafc; }
    html.fieldtrack-admin.dark .sn-admin-kpi-label,
    html.fieldtrack-admin.dark .sn-admin-kpi-hint,
    html.fieldtrack-admin.dark .sn-admin-finance span,
    html.fieldtrack-admin.dark .sn-admin-welcome-meta { color: #cbd5e1; }
    html.fieldtrack-admin.dark .sn-admin-pending a { background: #1e293b; color: #e2e8f0; }
    html.fieldtrack-admin.dark .sn-admin-empty { background: #1e293b; color: #cbd5e1; }

    @media (max-width: 1024px) {
        html.fieldtrack-admin .sn-admin-kpi-grid,
        html.fieldtrack-admin .sn-admin-finance-grid,
        html.fieldtrack-admin .sn-admin-filters { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        html.fieldtrack-admin .sn-admin-split { grid-template-columns: 1fr; }
        html.fieldtrack-admin .sn-cctv-grid--9,
        html.fieldtrack-admin .sn-cctv-grid--16 { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    }
    @media (max-width: 640px) {
        html.fieldtrack-admin .sn-admin-kpi-grid,
        html.fieldtrack-admin .sn-admin-finance-grid,
        html.fieldtrack-admin .sn-admin-filters,
        html.fieldtrack-admin .sn-admin-trend { grid-template-columns: 1fr; }
        html.fieldtrack-admin .sn-admin-table-head { flex-direction: column; align-items: stretch; }
        html.fieldtrack-admin .sn-admin-table-head input { max-width: none; }
    }
</style>
