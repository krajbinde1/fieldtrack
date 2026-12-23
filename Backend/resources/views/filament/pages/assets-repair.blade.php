<x-filament-panels::page>
    @include('filament.partials.ops-theme')
    @php $data = $this->payload(); @endphp
    <div class="ops-wrap">
        <div class="ops-note">{{ $data['note'] ?? '' }}</div>
        @if (!empty($data['can_manage']))
            <form wire:submit="reportRepair" class="ops-form">
                <div><label>Asset</label><select wire:model="asset_id"><option value="">Select asset</option>@foreach ($data['assets'] ?? [] as $asset)<option value="{{ $asset['id'] }}">{{ $asset['name'] }} · {{ $asset['unique_asset_id'] }}</option>@endforeach</select></div>
                <div><label>Problem Description</label><input wire:model="problem"></div>
                <div><label>Vendor</label><input wire:model="vendor"></div>
                <div><label>Estimated Repair Cost</label><input wire:model="estimated_cost"></div>
                <div><label>Create Expense Request</label><select wire:model="create_expense"><option value="0">No</option><option value="1">Yes</option></select></div>
                <div><label>&nbsp;</label><button type="submit">Report Failure</button></div>
            </form>
        @endif
        @if ($message)<div class="ops-error">{{ $message }}</div>@endif
        <div class="ops-grid">
            @forelse ($data['records'] ?? [] as $record)
                <div class="ops-card">
                    <strong>{{ $record->asset?->name }} · {{ $record->asset?->unique_asset_id }}</strong>
                    <p>{{ $record->problem }}</p>
                    <p>{{ $record->status }}@if ($record->expense_claim_id) · Expense {{ $record->expense_claim_id }} @endif</p>
                    <div class="ops-actions">
                        <button type="button" wire:click="advanceRepair({{ $record->id }}, 'under_review')">Under Review</button>
                        <button type="button" wire:click="advanceRepair({{ $record->id }}, 'under_repair')">Under Repair</button>
                        <button type="button" wire:click="advanceRepair({{ $record->id }}, 'verified_working')">Verified Working</button>
                    </div>
                </div>
            @empty
                <div class="ops-card">No repair records are available.</div>
            @endforelse
        </div>
    </div>
</x-filament-panels::page>
