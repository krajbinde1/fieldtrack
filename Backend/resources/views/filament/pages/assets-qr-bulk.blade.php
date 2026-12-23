<x-filament-panels::page>
    @include('filament.partials.ops-theme')
    @php $data = $this->payload(); @endphp
    <div class="ops-wrap">
        <div class="ops-note">Bulk QR stickers are generated only for individually tracked assets. Bulk quantity stock uses location labels rather than pretending each unit has an identity.</div>
        <div class="ops-actions"><button type="button" onclick="window.print()">Print stickers</button></div>
        <div class="ops-grid">
            @forelse ($data['stickers'] ?? [] as $sticker)
                <div class="ops-card">
                    <strong>{{ $sticker['asset']['name'] ?? '' }}</strong>
                    <p>{{ $sticker['asset']['unique_asset_id'] ?? '' }}</p>
                    <div>{!! $sticker['svg'] ?? '' !!}</div>
                </div>
            @empty
                <div class="ops-card">No individually tracked assets are available for sticker printing.</div>
            @endforelse
        </div>
    </div>
</x-filament-panels::page>
