<style>
    html.fieldtrack-admin .fi-page:has(.sn-user-form) {
        --sn-user-navy: #0B2D6B;
        --sn-user-royal: #0D6EFD;
        --sn-user-teal: #00C2A8;
        --sn-user-bg: #f4f6fb;
        --sn-user-card: #ffffff;
        --sn-user-text: #0f172a;
        --sn-user-muted: #64748b;
        --sn-user-border: rgba(15, 23, 42, 0.08);
        --sn-user-shadow: 0 1px 2px rgba(15, 23, 42, 0.05), 0 8px 24px rgba(15, 23, 42, 0.04);
    }

    html.fieldtrack-admin.dark .fi-page:has(.sn-user-form) {
        --sn-user-bg: #0b1220;
        --sn-user-card: #111827;
        --sn-user-text: #e5e7eb;
        --sn-user-muted: #94a3b8;
        --sn-user-border: rgba(148, 163, 184, 0.18);
        --sn-user-shadow: 0 1px 2px rgba(0, 0, 0, 0.35), 0 10px 24px rgba(0, 0, 0, 0.22);
    }

    html.fieldtrack-admin .fi-page:has(.sn-user-form) .fi-header {
        margin-bottom: 0.85rem;
    }

    html.fieldtrack-admin .sn-user-form-heading {
        display: inline-flex;
        align-items: center;
        gap: 0.65rem;
        color: var(--sn-user-navy, #0B2D6B);
        font-weight: 700;
    }

    html.fieldtrack-admin.dark .sn-user-form-heading {
        color: #dbeafe;
    }

    html.fieldtrack-admin .sn-user-form-heading-icon {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 2.15rem;
        height: 2.15rem;
        border-radius: 0.7rem;
        background: linear-gradient(180deg, #15336B 0%, #194AA3 100%);
        color: #fff;
        flex: 0 0 auto;
    }

    html.fieldtrack-admin .sn-user-form-heading-svg {
        width: 1.15rem;
        height: 1.15rem;
    }

    html.fieldtrack-admin .fi-page:has(.sn-user-form) .fi-header-subheading {
        color: var(--sn-user-muted, #64748b);
        font-size: 0.9rem;
        margin-top: 0.2rem;
    }

    html.fieldtrack-admin .sn-user-form {
        display: flex;
        flex-direction: column;
        gap: 0.9rem;
        max-width: 100%;
        min-width: 0;
    }

    html.fieldtrack-admin .sn-user-form-section.fi-section,
    html.fieldtrack-admin .sn-user-form .fi-section {
        background: var(--sn-user-card, #fff);
        border: 1px solid var(--sn-user-border, rgba(15, 23, 42, 0.08));
        border-radius: 14px;
        box-shadow: var(--sn-user-shadow);
        overflow: hidden;
    }

    html.fieldtrack-admin .sn-user-form .fi-section-header {
        padding: 0.85rem 1rem 0.35rem;
        gap: 0.55rem;
    }

    html.fieldtrack-admin .sn-user-form .fi-section-header-heading {
        color: var(--sn-user-navy, #0B2D6B);
        font-size: 0.98rem;
        font-weight: 700;
    }

    html.fieldtrack-admin.dark .sn-user-form .fi-section-header-heading {
        color: #dbeafe;
    }

    html.fieldtrack-admin .sn-user-form .fi-section-header-description {
        color: var(--sn-user-muted, #64748b);
        font-size: 0.8rem;
    }

    html.fieldtrack-admin .sn-user-form .fi-section-content {
        padding: 0.55rem 1rem 1rem;
    }

    html.fieldtrack-admin .sn-user-form .fi-fo-field-wrp-label,
    html.fieldtrack-admin .sn-user-form .fi-fo-placeholder {
        font-size: 0.8rem;
        font-weight: 600;
        color: var(--sn-user-text, #0f172a);
    }

    html.fieldtrack-admin .sn-user-form .fi-input,
    html.fieldtrack-admin .sn-user-form .fi-select-input,
    html.fieldtrack-admin .sn-user-form .fi-fo-date-time-picker-display-text-input,
    html.fieldtrack-admin .sn-user-form input:not([type="checkbox"]):not([type="radio"]):not([type="file"]),
    html.fieldtrack-admin .sn-user-form select {
        min-height: 2.45rem;
        border-radius: 10px;
    }

    html.fieldtrack-admin .sn-user-form .fi-fo-field-wrp-helper-text {
        font-size: 0.75rem;
        color: var(--sn-user-muted, #64748b);
    }

    html.fieldtrack-admin .sn-user-form .sn-user-photo-upload .filepond--root,
    html.fieldtrack-admin .sn-user-form .filepond--root[data-style-panel-layout~="circle"] {
        width: 6.5rem;
        max-width: 6.5rem;
        margin: 0;
    }

    html.fieldtrack-admin .sn-user-form .filepond--drop-label {
        min-height: 6.5rem;
        color: #0B2D6B;
        font-size: 0.72rem;
        font-weight: 650;
    }

    html.fieldtrack-admin .sn-user-form .filepond--drop-label label {
        cursor: pointer;
    }

    html.fieldtrack-admin .sn-salary-type .fi-fo-toggle-buttons,
    html.fieldtrack-admin .sn-salary-type .fi-btn-group {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 0.65rem;
        width: 100%;
    }

    html.fieldtrack-admin .sn-salary-type .fi-btn {
        min-height: 3.1rem;
        justify-content: center;
        border-radius: 12px !important;
        border: 1px solid var(--sn-user-border, rgba(15, 23, 42, 0.12)) !important;
        background: #f8fafc !important;
        color: var(--sn-user-navy, #0B2D6B) !important;
        font-weight: 650;
    }

    html.fieldtrack-admin .sn-salary-type .fi-btn.fi-active,
    html.fieldtrack-admin .sn-salary-type input:checked + .fi-btn,
    html.fieldtrack-admin .sn-salary-type .fi-fo-toggle-buttons-btn-active {
        background: rgba(13, 110, 253, 0.1) !important;
        border-color: #0D6EFD !important;
        color: #0B2D6B !important;
        box-shadow: inset 0 0 0 1px #0D6EFD;
    }

    html.fieldtrack-admin .sn-salary-note {
        margin: 0;
        padding: 0.7rem 0.85rem;
        border-radius: 10px;
        background: rgba(0, 194, 168, 0.08);
        border: 1px solid rgba(0, 194, 168, 0.22);
        color: #0f3d38;
        font-size: 0.82rem;
        line-height: 1.45;
    }

    html.fieldtrack-admin.dark .sn-salary-note {
        color: #ccfbf1;
        background: rgba(0, 194, 168, 0.12);
    }

    html.fieldtrack-admin .sn-salary-summary {
        display: grid;
        gap: 0.45rem;
        padding: 0.85rem 0.95rem;
        border-radius: 12px;
        background: linear-gradient(180deg, rgba(11, 45, 107, 0.05), rgba(13, 110, 253, 0.05));
        border: 1px solid rgba(13, 110, 253, 0.16);
    }

    html.fieldtrack-admin .sn-salary-summary > div {
        display: flex;
        justify-content: space-between;
        gap: 1rem;
        font-size: 0.86rem;
        color: var(--sn-user-text, #0f172a);
    }

    html.fieldtrack-admin .sn-salary-summary-net {
        padding-top: 0.4rem;
        border-top: 1px solid rgba(13, 110, 253, 0.16);
        font-size: 0.95rem !important;
    }

    html.fieldtrack-admin .sn-salary-summary-net strong {
        color: #0B2D6B;
    }

    html.fieldtrack-admin .sn-salary-summary p {
        margin: 0.15rem 0 0;
        color: var(--sn-user-muted, #64748b);
        font-size: 0.75rem;
    }

    html.fieldtrack-admin .fi-page:has(.sn-user-form) .fi-form-actions,
    html.fieldtrack-admin .fi-page:has(.sn-user-form) .fi-ac {
        justify-content: flex-end;
    }

    html.fieldtrack-admin .fi-page:has(.sn-user-form) .fi-form-actions .fi-btn-color-primary,
    html.fieldtrack-admin .fi-page:has(.sn-user-form) .fi-ac .fi-btn-color-primary {
        background: #0D6EFD;
        border-color: #0D6EFD;
    }

    html.fieldtrack-admin .sn-user-form-account .fi-section-content {
        padding-top: 0.35rem;
    }

    @media (max-width: 768px) {
        html.fieldtrack-admin .sn-salary-type .fi-fo-toggle-buttons,
        html.fieldtrack-admin .sn-salary-type .fi-btn-group,
        html.fieldtrack-admin .sn-user-form .fi-section-content-ctn,
        html.fieldtrack-admin .sn-user-form .fi-grid {
            grid-template-columns: 1fr !important;
        }

        html.fieldtrack-admin .fi-page:has(.sn-user-form) .fi-form-actions,
        html.fieldtrack-admin .fi-page:has(.sn-user-form) .fi-ac {
            flex-direction: column-reverse;
            align-items: stretch;
        }
    }
</style>
<script>
    (function () {
        function hardenUserForm(root) {
            if (!root) {
                return;
            }
            root.setAttribute('autocomplete', 'off');
            root.querySelectorAll('input').forEach(function (input) {
                var type = (input.getAttribute('type') || '').toLowerCase();
                var name = (input.getAttribute('name') || input.getAttribute('id') || '').toLowerCase();
                if (type === 'password' || name.indexOf('password') !== -1) {
                    input.setAttribute('autocomplete', 'new-password');
                    input.setAttribute('data-lpignore', 'true');
                    return;
                }
                if (name.indexOf('login_id') !== -1 || name.indexOf('email') !== -1 || type === 'email') {
                    input.setAttribute('autocomplete', 'off');
                    input.setAttribute('data-lpignore', 'true');
                }
            });
        }

        function run() {
            document.querySelectorAll('.sn-user-form').forEach(hardenUserForm);
        }

        run();
        document.addEventListener('livewire:navigated', run);
        document.addEventListener('DOMContentLoaded', run);
    })();
</script>
