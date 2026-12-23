<x-filament-panels::page>
    @include('filament.partials.ops-theme')
    @php $data = $this->payload(); $metrics = $data['metrics'] ?? []; @endphp
    <div class="ops-wrap">
        <div class="ops-note">Asset Dashboard. Assigned-centre permissions apply. Full names and stages wrap.</div>
        <div class="ops-kpis">
            @foreach ($metrics as $key => $value)
                <div class="ops-kpi"><span>{{ str_replace('_', ' ', $key) }}</span><strong>{{ is_scalar($value) ? $value : '—' }}</strong></div>
            @endforeach
        </div>
        @if (!empty($data['note']))
            <div class="ops-note">{{ $data['note'] }}</div>
        @endif
    </div>
</x-filament-panels::page>
