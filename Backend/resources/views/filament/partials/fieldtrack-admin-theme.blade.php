<script>
    (function () {
        var root = document.documentElement;
        root.classList.add('fieldtrack-admin');
        function applyBody() {
            if (document.body) {
                document.body.classList.add('fieldtrack-admin');
            }
        }
        applyBody();
        if (!document.body) {
            document.addEventListener('DOMContentLoaded', applyBody);
        }
        if (!window.__ftAdminBackGuard) {
            window.__ftAdminBackGuard = true;
            window.addEventListener('pageshow', function (event) {
                if (event.persisted) {
                    window.location.reload();
                }
            });
        }
        var SIDEBAR_GROUPS_KEY = 'ftSidebarCollapsedGroups';

        function sidebarNavigationType() {
            try {
                var entries = window.performance && performance.getEntriesByType
                    ? performance.getEntriesByType('navigation')
                    : [];
                if (entries && entries[0] && entries[0].type) {
                    return entries[0].type;
                }
            } catch (e) {}
            if (window.performance && performance.navigation) {
                return performance.navigation.type === 1 ? 'reload' : 'navigate';
            }
            return 'navigate';
        }

        function isSidebarFullRefresh() {
            return sidebarNavigationType() === 'reload';
        }

        function sidebarGroupLabels() {
            return Array.prototype.map.call(
                document.querySelectorAll('.fi-main-sidebar .fi-sidebar-group[data-group-label]'),
                function (group) {
                    return group.getAttribute('data-group-label');
                }
            ).filter(function (label) {
                return !!label;
            });
        }

        function activeSidebarGroupLabel() {
            var active = null;
            document.querySelectorAll('.fi-main-sidebar .fi-sidebar-group[data-group-label]').forEach(function (group) {
                var label = group.getAttribute('data-group-label');
                if (label && group.querySelector('.fi-sidebar-item.fi-active')) {
                    active = label;
                }
            });
            return active;
        }

        function defaultCollapsedGroups() {
            var labels = sidebarGroupLabels();
            var active = activeSidebarGroupLabel();
            return labels.filter(function (label) {
                return label !== active;
            });
        }

        function readSessionCollapsedGroups() {
            try {
                var raw = sessionStorage.getItem(SIDEBAR_GROUPS_KEY);
                if (raw === null) {
                    return null;
                }
                var parsed = JSON.parse(raw);
                return Array.isArray(parsed) ? parsed : null;
            } catch (e) {
                return null;
            }
        }

        function persistCollapsedGroups(collapsed) {
            var next = Array.isArray(collapsed) ? collapsed : [];
            try {
                sessionStorage.setItem(SIDEBAR_GROUPS_KEY, JSON.stringify(next));
            } catch (e) {}
            try {
                localStorage.setItem('collapsedGroups', JSON.stringify(next));
            } catch (e) {}
        }

        function normalizeCollapsedGroups(collapsed) {
            var labels = sidebarGroupLabels();
            var source = Array.isArray(collapsed) ? collapsed : defaultCollapsedGroups();
            return labels.filter(function (label) {
                return source.indexOf(label) !== -1;
            });
        }

        function applyCollapsedGroups(collapsed) {
            var next = normalizeCollapsedGroups(collapsed);
            persistCollapsedGroups(next);
            if (window.Alpine && typeof window.Alpine.store === 'function') {
                var store = window.Alpine.store('sidebar');
                if (store) {
                    store.collapsedGroups = next;
                }
            }
            document.querySelectorAll('.fi-main-sidebar .fi-sidebar-group[data-group-label]').forEach(function (group) {
                var label = group.getAttribute('data-group-label');
                var items = group.querySelector('.fi-sidebar-group-items');
                var hide = !!label && next.indexOf(label) !== -1;
                group.classList.toggle('fi-collapsed', hide);
                if (!items) {
                    return;
                }
                items.style.display = hide ? 'none' : '';
                items.style.height = '';
                items.style.overflow = '';
            });
        }

        function restoreSidebarGroups() {
            var labels = sidebarGroupLabels();
            if (!labels.length) {
                return;
            }
            var persisted = readSessionCollapsedGroups();
            if (!window.__ftSidebarGroupsReady && (isSidebarFullRefresh() || persisted === null)) {
                applyCollapsedGroups(defaultCollapsedGroups());
            } else {
                applyCollapsedGroups(persisted === null ? defaultCollapsedGroups() : persisted);
            }
            window.__ftSidebarGroupsReady = true;
        }

        function installSidebarGroups() {
            if (!window.Alpine || typeof window.Alpine.store !== 'function') {
                return;
            }
            var store = window.Alpine.store('sidebar');
            if (!store) {
                return;
            }
            store.groupIsCollapsed = function (group) {
                return Array.isArray(this.collapsedGroups) && this.collapsedGroups.indexOf(group) !== -1;
            };
            store.toggleCollapsedGroup = function (group) {
                var collapsed = Array.isArray(this.collapsedGroups)
                    ? this.collapsedGroups.slice()
                    : defaultCollapsedGroups();
                var index = collapsed.indexOf(group);
                if (index === -1) {
                    collapsed.push(group);
                } else {
                    collapsed.splice(index, 1);
                }
                this.collapsedGroups = collapsed;
                applyCollapsedGroups(collapsed);
            };
            store.__ftSidebarGroups = true;
        }

        function bindSidebarProfile() {
            if (window.__ftSidebarProfileGuard) {
                return;
            }
            window.__ftSidebarProfileGuard = true;
            document.addEventListener('click', function (event) {
                document.querySelectorAll('.ft-sidebar-profile-menu[open]').forEach(function (el) {
                    if (!el.contains(event.target)) {
                        el.removeAttribute('open');
                    }
                });
            });
        }

        function bootSidebar() {
            installSidebarGroups();
            restoreSidebarGroups();
            bindSidebarProfile();
        }

        if (isSidebarFullRefresh()) {
            try {
                sessionStorage.removeItem(SIDEBAR_GROUPS_KEY);
            } catch (e) {}
            try {
                localStorage.removeItem('collapsedGroups');
            } catch (e) {}
        } else {
            var primedGroups = readSessionCollapsedGroups();
            if (primedGroups) {
                try {
                    localStorage.setItem('collapsedGroups', JSON.stringify(primedGroups));
                } catch (e) {}
            }
        }

        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', bootSidebar);
        } else {
            bootSidebar();
        }
        document.addEventListener('livewire:navigated', function () {
            window.requestAnimationFrame(bootSidebar);
        });
        document.addEventListener('alpine:initialized', bootSidebar);
        document.addEventListener('livewire:init', function () {
            if (!window.Livewire || typeof Livewire.hook !== 'function') {
                return;
            }
            Livewire.hook('morph.updated', function () {
                window.requestAnimationFrame(function () {
                    installSidebarGroups();
                    restoreSidebarGroups();
                });
            });
        });
    })();
