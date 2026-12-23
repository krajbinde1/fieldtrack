@php
    $chevron = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 6l6 6-6 6"/></svg>';
    $exact = trim((string) ($card['exact'] ?? ''));
@endphp
<span class="sn-admin-kpi-top">
    <span class="sn-admin-kpi-icon" aria-hidden="true">
        @include('filament.widgets.partials.admin-kpi-icon', ['icon' => $card['icon']])
    </span>
    <span class="sn-admin-kpi-chevron">{!! $chevron !!}</span>
</span>
<span
    class="sn-admin-kpi-value{{ $exact !== '' ? ' has-exact' : '' }}"
    @if ($exact !== '')
        tabindex="0"
        title="Exact amount: {{ $exact }}"
        aria-label="{{ $card['value'] }}. Exact amount {{ $exact }}"
        data-exact="Exact amount: {{ $exact }}"
    @endif
>{{ $card['value'] }}</span>
<span class="sn-admin-kpi-label">{{ $card['label'] }}</span>
@if (! empty($card['hint']))
    <span class="sn-admin-kpi-hint">{{ $card['hint'] }}</span>
@endif
@if (! empty($card['hint_extra']))
    <span class="sn-admin-kpi-hint">{{ $card['hint_extra'] }}</span>
@endif
@if (isset($card['progress']))
    <span class="sn-admin-progress" aria-hidden="true"><span style="width: {{ (int) $card['progress'] }}%"></span></span>
@endif
