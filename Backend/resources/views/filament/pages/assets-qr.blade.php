<x-filament-panels::page>
    @include('filament.partials.ops-theme')
    @php $data = $this->payload(); $asset = $data['asset'] ?? []; @endphp
    <div class="ops-wrap">
        <div class="ops-card">
            <strong>{{ $asset['name'] ?? '' }}</strong>
            <p>Unique Asset ID: {{ $asset['unique_asset_id'] ?? '' }}</p>
            <p>{{ $asset['centre'] ?? '' }} · {{ $asset['location'] ?? '—' }}</p>
            <p>Condition: {{ $asset['condition'] ?? '' }} · Allocation: {{ $asset['allocation_status'] ?? '' }}</p>
            <div>{!! $data['svg'] ?? '' !!}</div>
        </div>
        <div class="ops-actions"><button type="button" onclick="window.print()">Print Individual QR Code</button></div>
        <div class="ops-section"><h2>Repair History</h2>
            @forelse ($data['history']['repairs'] ?? [] as $repair)
                <p>{{ $repair->problem }} · {{ $repair->status }}</p>
            @empty
                <p>No repair history.</p>
            @endforelse
        </div>
        <div class="ops-section"><h2>Transfer History</h2>
            @forelse ($data['history']['transfers'] ?? [] as $transfer)
                <p>{{ $transfer->status }} · Qty {{ $transfer->quantity }}</p>
            @empty
                <p>No transfer history.</p>
            @endforelse
        </div>
    </div>
</x-filament-panels::page>
