<x-filament-panels::page>
    @include('filament.partials.ops-theme')
    @php $data = $this->payload(); $asset = $data['asset'] ?? []; @endphp
    <div class="ops-wrap">
        <form method="get" class="ops-form">
            <div><label>Asset ID or QR Token</label><input name="token" value="{{ request('token') }}"></div>
            <div><label>&nbsp;</label><button type="submit">Search Asset</button></div>
        </form>
        @if (!empty($asset))
            <div class="ops-card">
                <strong>{{ $asset['name'] ?? '' }}</strong>
                <p>Asset ID: {{ $asset['unique_asset_id'] ?? '' }}</p>
                <p>Centre: {{ $asset['centre'] ?? '' }}</p>
                <p>Location: {{ $asset['location'] ?? '—' }}</p>
                <p>Condition: {{ $asset['condition'] ?? '' }} · Allocation: {{ $asset['allocation_status'] ?? '' }}</p>
                @if (!empty($asset['purchase_amount']) || !empty($asset['expense_claim_number']))
                    <p>Purchase: {{ $asset['purchased_on'] ?? '—' }} · ₹{{ $asset['purchase_amount'] ?? '—' }} · {{ $asset['supplier'] ?? '—' }}</p>
                    <p>Invoice / Claim: {{ $asset['invoice_reference'] ?? $asset['expense_claim_number'] ?? '—' }}</p>
                @endif
                <p>Warranty: {{ $asset['warranty_expires_on'] ?? '—' }}</p>
                @if (!empty($asset['sop_form_label']))
                    <p>{{ $asset['sop_form_label'] }} · Available {{ $asset['quantity'] ?? 0 }} · Working {{ $asset['working_quantity'] ?? 0 }} · Non-Working {{ $asset['non_working_quantity'] ?? 0 }}@if(($asset['required_quantity'] ?? null) !== null) · Required {{ $asset['required_quantity'] }} · Shortage {{ $asset['shortage'] }}@endif</p>
                @endif
                <div>{!! $data['svg'] ?? '' !!}</div>
            </div>
            <div class="ops-actions"><button type="button" onclick="window.print()">Print Individual QR Code</button></div>
            <div class="ops-section"><h2>Allocation Details</h2>
                @forelse ($data['history']['allocations'] ?? [] as $allocation)
                    <p>{{ $allocation->admission?->full_name ?? $allocation->employee?->full_name ?? $allocation->assignee_type }} · {{ $allocation->status }} · Qty {{ $allocation->quantity }}</p>
                @empty
                    <p>No allocation history.</p>
                @endforelse
            </div>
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
        @endif
    </div>
</x-filament-panels::page>
