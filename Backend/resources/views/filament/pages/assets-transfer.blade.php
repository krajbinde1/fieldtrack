<x-filament-panels::page>
    @include('filament.partials.ops-theme')
    @php $data = $this->payload(); @endphp
    <div class="ops-wrap">
        <div class="ops-note">Transfer workflow: request, approval, dispatch, in transit, destination receipt. Stock is not deducted twice.</div>
        @if (!empty($data['can_request']))
            <form wire:submit="requestTransfer" class="ops-form">
                <div><label>Asset</label><select wire:model="asset_id"><option value="">Select asset</option>@foreach ($data['assets'] ?? [] as $asset)<option value="{{ $asset['id'] }}">{{ $asset['name'] }} · {{ $asset['unique_asset_id'] }}</option>@endforeach</select></div>
                <div><label>Destination Centre</label><select wire:model="destination_center_id"><option value="">Select destination</option>@foreach ($data['centres'] ?? [] as $centre)<option value="{{ $centre->id }}">{{ $centre->name }}</option>@endforeach</select></div>
                <div><label>Quantity</label><input type="number" wire:model="quantity"></div>
                <div><label>Reason</label><input wire:model="reason"></div>
                <div><label>&nbsp;</label><button type="submit">Submit Transfer Request</button></div>
            </form>
        @endif
        @if ($message)<div class="ops-error">{{ $message }}</div>@endif
        <div class="ops-grid">
            @forelse ($data['records'] ?? [] as $record)
                <div class="ops-card">
                    <strong>{{ $record->asset?->name }} · {{ $record->asset?->unique_asset_id }}</strong>
                    <p>{{ $record->sourceCenter?->name }} → {{ $record->destinationCenter?->name }}</p>
                    <p>{{ $record->status }} · Qty {{ $record->quantity }}</p>
                    <div class="ops-actions">
                        @if (!empty($data['can_approve']) && $record->status === 'requested')
                            <button type="button" wire:click="reviewTransfer({{ $record->id }}, 'approved')">Approve</button>
                            <button type="button" wire:click="reviewTransfer({{ $record->id }}, 'rejected')">Reject</button>
                        @endif
                        @if ($record->status === 'approved')
                            <button type="button" wire:click="dispatchTransfer({{ $record->id }})">Dispatch</button>
                        @endif
                        @if ($record->status === 'in_transit')
                            <button type="button" wire:click="receiveTransfer({{ $record->id }})">Receive</button>
                        @endif
                        @if (!in_array($record->status, ['received', 'cancelled', 'rejected'], true))
                            <button type="button" wire:click="cancelTransfer({{ $record->id }})">Cancel</button>
                        @endif
                    </div>
                </div>
            @empty
                <div class="ops-card">No transfer records are available.</div>
            @endforelse
        </div>
    </div>
</x-filament-panels::page>
