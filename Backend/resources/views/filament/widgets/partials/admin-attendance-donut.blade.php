@php
    $segments = $overview['attendance']['chart'] ?? [];
    $total = (int) array_sum(array_column($segments, 'value'));
    $radius = 54;
    $circumference = 2 * M_PI * $radius;
    $offset = 0;
@endphp
<div class="sn-admin-donut-wrap">
    <div class="sn-admin-donut" role="img" aria-label="Today attendance {{ $overview['attendance']['label'] }}">
        <svg viewBox="0 0 140 140" aria-hidden="true">
            <circle class="sn-admin-donut-track" cx="70" cy="70" r="{{ $radius }}"></circle>
            @if ($total > 0)
                @foreach ($segments as $segment)
                    @php
                        $value = (int) $segment['value'];
                        $length = $total > 0 ? ($value / $total) * $circumference : 0;
                    @endphp
                    @if ($value > 0)
                        <circle
                            class="sn-admin-donut-seg"
                            cx="70"
                            cy="70"
                            r="{{ $radius }}"
                            stroke="{{ $segment['color'] }}"
                            stroke-dasharray="{{ round($length, 2) }} {{ round($circumference - $length, 2) }}"
                            stroke-dashoffset="{{ round(-$offset, 2) }}"
                        ></circle>
                        @php $offset += $length; @endphp
                    @endif
                @endforeach
            @endif
        </svg>
        <div class="sn-admin-donut-center">
            <strong>{{ $overview['attendance']['label'] }}</strong>
            <span>Present / Total</span>
        </div>
    </div>
    <ul class="sn-admin-donut-legend">
        @foreach ($segments as $segment)
            <li>
                <span class="sn-admin-donut-swatch" style="background: {{ $segment['color'] }}"></span>
                <span>{{ $segment['label'] }}</span>
                <strong>{{ $segment['value'] }}</strong>
            </li>
        @endforeach
    </ul>
</div>
