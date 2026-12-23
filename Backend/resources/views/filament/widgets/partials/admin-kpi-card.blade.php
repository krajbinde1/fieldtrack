<span class="sn-admin-kpi-icon" aria-hidden="true">
    @include('filament.widgets.partials.admin-kpi-icon', ['icon' => $card['icon']])
</span>
<span class="sn-admin-kpi-copy">
    <span class="sn-admin-kpi-label">{{ $card['label'] }}</span>
    <span class="sn-admin-kpi-value">{{ $card['value'] }}</span>
    @if (! empty($card['hint']))
        <span class="sn-admin-kpi-hint">{{ $card['hint'] }}</span>
    @endif
    @if (isset($card['progress']))
        <span class="sn-admin-progress" aria-hidden="true"><span style="width: {{ (int) $card['progress'] }}%"></span></span>
    @endif
</span>
