<style>
    html.fieldtrack-admin body.sn-admin-dash-page {
        background: #F4F6FB;
    }
    html.fieldtrack-admin .sn-admin-dash {
        --sn-navy: #15336B;
        --sn-royal: #194AA3;
        --sn-blue: #2563EB;
        --sn-teal: #0D9488;
        --sn-purple: #7C3AED;
        --sn-green: #15803D;
        --sn-orange: #D97706;
        --sn-red: #B91C1C;
        --sn-muted: #64748B;
        --sn-panel: #FFFFFF;
        --sn-line: #E4EAF3;
        --sn-shadow: 0 8px 24px rgba(21, 51, 107, 0.06);
        display: flex;
        flex-direction: column;
        gap: 24px;
        position: relative;
        color: #0f172a;
        font-family: inherit;
    }
    html.fieldtrack-admin .sn-admin-dash-loading {
        display: none;
        position: absolute;
        inset: 0;
        z-index: 3;
        align-items: center;
        justify-content: center;
        background: rgba(244, 246, 251, 0.78);
        font-size: 0.85rem;
        font-weight: 600;
        color: var(--sn-navy);
    }
    html.fieldtrack-admin .sn-admin-dash.is-loading .sn-admin-dash-loading { display: flex; }
    html.fieldtrack-admin .sn-admin-dash-error,
    html.fieldtrack-admin .sn-admin-empty {
        padding: 0.9rem 1rem;
        border-radius: 14px;
        background: #fff1f2;
        color: #9f1239;
        font-size: 0.85rem;
    }
    html.fieldtrack-admin .sn-admin-empty {
        background: #f8fafc;
        color: var(--sn-muted);
    }
    html.fieldtrack-admin .sn-admin-welcome {
        padding: 18px 22px;
        border-radius: 16px;
        background: linear-gradient(135deg, #0B2D6B 0%, #0D6EFD 62%, #00C2A8 100%);
        color: #fff;
        box-shadow: 0 10px 28px rgba(11, 45, 107, 0.18);
    }
    html.fieldtrack-admin .sn-admin-welcome h2 {
        margin: 0.2rem 0 0;
        font-size: 1.35rem;
        font-weight: 750;
        color: #fff;
        letter-spacing: -0.02em;
    }
    html.fieldtrack-admin .sn-admin-kicker {
        margin: 0;
        font-size: 0.72rem;
        letter-spacing: 0.06em;
        text-transform: uppercase;
        color: #CCFBF1;
        font-weight: 700;
    }
    html.fieldtrack-admin .sn-admin-welcome .sn-admin-welcome-meta {
        margin: 0.35rem 0 0;
        font-size: 0.84rem;
        color: #e2e8f0;
    }
    html.fieldtrack-admin .sn-admin-welcome-meta {
        margin: 0;
        font-size: 0.84rem;
        color: var(--sn-muted);
    }
    html.fieldtrack-admin .sn-admin-filter-card,
    html.fieldtrack-admin .sn-admin-panel {
        background: var(--sn-panel);
        border: 1px solid var(--sn-line);
        border-radius: 16px;
        padding: 18px 20px;
        box-shadow: var(--sn-shadow);
    }
    html.fieldtrack-admin .sn-admin-filters {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr)) auto;
        gap: 16px;
        align-items: end;
    }
    html.fieldtrack-admin .sn-cctv-page .sn-admin-filters {
        grid-template-columns: repeat(3, minmax(0, 1fr));
        margin-bottom: 16px;
    }
    html.fieldtrack-admin .sn-admin-filters label {
        display: flex;
        flex-direction: column;
        gap: 0.35rem;
        min-width: 0;
        font-size: 0.74rem;
        font-weight: 700;
        color: #475569;
    }
    html.fieldtrack-admin .sn-admin-filters select,
    html.fieldtrack-admin .sn-admin-table-head input {
        width: 100%;
        min-height: 42px;
        border: 1px solid #d7e0ee;
        border-radius: 12px;
        padding: 0.45rem 0.75rem;
        background: #fff;
        color: #0f172a;
        font: inherit;
    }
    html.fieldtrack-admin .sn-admin-reset {
        min-height: 42px;
        width: auto;
        min-width: 8.5rem;
        border: 1px solid #d7e0ee;
        border-radius: 12px;
        padding: 0.45rem 0.95rem;
        background: #fff;
        color: var(--sn-navy);
        font-weight: 700;
        font-size: 0.8rem;
        cursor: pointer;
        white-space: nowrap;
        transition: background 0.18s ease, border-color 0.18s ease, transform 0.18s ease;
    }
    html.fieldtrack-admin .sn-admin-reset:hover {
        background: #F4F6FB;
        border-color: #c5d2e6;
    }
    html.fieldtrack-admin .sn-admin-section-title {
        margin: 0 0 14px;
        font-size: 1rem;
        font-weight: 750;
        color: var(--sn-navy);
        letter-spacing: -0.01em;
    }
    html.fieldtrack-admin .sn-admin-panel .sn-admin-section-title { margin-bottom: 12px; }
    html.fieldtrack-admin .sn-admin-kpi-grid,
    html.fieldtrack-admin .sn-admin-finance-grid {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 16px;
        align-items: stretch;
    }
    html.fieldtrack-admin .sn-admin-kpi,
    html.fieldtrack-admin button.sn-admin-kpi,
    html.fieldtrack-admin a.sn-admin-kpi {
        display: flex;
        flex-direction: column;
        align-items: flex-start;
        justify-content: flex-start;
        min-height: 155px;
        height: auto;
        max-height: none;
        padding: 18px 20px;
        border-radius: 16px;
        border: 1px solid transparent;
        text-decoration: none;
        color: inherit;
        text-align: left;
        width: 100%;
        max-width: 100%;
        cursor: pointer;
        background: #fff;
        box-shadow: var(--sn-shadow);
        transition: transform 0.18s ease, box-shadow 0.18s ease;
        overflow: visible;
        appearance: none;
        font: inherit;
        line-height: normal;
        white-space: normal;
    }
    html.fieldtrack-admin .sn-admin-kpi:hover {
        transform: translateY(-2px);
        box-shadow: 0 12px 28px rgba(21, 51, 107, 0.12);
    }
    html.fieldtrack-admin .sn-admin-kpi-top {
        display: flex;
        width: 100%;
        align-items: flex-start;
        justify-content: space-between;
        margin: 0 0 12px;
        flex: 0 0 auto;
    }
    html.fieldtrack-admin .sn-admin-kpi-icon {
        width: 44px;
        height: 44px;
        min-width: 44px;
        min-height: 44px;
        border-radius: 12px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        background: #2563EB;
        flex: 0 0 auto;
        color: #fff;
        box-shadow: none;
    }
    html.fieldtrack-admin .sn-admin-kpi-icon svg {
        width: 22px;
        height: 22px;
        stroke: #fff;
        color: #fff;
    }
    html.fieldtrack-admin .sn-admin-kpi-chevron {
        width: 22px;
        height: 22px;
        color: #94a3b8;
        display: inline-flex;
        flex: 0 0 auto;
    }
    html.fieldtrack-admin .sn-admin-kpi-chevron svg { width: 18px; height: 18px; }
    html.fieldtrack-admin .sn-admin-kpi-value {
        display: block;
        position: relative;
        width: 100%;
        max-width: 100%;
        margin: 0;
        padding: 0;
        font-size: 30px;
        font-weight: 700;
        color: #2563EB;
        line-height: 1.3;
        letter-spacing: -0.02em;
        font-variant-numeric: tabular-nums;
        overflow: visible;
        text-overflow: unset;
        white-space: normal;
        overflow-wrap: anywhere;
        height: auto;
        max-height: none;
        padding: 1px 0 3px;
    }
    html.fieldtrack-admin .sn-admin-kpi-value.has-exact {
        cursor: help;
        outline: none;
    }
    html.fieldtrack-admin .sn-admin-kpi-value.has-exact:hover::after,
    html.fieldtrack-admin .sn-admin-kpi-value.has-exact:focus::after,
    html.fieldtrack-admin .sn-admin-kpi-value.has-exact:focus-visible::after,
    html.fieldtrack-admin .sn-admin-kpi-value.has-exact:active::after {
        content: attr(data-exact);
        position: absolute;
        left: 0;
        top: calc(100% + 6px);
        z-index: 4;
        padding: 6px 8px;
        border-radius: 8px;
        background: #15336B;
        color: #fff;
        font-size: 12px;
        font-weight: 600;
        line-height: 1.3;
        white-space: nowrap;
        box-shadow: 0 8px 18px rgba(21, 51, 107, 0.18);
        pointer-events: none;
    }
    html.fieldtrack-admin .sn-admin-kpi-label {
        display: block;
        width: 100%;
        margin: 8px 0 0;
        padding: 0;
        font-size: 14px;
        font-weight: 700;
        line-height: 1.35;
        color: #334155;
        overflow: visible;
        white-space: normal;
        height: auto;
    }
    html.fieldtrack-admin .sn-admin-kpi-hint {
        display: block;
        width: 100%;
        margin: 4px 0 0;
        padding: 0;
        font-size: 12px;
        line-height: 1.4;
        color: var(--sn-muted);
        max-width: 100%;
        overflow: visible;
        text-overflow: unset;
        white-space: normal;
        height: auto;
    }
    html.fieldtrack-admin .sn-admin-progress {
        display: block;
        width: 100%;
        height: 0.38rem;
        border-radius: 999px;
        background: rgba(15, 23, 42, 0.08);
        overflow: hidden;
        margin-top: 10px;
        flex: 0 0 auto;
    }
    html.fieldtrack-admin .sn-admin-progress span {
        display: block;
        height: 100%;
        background: var(--sn-green);
    }
    html.fieldtrack-admin .sn-admin-kpi--navy { background: #E7F0FF; border-color: #d5e4fb; }
    html.fieldtrack-admin .sn-admin-kpi--navy .sn-admin-kpi-icon { background: #2563EB; color: #fff; }
    html.fieldtrack-admin .sn-admin-kpi--navy .sn-admin-kpi-value { color: #2563EB; }
    html.fieldtrack-admin .sn-admin-kpi--royal,
    html.fieldtrack-admin .sn-admin-kpi--purple { background: #F0EAFA; border-color: #e2d6f5; }
    html.fieldtrack-admin .sn-admin-kpi--royal .sn-admin-kpi-icon,
    html.fieldtrack-admin .sn-admin-kpi--purple .sn-admin-kpi-icon { background: #7C3AED; color: #fff; }
    html.fieldtrack-admin .sn-admin-kpi--royal .sn-admin-kpi-value,
    html.fieldtrack-admin .sn-admin-kpi--purple .sn-admin-kpi-value { color: #7C3AED; }
    html.fieldtrack-admin .sn-admin-kpi--teal { background: #E1F5F0; border-color: #ccebe3; }
    html.fieldtrack-admin .sn-admin-kpi--teal .sn-admin-kpi-icon { background: #0D9488; color: #fff; }
    html.fieldtrack-admin .sn-admin-kpi--teal .sn-admin-kpi-value { color: #0D9488; }
    html.fieldtrack-admin .sn-admin-kpi--sky { background: #FFF1DF; border-color: #f6e0c2; }
    html.fieldtrack-admin .sn-admin-kpi--sky .sn-admin-kpi-icon { background: #D97706; color: #fff; }
    html.fieldtrack-admin .sn-admin-kpi--sky .sn-admin-kpi-value { color: #D97706; }
    html.fieldtrack-admin .sn-admin-kpi--mint { background: #E8F6E9; border-color: #d3ebd5; }
    html.fieldtrack-admin .sn-admin-kpi--mint .sn-admin-kpi-icon { background: #15803D; color: #fff; }
    html.fieldtrack-admin .sn-admin-kpi--mint .sn-admin-kpi-value { color: #15803D; }
    html.fieldtrack-admin .sn-admin-kpi--slate { background: #EDF0F5; border-color: #dde3ec; }
    html.fieldtrack-admin .sn-admin-kpi--slate .sn-admin-kpi-icon { background: #475569; color: #fff; }
    html.fieldtrack-admin .sn-admin-kpi--slate .sn-admin-kpi-value { color: #475569; font-size: 28px; }
    html.fieldtrack-admin .sn-admin-kpi--peach { background: #FFF1DF; border-color: #f6e0c2; }
    html.fieldtrack-admin .sn-admin-kpi--peach .sn-admin-kpi-icon { background: #D97706; color: #fff; }
    html.fieldtrack-admin .sn-admin-kpi--peach .sn-admin-kpi-value { color: #D97706; }
    html.fieldtrack-admin .sn-admin-kpi--amber { background: #FEF3C7; border-color: #f6e3a1; }
    html.fieldtrack-admin .sn-admin-kpi--amber .sn-admin-kpi-icon { background: #D97706; color: #fff; }
    html.fieldtrack-admin .sn-admin-kpi--amber .sn-admin-kpi-value { color: #B45309; }
    html.fieldtrack-admin .sn-admin-kpi--rose { background: #FEE2E2; border-color: #f5cfcf; }
    html.fieldtrack-admin .sn-admin-kpi--rose .sn-admin-kpi-icon { background: #B91C1C; color: #fff; }
    html.fieldtrack-admin .sn-admin-kpi--rose .sn-admin-kpi-value { color: #B91C1C; }
    html.fieldtrack-admin .sn-admin-split {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 16px;
    }
    html.fieldtrack-admin .sn-admin-pending {
        list-style: none;
        margin: 0;
        padding: 0;
        display: flex;
        flex-direction: column;
    }
    html.fieldtrack-admin .sn-admin-pending li + li { border-top: 1px solid #eef2f7; }
    html.fieldtrack-admin .sn-admin-pending a {
        display: grid;
        grid-template-columns: 40px 1fr auto 18px;
        gap: 12px;
        align-items: center;
        padding: 12px 6px;
        color: inherit;
        text-decoration: none;
        font-size: 0.88rem;
        border-radius: 10px;
        transition: background 0.16s ease;
    }
    html.fieldtrack-admin .sn-admin-pending a:hover { background: #F8FAFC; }
    html.fieldtrack-admin .sn-admin-pending-icon {
        width: 40px;
        height: 40px;
        border-radius: 12px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        background: #E7F0FF;
        color: #2563EB;
    }
    html.fieldtrack-admin .sn-admin-pending-icon svg { width: 18px; height: 18px; }
    html.fieldtrack-admin .sn-admin-pending-icon--royal { background: #F0EAFA; color: #7C3AED; }
    html.fieldtrack-admin .sn-admin-pending-icon--teal { background: #E1F5F0; color: #0D9488; }
    html.fieldtrack-admin .sn-admin-pending-icon--sky { background: #FFF1DF; color: #D97706; }
    html.fieldtrack-admin .sn-admin-pending-icon--mint { background: #E8F6E9; color: #15803D; }
    html.fieldtrack-admin .sn-admin-pending-icon--rose { background: #FEE2E2; color: #B91C1C; }
    html.fieldtrack-admin .sn-admin-pending-label { font-weight: 650; color: #1e293b; }
    html.fieldtrack-admin .sn-admin-pending strong {
        min-width: 1.6rem;
        text-align: right;
        font-size: 1rem;
        color: var(--sn-navy);
    }
    html.fieldtrack-admin .sn-admin-pending-chevron { color: #94a3b8; display: inline-flex; }
    html.fieldtrack-admin .sn-admin-pending-chevron svg { width: 16px; height: 16px; }
    html.fieldtrack-admin .sn-admin-donut-wrap {
        display: grid;
        grid-template-columns: 180px 1fr;
        gap: 18px;
        align-items: center;
        min-height: 210px;
    }
    html.fieldtrack-admin .sn-admin-donut {
        position: relative;
        width: 168px;
        height: 168px;
        margin: 0 auto;
    }
    html.fieldtrack-admin .sn-admin-donut svg {
        width: 168px;
        height: 168px;
        transform: rotate(-90deg);
    }
    html.fieldtrack-admin .sn-admin-donut-track,
    html.fieldtrack-admin .sn-admin-donut-seg {
        fill: none;
        stroke-width: 16;
    }
    html.fieldtrack-admin .sn-admin-donut-track { stroke: #E2E8F0; }
    html.fieldtrack-admin .sn-admin-donut-seg { stroke-linecap: butt; }
    html.fieldtrack-admin .sn-admin-donut-center {
        position: absolute;
        inset: 0;
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        text-align: center;
        pointer-events: none;
    }
    html.fieldtrack-admin .sn-admin-donut-center strong {
        font-size: 1.35rem;
        font-weight: 800;
        color: var(--sn-navy);
        line-height: 1.1;
    }
    html.fieldtrack-admin .sn-admin-donut-center span {
        margin-top: 4px;
        font-size: 0.7rem;
        font-weight: 700;
        color: var(--sn-muted);
        text-transform: uppercase;
        letter-spacing: 0.04em;
    }
    html.fieldtrack-admin .sn-admin-donut-legend {
        list-style: none;
        margin: 0;
        padding: 0;
        display: flex;
        flex-direction: column;
        gap: 8px;
    }
    html.fieldtrack-admin .sn-admin-donut-legend li {
        display: grid;
        grid-template-columns: 12px 1fr auto;
        gap: 10px;
        align-items: center;
        font-size: 0.84rem;
        color: #334155;
    }
    html.fieldtrack-admin .sn-admin-donut-swatch {
        width: 12px;
        height: 12px;
        border-radius: 999px;
    }
    html.fieldtrack-admin .sn-admin-donut-legend strong { color: var(--sn-navy); }
    html.fieldtrack-admin .sn-admin-trend {
        display: grid;
        grid-template-columns: repeat(6, minmax(0, 1fr));
        gap: 12px;
        align-items: end;
        min-height: 210px;
    }
    html.fieldtrack-admin .sn-admin-trend-col {
        display: flex;
        flex-direction: column;
        align-items: center;
        gap: 8px;
        min-width: 0;
    }
    html.fieldtrack-admin .sn-admin-trend-value {
        font-size: 0.68rem;
        color: var(--sn-navy);
        font-weight: 700;
        text-align: center;
    }
    html.fieldtrack-admin .sn-admin-trend-bar-wrap {
        width: 100%;
        height: 9.4rem;
        display: flex;
        align-items: flex-end;
        background: #F4F6FB;
        border-radius: 12px;
        overflow: hidden;
        padding: 0 18%;
    }
    html.fieldtrack-admin .sn-admin-trend-bar {
        width: 100%;
        max-height: 9.4rem;
        border-radius: 10px 10px 4px 4px;
        background: linear-gradient(180deg, #2563EB 0%, #15336B 100%);
    }
    html.fieldtrack-admin .sn-admin-trend-col span { font-size: 0.72rem; color: var(--sn-muted); text-align: center; }
    html.fieldtrack-admin .sn-admin-table-head {
        display: flex;
        justify-content: space-between;
        gap: 0.75rem;
        align-items: center;
        margin-bottom: 0.35rem;
    }
    html.fieldtrack-admin .sn-admin-table-head .sn-admin-section-title { margin: 0; }
    html.fieldtrack-admin .sn-admin-table-head input { max-width: 16rem; }
    html.fieldtrack-admin .sn-admin-table-wrap { overflow-x: auto; }
    html.fieldtrack-admin .sn-admin-table { width: 100%; border-collapse: collapse; font-size: 0.8rem; table-layout: auto; }
    html.fieldtrack-admin .sn-admin-table th,
    html.fieldtrack-admin .sn-admin-table td {
        padding: 0.65rem 0.5rem;
        border-bottom: 1px solid #eef2f7;
        text-align: left;
        white-space: normal;
        vertical-align: middle;
    }
    html.fieldtrack-admin .sn-admin-table th { line-height: 1.25; }
    html.fieldtrack-admin .sn-admin-table tbody tr:hover { background: #F8FAFC; }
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
        color: #194AA3;
        font-weight: 700;
        cursor: pointer;
        padding: 0;
    }
    html.fieldtrack-admin .sn-admin-pager { display: flex; gap: 0.6rem; align-items: center; margin-top: 0.75rem; font-size: 0.8rem; }
    html.fieldtrack-admin .sn-admin-pager button,
    html.fieldtrack-admin .sn-cctv-grid-options button {
        min-height: 36px;
        border: 0;
        border-radius: 10px;
        padding: 0.4rem 0.8rem;
        background: #15336B;
        color: #fff;
        font-weight: 650;
        font-size: 0.78rem;
        cursor: pointer;
    }
    html.fieldtrack-admin .sn-admin-actions {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 16px;
    }
    html.fieldtrack-admin .sn-admin-actions a {
        display: flex;
        align-items: center;
        gap: 12px;
        min-height: 64px;
        padding: 14px 16px;
        border-radius: 14px;
        border: 1px solid var(--sn-line);
        background: #fff;
        color: var(--sn-navy);
        font-weight: 700;
        font-size: 0.86rem;
        text-decoration: none;
        box-shadow: var(--sn-shadow);
        transition: transform 0.16s ease, box-shadow 0.16s ease;
    }
    html.fieldtrack-admin .sn-admin-actions a:hover {
        transform: translateY(-1px);
        box-shadow: 0 12px 24px rgba(21, 51, 107, 0.1);
    }
    html.fieldtrack-admin .sn-admin-action-icon {
        width: 38px;
        height: 38px;
        border-radius: 11px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        background: #E7F0FF;
        color: #2563EB;
        flex: 0 0 auto;
    }
    html.fieldtrack-admin .sn-admin-action-icon svg { width: 18px; height: 18px; }
    html.fieldtrack-admin .sn-cctv-grid-options { display: flex; gap: 0.35rem; }
    html.fieldtrack-admin .sn-cctv-grid-options button { background: #e2e8f0; color: #15336B; }
    html.fieldtrack-admin .sn-cctv-grid-options button.is-active { background: #15336B; color: #fff; }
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

    html.fieldtrack-admin.dark body.sn-admin-dash-page { background: #0b1220; }
    html.fieldtrack-admin.dark .sn-admin-filter-card,
    html.fieldtrack-admin.dark .sn-admin-panel,
    html.fieldtrack-admin.dark .sn-admin-filters select,
    html.fieldtrack-admin.dark .sn-admin-table-head input,
    html.fieldtrack-admin.dark .sn-admin-reset,
    html.fieldtrack-admin.dark .sn-admin-actions a {
        background: #0f172a;
        color: #e2e8f0;
        border-color: #334155;
    }
    html.fieldtrack-admin.dark .sn-admin-section-title,
    html.fieldtrack-admin.dark .sn-admin-donut-center strong,
    html.fieldtrack-admin.dark .sn-admin-pending strong { color: #f8fafc; }
    html.fieldtrack-admin.dark .sn-admin-kpi-label,
    html.fieldtrack-admin.dark .sn-admin-kpi-hint,
    html.fieldtrack-admin.dark .sn-admin-welcome-meta,
    html.fieldtrack-admin.dark .sn-admin-pending-label { color: #cbd5e1; }
    html.fieldtrack-admin.dark .sn-admin-pending a:hover,
    html.fieldtrack-admin.dark .sn-admin-table tbody tr:hover { background: #1e293b; }
    html.fieldtrack-admin.dark .sn-admin-empty { background: #1e293b; color: #cbd5e1; }
    html.fieldtrack-admin.dark .sn-admin-kpi { box-shadow: none; }
    html.fieldtrack-admin.dark .sn-admin-donut-track { stroke: #334155; }

    @media (max-width: 1024px) {
        html.fieldtrack-admin .sn-admin-kpi-grid,
        html.fieldtrack-admin .sn-admin-finance-grid,
        html.fieldtrack-admin .sn-admin-actions { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        html.fieldtrack-admin .sn-admin-filters { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        html.fieldtrack-admin .sn-admin-reset { width: auto; justify-self: start; }
        html.fieldtrack-admin .sn-admin-split { grid-template-columns: 1fr; }
        html.fieldtrack-admin .sn-cctv-grid--9,
        html.fieldtrack-admin .sn-cctv-grid--16 { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        html.fieldtrack-admin .sn-admin-kpi { height: auto; min-height: 155px; }
    }
    @media (max-width: 640px) {
        html.fieldtrack-admin .sn-admin-kpi-grid,
        html.fieldtrack-admin .sn-admin-finance-grid,
        html.fieldtrack-admin .sn-admin-filters,
        html.fieldtrack-admin .sn-admin-trend,
        html.fieldtrack-admin .sn-admin-actions,
        html.fieldtrack-admin .sn-admin-donut-wrap { grid-template-columns: 1fr; }
        html.fieldtrack-admin .sn-admin-table-head { flex-direction: column; align-items: stretch; }
        html.fieldtrack-admin .sn-admin-table-head input { max-width: none; }
        html.fieldtrack-admin .sn-admin-kpi-value { font-size: 28px; line-height: 1.3; }
    }
</style>
