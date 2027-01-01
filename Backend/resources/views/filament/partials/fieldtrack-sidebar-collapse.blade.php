<button
    type="button"
    class="ft-sidebar-collapse-btn"
    x-data="{}"
    x-on:click="$store.sidebar.isOpen ? $store.sidebar.close() : $store.sidebar.open()"
    x-bind:aria-expanded="$store.sidebar.isOpen ? 'true' : 'false'"
    x-bind:aria-label="$store.sidebar.isOpen ? 'Collapse sidebar' : 'Expand sidebar'"
    x-bind:title="$store.sidebar.isOpen ? 'Collapse sidebar' : 'Expand sidebar'"
>
    <svg class="ft-sidebar-collapse-icon ft-sidebar-collapse-icon-close" viewBox="0 0 20 20" fill="none" aria-hidden="true">
        <path d="M12.5 4.5 7 10l5.5 5.5" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/>
    </svg>
    <svg class="ft-sidebar-collapse-icon ft-sidebar-collapse-icon-open" viewBox="0 0 20 20" fill="none" aria-hidden="true">
        <path d="M7.5 4.5 13 10l-5.5 5.5" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/>
    </svg>
    <span class="ft-sidebar-collapse-label" x-text="$store.sidebar.isOpen ? 'Collapse' : 'Expand'"></span>
</button>