</script>
<meta http-equiv="Cache-Control" content="no-store, no-cache, must-revalidate, max-age=0" />
<meta http-equiv="Pragma" content="no-cache" />
<style>
    @font-face {
        font-family: "Poppins";
        src: url("{{ asset('brand/fonts/Poppins-Regular.ttf') }}") format("truetype");
        font-weight: 400;
        font-style: normal;
        font-display: swap;
    }
    @font-face {
        font-family: "Poppins";
        src: url("{{ asset('brand/fonts/Poppins-SemiBold.ttf') }}") format("truetype");
        font-weight: 600;
        font-style: normal;
        font-display: swap;
    }
    @font-face {
        font-family: "Poppins";
        src: url("{{ asset('brand/fonts/Poppins-Bold.ttf') }}") format("truetype");
        font-weight: 700;
        font-style: normal;
        font-display: swap;
    }
    /*
     * SkillNexus ERP admin design system.
     * Scoped to html.fieldtrack-admin so styles apply immediately from HEAD
     * (body class is added as soon as <body> exists).
     */
    html.fieldtrack-admin {
        --ft-navy: #0B2D6B;
        --ft-navy-2: #0D6EFD;
        --ft-purple: #0B2D6B;
        --ft-purple-2: #0D6EFD;
        --ft-primary: #0B2D6B;
        --ft-primary-2: #0D6EFD;
        --ft-accent: #00C2A8;
        --ft-primary-soft: rgba(11, 45, 107, 0.14);
        font-family: Poppins, "Segoe UI", sans-serif;
        --ft-bg: #f4f6fb;
        --ft-header: #ffffff;
        --ft-card: #ffffff;
        --ft-text: #0f172a;
        --ft-muted: #64748b;
        --ft-border: rgba(15, 23, 42, 0.08);
        --ft-shadow: 0 1px 2px rgba(15, 23, 42, 0.05), 0 8px 24px rgba(15, 23, 42, 0.04);
        --ft-radius: 14px;
        --ft-radius-sm: 10px;
        --ft-amber-bg: #fef3c7;
        --ft-amber-fg: #b45309;
        --ft-blue-bg: #dbeafe;
        --ft-blue-fg: #1d4ed8;
        --ft-green-bg: #dcfce7;
        --ft-green-fg: #15803d;
        --ft-orange-bg: #ffedd5;
        --ft-orange-fg: #c2410c;
        --ft-red-bg: #fee2e2;
        --ft-red-fg: #b91c1c;
        --ft-header-height: 3.25rem;
        color-scheme: light;
        background: var(--ft-bg);
    }

    html.fieldtrack-admin,
    html.fieldtrack-admin body.fieldtrack-admin,
    html.fieldtrack-admin body.fi-body,
    html.fieldtrack-admin .fi-body {
        background: var(--ft-bg);
        color: var(--ft-text);
    }

    html.fieldtrack-admin.dark,
    html.fieldtrack-admin.dark body {
        color-scheme: light;
        background: var(--ft-bg);
    }

    html.fieldtrack-admin .fi-layout,
    html.fieldtrack-admin .fi-main-ctn,
    html.fieldtrack-admin .fi-page,
    html.fieldtrack-admin .fi-page-content,
    html.fieldtrack-admin .fi-header-widgets {
        width: 100%;
        max-width: 100%;
        min-width: 0;
        background: transparent;
    }

    /* -------------------------------------------------------------------------
     * Sidebar — login-page navy to ocean blue, compact navigation items.
     * The gradient is painted once on the sidebar and sized to the viewport,
     * so the logo header, menu and footer share one continuous background.
     * ------------------------------------------------------------------------- */
    html.fieldtrack-admin {
        --ft-sidebar-top: #142D52;
        --ft-sidebar-middle: #142D52;
        --ft-sidebar-bottom: #142D52;
        --ft-sidebar-gradient: none;
        --ft-sidebar-text: #E4EDF8;
        --ft-sidebar-text-soft: #E4EDF8;
        --ft-sidebar-heading: #B8D4EF;
        --ft-sidebar-muted: #B8D4EF;
        --ft-sidebar-hover: #294B73;
        --ft-sidebar-active: #1266CE;
        --ft-sidebar-item-bg: #203C60;
        --ft-sidebar-item-bg-hover: #294B73;
        --ft-sidebar-item-bg-active: #1266CE;
        --ft-sidebar-item-border: transparent;
        --ft-sidebar-separator: #2A4567;
        --ft-sidebar-indicator: #38DFCB;
        --ft-sidebar-badge-bg: #CCFBF1;
        --ft-sidebar-badge-fg: #0B3B4A;
    }

    html.fieldtrack-admin .fi-sidebar,
    html.fieldtrack-admin aside.fi-sidebar {
        background-color: #142D52 !important;
        background-image: none !important;
        background-repeat: no-repeat !important;
        background-size: 100% 100vh !important;
        background-size: 100% 100dvh !important;
        background-attachment: fixed !important;
        color: var(--ft-sidebar-text-soft);
        border-color: transparent !important;
        box-shadow: none;
    }

    html.fieldtrack-admin .fi-sidebar-ctn,
    html.fieldtrack-admin .fi-sidebar-header-ctn,
    html.fieldtrack-admin .fi-sidebar-header,
    html.fieldtrack-admin .fi-sidebar-header-logo-ctn,
    html.fieldtrack-admin .fi-sidebar-nav,
    html.fieldtrack-admin .fi-sidebar-footer {
        background: transparent !important;
        color: var(--ft-sidebar-text-soft);
        border-color: transparent !important;
        box-shadow: none;
    }

    html.fieldtrack-admin .fi-sidebar,
    html.fieldtrack-admin .fi-main-sidebar {
        top: 0 !important;
        height: 100vh !important;
        height: 100dvh !important;
        max-height: 100dvh !important;
        border-right: 0 !important;
        overflow: visible;
        display: flex !important;
        flex-direction: column;
        min-width: 0;
    }

    html.fieldtrack-admin .fi-sidebar.fi-sidebar-open {
        width: var(--sidebar-width) !important;
        max-width: min(var(--sidebar-width), 100vw);
    }

    html.fieldtrack-admin .fi-sidebar-header-ctn,
    html.fieldtrack-admin .fi-sidebar-header {
        flex: 0 0 auto;
    }

    html.fieldtrack-admin .fi-sidebar-nav {
        flex: 1 1 auto;
        min-height: 0;
        gap: 0.25rem;
        padding: 0.55rem 0.7rem 0.7rem;
        overflow-x: hidden;
        overflow-y: auto;
        overscroll-behavior: contain;
        scrollbar-width: thin;
        scrollbar-color: rgba(255, 255, 255, 0.28) transparent;
    }

    html.fieldtrack-admin .fi-sidebar-footer,
    html.fieldtrack-admin .ft-sidebar-profile {
        flex: 0 0 auto;
    }

    html.fieldtrack-admin .fi-sidebar-nav::-webkit-scrollbar {
        width: 5px;
    }

    html.fieldtrack-admin .fi-sidebar-nav::-webkit-scrollbar-track {
        background: transparent;
    }

    html.fieldtrack-admin .fi-sidebar-nav::-webkit-scrollbar-thumb {
        background: rgba(255, 255, 255, 0.26);
        border-radius: 999px;
    }

    html.fieldtrack-admin .fi-sidebar-nav::-webkit-scrollbar-thumb:hover {
        background: rgba(255, 255, 255, 0.42);
    }

    html.fieldtrack-admin .fi-sidebar-header,
    html.fieldtrack-admin .fi-sidebar-header-ctn,
    html.fieldtrack-admin .fi-sidebar-header-logo-ctn {
        display: flex !important;
        height: auto !important;
        min-height: 0;
        align-items: center;
        justify-content: center;
        width: 100%;
    }

    html.fieldtrack-admin .fi-sidebar-header {
        flex-direction: column;
        position: relative;
        gap: 0.45rem;
        padding: 1rem 0.85rem 0.7rem;
        border-bottom: 1px solid #2A4567 !important;
    }

    html.fieldtrack-admin .fi-sidebar-header-logo-ctn a {
        display: flex;
        justify-content: center;
        width: 100%;
    }

    html.fieldtrack-admin .fi-sidebar .fi-logo,
    html.fieldtrack-admin .fi-sidebar .sn-sidebar-brand {
        display: flex !important;
        flex-direction: row;
        align-items: center;
        justify-content: center;
        width: 100%;
        height: auto !important;
        background: transparent !important;
        border: 0 !important;
        box-shadow: none !important;
        text-align: left;
        text-decoration: none;
    }

    html.fieldtrack-admin .sn-sidebar-brand {
        gap: 0.45rem;
        padding: 0.15rem 2.1rem 0.1rem 0.35rem;
    }

    html.fieldtrack-admin .sn-sidebar-brand-logo,
    html.fieldtrack-admin .sn-sidebar-brand-mark {
        display: block;
        width: 32px;
        height: 32px;
        object-fit: contain;
        border-radius: 8px;
        background: #fff;
        flex: 0 0 auto;
    }

    html.fieldtrack-admin .sn-sidebar-brand-copy {
        display: flex;
        flex-direction: column;
        min-width: 0;
    }

    html.fieldtrack-admin .fi-sidebar .sn-sidebar-brand-name {
        color: #fff !important;
        font-family: Poppins, "Segoe UI", sans-serif;
        font-size: 18px;
        font-style: italic;
        font-weight: 700;
        letter-spacing: -0.02em;
        line-height: 1.2;
        text-align: left;
    }

    html.fieldtrack-admin .fi-sidebar .sn-sidebar-brand-tagline {
        color: #B9D4F5 !important;
        font-family: Poppins, "Segoe UI", sans-serif;
        font-size: 11px;
        font-style: normal;
        font-weight: 500;
        letter-spacing: 0.01em;
        line-height: 1.3;
        text-align: left;
        white-space: nowrap;
    }

    html.fieldtrack-admin .sn-sidebar-brand-mark {
        display: none;
    }

    html.fieldtrack-admin .fi-sidebar .fi-logo,
    html.fieldtrack-admin .fi-sidebar .fi-logo-text,
    html.fieldtrack-admin .fi-sidebar .fi-brand,
    html.fieldtrack-admin .fi-sidebar a.fi-logo {
        color: #fff !important;
        font-weight: 800;
        letter-spacing: -0.02em;
        font-size: 0.98rem;
    }

    html.fieldtrack-admin .fi-sidebar-nav-groups {
        gap: 6px;
    }

    html.fieldtrack-admin .fi-sidebar-group-btn,
    html.fieldtrack-admin .fi-sidebar-group-button {
        position: relative;
        display: flex;
        align-items: center;
        gap: 0.7rem;
        min-height: 44px;
        padding: 0.5rem 0.7rem;
        border-radius: 8px;
        border: 0;
        color: #E4EDF8;
        background: var(--ft-sidebar-item-bg);
        transition: background 180ms ease, border-color 180ms ease, color 180ms ease;
        font-family: Poppins, "Segoe UI", sans-serif;
        font-size: 14px;
        font-weight: 500;
        line-height: 1.3;
        letter-spacing: 0;
        box-sizing: border-box;
        box-shadow: none;
    }

    html.fieldtrack-admin .fi-sidebar-group.fi-collapsible > .fi-sidebar-group-btn {
        cursor: pointer;
    }

    html.fieldtrack-admin .fi-sidebar-group.fi-collapsible > .fi-sidebar-group-btn:hover {
        background: var(--ft-sidebar-item-bg-hover);
        color: #fff;
    }

    html.fieldtrack-admin .fi-sidebar-group.fi-active > .fi-sidebar-group-btn {
        background: #1266CE;
        color: #FFFFFF;
        font-weight: 600;
    }

    html.fieldtrack-admin .fi-sidebar-group.fi-active > .fi-sidebar-group-btn .fi-sidebar-group-label {
        font-weight: 600 !important;
        color: #FFFFFF !important;
    }

    html.fieldtrack-admin .fi-sidebar-group.fi-active > .fi-sidebar-group-btn::before {
        content: "";
        position: absolute;
        inset-inline-start: 0;
        top: 10px;
        bottom: 10px;
        width: 3px;
        border-radius: 0 3px 3px 0;
        background: var(--ft-sidebar-indicator);
    }

    html.fieldtrack-admin .fi-sidebar-nav-groups,
    html.fieldtrack-admin .fi-sidebar-group {
        margin-bottom: 0;
    }

    html.fieldtrack-admin .fi-sidebar-group {
        gap: 0.15rem;
    }

    html.fieldtrack-admin .fi-sidebar-group + .fi-sidebar-group {
        margin-top: 0;
    }

    html.fieldtrack-admin .fi-sidebar-group-label,
    html.fieldtrack-admin .fi-sidebar-group .fi-sidebar-group-label {
        flex: 1 1 auto;
        min-width: 0;
        color: inherit !important;
        font-family: Poppins, "Segoe UI", sans-serif;
        text-transform: none;
        letter-spacing: 0;
        font-size: 14px !important;
        font-weight: 500 !important;
        line-height: 1.25;
        padding: 0;
        margin: 0;
        white-space: normal;
        overflow: visible;
        overflow-wrap: break-word;
    }

    html.fieldtrack-admin .fi-sidebar-group-btn > .fi-icon,
    html.fieldtrack-admin .fi-sidebar-group-dropdown-trigger-btn .fi-icon {
        width: 20px;
        height: 20px;
        flex: 0 0 20px;
        padding: 0;
        background: transparent;
        color: #B8D4EF !important;
        opacity: 1;
    }

    html.fieldtrack-admin .fi-sidebar-group-dropdown-trigger-btn {
        color: #E4EDF8 !important;
        border-radius: 8px;
        min-height: 44px;
        border: 0;
        background: var(--ft-sidebar-item-bg);
    }

    html.fieldtrack-admin .fi-sidebar-group-dropdown-trigger-btn:hover {
        background: var(--ft-sidebar-item-bg-hover) !important;
    }

    html.fieldtrack-admin .fi-sidebar-group.fi-active > .fi-sidebar-group-dropdown-trigger-btn {
        background: var(--ft-sidebar-item-bg-active);
    }

    html.fieldtrack-admin .fi-sidebar-group-collapse-btn {
        flex: 0 0 auto;
        width: 0.85rem !important;
        height: 0.85rem !important;
        margin: 0 0 0 auto !important;
        color: #B8D4EF !important;
        background: transparent !important;
        box-shadow: none !important;
    }

    html.fieldtrack-admin .fi-sidebar-group-collapse-btn:hover {
        background: transparent !important;
        color: #FFFFFF !important;
    }

    html.fieldtrack-admin .fi-sidebar-group-collapse-btn svg {
        width: 0.85rem;
        height: 0.85rem;
        color: inherit !important;
    }

    html.fieldtrack-admin .fi-sidebar-group-btn > svg.fi-icon,
    html.fieldtrack-admin .fi-sidebar-group-btn > .fi-icon {
        width: 20px;
        height: 20px;
    }

    html.fieldtrack-admin .fi-sidebar-item,
    html.fieldtrack-admin .fi-sidebar-nav-item {
        margin: 0.08rem 0;
    }

    html.fieldtrack-admin .fi-sidebar-item-btn,
    html.fieldtrack-admin .fi-sidebar-item-button,
    html.fieldtrack-admin .fi-sidebar-item > a,
    html.fieldtrack-admin .fi-sidebar-item a.fi-sidebar-item-btn,
    html.fieldtrack-admin .fi-sidebar-nav-item a {
        position: relative;
        display: flex;
        align-items: center;
        gap: 0.7rem;
        min-height: 44px;
        color: #E4EDF8 !important;
        border-radius: 8px !important;
        border: 0;
        padding: 0.5rem 0.7rem !important;
        background: transparent !important;
        box-shadow: none !important;
        box-sizing: border-box;
        font-family: Poppins, "Segoe UI", sans-serif;
        font-weight: 500;
        font-size: 14px;
        line-height: 1.3;
        letter-spacing: 0;
        text-transform: none;
        transition: background 180ms ease, border-color 180ms ease, color 180ms ease;
    }

    html.fieldtrack-admin .fi-sidebar-item-btn::after,
    html.fieldtrack-admin .fi-sidebar-item-button::after,
    html.fieldtrack-admin .fi-sidebar-item > a::after,
    html.fieldtrack-admin .fi-sidebar-nav-item a::after {
        content: "";
        width: 0.36rem;
        height: 0.36rem;
        margin-left: auto;
        flex: 0 0 auto;
        border-top: 1.5px solid currentColor;
        border-right: 1.5px solid currentColor;
        transform: rotate(45deg);
        opacity: 0.4;
    }

    html.fieldtrack-admin .fi-sidebar-item-btn:has(.fi-sidebar-item-badge-ctn)::after,
    html.fieldtrack-admin .fi-sidebar-item-button:has(.fi-sidebar-item-badge-ctn)::after {
        display: none;
    }

    html.fieldtrack-admin .fi-sidebar-item-icon,
    html.fieldtrack-admin .fi-sidebar-item-btn svg,
    html.fieldtrack-admin .fi-sidebar-item-button svg,
    html.fieldtrack-admin .fi-sidebar-nav-item svg {
        width: 20px;
        height: 20px;
        flex: 0 0 20px;
        padding: 0;
        background: transparent;
        color: #B8D4EF !important;
        stroke: currentColor;
        opacity: 1;
    }

    html.fieldtrack-admin .fi-sidebar-item-label {
        flex: 1 1 auto;
        min-width: 0;
        color: inherit !important;
        font-family: Poppins, "Segoe UI", sans-serif;
        font-size: 14px;
        font-weight: inherit;
        text-transform: none;
        white-space: normal;
        overflow: visible;
        text-overflow: unset;
        overflow-wrap: break-word;
        line-height: 1.25;
    }

    html.fieldtrack-admin .fi-sidebar-item-btn:hover,
    html.fieldtrack-admin .fi-sidebar-item-button:hover,
    html.fieldtrack-admin .fi-sidebar-item > a:hover,
    html.fieldtrack-admin .fi-sidebar-nav-item a:hover {
        background: var(--ft-sidebar-item-bg-hover) !important;
        color: #FFFFFF !important;
    }

    html.fieldtrack-admin .fi-sidebar-item-btn:focus-visible,
    html.fieldtrack-admin .fi-sidebar-group-btn:focus-visible,
    html.fieldtrack-admin .fi-sidebar-nav .ft-main-dashboard-link:focus-visible {
        outline: 2px solid var(--ft-sidebar-indicator);
        outline-offset: 1px;
    }

    html.fieldtrack-admin .fi-sidebar-item.fi-active > .fi-sidebar-item-btn,
    html.fieldtrack-admin .fi-sidebar-item.fi-active > .fi-sidebar-item-button,
    html.fieldtrack-admin .fi-sidebar-item.fi-active > a,
    html.fieldtrack-admin .fi-sidebar-item.fi-active .fi-sidebar-item-btn,
    html.fieldtrack-admin .fi-sidebar-nav-item.fi-active > a,
    html.fieldtrack-admin .fi-sidebar-item[aria-current="page"] > a,
    html.fieldtrack-admin .fi-sidebar-item[aria-current="page"] .fi-sidebar-item-btn {
        background: #1266CE !important;
        color: #FFFFFF !important;
        font-weight: 600;
        box-shadow: none !important;
    }

    html.fieldtrack-admin .fi-sidebar-item.fi-active > .fi-sidebar-item-btn::before,
    html.fieldtrack-admin .fi-sidebar-item.fi-active > .fi-sidebar-item-button::before,
    html.fieldtrack-admin .fi-sidebar-item.fi-active > a::before,
    html.fieldtrack-admin .fi-sidebar-item[aria-current="page"] .fi-sidebar-item-btn::before {
        content: "";
        position: absolute;
        inset-inline-start: 0;
        top: 10px;
        bottom: 10px;
        width: 3px;
        border-radius: 0 3px 3px 0;
        background: var(--ft-sidebar-indicator);
    }

    html.fieldtrack-admin .fi-sidebar-item.fi-active .fi-sidebar-item-btn::after,
    html.fieldtrack-admin .fi-sidebar-item.fi-active > a::after,
    html.fieldtrack-admin .fi-sidebar-item[aria-current="page"] > a::after,
    html.fieldtrack-admin .fi-sidebar-item[aria-current="page"] .fi-sidebar-item-btn::after {
        opacity: 0.85;
    }

    html.fieldtrack-admin .fi-sidebar-item.fi-active .fi-sidebar-item-icon,
    html.fieldtrack-admin .fi-sidebar-item.fi-active svg,
    html.fieldtrack-admin .fi-sidebar-group.fi-active > .fi-sidebar-group-btn > .fi-icon {
        color: #FFFFFF !important;
        opacity: 1;
    }

    html.fieldtrack-admin .fi-sidebar-item-grouped-border {
        width: 20px;
        height: 20px;
        flex: 0 0 20px;
    }

    html.fieldtrack-admin .fi-sidebar-item-grouped-border-part,
    html.fieldtrack-admin .fi-sidebar-item-grouped-border-part-not-first,
    html.fieldtrack-admin .fi-sidebar-item-grouped-border-part-not-last {
        background: rgba(255, 255, 255, 0.28) !important;
    }

    html.fieldtrack-admin .fi-sidebar-group-items {
        display: flex;
        flex-direction: column;
        gap: 4px;
    }

    html.fieldtrack-admin .fi-sidebar-nav-groups > .fi-sidebar-group[data-group-label]:not([data-group-label=""]) > .fi-sidebar-group-items {
        margin-top: 6px;
        padding-inline-start: 0.7rem;
    }

    html.fieldtrack-admin .fi-sidebar-nav-groups > .fi-sidebar-group[data-group-label]:not([data-group-label=""]) > .fi-sidebar-group-items > .fi-sidebar-item > .fi-sidebar-item-btn {
        min-height: 44px;
        background: transparent !important;
        color: #E4EDF8 !important;
        font-weight: 500;
    }

    html.fieldtrack-admin .fi-sidebar-nav-groups > .fi-sidebar-group[data-group-label]:not([data-group-label=""]) > .fi-sidebar-group-items > .fi-sidebar-item > .fi-sidebar-item-btn:hover {
        background: #294B73 !important;
        color: #FFFFFF !important;
    }

    html.fieldtrack-admin .fi-sidebar-nav-groups > .fi-sidebar-group[data-group-label]:not([data-group-label=""]) > .fi-sidebar-group-items > .fi-sidebar-item.fi-active > .fi-sidebar-item-btn,
    html.fieldtrack-admin .fi-sidebar-nav-groups > .fi-sidebar-group[data-group-label]:not([data-group-label=""]) > .fi-sidebar-group-items > .fi-sidebar-item[aria-current="page"] > .fi-sidebar-item-btn {
        background: #1266CE !important;
        color: #FFFFFF !important;
        font-weight: 600;
    }

    html.fieldtrack-admin .fi-sidebar-nav-groups > .fi-sidebar-group[data-group-label=""] > .fi-sidebar-group-items {
        gap: 6px;
    }

    html.fieldtrack-admin .fi-sidebar-nav-groups > .fi-sidebar-group[data-group-label=""] > .fi-sidebar-group-items > .fi-sidebar-item > .fi-sidebar-item-btn {
        min-height: 44px;
        padding: 0.5rem 0.7rem !important;
        border-radius: 8px !important;
        border: 0 !important;
        background: var(--ft-sidebar-item-bg) !important;
        color: #E4EDF8 !important;
        font-family: Poppins, "Segoe UI", sans-serif;
        font-size: 14px;
        font-weight: 500;
    }

    html.fieldtrack-admin .fi-sidebar-nav-groups > .fi-sidebar-group[data-group-label=""] > .fi-sidebar-group-items > .fi-sidebar-item > .fi-sidebar-item-btn .fi-sidebar-item-icon,
    html.fieldtrack-admin .fi-sidebar-nav-groups > .fi-sidebar-group[data-group-label=""] > .fi-sidebar-group-items > .fi-sidebar-item > .fi-sidebar-item-btn svg {
        width: 20px;
        height: 20px;
    }

    html.fieldtrack-admin .fi-sidebar-nav-groups > .fi-sidebar-group[data-group-label=""] > .fi-sidebar-group-items > .fi-sidebar-item > .fi-sidebar-item-btn .fi-sidebar-item-label {
        font-size: 14px;
        font-weight: 500;
    }

    html.fieldtrack-admin .fi-sidebar-nav-groups > .fi-sidebar-group[data-group-label=""] > .fi-sidebar-group-items > .fi-sidebar-item > .fi-sidebar-item-btn:hover {
        background: var(--ft-sidebar-item-bg-hover) !important;
        color: #fff !important;
    }

    html.fieldtrack-admin .fi-sidebar-nav-groups > .fi-sidebar-group[data-group-label=""] > .fi-sidebar-group-items > .fi-sidebar-item.fi-active > .fi-sidebar-item-btn,
    html.fieldtrack-admin .fi-sidebar-nav-groups > .fi-sidebar-group[data-group-label=""] > .fi-sidebar-group-items > .fi-sidebar-item[aria-current="page"] > .fi-sidebar-item-btn {
        background: var(--ft-sidebar-item-bg-active) !important;
        color: #FFFFFF !important;
        font-weight: 600;
    }

    html.fieldtrack-admin .fi-sidebar.fi-sidebar-open .fi-sidebar-group.fi-collapsed > .fi-sidebar-group-items {
        display: none !important;
    }

    /*
     * Count badges. The previous rule forced every span in a menu item to the
     * inherited white text colour, which left white numbers on Filament's pale
     * badge background. Badges now use a mint pill with dark text.
     */
    html.fieldtrack-admin .fi-sidebar .fi-sidebar-item-badge-ctn,
    html.fieldtrack-admin .fi-sidebar .fi-sidebar-database-notifications-btn-badge-ctn {
        display: inline-flex;
        margin-left: auto;
        flex: 0 0 auto;
    }

    html.fieldtrack-admin .fi-sidebar .fi-badge {
        min-width: 1.4rem;
        justify-content: center;
        padding: 0.08rem 0.45rem !important;
        border-radius: 999px !important;
        background: var(--ft-sidebar-badge-bg) !important;
        color: var(--ft-sidebar-badge-fg) !important;
        font-size: 0.7rem !important;
        font-weight: 700 !important;
        line-height: 1.2;
        box-shadow: none !important;
        --tw-ring-shadow: 0 0 #0000 !important;
    }

    html.fieldtrack-admin .fi-sidebar .fi-badge .fi-badge-label,
    html.fieldtrack-admin .fi-sidebar .fi-badge .fi-badge-label-ctn {
        color: var(--ft-sidebar-badge-fg) !important;
    }

    html.fieldtrack-admin .fi-sidebar-database-notifications-btn {
        color: var(--ft-sidebar-text-soft) !important;
    }

    html.fieldtrack-admin .fi-sidebar-database-notifications-btn svg {
        color: #fff !important;
    }


    html.fieldtrack-admin .fi-sidebar-close-overlay,
    html.fieldtrack-admin .fi-sidebar-open-overlay {
        background: rgba(11, 27, 58, 0.45);
    }

    html.fieldtrack-admin .fi-sidebar-nav .ft-main-dashboard-link {
        position: relative;
        display: flex;
        align-items: center;
        gap: 0.7rem;
        width: 100%;
        min-height: 44px;
        box-sizing: border-box;
        margin: 0 0 6px;
        padding: 0.5rem 0.7rem;
        border-radius: 8px;
        border: 0;
        text-decoration: none;
        color: #E4EDF8 !important;
        font-family: Poppins, "Segoe UI", sans-serif;
        font-weight: 500;
        font-size: 14px;
        letter-spacing: 0;
        text-transform: none;
        line-height: 1.3;
        background: var(--ft-sidebar-item-bg);
        box-shadow: none;
        transition: background 180ms ease, border-color 180ms ease, color 180ms ease;
    }

    html.fieldtrack-admin .fi-sidebar-nav .ft-main-dashboard-link:hover {
        color: #fff !important;
        background: var(--ft-sidebar-item-bg-hover);
        box-shadow: none;
    }

    html.fieldtrack-admin .fi-sidebar-nav .ft-main-dashboard-link.is-active,
    html.fieldtrack-admin .fi-sidebar-nav .ft-main-dashboard-link[aria-current="page"] {
        color: #fff !important;
        font-weight: 600;
        background: #1266CE;
        color: #FFFFFF !important;
        box-shadow: none;
    }

    html.fieldtrack-admin .fi-sidebar-nav .ft-main-dashboard-link.is-active::before,
    html.fieldtrack-admin .fi-sidebar-nav .ft-main-dashboard-link[aria-current="page"]::before {
        content: "";
        position: absolute;
        inset-inline-start: 0;
        top: 10px;
        bottom: 10px;
        width: 3px;
        border-radius: 0 3px 3px 0;
        background: var(--ft-sidebar-indicator);
    }

    html.fieldtrack-admin .fi-sidebar-nav .ft-main-dashboard-icon {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 20px;
        height: 20px;
        flex: 0 0 20px;
        border-radius: 0;
        background: transparent;
        color: #B8D4EF;
    }

    html.fieldtrack-admin .fi-sidebar-nav .ft-main-dashboard-link.is-active .ft-main-dashboard-icon,
    html.fieldtrack-admin .fi-sidebar-nav .ft-main-dashboard-link[aria-current="page"] .ft-main-dashboard-icon {
        color: #FFFFFF;
    }

    html.fieldtrack-admin .fi-sidebar-nav .ft-main-dashboard-icon svg {
        width: 20px;
        height: 20px;
        display: block;
    }

    html.fieldtrack-admin .fi-sidebar-nav .ft-main-dashboard-label {
        min-width: 0;
        color: inherit;
        font-family: Poppins, "Segoe UI", sans-serif;
        font-size: 14px;
        font-weight: 500;
        text-transform: none;
        white-space: normal;
        overflow-wrap: break-word;
    }

    html.fieldtrack-admin .fi-sidebar-nav .ft-main-dashboard-chevron {
        display: inline-flex;
        margin-left: auto;
        color: #B8D4EF;
        flex: 0 0 auto;
    }

    html.fieldtrack-admin .fi-sidebar-nav .ft-main-dashboard-chevron svg {
        width: 0.85rem;
        height: 0.85rem;
    }

    html.fieldtrack-admin .fi-sidebar-nav .ft-main-dashboard-link.is-active .ft-main-dashboard-chevron,
    html.fieldtrack-admin .fi-sidebar-nav .ft-main-dashboard-link[aria-current="page"] .ft-main-dashboard-chevron {
        color: rgba(255, 255, 255, 0.85);
    }

    html.fieldtrack-admin .fi-sidebar:not(.fi-sidebar-open) .ft-main-dashboard-link {
        justify-content: center;
        gap: 0;
        padding-inline: 0.4rem;
        box-shadow: none;
    }

    html.fieldtrack-admin .fi-sidebar:not(.fi-sidebar-open) .fi-sidebar-item.fi-active .fi-sidebar-item-btn::before,
    html.fieldtrack-admin .fi-sidebar:not(.fi-sidebar-open) .ft-main-dashboard-link.is-active::before,
    html.fieldtrack-admin .fi-sidebar:not(.fi-sidebar-open) .fi-sidebar-group.fi-active > .fi-sidebar-group-btn::before {
        display: none;
    }

    html.fieldtrack-admin .fi-sidebar:not(.fi-sidebar-open) .fi-sidebar-header {
        justify-content: center;
        padding: 0.7rem 0.35rem 0.45rem;
    }

    html.fieldtrack-admin .fi-sidebar:not(.fi-sidebar-open) .fi-sidebar-header-logo-ctn,
    html.fieldtrack-admin .fi-sidebar:not(.fi-sidebar-open) .fi-sidebar-header-logo-ctn a {
        display: flex !important;
        width: 100%;
        height: auto;
        background: none !important;
    }

    html.fieldtrack-admin .fi-sidebar:not(.fi-sidebar-open) .sn-sidebar-brand-logo,
    html.fieldtrack-admin .fi-sidebar:not(.fi-sidebar-open) .sn-sidebar-brand-copy {
        display: none;
    }

    html.fieldtrack-admin .fi-sidebar:not(.fi-sidebar-open) .sn-sidebar-brand {
        padding-inline: 0.15rem;
    }

    html.fieldtrack-admin .fi-sidebar:not(.fi-sidebar-open) .sn-sidebar-brand-mark {
        display: block;
        width: 28px;
        height: 28px;
    }

    html.fieldtrack-admin .fi-sidebar:not(.fi-sidebar-open) .ft-main-dashboard-label,
    html.fieldtrack-admin .fi-sidebar:not(.fi-sidebar-open) .ft-main-dashboard-chevron,
    html.fieldtrack-admin .fi-sidebar:not(.fi-sidebar-open) .fi-sidebar-item-btn::after,
    html.fieldtrack-admin .fi-sidebar:not(.fi-sidebar-open) .fi-sidebar-item > a::after,
    html.fieldtrack-admin .fi-sidebar:not(.fi-sidebar-open) .ft-sidebar-collapse-label,
    html.fieldtrack-admin .fi-sidebar:not(.fi-sidebar-open) .ft-sidebar-profile-identity {
        display: none;
    }

    html.fieldtrack-admin .fi-sidebar:not(.fi-sidebar-open) .fi-sidebar-item-btn,
    html.fieldtrack-admin .fi-sidebar:not(.fi-sidebar-open) .fi-sidebar-group-dropdown-trigger-btn {
        justify-content: center;
        padding-inline: 0.4rem !important;
    }

    html.fieldtrack-admin .ft-sidebar-collapse-btn {
        position: absolute;
        top: 0.7rem;
        inset-inline-end: 0.7rem;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 2rem;
        height: 2rem;
        min-height: 2rem;
        margin: 0;
        padding: 0;
        border: 0;
        border-radius: 8px;
        background: #203C60;
        color: #B8D4EF;
        border: 0;
        font: inherit;
        cursor: pointer;
        box-shadow: none;
    }

    html.fieldtrack-admin .ft-sidebar-collapse-btn:hover {
        background: #294B73;
        color: #FFFFFF;
    }

    html.fieldtrack-admin .ft-sidebar-collapse-label {
        display: none;
    }

    html.fieldtrack-admin .fi-sidebar:not(.fi-sidebar-open) .ft-sidebar-collapse-btn {
        position: static;
        margin: 0.15rem auto 0;
    }

    html.fieldtrack-admin .ft-sidebar-collapse-icon {
        width: 1rem;
        height: 1rem;
        display: block;
    }

    html.fieldtrack-admin .fi-sidebar.fi-sidebar-open .ft-sidebar-collapse-icon-open,
    html.fieldtrack-admin .fi-sidebar:not(.fi-sidebar-open) .ft-sidebar-collapse-icon-close {
        display: none;
    }

    html.fieldtrack-admin .ft-sidebar-profile {
        position: relative;
        z-index: 2;
        flex: 0 0 auto;
        padding: 0.65rem 0.7rem 0.75rem;
        border-top: 1px solid #2A4567;
        background: transparent;
    }

    html.fieldtrack-admin .ft-sidebar-profile-menu {
        position: relative;
    }

    html.fieldtrack-admin .ft-sidebar-profile-trigger {
        display: flex;
        align-items: center;
        gap: 0.6rem;
        width: 100%;
        min-width: 0;
        min-height: 52px;
        padding: 0.5rem 0.7rem;
        border-radius: 8px;
        border: 0;
        background: #203C60;
        color: #E4EDF8;
        transition: background 180ms ease, border-color 180ms ease;
        cursor: pointer;
        list-style: none;
        box-shadow: none;
    }

    html.fieldtrack-admin .ft-sidebar-profile-trigger::-webkit-details-marker {
        display: none;
    }

    html.fieldtrack-admin .ft-sidebar-profile-trigger:hover {
        background: #294B73;
    }

    html.fieldtrack-admin .ft-sidebar-profile-avatar {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 2.15rem;
        height: 2.15rem;
        flex: 0 0 auto;
        overflow: hidden;
        border-radius: 999px;
        background: #1266CE;
        color: #FFFFFF;
        font-size: 0.72rem;
        font-weight: 600;
    }

    html.fieldtrack-admin .ft-sidebar-profile-avatar img {
        width: 100%;
        height: 100%;
        object-fit: cover;
        display: block;
    }

    html.fieldtrack-admin .ft-sidebar-profile-identity {
        display: flex;
        flex-direction: column;
        min-width: 0;
    }

    html.fieldtrack-admin .ft-sidebar-profile-name,
    html.fieldtrack-admin .ft-sidebar-profile-role {
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    html.fieldtrack-admin .ft-sidebar-profile-name {
        font-size: 0.8rem;
        font-weight: 600;
        line-height: 1.2;
    }

    html.fieldtrack-admin .ft-sidebar-profile-role {
        color: #B8D4EF;
        font-size: 0.68rem;
        line-height: 1.2;
    }

    html.fieldtrack-admin .ft-sidebar-profile-panel {
        position: absolute;
        inset-inline: 0;
        bottom: calc(100% + 0.35rem);
        z-index: 50;
        display: flex;
        flex-direction: column;
        padding: 0.35rem;
        border-radius: 10px;
        background: #fff;
        border: 1px solid rgba(16, 39, 75, 0.12);
        box-shadow: none;
    }

    html.fieldtrack-admin .ft-sidebar-profile-item {
        display: block;
        width: 100%;
        padding: 0.45rem 0.55rem;
        border: 0;
        border-radius: 0.4rem;
        background: transparent;
        color: #163D70;
        font: inherit;
        font-size: 0.8rem;
        text-align: start;
        text-decoration: none;
        cursor: pointer;
    }

    html.fieldtrack-admin .ft-sidebar-profile-item:hover {
        background: #F3F7FA;
    }

    html.fieldtrack-admin .ft-sidebar-profile-logout {
        color: #b42318;
    }

    html.fieldtrack-admin .fi-sidebar:not(.fi-sidebar-open) .ft-sidebar-profile-trigger {
        justify-content: center;
        padding-inline: 0.2rem;
    }

    html.fieldtrack-admin .fi-sidebar:not(.fi-sidebar-open) .ft-sidebar-profile-panel {
        inset-inline-start: calc(100% + 0.4rem);
        inset-inline-end: auto;
        bottom: 0;
        width: 12.5rem;
    }

    html.fieldtrack-admin.dark .fi-sidebar-nav .ft-main-dashboard-link,
    html.fieldtrack-admin.dark .fi-sidebar-nav .ft-main-dashboard-link:hover,
    html.fieldtrack-admin.dark .fi-sidebar-nav .ft-main-dashboard-link.is-active {
        color: #fff !important;
    }

    /* -------------------------------------------------------------------------
     * Top header
     * ------------------------------------------------------------------------- */
    html.fieldtrack-admin .fi-topbar,
    html.fieldtrack-admin .fi-topbar nav,
    html.fieldtrack-admin header.fi-topbar {
        background: var(--ft-header) !important;
        border-bottom: 1px solid var(--ft-border) !important;
        box-shadow: 0 1px 0 rgba(15, 23, 42, 0.03);
        min-height: var(--ft-header-height);
        height: var(--ft-header-height);
        padding-block: 0;
        padding-inline: 0.85rem;
        gap: 0.65rem;
        align-items: center;
    }

    html.fieldtrack-admin .fi-topbar-start {
        display: flex;
        align-items: center;
        gap: 0.75rem;
        flex: 0 1 auto;
        min-width: 0;
    }

    html.fieldtrack-admin .fi-topbar-open-sidebar-btn,
    html.fieldtrack-admin .fi-topbar-close-sidebar-btn,
    html.fieldtrack-admin .fi-topbar-open-collapse-sidebar-btn,
    html.fieldtrack-admin .fi-topbar-close-collapse-sidebar-btn,
    html.fieldtrack-admin .fi-topbar button.fi-icon-btn,
    html.fieldtrack-admin .fi-topbar .fi-icon-btn {
        border-radius: 0.65rem;
        color: #334155;
        background: #f8fafc;
        border: 1px solid var(--ft-border);
        width: 2.25rem;
        height: 2.25rem;
    }

    html.fieldtrack-admin .fi-topbar .fi-logo,
    html.fieldtrack-admin .fi-topbar .fi-logo-text {
        display: none;
    }

    .ft-topbar-user {
        display: flex;
        align-items: center;
        gap: 0.65rem;
        margin-left: auto;
        padding: 0.15rem 0.15rem 0.15rem 0.15rem;
        position: relative;
    }

    .ft-change-center {
        display: inline-flex;
        flex-direction: column;
        align-items: flex-end;
        justify-content: center;
        max-width: 14rem;
        padding: 0.28rem 0.7rem;
        border: 1px solid var(--ft-border);
        border-radius: 999px;
        background: #fff;
        line-height: 1.15;
        text-decoration: none;
    }

    .ft-change-center-name {
        max-width: 12rem;
        overflow: hidden;
        color: var(--ft-text);
        font-size: 0.72rem;
        font-weight: 700;
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    .ft-change-center-actions {
        display: inline-flex;
        align-items: center;
        gap: 0.35rem;
    }

    .ft-change-center-action {
        color: #0D6EFD;
        font-size: 0.68rem;
        font-weight: 700;
        background: transparent;
        border: 0;
        padding: 0;
        cursor: pointer;
        text-decoration: none;
    }

    .ft-clear-center {
        display: inline-flex;
        margin: 0;
        padding-left: 0.4rem;
        border-left: 1px solid var(--ft-border);
    }

    .ft-topbar-bell {
        position: relative;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 2.25rem;
        height: 2.25rem;
        border-radius: 999px;
        border: 1px solid var(--ft-border);
        background: #fff;
        color: #475569;
        cursor: pointer;
        text-decoration: none;
    }

    .ft-topbar-bell-count {
        position: absolute;
        top: -0.25rem;
        right: -0.25rem;
        min-width: 1rem;
        height: 1rem;
        padding: 0 0.2rem;
        border-radius: 999px;
        background: #b45309;
        color: white;
        font-size: 0.65rem;
        line-height: 1rem;
        text-align: center;
    }

    .ft-topbar-bell svg {
        width: 1.05rem;
        height: 1.05rem;
    }

    .ft-topbar-avatar {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 2.15rem;
        height: 2.15rem;
        border-radius: 999px;
        background: linear-gradient(135deg, #0B2D6B, #0D6EFD);
        color: #fff;
        font-size: 0.72rem;
        font-weight: 800;
        letter-spacing: 0.02em;
        flex: 0 0 auto;
    }

    .ft-topbar-identity {
        display: flex;
        flex-direction: column;
        min-width: 0;
        line-height: 1.15;
        padding-right: 0.15rem;
    }

    .ft-topbar-name {
        font-size: 0.82rem;
        font-weight: 700;
        color: var(--ft-text);
        white-space: nowrap;
        max-width: 10rem;
        overflow: hidden;
        text-overflow: ellipsis;
    }

    .ft-topbar-role {
        font-size: 0.7rem;
        color: var(--ft-muted);
        white-space: nowrap;
    }

    .ft-topbar-profile {
        position: relative;
    }

    .ft-topbar-profile-trigger {
        display: flex;
        align-items: center;
        gap: 0.65rem;
        list-style: none;
        cursor: pointer;
        border-radius: 999px;
        padding: 0.1rem 0.25rem 0.1rem 0.1rem;
    }

    .ft-topbar-profile-trigger::-webkit-details-marker {
        display: none;
    }

    .ft-topbar-profile-trigger::marker {
        content: '';
        display: none;
    }

    .ft-topbar-profile[open] .ft-topbar-profile-trigger {
        background: #f8fafc;
    }

    .ft-topbar-menu {
        position: absolute;
        right: 0;
        top: calc(100% + 0.45rem);
        z-index: 80;
        min-width: 12.5rem;
        padding: 0.4rem;
        border-radius: 0.9rem;
        background: #fff;
        border: 1px solid var(--ft-border);
        box-shadow: 0 12px 28px rgba(15, 23, 42, 0.12);
        display: flex;
        flex-direction: column;
        gap: 0.15rem;
    }

    .ft-topbar-menu-item {
        display: block;
        width: 100%;
        text-align: left;
        border: 0;
        background: transparent;
        color: var(--ft-text);
        font-size: 0.84rem;
        font-weight: 600;
        line-height: 1.2;
        padding: 0.62rem 0.75rem;
        border-radius: 0.65rem;
        text-decoration: none;
        cursor: pointer;
    }

    .ft-topbar-menu-item:hover {
        background: #f4f6fb;
        color: var(--ft-text);
    }

    .ft-topbar-menu-logout {
        color: #b42318;
    }

    .ft-topbar-menu-logout:hover {
        background: #fef2f2;
        color: #b42318;
    }

    html.fieldtrack-admin .fi-global-search-ctn,
    html.fieldtrack-admin .fi-global-search,
    html.fieldtrack-admin .fi-topbar .fi-global-search-ctn,
    html.fieldtrack-admin .fi-topbar .fi-global-search,
    html.fieldtrack-admin .ft-topbar-search {
        display: none !important;
    }

    html.fieldtrack-admin .fi-topbar-end {
        display: flex;
        align-items: center;
        gap: 0.75rem;
        flex: 1 1 auto;
        min-width: 0;
        justify-content: flex-end;
    }

    html.fieldtrack-admin .fi-user-menu {
        display: none !important;
    }

    html.fieldtrack-admin .fi-topbar .fi-user-menu .fi-avatar {
        display: none;
    }

    html.fieldtrack-admin .fi-theme-switcher,
    html.fieldtrack-admin .fi-user-menu .fi-dropdown-list-item:has(svg[class*="moon"]),
    html.fieldtrack-admin .fi-user-menu .fi-dropdown-list-item:has(svg[class*="sun"]) {
        display: none !important;
    }

    @media (max-width: 767px) {
        .ft-topbar-identity {
            display: none;
        }
    }

    /*
     * Desktop: sidebar is flush with the viewport and the compact account
     * header sits only over the content column. Mobile keeps the header in
     * flow so the menu button, close button, and account controls stay usable.
     */
    @media (max-width: 1023px) {
        html.fieldtrack-admin .fi-body-has-topbar .fi-sidebar {
            top: var(--ft-header-height) !important;
            height: calc(100dvh - var(--ft-header-height)) !important;
            max-height: calc(100dvh - var(--ft-header-height)) !important;
        }

        html.fieldtrack-admin .fi-topbar-ctn {
            position: sticky;
            top: 0;
            z-index: 40;
            overflow: visible;
        }
    }

    @media (min-width: 1024px) {
        html.fieldtrack-admin .fi-body-has-navigation .fi-main-sidebar {
            position: fixed !important;
            inset-block: 0;
            inset-inline-start: 0;
            z-index: 40;
        }

        html.fieldtrack-admin .fi-body-has-navigation .fi-layout {
            padding-inline-start: var(--sidebar-width);
            box-sizing: border-box;
            min-width: 0;
            max-width: 100%;
        }

        html.fieldtrack-admin .fi-body-has-navigation .fi-layout:has(.fi-main-sidebar:not(.fi-sidebar-open)) {
            padding-inline-start: var(--collapsed-sidebar-width);
        }

        html.fieldtrack-admin .fi-body-has-topbar.fi-body-has-navigation .fi-topbar-ctn {
            position: fixed;
            top: 0;
            inset-inline-start: var(--sidebar-width);
            inset-inline-end: 0;
            z-index: 30;
            width: auto;
            overflow: visible;
        }

        html.fieldtrack-admin .fi-body-has-topbar.fi-body-has-navigation:has(.fi-main-sidebar:not(.fi-sidebar-open)) .fi-topbar-ctn {
            inset-inline-start: var(--collapsed-sidebar-width);
        }

        html.fieldtrack-admin .fi-body-has-topbar.fi-body-has-navigation .fi-main-sidebar:not(.fi-sidebar-open) {
            width: var(--collapsed-sidebar-width) !important;
            max-width: var(--collapsed-sidebar-width);
        }

        html.fieldtrack-admin .fi-body-has-topbar.fi-body-has-navigation .fi-main-ctn {
            padding-top: var(--ft-header-height);
            box-sizing: border-box;
            min-width: 0;
        }
    }

    @media (max-width: 1023px) {
        html.fieldtrack-admin .fi-sidebar.fi-sidebar-open {
            width: min(290px, calc(100vw - 2.5rem)) !important;
        }
    }

    @media (min-width: 1024px) and (max-height: 820px) {
        html.fieldtrack-admin .fi-sidebar-header {
            padding-top: 0.55rem;
            padding-bottom: 0.3rem;
        }

        html.fieldtrack-admin .fi-sidebar-nav {
            padding-top: 0.3rem;
        }
    }

    html.fieldtrack-admin,
    html.fieldtrack-admin body,
    html.fieldtrack-admin .fi-layout,
    html.fieldtrack-admin .fi-main-ctn {
        overflow-x: clip;
        max-width: 100%;
    }

    /* -------------------------------------------------------------------------
     * Main content — full width, light canvas
     * ------------------------------------------------------------------------- */
    html.fieldtrack-admin .fi-main,
    html.fieldtrack-admin .fi-main.fi-width-full,
    html.fieldtrack-admin .fi-main.fi-width-7xl,
    html.fieldtrack-admin .fi-main-ctn > .fi-main {
        width: 100% !important;
        max-width: none !important;
        margin-left: 0;
        margin-right: 0;
        background: var(--ft-bg);
        padding-top: 0;
        padding-bottom: 1rem;
        padding-left: 1rem;
        padding-right: 1rem;
        box-sizing: border-box;
    }

    @media (min-width: 768px) {
        html.fieldtrack-admin .fi-main,
        html.fieldtrack-admin .fi-main.fi-width-full,
        html.fieldtrack-admin .fi-main.fi-width-7xl {
            padding-left: 1.35rem;
            padding-right: 1.35rem;
        }
    }

    @media (min-width: 1280px) {
        html.fieldtrack-admin .fi-main,
        html.fieldtrack-admin .fi-main.fi-width-full,
        html.fieldtrack-admin .fi-main.fi-width-7xl {
            padding-left: 1.6rem;
            padding-right: 1.6rem;
        }
    }

    html.fieldtrack-admin .fi-page,
    html.fieldtrack-admin .fi-page-content,
    html.fieldtrack-admin .fi-page-main {
        margin-top: 0;
        padding-top: 0;
    }

    html.fieldtrack-admin .fi-page-header-main-ctn {
        padding-top: 0.75rem !important;
        padding-bottom: 0.75rem !important;
        row-gap: 0.75rem !important;
        column-gap: 0.75rem !important;
    }

    html.fieldtrack-admin .fi-page-main {
        gap: 0.75rem !important;
        min-width: 0;
    }

    html.fieldtrack-admin .fi-page.fi-page-has-sub-navigation .fi-page-main {
        gap: 0.75rem !important;
    }

    html.fieldtrack-admin .fi-header {
        display: flex;
        flex-wrap: wrap;
        align-items: flex-start;
        gap: 0.5rem 1rem;
        margin: 0;
        padding: 0;
    }

    html.fieldtrack-admin .fi-header.fi-header-has-breadcrumbs .fi-header-actions-ctn {
        margin-top: 0 !important;
    }

    html.fieldtrack-admin .fi-breadcrumbs,
    html.fieldtrack-admin nav.fi-breadcrumbs,
    html.fieldtrack-admin .fi-header .fi-breadcrumbs {
        width: 100%;
        font-size: 0.75rem;
        color: var(--ft-muted);
        margin: 0 !important;
        order: -1;
    }

    html.fieldtrack-admin .fi-breadcrumbs a,
    html.fieldtrack-admin .fi-breadcrumbs-item,
    html.fieldtrack-admin .fi-breadcrumbs li {
        color: var(--ft-muted);
        font-weight: 550;
    }

    html.fieldtrack-admin .fi-header-heading,
    html.fieldtrack-admin .fi-header h1 {
        font-size: 1.7rem;
        font-weight: 800;
        line-height: 1.2;
        letter-spacing: -0.03em;
        color: var(--ft-text);
        margin: 0;
    }

    html.fieldtrack-admin .fi-header-subheading,
    html.fieldtrack-admin .fi-header p.fi-header-subheading {
        font-size: 0.875rem;
        color: var(--ft-muted);
        font-weight: 450;
        margin-top: 0.2rem;
        max-width: 46rem;
    }

    html.fieldtrack-admin .fi-header-actions-ctn,
    html.fieldtrack-admin .fi-ac-header-actions,
    html.fieldtrack-admin .fi-header-actions {
        margin-left: auto;
        display: flex;
        align-items: center;
        gap: 0.5rem;
    }

    /* -------------------------------------------------------------------------
     * Cards / sections / widgets
     * ------------------------------------------------------------------------- */
    html.fieldtrack-admin .fi-section,
    html.fieldtrack-admin .fi-sc-section,
    html.fieldtrack-admin .fi-wi-widget .fi-section,
    html.fieldtrack-admin .fi-wi-widget .fi-sc-section,
    html.fieldtrack-admin .fi-ta-ctn,
    html.fieldtrack-admin .fi-wi-stats-overview-stat,
    html.fieldtrack-admin .fi-wi-stats-overview .fi-section {
        background: var(--ft-card) !important;
        border: 1px solid var(--ft-border) !important;
        border-radius: var(--ft-radius) !important;
        box-shadow: var(--ft-shadow) !important;
    }

    html.fieldtrack-admin .fi-section-content,
    html.fieldtrack-admin .fi-sc-section-content,
    html.fieldtrack-admin .fi-section-header,
    html.fieldtrack-admin .fi-sc-section-header {
        padding-left: 1rem;
        padding-right: 1rem;
    }

    html.fieldtrack-admin .fi-section-content,
    html.fieldtrack-admin .fi-sc-section-content {
        padding-top: 0.9rem;
        padding-bottom: 0.9rem;
    }

    html.fieldtrack-admin .fi-wi-stats-overview {
        gap: 0.75rem;
    }

    html.fieldtrack-admin .fi-wi-stats-overview-stat {
        padding: 0.85rem 0.95rem;
    }

    html.fieldtrack-admin .fi-wi-stats-overview-stat-value,
    html.fieldtrack-admin .fi-stats-overview-stat-value {
        font-weight: 800;
        letter-spacing: -0.02em;
        color: var(--ft-text);
    }

    html.fieldtrack-admin .fi-wi-stats-overview-stat-label,
    html.fieldtrack-admin .fi-stats-overview-stat-label {
        color: var(--ft-muted);
        font-size: 0.78rem;
        font-weight: 650;
        text-transform: none;
    }

    /* -------------------------------------------------------------------------
     * Dashboard — compact premium layout (scoped to the dashboard page)
     * ------------------------------------------------------------------------- */
    html.fieldtrack-admin body.ft-dashboard-page .fi-main,
    html.fieldtrack-admin body.ft-dashboard-page .fi-page {
        padding-top: 0 !important;
        padding-block-start: 0 !important;
        margin-top: 0 !important;
    }

    html.fieldtrack-admin body.ft-dashboard-page .fi-page-header-main-ctn {
        padding-top: 14px !important;
        padding-bottom: 0 !important;
        padding-block: 14px 0 !important;
        padding-block-start: 14px !important;
        padding-block-end: 0 !important;
        row-gap: 0.65rem !important;
        margin-top: 0 !important;
        margin-bottom: 0 !important;
    }

    html.fieldtrack-admin body.ft-dashboard-page .fi-header-heading,
    html.fieldtrack-admin body.ft-dashboard-page .fi-header h1 {
        font-size: 1.2rem;
        font-weight: 750;
        letter-spacing: -0.025em;
        margin-bottom: 0 !important;
    }

    html.fieldtrack-admin body.ft-dashboard-page .fi-header-subheading:empty,
    html.fieldtrack-admin body.ft-dashboard-page .fi-header-widgets:empty,
    html.fieldtrack-admin body.ft-dashboard-page .fi-header-widgets:not(:has(.fi-wi-widget)) {
        display: none !important;
        margin: 0 !important;
        padding: 0 !important;
        min-height: 0 !important;
        height: 0 !important;
        overflow: hidden;
    }

    html.fieldtrack-admin body.ft-dashboard-page .fi-page-main,
    html.fieldtrack-admin body.ft-dashboard-page .fi-header-widgets,
    html.fieldtrack-admin body.ft-dashboard-page .fi-page-content {
        gap: 0.65rem !important;
        row-gap: 0.65rem !important;
        margin-top: 0 !important;
        padding-top: 0 !important;
        width: 100%;
        max-width: 100%;
    }

    html.fieldtrack-admin body.ft-dashboard-page .fi-header,
    html.fieldtrack-admin body.ft-dashboard-page .fi-page-content .fi-sc,
    html.fieldtrack-admin body.ft-dashboard-page .fi-page-content .fi-grid,
    html.fieldtrack-admin body.ft-dashboard-page .fi-wi-widget,
    html.fieldtrack-admin body.ft-dashboard-page .fi-wi-table {
        width: 100%;
        max-width: 100%;
    }

    html.fieldtrack-admin body.ft-dashboard-page .fi-page-content .fi-grid {
        --cols-default: repeat(1, minmax(0, 1fr)) !important;
        --cols-lg: repeat(1, minmax(0, 1fr)) !important;
        grid-template-columns: minmax(0, 1fr) !important;
    }

    html.fieldtrack-admin body.ft-dashboard-page .fi-wi-widget:has(.ft-dash-stats),
    html.fieldtrack-admin body.ft-dashboard-page .ft-dash-stats {
        grid-column: 1 / -1;
        width: 100%;
        max-width: 100%;
        min-width: 0;
        box-sizing: border-box;
    }

    html.fieldtrack-admin body.ft-dashboard-page .fi-ta .fi-ta-header-heading {
        font-size: 0.88rem;
        padding: 0.55rem 0.85rem 0.15rem;
    }

    html.fieldtrack-admin body.ft-dashboard-page .fi-ta .fi-ta-header-toolbar {
        padding: 0.4rem 0.85rem 0.5rem;
    }

    html.fieldtrack-admin body.ft-dashboard-page .fi-ta .fi-ta-header-cell,
    html.fieldtrack-admin body.ft-dashboard-page .fi-ta thead th {
        height: 2.1rem;
        padding: 0.32rem 0.7rem;
        font-size: 0.68rem;
        letter-spacing: 0.03em;
        text-transform: uppercase;
        color: #64748b;
        background: #f6f7fb !important;
    }

    html.fieldtrack-admin body.ft-dashboard-page .fi-ta .fi-ta-cell,
    html.fieldtrack-admin body.ft-dashboard-page .fi-ta tbody td {
        min-height: 2.15rem;
        padding: 0.32rem 0.7rem;
        font-size: 0.8rem;
    }

    html.fieldtrack-admin body.ft-dashboard-page .fi-pagination {
        padding: 0.4rem 0.85rem;
    }

    .ft-dash-stats {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: 0.7rem;
        width: 100%;
        max-width: 100%;
        align-items: stretch;
        box-sizing: border-box;
    }

    html.fieldtrack-admin .ft-dash-card {
        display: flex;
        align-items: flex-start;
        gap: 0.7rem;
        min-height: 6.15rem;
        height: 100%;
        width: 100%;
        min-width: 0;
        padding: 0.8rem 0.85rem;
        border-radius: 14px;
        border: 1px solid #e8ecf4;
        box-shadow: 0 1px 2px rgba(15, 23, 42, 0.04);
        text-decoration: none;
        color: inherit;
        box-sizing: border-box;
        transition: transform 0.16s ease, box-shadow 0.16s ease, border-color 0.16s ease;
    }

    html.fieldtrack-admin .ft-dash-card.is-link {
        cursor: pointer;
    }

    html.fieldtrack-admin .ft-dash-card.is-link:hover {
        transform: translateY(-2px);
        box-shadow: 0 8px 18px rgba(15, 23, 42, 0.08);
        border-color: rgba(91, 58, 168, 0.18);
    }

    .ft-dash-card-icon {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 2.15rem;
        height: 2.15rem;
        border-radius: 0.7rem;
        flex: 0 0 auto;
        background: rgba(255, 255, 255, 0.72);
    }

    .ft-dash-card-icon svg {
        width: 1.1rem;
        height: 1.1rem;
    }

    .ft-dash-card-copy {
        display: flex;
        flex-direction: column;
        min-width: 0;
        flex: 1 1 auto;
        gap: 0.12rem;
    }

    .ft-dash-card-title {
        font-size: 0.72rem;
        font-weight: 700;
        color: #475569;
        line-height: 1.25;
    }

    .ft-dash-card-value {
        font-size: 1.28rem;
        font-weight: 800;
        letter-spacing: -0.03em;
        color: #0f172a;
        line-height: 1.15;
    }

    .ft-dash-card-hint {
        font-size: 0.68rem;
        font-weight: 550;
        color: #64748b;
        line-height: 1.25;
    }

    html.fieldtrack-admin .ft-dash-card--lavender { background: #E0F2FE; border-color: #CCFBF1; }
    html.fieldtrack-admin .ft-dash-card--lavender .ft-dash-card-icon { color: #0B2D6B; }
    html.fieldtrack-admin .ft-dash-card--sky { background: #e8f3fe; border-color: #d7e9fd; }
    html.fieldtrack-admin .ft-dash-card--sky .ft-dash-card-icon { color: #2563eb; }
    html.fieldtrack-admin .ft-dash-card--mint { background: #e9f8f1; border-color: #d5f0e3; }
    html.fieldtrack-admin .ft-dash-card--mint .ft-dash-card-icon { color: #059669; }
    html.fieldtrack-admin .ft-dash-card--peach { background: #fff1e8; border-color: #fde4d4; }
    html.fieldtrack-admin .ft-dash-card--peach .ft-dash-card-icon { color: #ea580c; }
    html.fieldtrack-admin .ft-dash-card--amber { background: #fef6e4; border-color: #fdecc8; }
    html.fieldtrack-admin .ft-dash-card--amber .ft-dash-card-icon { color: #d97706; }
    html.fieldtrack-admin .ft-dash-card--lilac { background: #f3eaff; border-color: #e7d7fe; }
    html.fieldtrack-admin .ft-dash-card--lilac .ft-dash-card-icon { color: #7c3aed; }
    html.fieldtrack-admin .ft-dash-card--blue { background: #eaf2ff; border-color: #d9e6ff; }
    html.fieldtrack-admin .ft-dash-card--blue .ft-dash-card-icon { color: #3b82f6; }
    html.fieldtrack-admin .ft-dash-card--sage { background: #eef6ee; border-color: #dceadc; }
    html.fieldtrack-admin .ft-dash-card--sage .ft-dash-card-icon { color: #16a34a; }

    html.fieldtrack-admin .ft-dash-card-value {
        color: #0f172a;
    }

    .ft-dash-confirmed {
        display: flex;
        align-items: center;
        gap: 0.55rem;
        min-width: 6.75rem;
    }

    .ft-dash-confirmed-n {
        font-weight: 800;
        font-variant-numeric: tabular-nums;
        min-width: 1.35rem;
        color: #0f172a;
    }

    .ft-dash-confirmed-bar {
        display: block;
        flex: 1 1 auto;
        height: 0.38rem;
        border-radius: 999px;
        background: #e8ecf4;
        overflow: hidden;
    }

    .ft-dash-confirmed-bar > span {
        display: block;
        height: 100%;
        border-radius: inherit;
        background: linear-gradient(90deg, #8b7cf6 0%, #6d8dff 100%);
    }

    @media (max-width: 1199px) {
        .ft-dash-stats {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }
    }

    @media (max-width: 639px) {
        .ft-dash-stats {
            grid-template-columns: minmax(0, 1fr);
        }
    }

    /* -------------------------------------------------------------------------
     * Tables
     * ------------------------------------------------------------------------- */
    html.fieldtrack-admin .fi-ta,
    html.fieldtrack-admin .fi-ta-ctn {
        width: 100%;
        max-width: 100%;
    }

    html.fieldtrack-admin .fi-ta-ctn {
        overflow: hidden;
    }

    html.fieldtrack-admin .fi-ta .fi-ta-header {
        background: transparent;
        padding: 0;
        border: 0;
    }

    html.fieldtrack-admin .fi-ta .fi-ta-header-heading {
        font-size: 0.95rem;
        font-weight: 700;
        color: var(--ft-text);
        padding: 0.75rem 0.9rem 0;
    }

    html.fieldtrack-admin .fi-ta .fi-ta-header-toolbar,
    html.fieldtrack-admin .fi-ta-header-toolbar {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: flex-end;
        gap: 0.5rem 0.65rem;
        padding: 0.7rem 0.9rem;
        background: #fff;
        border-bottom: 1px solid var(--ft-border);
    }

    html.fieldtrack-admin .fi-ta .fi-ta-header-toolbar > div:last-child,
    html.fieldtrack-admin .fi-ta-actions,
    html.fieldtrack-admin .fi-ta-toolbar-actions {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: flex-end;
        gap: 0.5rem;
        margin-left: auto;
    }

    html.fieldtrack-admin .fi-ta .fi-ta-search-field {
        width: 16rem;
        max-width: 100%;
        flex: 0 0 auto;
    }

    html.fieldtrack-admin .fi-ta .fi-ta-search-field .fi-input-wrp,
    html.fieldtrack-admin .fi-ta .fi-ta-search-field .fi-input-wrapper,
    html.fieldtrack-admin .fi-ta .fi-ta-search-field input {
        min-height: 2.25rem;
        border-radius: 0.6rem;
    }

    html.fieldtrack-admin .fi-ta .fi-ta-content {
        width: 100%;
        overflow-x: auto;
        background: #fff;
    }

    html.fieldtrack-admin .fi-ta .fi-ta-table {
        width: 100%;
        min-width: 100%;
        table-layout: auto;
        border-collapse: separate;
        border-spacing: 0;
    }

    html.fieldtrack-admin .fi-ta .fi-ta-header-cell,
    html.fieldtrack-admin .fi-ta thead th {
        font-size: 0.72rem;
        font-weight: 700;
        letter-spacing: 0.02em;
        text-transform: none;
        color: #475569;
        background: #f7f8fc !important;
        height: 2.55rem;
        padding: 0.5rem 0.8rem;
        white-space: nowrap;
        vertical-align: middle;
        border-bottom: 1px solid var(--ft-border);
    }

    html.fieldtrack-admin .fi-ta .fi-ta-cell,
    html.fieldtrack-admin .fi-ta tbody td {
        font-size: 0.8125rem;
        line-height: 1.35;
        min-height: 2.7rem;
        padding: 0.48rem 0.8rem;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
        vertical-align: middle;
        color: #1e293b;
        border-bottom: 1px solid #eef1f6;
        background: #fff;
    }

    html.fieldtrack-admin .fi-ta .fi-ta-row:hover > .fi-ta-cell,
    html.fieldtrack-admin .fi-ta tbody tr:hover td {
        background: #fafafe;
    }

    html.fieldtrack-admin .fi-ta .fi-ta-actions-header-cell,
    html.fieldtrack-admin .fi-ta .fi-ta-cell:has(.fi-ta-actions) {
        width: 1%;
        white-space: nowrap;
        text-align: end;
    }

    html.fieldtrack-admin .fi-ta .fi-ta-cell .fi-ta-actions {
        display: inline-flex;
        align-items: center;
        justify-content: flex-end;
        gap: 0.3rem;
        width: max-content;
    }

    html.fieldtrack-admin .fi-ta .fi-ta-cell .fi-ta-actions .fi-btn,
    html.fieldtrack-admin .fi-ta .fi-ta-cell .fi-ta-actions .fi-ac-btn,
    html.fieldtrack-admin .fi-ta .fi-ta-cell .fi-ta-actions a,
    html.fieldtrack-admin .fi-ta .fi-ta-cell .fi-ta-actions button {
        white-space: nowrap;
        border-radius: 0.55rem;
        min-height: 2rem;
        padding-inline: 0.7rem;
        font-weight: 650;
    }

    @media (min-width: 768px) {
        html.fieldtrack-admin .fi-ta .fi-ta-table:not(.fi-ta-table-stacked-on-mobile) .fi-ta-actions-header-cell,
        html.fieldtrack-admin .fi-ta .fi-ta-table:not(.fi-ta-table-stacked-on-mobile) .fi-ta-cell:has(.fi-ta-actions) {
            position: sticky;
            right: 0;
            z-index: 2;
            background-color: #fff;
            box-shadow: -6px 0 8px -8px rgba(15, 23, 42, 0.16);
        }

        html.fieldtrack-admin .fi-ta .fi-ta-row:hover > .fi-ta-cell:has(.fi-ta-actions) {
            background-color: #fafafe;
        }
    }

    html.fieldtrack-admin .fi-ta .fi-pagination,
    html.fieldtrack-admin .fi-pagination {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 0.45rem 0.75rem;
        padding: 0.5rem 0.9rem;
        border-top: 1px solid var(--ft-border);
        background: #fff;
    }

    html.fieldtrack-admin .fi-pagination-overview,
    html.fieldtrack-admin .fi-ta .fi-pagination-overview {
        font-size: 0.75rem;
        color: var(--ft-muted);
    }

    html.fieldtrack-admin .fi-ta .fi-ta-table-stacked-on-mobile .fi-ta-header-cell,
    html.fieldtrack-admin .fi-ta .fi-ta-table-stacked-on-mobile .fi-ta-cell {
        width: auto;
        white-space: normal;
    }

    /* -------------------------------------------------------------------------
     * Badges
     * ------------------------------------------------------------------------- */
    html.fieldtrack-admin .fi-badge {
        border-radius: 999px !important;
        font-weight: 700 !important;
        font-size: 0.72rem !important;
        padding: 0.18rem 0.62rem !important;
        letter-spacing: 0.01em;
    }

    html.fieldtrack-admin .fi-badge.fi-color-warning,
    html.fieldtrack-admin .fi-color-warning.fi-badge {
        background: var(--ft-amber-bg) !important;
        color: var(--ft-amber-fg) !important;
    }

    html.fieldtrack-admin .fi-badge.fi-color-info,
    html.fieldtrack-admin .fi-color-info.fi-badge {
        background: var(--ft-blue-bg) !important;
        color: var(--ft-blue-fg) !important;
    }

    html.fieldtrack-admin .fi-badge.fi-color-success,
    html.fieldtrack-admin .fi-color-success.fi-badge {
        background: var(--ft-green-bg) !important;
        color: var(--ft-green-fg) !important;
    }

    html.fieldtrack-admin .fi-badge.fi-color-orange,
    html.fieldtrack-admin .fi-color-orange.fi-badge {
        background: var(--ft-orange-bg) !important;
        color: var(--ft-orange-fg) !important;
    }

    html.fieldtrack-admin .fi-badge.fi-color-danger,
    html.fieldtrack-admin .fi-color-danger.fi-badge {
        background: var(--ft-red-bg) !important;
        color: var(--ft-red-fg) !important;
    }

    /* -------------------------------------------------------------------------
     * Buttons
     * ------------------------------------------------------------------------- */
    html.fieldtrack-admin .fi-btn,
    html.fieldtrack-admin .fi-ac-btn,
    html.fieldtrack-admin button.fi-btn {
        border-radius: 0.6rem !important;
        min-height: 2.25rem;
        font-weight: 700;
        box-shadow: none;
    }

    html.fieldtrack-admin .fi-btn.fi-color-primary,
    html.fieldtrack-admin .fi-ac-btn.fi-color-primary,
    html.fieldtrack-admin .fi-btn-color-primary {
        background: linear-gradient(90deg, var(--ft-primary) 0%, var(--ft-primary-2) 100%) !important;
        color: #fff !important;
        border-color: transparent !important;
    }

    html.fieldtrack-admin .fi-btn.fi-color-success,
    html.fieldtrack-admin .fi-ac-btn.fi-color-success {
        background: #16a34a !important;
        color: #fff !important;
        border-color: transparent !important;
    }

    html.fieldtrack-admin .fi-btn.fi-color-orange,
    html.fieldtrack-admin .fi-ac-btn.fi-color-orange {
        background: #ea580c !important;
        color: #fff !important;
        border-color: transparent !important;
    }

    html.fieldtrack-admin .fi-btn.fi-color-danger,
    html.fieldtrack-admin .fi-ac-btn.fi-color-danger,
    html.fieldtrack-admin .fi-btn-color-danger {
        background: #dc2626 !important;
        color: #fff !important;
        border-color: transparent !important;
    }

    html.fieldtrack-admin .fi-btn.fi-color-warning,
    html.fieldtrack-admin .fi-ac-btn.fi-color-warning {
        background: #f59e0b !important;
        color: #111827 !important;
        border-color: transparent !important;
    }

    html.fieldtrack-admin .fi-btn.fi-color-gray,
    html.fieldtrack-admin .fi-ac-btn.fi-color-gray,
    html.fieldtrack-admin .fi-btn-color-gray {
        background: #fff !important;
        color: #334155 !important;
        border: 1px solid #dbe1ea !important;
    }

    /* -------------------------------------------------------------------------
     * Forms / modals
     * ------------------------------------------------------------------------- */
    html.fieldtrack-admin .fi-input,
    html.fieldtrack-admin .fi-input-wrp,
    html.fieldtrack-admin .fi-select-wrp,
    html.fieldtrack-admin .fi-fo-text-input,
    html.fieldtrack-admin .fi-fo-select,
    html.fieldtrack-admin textarea.fi-input,
    html.fieldtrack-admin .fi-fo-textarea textarea {
        border-radius: 0.6rem !important;
    }

    html.fieldtrack-admin .fi-modal-window,
    html.fieldtrack-admin .fi-modal-content,
    html.fieldtrack-admin .fi-modal {
        border-radius: 0.9rem;
    }

    html.fieldtrack-admin .fi-fo-field-wrp-label,
    html.fieldtrack-admin .fi-fo-field-label,
    html.fieldtrack-admin .fi-sc-component-label {
        font-weight: 650;
        color: #334155;
        font-size: 0.8rem;
    }

    /* -------------------------------------------------------------------------
     * Login / simple layout
     * ------------------------------------------------------------------------- */
    html.fieldtrack-admin .fi-simple-layout,
    html.fieldtrack-admin .fi-simple-main,
    html.fieldtrack-admin .fi-simple-page {
        background: var(--ft-bg) !important;
    }

    html.fieldtrack-admin .fi-simple-card,
    html.fieldtrack-admin .fi-simple-page-content,
    html.fieldtrack-admin .fi-simple-main .fi-sc-section,
    html.fieldtrack-admin .fi-simple-main .fi-section {
        background: #fff !important;
        border: 1px solid var(--ft-border);
        border-radius: 1rem !important;
        box-shadow: var(--ft-shadow);
    }

    html.fieldtrack-admin .fi-simple-header .fi-logo,
    html.fieldtrack-admin .fi-simple-layout .fi-logo {
        color: var(--ft-text);
        font-weight: 800;
    }

    /* -------------------------------------------------------------------------
     * Responsive
     * ------------------------------------------------------------------------- */
    html.fieldtrack-admin body,
    html.fieldtrack-admin .fi-layout {
        overflow-x: hidden;
    }

    @media (max-width: 767px) {
        html.fieldtrack-admin .fi-main,
        html.fieldtrack-admin .fi-main.fi-width-full {
            padding-left: 0.75rem;
            padding-right: 0.75rem;
        }

        html.fieldtrack-admin .fi-header-heading,
        html.fieldtrack-admin .fi-header h1 {
            font-size: 1.35rem;
        }

        html.fieldtrack-admin .fi-wi-stats-overview,
        html.fieldtrack-admin .fi-header-widgets,
        html.fieldtrack-admin .fi-page-content {
            display: flex;
            flex-direction: column;
        }

        html.fieldtrack-admin .fi-wi-stats-overview-stat {
            width: 100%;
        }
    }

    /* -------------------------------------------------------------------------
     * Admission view — documents table, review action grid, compact infolist
     * (kept from the previous admin theme so the view page still works)
     * ------------------------------------------------------------------------- */
    .fi-resource-admissions.fi-resource-view-record .fi-page-content,
    .admission-view-infolist {
        gap: 0.75rem;
        row-gap: 0.75rem;
        width: 100%;
        max-width: 100%;
    }

    .admission-view-row {
        width: 100%;
        align-items: start;
        gap: 0.75rem;
    }

    .admission-view-row > * {
        min-width: 0;
        width: 100%;
    }

    .admission-view-infolist .fi-section,
    .admission-view-infolist .fi-sc-section,
    .admission-view-card {
        height: auto;
        min-height: 0;
        align-self: start;
        width: 100%;
    }

    .admission-view-infolist .fi-section-content,
    .admission-view-infolist .fi-sc-section-content {
        padding: 0.75rem 1rem;
    }

    .admission-review-actions,
    .admission-review-actions .fi-ac,
    .admission-review-actions .fi-sc-actions {
        display: grid !important;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 0.5rem;
        width: 100%;
    }

    .admission-review-actions .fi-btn,
    .admission-review-btn {
        width: 100%;
        justify-content: center;
    }

    .admission-view-documents .fi-section-content,
    .admission-view-documents .fi-sc-section-content {
        padding: 0.5rem 0.75rem 0.75rem;
        overflow-x: auto;
    }

    .admission-docs-empty {
        margin: 0;
        padding: 0.5rem 0.25rem;
        color: rgb(100 116 139);
        font-size: 0.875rem;
    }

    .admission-docs-table-wrap {
        width: 100%;
        overflow-x: auto;
    }

    .admission-docs-table {
        width: 100%;
        border-collapse: collapse;
        table-layout: auto;
        font-size: 0.8125rem;
    }

    .admission-docs-table th,
    .admission-docs-table td {
        padding: 0.5rem 0.65rem;
        text-align: left;
        vertical-align: middle;
        border-bottom: 1px solid rgb(226 232 240);
        white-space: nowrap;
    }

    .admission-docs-table th {
        font-weight: 700;
        color: rgb(71 85 105);
        background: rgb(248 250 252);
    }

    .admission-docs-num {
        width: 2.25rem;
        text-align: center !important;
        color: rgb(100 116 139);
    }

    .admission-docs-name {
        white-space: normal;
        overflow-wrap: anywhere;
        word-break: break-word;
        max-width: 22rem;
    }

    .admission-docs-actions {
        white-space: nowrap;
        width: 1%;
    }

    .admission-docs-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        margin-right: 0.35rem;
        padding: 0.25rem 0.6rem;
        border-radius: 0.4rem;
        border: 1px solid rgb(203 213 225);
        background: #fff;
        color: rgb(30 41 59);
        font-size: 0.75rem;
        font-weight: 700;
        line-height: 1.2;
        cursor: pointer;
    }

    .admission-docs-btn-primary {
        border-color: rgb(37 99 235);
        background: rgb(37 99 235);
        color: #fff;
        margin-right: 0;
    }

    @media (max-width: 640px) {
        .admission-review-actions,
        .admission-review-actions .fi-ac,
        .admission-review-actions .fi-sc-actions {
            grid-template-columns: 1fr;
        }
    }

    .ft-cm-dash { display: flex; flex-direction: column; gap: 0.85rem; }
    .ft-cm-head, .ft-cm-filters, .ft-cm-panel-head { display: flex; align-items: flex-start; justify-content: space-between; gap: 0.75rem; }
    .ft-cm-kicker { margin: 0; font-size: 0.68rem; font-weight: 700; letter-spacing: 0.04em; text-transform: uppercase; color: #6d28d9; }
    .ft-cm-name { margin: 0.1rem 0 0; font-size: 1.15rem; font-weight: 800; color: #0f172a; }
    .ft-cm-meta, .ft-cm-date { margin: 0.15rem 0 0; font-size: 0.78rem; color: #64748b; }
    .ft-cm-filters { flex-wrap: wrap; align-items: flex-end; }
    .ft-cm-chip, .ft-cm-shortcut-link {
        border: 1px solid #CCFBF1;
        background: #fff;
        color: #5b21b6;
        border-radius: 999px;
        padding: 0.32rem 0.7rem;
        font-size: 0.75rem;
        font-weight: 700;
        cursor: pointer;
        text-decoration: none;
    }
    .ft-cm-chip.is-active, .ft-cm-shortcut-link { background: #5b21b6; color: #fff; border-color: #5b21b6; }
    .ft-cm-center { display: flex; flex-direction: column; gap: 0.15rem; font-size: 0.68rem; font-weight: 700; color: #64748b; }
    .ft-cm-center select, .ft-cm-center input { border: 1px solid #e2e8f0; border-radius: 0.5rem; padding: 0.3rem 0.45rem; font-size: 0.78rem; color: #0f172a; background: #fff; }
    .ft-cm-kpis { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 0.7rem; }
    .ft-cm-dash .ft-dash-card { min-height: 4.55rem; padding: 0.65rem 0.7rem; }
    .ft-cm-dash .ft-dash-card-value { font-size: 1.12rem; }
    .ft-cm-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 0.75rem; }
    .ft-cm-panel { border: 1px solid #e8ecf4; border-radius: 14px; background: #fff; padding: 0.75rem 0.85rem; min-width: 0; }
    .ft-cm-panel h3 { margin: 0; font-size: 0.86rem; font-weight: 800; color: #0f172a; }
    .ft-cm-panel-head span, .ft-cm-panel-head a { font-size: 0.72rem; font-weight: 700; color: #6d28d9; text-decoration: none; }
    .ft-cm-chart { display: flex; flex-direction: column; gap: 0.45rem; margin-top: 0.65rem; }
    .ft-cm-bar { display: grid; grid-template-columns: 4.2rem 1fr 2.6rem; grid-template-rows: auto auto; column-gap: 0.4rem; row-gap: 0.18rem; align-items: center; }
    .ft-cm-bar-label, .ft-cm-bar-n { font-size: 0.68rem; font-weight: 700; color: #475569; }
    .ft-cm-bar-n { grid-column: 3; grid-row: 1 / span 2; text-align: right; }
    .ft-cm-track { grid-column: 2; height: 0.38rem; border-radius: 999px; background: #f1f5f9; overflow: hidden; }
    .ft-cm-fill { display: block; height: 100%; border-radius: inherit; }
    .ft-cm-fill.is-target { background: #c4b5fd; }
    .ft-cm-fill.is-achieved { background: #6d28d9; }
    .ft-cm-legend { display: flex; align-items: center; gap: 0.35rem; margin: 0.55rem 0 0; font-size: 0.68rem; color: #64748b; }
    .ft-cm-legend span { width: 0.7rem; height: 0.35rem; border-radius: 999px; display: inline-block; }
    .ft-cm-legend .is-target { background: #c4b5fd; }
    .ft-cm-legend .is-achieved { background: #6d28d9; }
    .ft-cm-table { width: 100%; border-collapse: collapse; font-size: 0.75rem; }
    .ft-cm-table th, .ft-cm-table td { text-align: left; padding: 0.35rem 0.25rem; border-bottom: 1px solid #f1f5f9; color: #0f172a; }
    .ft-cm-table th { font-size: 0.68rem; color: #64748b; }
    .ft-cm-row { display: flex; flex-wrap: wrap; gap: 0.25rem 0.6rem; align-items: baseline; padding: 0.4rem 0; border-bottom: 1px solid #f1f5f9; font-size: 0.75rem; }
    .ft-cm-row strong { color: #0f172a; }
    .ft-cm-row span, .ft-cm-row em { color: #64748b; font-style: normal; }
    .ft-cm-empty { margin: 0.45rem 0 0; font-size: 0.75rem; color: #64748b; }
    .ft-cm-shortcut { display: flex; align-items: center; justify-content: space-between; gap: 0.75rem; }
    .ft-cm-shortcut p { margin: 0.2rem 0 0; font-size: 0.75rem; color: #64748b; }
    @media (max-width: 1199px) {
        .ft-cm-kpis { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        .ft-cm-grid { grid-template-columns: 1fr; }
    }

    .ft-coord-back {
        display: inline-flex;
        align-items: center;
        border: 1px solid #CCFBF1;
        background: #fff;
        color: #5b21b6;
        border-radius: 999px;
        padding: 0.32rem 0.7rem;
        font-size: 0.75rem;
        font-weight: 700;
        text-decoration: none;
        white-space: nowrap;
    }

    html.fieldtrack-admin .sn-payroll-module-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
        gap: 0.75rem;
        margin: 0 0 1rem;
    }
    html.fieldtrack-admin .sn-payroll-module-card {
        appearance: none;
        border: 1px solid rgba(11, 45, 107, 0.12);
        background: #fff;
        color: #0B2D6B;
        border-radius: 14px;
        padding: 1rem;
        font: 700 0.9rem/1.3 Poppins, "Segoe UI", sans-serif;
        text-align: left;
        cursor: pointer;
        box-shadow: 0 1px 2px rgba(15, 23, 42, 0.05);
    }
    html.fieldtrack-admin .sn-payroll-nav {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
        gap: 0.75rem;
        margin: 0 0 1.25rem;
    }
    html.fieldtrack-admin .sn-payroll-group {
        min-width: 0;
        background: #fff;
        border: 1px solid rgba(11, 45, 107, 0.12);
        border-radius: 14px;
        padding: 0.75rem 0.85rem 0.9rem;
    }
    html.fieldtrack-admin .sn-payroll-group-label {
        margin: 0 0 0.55rem;
        color: #0B2D6B;
        font-size: 0.72rem;
        font-weight: 700;
        letter-spacing: 0.04em;
        text-transform: uppercase;
    }
    html.fieldtrack-admin .sn-payroll-links {
        display: flex;
        flex-wrap: wrap;
        gap: 0.4rem;
    }
    html.fieldtrack-admin .sn-payroll-link {
        appearance: none;
        border: 1px solid rgba(11, 45, 107, 0.16);
        background: #f4f7fb;
        color: #0B2D6B;
        border-radius: 999px;
        padding: 0.42rem 0.75rem;
        font: 600 0.82rem/1.25 Poppins, "Segoe UI", sans-serif;
        cursor: pointer;
        text-align: left;
    }
    html.fieldtrack-admin .sn-payroll-link:hover {
        border-color: #0D6EFD;
        background: #e8f1ff;
    }
    html.fieldtrack-admin .sn-payroll-link.is-active {
        background: #0B2D6B;
        border-color: #0B2D6B;
        color: #fff;
    }
    html.fieldtrack-admin .sn-payroll-link:focus-visible {
        outline: 2px solid #00C2A8;
        outline-offset: 2px;
    }
    html.fieldtrack-admin .sn-sheet-card {
        min-width: 0;
        background: #fff;
        border: 1px solid rgba(11, 45, 107, 0.08);
        border-radius: 14px;
        padding: 1rem 1rem 1.1rem;
    }
    html.fieldtrack-admin .sn-sheet-summary {
        display: flex;
        flex-wrap: wrap;
        gap: 0.55rem 1.25rem;
        align-items: baseline;
        margin: 0 0 0.85rem;
        color: #0f172a;
        font-size: 0.92rem;
    }
    html.fieldtrack-admin .sn-sheet-total {
        margin-left: auto;
        color: #0B2D6B;
        font-weight: 700;
        font-variant-numeric: tabular-nums;
    }
    html.fieldtrack-admin .sn-sheet-scroll {
        width: 100%;
        max-width: 100%;
        overflow-x: auto;
        -webkit-overflow-scrolling: touch;
    }
    html.fieldtrack-admin .sn-sheet {
        width: 100%;
        min-width: 760px;
        border-collapse: separate;
        border-spacing: 0;
        font-size: 0.875rem;
    }
    html.fieldtrack-admin .sn-sheet th,
    html.fieldtrack-admin .sn-sheet td {
        padding: 0.72rem 0.95rem;
        border-bottom: 1px solid #e6ebf2;
        text-align: left;
        vertical-align: middle;
        white-space: nowrap;
        color: #0f172a;
    }
    html.fieldtrack-admin .sn-sheet th {
        background: #0B2D6B;
        color: #fff;
        font-size: 0.75rem;
        font-weight: 600;
        letter-spacing: 0.02em;
    }
    html.fieldtrack-admin .sn-sheet.is-fit {
        min-width: 0;
    }
    html.fieldtrack-admin .sn-sheet.is-fit th,
    html.fieldtrack-admin .sn-sheet.is-fit td {
        white-space: normal;
    }
    html.fieldtrack-admin .sn-sheet .sn-num {
        text-align: right;
        font-variant-numeric: tabular-nums;
    }
    html.fieldtrack-admin .sn-sheet td.sn-name {
        white-space: normal;
        min-width: 10rem;
    }
    html.fieldtrack-admin .sn-sheet td.sn-actions {
        white-space: normal;
        min-width: 13rem;
    }
    html.fieldtrack-admin .sn-status {
        display: inline-flex;
        align-items: center;
        border-radius: 999px;
        padding: 0.15rem 0.55rem;
        background: #e6f7f4;
        color: #0B2D6B;
        font-weight: 600;
        font-size: 0.75rem;
    }
    html.fieldtrack-admin .sn-sheet-action {
        margin-left: 0.65rem;
        color: #0D6EFD;
        font-weight: 600;
        text-decoration: underline;
    }
    html.fieldtrack-admin .sn-sheet-totals {
        display: flex;
        flex-wrap: wrap;
        gap: 0.75rem 1.25rem;
        margin-top: 0.9rem;
        color: #0B2D6B;
        font-size: 0.9rem;
        font-weight: 700;
        font-variant-numeric: tabular-nums;
    }
    html.fieldtrack-admin .sn-finance-stats {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(190px, 1fr));
        gap: 0.85rem;
    }
    html.fieldtrack-admin .sn-finance-stat,
    html.fieldtrack-admin .sn-finance-card {
        min-width: 0;
        background: #fff;
        border: 1px solid rgba(11, 45, 107, 0.08);
        border-radius: 14px;
        padding: 1rem 1.1rem;
    }
    html.fieldtrack-admin .sn-finance-label,
    html.fieldtrack-admin .sn-finance-value {
        margin: 0;
    }
    html.fieldtrack-admin .sn-finance-label {
        color: #64748b;
        font-size: 0.82rem;
    }
    html.fieldtrack-admin .sn-finance-value {
        margin-top: 0.35rem;
        color: #0B2D6B;
        font-size: 1.45rem;
        font-weight: 700;
        font-variant-numeric: tabular-nums;
    }
    html.fieldtrack-admin .sn-finance-wallet-link {
        margin: 0 0 16px;
    }
    html.fieldtrack-admin .sn-finance-wallet-link a {
        color: #0B2D6B;
        font-weight: 700;
        text-decoration: none;
    }
    html.fieldtrack-admin .sn-finance-panels {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(320px, 1fr));
        gap: 1rem;
        margin-top: 1.25rem;
    }
    html.fieldtrack-admin .sn-finance-card h2 {
        margin: 0 0 0.8rem;
        color: #0B2D6B;
        font-size: 1rem;
        font-weight: 700;
    }
    @media (max-width: 720px) {
        html.fieldtrack-admin .sn-sheet-total {
            margin-left: 0;
        }
    }

    /* -------------------------------------------------------------------------
     * Payroll pages — forms, filters, cards (no Tailwind compile required)
     * ------------------------------------------------------------------------- */
    html.fieldtrack-admin .sn-payroll-body {
        display: flex;
        flex-direction: column;
        gap: 1rem;
        min-width: 0;
    }
    html.fieldtrack-admin .sn-payroll-alert {
        margin: 0;
        padding: 0.75rem 1rem;
        border-radius: var(--ft-radius-sm);
        font-size: 0.875rem;
        line-height: 1.45;
        border: 1px solid transparent;
    }
    html.fieldtrack-admin .sn-payroll-alert.is-success {
        background: #dcfce7;
        border-color: #bbf7d0;
        color: #166534;
    }
    html.fieldtrack-admin .sn-payroll-alert.is-error {
        background: #fee2e2;
        border-color: #fecaca;
        color: #991b1b;
    }
    html.fieldtrack-admin .sn-payroll-alert.is-warning {
        background: #fef3c7;
        border-color: #fde68a;
        color: #92400e;
    }
    html.fieldtrack-admin .sn-payroll-note {
        margin: 0;
        font-size: 0.84rem;
        line-height: 1.5;
        color: var(--ft-muted);
    }
    html.fieldtrack-admin .sn-payroll-filters {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: 0.85rem;
        padding: 1rem 1.05rem;
        background: var(--ft-card);
        border: 1px solid rgba(11, 45, 107, 0.1);
        border-radius: var(--ft-radius);
        box-shadow: var(--ft-shadow);
    }
    @media (max-width: 1024px) {
        html.fieldtrack-admin .sn-payroll-filters {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }
    }
    @media (max-width: 480px) {
        html.fieldtrack-admin .sn-payroll-filters {
            grid-template-columns: 1fr;
        }
    }
    html.fieldtrack-admin .sn-payroll-field {
        display: flex;
        flex-direction: column;
        gap: 0.4rem;
        min-width: 0;
        font-size: 0.82rem;
        font-weight: 600;
        color: #334155;
        line-height: 1.35;
    }
    html.fieldtrack-admin .sn-payroll-field.is-check {
        flex-direction: row;
        align-items: center;
        gap: 0.55rem;
        font-weight: 600;
        padding-top: 0.15rem;
    }
    html.fieldtrack-admin .sn-payroll-field.is-block {
        grid-column: 1 / -1;
    }
    html.fieldtrack-admin .sn-payroll-control,
    html.fieldtrack-admin .sn-payroll-field input:not([type="checkbox"]):not([type="file"]),
    html.fieldtrack-admin .sn-payroll-field select,
    html.fieldtrack-admin .sn-payroll-field textarea,
    html.fieldtrack-admin .sn-sheet input.sn-payroll-control {
        display: block;
        width: 100%;
        min-width: 0;
        box-sizing: border-box;
        margin: 0;
        padding: 0.55rem 0.7rem;
        border: 1px solid #cbd5e1;
        border-radius: var(--ft-radius-sm);
        background: #fff;
        color: var(--ft-text);
        font: 400 0.875rem/1.4 Poppins, "Segoe UI", sans-serif;
        transition: border-color 0.15s ease, box-shadow 0.15s ease;
    }
    html.fieldtrack-admin .sn-payroll-field textarea {
        min-height: 5rem;
        resize: vertical;
    }
    html.fieldtrack-admin .sn-payroll-field input[type="file"] {
        font-size: 0.82rem;
        color: var(--ft-muted);
    }
    html.fieldtrack-admin .sn-payroll-field input[type="checkbox"] {
        width: 1.05rem;
        height: 1.05rem;
        margin: 0;
        accent-color: var(--ft-navy-2);
        flex-shrink: 0;
    }
    html.fieldtrack-admin .sn-payroll-control:focus,
    html.fieldtrack-admin .sn-payroll-field input:not([type="checkbox"]):not([type="file"]):focus,
    html.fieldtrack-admin .sn-payroll-field select:focus,
    html.fieldtrack-admin .sn-payroll-field textarea:focus {
        outline: none;
        border-color: var(--ft-navy-2);
        box-shadow: 0 0 0 3px rgba(13, 110, 253, 0.18);
    }
    html.fieldtrack-admin .sn-payroll-control::placeholder,
    html.fieldtrack-admin .sn-payroll-field input::placeholder,
    html.fieldtrack-admin .sn-payroll-field textarea::placeholder {
        color: #94a3b8;
    }
    html.fieldtrack-admin .sn-payroll-kpis {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: 0.85rem;
    }
    @media (max-width: 1024px) {
        html.fieldtrack-admin .sn-payroll-kpis {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }
    }
    @media (max-width: 480px) {
        html.fieldtrack-admin .sn-payroll-kpis {
            grid-template-columns: 1fr;
        }
    }
    html.fieldtrack-admin .sn-payroll-kpi {
        background: var(--ft-card);
        border: 1px solid rgba(11, 45, 107, 0.08);
        border-radius: var(--ft-radius);
        padding: 1rem 1.05rem;
        box-shadow: var(--ft-shadow);
    }
    html.fieldtrack-admin .sn-payroll-kpi-label {
        margin: 0;
        font-size: 0.82rem;
        color: var(--ft-muted);
    }
    html.fieldtrack-admin .sn-payroll-kpi-value {
        margin: 0.35rem 0 0;
        font-size: 1.35rem;
        font-weight: 700;
        color: var(--ft-navy);
        font-variant-numeric: tabular-nums;
    }
    html.fieldtrack-admin .sn-payroll-cards {
        display: flex;
        flex-direction: column;
        gap: 1rem;
    }
    html.fieldtrack-admin .sn-payroll-card {
        background: var(--ft-card);
        border: 1px solid rgba(11, 45, 107, 0.1);
        border-radius: var(--ft-radius);
        padding: 1.05rem 1.15rem 1.15rem;
        box-shadow: var(--ft-shadow);
        min-width: 0;
    }
    html.fieldtrack-admin .sn-payroll-card-title {
        margin: 0 0 0.85rem;
        padding-bottom: 0.55rem;
        border-bottom: 1px solid rgba(11, 45, 107, 0.08);
        font-size: 0.95rem;
        font-weight: 700;
        color: var(--ft-navy);
        letter-spacing: -0.01em;
    }
    html.fieldtrack-admin .sn-payroll-card-desc {
        margin: 0 0 1rem;
        font-size: 0.84rem;
        line-height: 1.55;
        color: var(--ft-muted);
        font-weight: 400;
    }
    html.fieldtrack-admin .sn-payroll-form-grid {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 0.85rem 1rem;
        align-items: start;
    }
    html.fieldtrack-admin .sn-payroll-form-grid.is-3 {
        grid-template-columns: repeat(3, minmax(0, 1fr));
    }
    @media (max-width: 768px) {
        html.fieldtrack-admin .sn-payroll-form-grid,
        html.fieldtrack-admin .sn-payroll-form-grid.is-3 {
            grid-template-columns: 1fr;
        }
    }
    html.fieldtrack-admin .sn-payroll-actions {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 0.5rem 0.65rem;
    }
    html.fieldtrack-admin .sn-payroll-actions--footer {
        margin-top: 0.25rem;
        padding-top: 0.25rem;
    }
    html.fieldtrack-admin .sn-payroll-actions--toolbar {
        margin-top: 0.65rem;
    }
    html.fieldtrack-admin .sn-payroll-btn,
    html.fieldtrack-admin a.sn-payroll-btn,
    html.fieldtrack-admin button.sn-payroll-btn {
        appearance: none;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 0.35rem;
        margin: 0;
        padding: 0.55rem 1.05rem;
        border-radius: var(--ft-radius-sm);
        border: 1px solid transparent;
        font: 600 0.84rem/1.25 Poppins, "Segoe UI", sans-serif;
        cursor: pointer;
        text-decoration: none;
        white-space: nowrap;
        transition: background 0.15s ease, border-color 0.15s ease, color 0.15s ease, box-shadow 0.15s ease;
    }
    html.fieldtrack-admin .sn-payroll-btn.is-primary {
        background: var(--ft-navy);
        border-color: var(--ft-navy);
        color: #fff;
        box-shadow: 0 4px 14px rgba(11, 45, 107, 0.22);
    }
    html.fieldtrack-admin .sn-payroll-btn.is-primary:hover {
        background: var(--ft-navy-2);
        border-color: var(--ft-navy-2);
    }
    html.fieldtrack-admin .sn-payroll-btn.is-primary:focus-visible {
        outline: 2px solid var(--ft-accent);
        outline-offset: 2px;
    }
    html.fieldtrack-admin .sn-payroll-btn.is-secondary,
    html.fieldtrack-admin a.sn-payroll-btn.is-secondary {
        background: #f1f5f9;
        border-color: #e2e8f0;
        color: #334155;
    }
    html.fieldtrack-admin .sn-payroll-btn.is-secondary:hover {
        background: #e8f1ff;
        border-color: #bfdbfe;
        color: var(--ft-navy);
    }
    html.fieldtrack-admin .sn-payroll-btn.is-sm {
        padding: 0.38rem 0.75rem;
        font-size: 0.78rem;
    }
    html.fieldtrack-admin .sn-payroll-btn.is-warning {
        background: #d97706;
        border-color: #d97706;
        color: #fff;
    }
    html.fieldtrack-admin .sn-payroll-btn.is-warning:hover {
        background: #b45309;
        border-color: #b45309;
    }
    html.fieldtrack-admin .sn-payroll-btn.is-danger {
        background: #b91c1c;
        border-color: #b91c1c;
        color: #fff;
    }
    html.fieldtrack-admin .sn-payroll-btn.is-danger:hover {
        background: #991b1b;
        border-color: #991b1b;
    }
    html.fieldtrack-admin .sn-payroll-btn.is-dark {
        background: #1e293b;
        border-color: #1e293b;
        color: #fff;
    }
    html.fieldtrack-admin .sn-payroll-btn.is-dark:hover {
        background: #0f172a;
        border-color: #0f172a;
    }
    html.fieldtrack-admin .sn-payroll-inline-input {
        flex: 1 1 12rem;
        min-width: 10rem;
        max-width: 22rem;
    }
    html.fieldtrack-admin .sn-payroll-section-title {
        margin: 0.5rem 0 0.65rem;
        font-size: 1rem;
        font-weight: 700;
        color: var(--ft-navy);
    }
    html.fieldtrack-admin .sn-payroll-list {
        list-style: none;
        margin: 0;
        padding: 0;
        display: flex;
        flex-direction: column;
        gap: 0.65rem;
    }
    html.fieldtrack-admin .sn-payroll-list-item {
        background: var(--ft-card);
        border: 1px solid rgba(11, 45, 107, 0.08);
        border-radius: var(--ft-radius-sm);
        padding: 0.85rem 1rem;
        font-size: 0.84rem;
        line-height: 1.5;
        color: var(--ft-text);
    }
    html.fieldtrack-admin .sn-payroll-list-item p {
        margin: 0.25rem 0 0;
    }
    html.fieldtrack-admin .sn-payroll-list-item p.is-muted {
        margin-top: 0.5rem;
        color: var(--ft-muted);
        font-size: 0.8rem;
    }
    html.fieldtrack-admin .sn-payroll-list-item img {
        margin-top: 0.5rem;
        height: 3rem;
        width: auto;
        border-radius: 0.35rem;
        border: 1px solid var(--ft-border);
    }
    html.fieldtrack-admin .sn-payroll-panel {
        background: var(--ft-card);
        border: 1px solid rgba(11, 45, 107, 0.1);
        border-radius: var(--ft-radius);
        padding: 1rem 1.05rem;
        font-size: 0.84rem;
        line-height: 1.5;
        box-shadow: var(--ft-shadow);
        min-width: 0;
    }
    html.fieldtrack-admin .sn-payroll-panel + .sn-payroll-panel {
        margin-top: 0.65rem;
    }
    html.fieldtrack-admin .sn-payroll-panel-title {
        margin: 0 0 0.35rem;
        font-weight: 700;
        color: var(--ft-navy);
    }
    html.fieldtrack-admin .sn-payroll-panel .sn-payroll-actions {
        margin-top: 0.65rem;
    }
    html.fieldtrack-admin .sn-payroll-simple-list {
        list-style: none;
        margin: 1rem 0 0;
        padding: 0;
        font-size: 0.84rem;
    }
    html.fieldtrack-admin .sn-payroll-simple-list li {
        padding: 0.45rem 0;
        border-bottom: 1px solid #f1f5f9;
        color: var(--ft-text);
    }
    html.fieldtrack-admin .sn-payroll-filters.is-wide {
        grid-template-columns: repeat(auto-fit, minmax(11rem, 1fr));
    }
    html.fieldtrack-admin .sn-payroll-body .sn-sheet-card {
        margin-bottom: 0;
    }
    html.fieldtrack-admin .sn-payroll-body .sn-sheet-card + .sn-sheet-card,
    html.fieldtrack-admin .sn-payroll-body .sn-payroll-actions + .sn-sheet-card {
        margin-top: 0.85rem;
    }
    html.fieldtrack-admin .sn-steps {
        display: flex;
        gap: 0.5rem;
        overflow-x: auto;
        margin: 0.85rem 0 1rem;
        padding: 0;
        list-style: none;
    }
    html.fieldtrack-admin .sn-step {
        display: flex;
        align-items: center;
        gap: 0.4rem;
        min-width: 9.5rem;
        padding: 0.55rem 0.7rem;
        border: 1px solid #d7e0ee;
        border-radius: 10px;
        background: #fff;
        color: var(--ft-navy);
        font-size: 0.78rem;
        font-weight: 650;
    }
    html.fieldtrack-admin .sn-step-mark {
        display: inline-grid;
        place-items: center;
        width: 1.3rem;
        height: 1.3rem;
        border-radius: 999px;
        background: #e8eef8;
        flex-shrink: 0;
    }
    html.fieldtrack-admin .sn-step.is-done {
        border-color: #00C2A8;
    }
    html.fieldtrack-admin .sn-step.is-done .sn-step-mark {
        background: #00C2A8;
        color: #fff;
    }
    html.fieldtrack-admin .sn-step.is-current {
        background: #0B2D6B;
        border-color: #0B2D6B;
        color: #fff;
    }
    html.fieldtrack-admin .sn-step.is-current .sn-step-mark {
        background: #0D6EFD;
        color: #fff;
    }
    html.fieldtrack-admin.dark .sn-step {
        background: var(--ft-card);
        border-color: rgba(255, 255, 255, 0.12);
        color: #e8eef8;
    }
    html.fieldtrack-admin.dark .sn-step.is-current {
        background: #0B2D6B;
        color: #fff;
    }

    /* Expense Financial Reports. These pages cannot use the app Tailwind bundle:
       Filament loads only its own stylesheet, and public/build is not part of the panel. */
    html.fieldtrack-admin .sn-fin-report {
        display: flex;
        flex-direction: column;
        gap: 1rem;
    }

    html.fieldtrack-admin .sn-fin-cards {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: 0.75rem;
    }

    html.fieldtrack-admin .sn-fin-card {
        background: #fff;
        border: 1px solid #e2e8f0;
        border-radius: 0.9rem;
        padding: 0.9rem 1rem;
        box-shadow: 0 1px 2px rgba(15, 23, 42, 0.04);
    }

    html.fieldtrack-admin .sn-fin-card span {
        display: block;
        color: #64748b;
        font-size: 0.75rem;
        font-weight: 700;
        letter-spacing: 0.04em;
        text-transform: uppercase;
    }

    html.fieldtrack-admin .sn-fin-card strong {
        display: block;
        margin-top: 0.35rem;
        color: #0f172a;
        font-size: 1.25rem;
        text-align: right;
    }

    html.fieldtrack-admin .sn-fin-card.is-paid strong { color: #047857; }
    html.fieldtrack-admin .sn-fin-card.is-pending strong { color: #b45309; }

    html.fieldtrack-admin .sn-fin-filters {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: 0.75rem;
        padding: 0.9rem;
        background: #fff;
        border: 1px solid #e2e8f0;
        border-radius: 0.9rem;
    }

    html.fieldtrack-admin .sn-fin-filters label {
        display: flex;
        flex-direction: column;
        gap: 0.3rem;
        color: #334155;
        font-size: 0.78rem;
        font-weight: 650;
    }

    html.fieldtrack-admin .sn-fin-category {
        display: grid;
        gap: 0.4rem 0.5rem;
    }

    html.fieldtrack-admin .sn-fin-control {
        width: 100%;
        min-height: 2.35rem;
        border: 1px solid #cbd5e1;
        border-radius: 0.55rem;
        padding: 0.4rem 0.65rem;
        background: #fff;
        color: #0f172a;
        font-size: 0.875rem;
    }

    html.fieldtrack-admin .sn-fin-filter-actions {
        display: flex;
        align-items: end;
        gap: 0.5rem;
    }

    html.fieldtrack-admin .sn-fin-btn,
    html.fieldtrack-admin .sn-fin-export,
    html.fieldtrack-admin .sn-fin-pager button {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 0.4rem;
        min-height: 2.35rem;
        border-radius: 0.55rem;
        padding: 0.4rem 0.85rem;
        font-size: 0.85rem;
        font-weight: 700;
        text-decoration: none;
        cursor: pointer;
    }

    html.fieldtrack-admin .sn-fin-btn.is-apply {
        border: 0;
        background: #0B2D6B;
        color: #fff;
    }

    html.fieldtrack-admin .sn-fin-btn.is-reset,
    html.fieldtrack-admin .sn-fin-pager button {
        border: 1px solid #cbd5e1;
        background: #fff;
        color: #0f172a;
    }

    html.fieldtrack-admin .sn-fin-toolbar {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 0.75rem;
    }

    html.fieldtrack-admin .sn-fin-toolbar h2 {
        margin: 0;
        color: #0f172a;
        font-size: 1.05rem;
    }

    html.fieldtrack-admin .sn-fin-toolbar p {
        margin: 0.15rem 0 0;
        color: #64748b;
        font-size: 0.8rem;
    }

    html.fieldtrack-admin .sn-fin-exports {
        display: flex;
        gap: 0.5rem;
    }

    html.fieldtrack-admin .sn-fin-export svg {
        width: 1rem;
        height: 1rem;
        fill: none;
        stroke: currentColor;
        stroke-width: 1.7;
        stroke-linecap: round;
        stroke-linejoin: round;
    }

    html.fieldtrack-admin .sn-fin-export.is-pdf {
        background: #dc2626;
        color: #fff;
    }

    html.fieldtrack-admin .sn-fin-export.is-excel {
        background: #15803d;
        color: #fff;
    }

    html.fieldtrack-admin .sn-fin-table-wrap {
        overflow-x: auto;
        background: #fff;
        border: 1px solid #e2e8f0;
        border-radius: 0.9rem;
    }

    html.fieldtrack-admin .sn-fin-table {
        width: 100%;
        min-width: 64rem;
        border-collapse: collapse;
        font-size: 0.84rem;
    }

    html.fieldtrack-admin .sn-fin-table th,
    html.fieldtrack-admin .sn-fin-table td {
        padding: 0.7rem 0.8rem;
        border-top: 1px solid #eef2f7;
        text-align: left;
        vertical-align: top;
        white-space: nowrap;
    }

    html.fieldtrack-admin .sn-fin-table th {
        background: #f8fafc;
        color: #334155;
        font-size: 0.74rem;
        font-weight: 750;
        letter-spacing: 0.03em;
        text-transform: uppercase;
        border-top: 0;
    }

    html.fieldtrack-admin .sn-fin-table tbody tr:hover {
        background: #f8fbff;
    }

    html.fieldtrack-admin .sn-fin-table .is-money {
        text-align: right;
        font-variant-numeric: tabular-nums;
        white-space: nowrap;
    }

    html.fieldtrack-admin .sn-fin-table .is-wrap {
        white-space: normal;
        min-width: 10rem;
        max-width: 18rem;
    }

    html.fieldtrack-admin .sn-fin-table tfoot td {
        background: #f8fafc;
        font-weight: 750;
    }

    html.fieldtrack-admin .sn-fin-empty {
        text-align: center;
        color: #64748b;
        padding: 1.4rem 0.8rem;
    }

    html.fieldtrack-admin .sn-fin-badge {
        display: inline-flex;
        border-radius: 999px;
        padding: 0.15rem 0.55rem;
        font-size: 0.74rem;
        font-weight: 700;
        background: #e2e8f0;
        color: #334155;
    }

    html.fieldtrack-admin .sn-fin-badge.is-paid { background: #dcfce7; color: #166534; }
    html.fieldtrack-admin .sn-fin-badge.is-pending { background: #ffedd5; color: #9a3412; }
    html.fieldtrack-admin .sn-fin-badge.is-wallet { background: #e0f2fe; color: #075985; }
    html.fieldtrack-admin .sn-fin-badge.is-rejected { background: #fee2e2; color: #991b1b; }

    html.fieldtrack-admin .sn-fin-pager {
        display: flex;
        align-items: center;
        justify-content: space-between;
        color: #475569;
        font-size: 0.85rem;
    }

    html.fieldtrack-admin .sn-fin-pager button:disabled {
        opacity: 0.45;
        cursor: default;
    }

    @media (max-width: 1100px) {
        html.fieldtrack-admin .sn-fin-cards,
        html.fieldtrack-admin .sn-fin-filters {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }
    }

    @media (max-width: 700px) {
        html.fieldtrack-admin .sn-fin-cards,
        html.fieldtrack-admin .sn-fin-filters,
        html.fieldtrack-admin .sn-fin-category {
            grid-template-columns: 1fr;
            grid-column: auto;
        }

        html.fieldtrack-admin .sn-fin-toolbar,
        html.fieldtrack-admin .sn-fin-pager {
            align-items: stretch;
            flex-direction: column;
        }
    }

    /* Payment Reports uses Tailwind utilities that Filament's stylesheet does not include. */
    html.fieldtrack-admin .fi-page .space-y-4 > * + * { margin-top: 1rem; }
    html.fieldtrack-admin .fi-page .mb-4 { margin-bottom: 1rem; }
    html.fieldtrack-admin .fi-page .mt-3 { margin-top: 0.75rem; }
    html.fieldtrack-admin .fi-page .mt-4 { margin-top: 1rem; }
    html.fieldtrack-admin .fi-page .p-4 { padding: 1rem; }
    html.fieldtrack-admin .fi-page .px-4 { padding-left: 1rem; padding-right: 1rem; }
    html.fieldtrack-admin .fi-page .py-2 { padding-top: 0.5rem; padding-bottom: 0.5rem; }
    html.fieldtrack-admin .fi-page .py-3 { padding-top: 0.75rem; padding-bottom: 0.75rem; }
    html.fieldtrack-admin .fi-page .pr-3 { padding-right: 0.75rem; }
    html.fieldtrack-admin .fi-page .rounded-xl { border-radius: 0.75rem; }
    html.fieldtrack-admin .fi-page .bg-white { background: #fff; }
    html.fieldtrack-admin .fi-page .bg-amber-50 { background: #fffbeb; }
    html.fieldtrack-admin .fi-page .text-sm { font-size: 0.875rem; }
    html.fieldtrack-admin .fi-page .text-base { font-size: 1rem; }
    html.fieldtrack-admin .fi-page .font-semibold { font-weight: 650; }
    html.fieldtrack-admin .fi-page .text-left { text-align: left; }
    html.fieldtrack-admin .fi-page .text-gray-500 { color: #6b7280; }
    html.fieldtrack-admin .fi-page .text-amber-800 { color: #92400e; }
    html.fieldtrack-admin .fi-page .shadow-sm { box-shadow: 0 1px 2px rgba(15, 23, 42, 0.06); }
    html.fieldtrack-admin .fi-page .ring-1 { box-shadow: 0 0 0 1px rgba(15, 23, 42, 0.06); }
    html.fieldtrack-admin .fi-page .overflow-x-auto { overflow-x: auto; }
    html.fieldtrack-admin .fi-page .w-full { width: 100%; }
    html.fieldtrack-admin .fi-page .border-t { border-top: 1px solid #f3f4f6; }
    html.fieldtrack-admin .fi-page .grid { display: grid; }
    html.fieldtrack-admin .fi-page .gap-4 { gap: 1rem; }
    html.fieldtrack-admin .sn-payroll-kpis--monitor {
        grid-template-columns: repeat(3, minmax(0, 1fr));
        margin: 0 0 1rem;
    }
    html.fieldtrack-admin .sn-payroll-kpi.is-navy { background: #eef3fb; }
    html.fieldtrack-admin .sn-payroll-kpi.is-royal { background: #eaf2ff; }
    html.fieldtrack-admin .sn-payroll-kpi.is-teal { background: #e7faf6; }
    html.fieldtrack-admin .sn-payroll-kpi.is-amber { background: #fff7e8; }
    html.fieldtrack-admin .sn-payroll-kpi.is-rose { background: #fdecee; }
    html.fieldtrack-admin .sn-status--paid { color: #047857; }
    html.fieldtrack-admin .sn-status--partial { color: #b45309; }
    html.fieldtrack-admin .sn-status--unpaid { color: #b91c1c; }
    html.fieldtrack-admin.dark .sn-payroll-kpi,
    html.fieldtrack-admin.dark .sn-payroll-card,
    html.fieldtrack-admin.dark .sn-payroll-group,
    html.fieldtrack-admin.dark .sn-sheet-card {
        background: #111827;
        border-color: rgba(148, 163, 184, 0.18);
        color: #e5e7eb;
    }
    html.fieldtrack-admin.dark .sn-payroll-kpi.is-navy,
    html.fieldtrack-admin.dark .sn-payroll-kpi.is-royal,
    html.fieldtrack-admin.dark .sn-payroll-kpi.is-teal,
    html.fieldtrack-admin.dark .sn-payroll-kpi.is-amber,
    html.fieldtrack-admin.dark .sn-payroll-kpi.is-rose {
        background: #1f2937;
    }
    html.fieldtrack-admin.dark .sn-payroll-kpi-value,
    html.fieldtrack-admin.dark .sn-payroll-card-title,
    html.fieldtrack-admin.dark .sn-payroll-group-label {
        color: #dbeafe;
    }
    html.fieldtrack-admin.dark .sn-payroll-link {
        background: #1f2937;
        color: #dbeafe;
        border-color: rgba(148, 163, 184, 0.24);
    }
    html.fieldtrack-admin.dark .sn-payroll-control,
    html.fieldtrack-admin.dark .sn-payroll-field input,
    html.fieldtrack-admin.dark .sn-payroll-field select {
        background: #0b1220;
        color: #e5e7eb;
        border-color: rgba(148, 163, 184, 0.24);
    }
    html.fieldtrack-admin .fi-page table.w-full { border-collapse: collapse; }
    @media (min-width: 1024px) {
        html.fieldtrack-admin .fi-page .lg\:grid-cols-2 { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    }

</style>
