<x-filament-panels::page>
    @php $data = $this->payload(); @endphp
    <div class="sn-admin-hub-kpis">
        @foreach (($data['counts'] ?? []) as $label => $value)
            <div>
                <span>{{ $label }}</span>
                <strong>{{ $value }}</strong>
            </div>
        @endforeach
    </div>
    @if (! empty($data['links']))
        <div class="sn-admin-hub-links">
            @foreach ($data['links'] as $link)
                <a href="{{ $link['url'] }}">{{ $link['label'] }}</a>
            @endforeach
        </div>
    @endif
    @if (! empty($data['note']))
        <p>{{ $data['note'] }}</p>
    @endif
</x-filament-panels::page>
