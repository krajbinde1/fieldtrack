<x-filament-panels::page>
    @include('filament.partials.ops-theme')
    @php $data = $this->payload(); @endphp
    <div class="ops-wrap">
        <div class="ops-note">{{ $data['note'] ?? '' }}</div>
        @if (!empty($data['can_manage']))
            <form wire:submit="verifyStock" class="ops-form">
                <div><label>Asset</label><select wire:model="asset_id"><option value="">Select asset</option>@foreach ($data['assets'] ?? [] as $asset)<option value="{{ $asset['id'] }}">{{ $asset['name'] }} · {{ $asset['unique_asset_id'] }} · Qty {{ $asset['quantity'] }}</option>@endforeach</select></div>
                <div><label>Physically Available Quantity</label><input type="number" wire:model="physical_quantity"></div>
                <div><label>Working Quantity</label><input type="number" wire:model="working_quantity"></div>
                <div><label>Non-Working Quantity</label><input type="number" wire:model="non_working_quantity"></div>
                <div><label>Under Repair Quantity</label><input type="number" wire:model="under_repair_quantity"></div>
                <div><label>Photo Evidence</label><input type="file" wire:model="photo" accept="image/*"></div>
                <div><label>Remarks</label><input wire:model="remarks"></div>
                <div><label>&nbsp;</label><button type="submit">Record Verification</button></div>
            </form>
        @endif
        @if ($message)<div class="ops-error">{{ $message }}</div>@endif
        <div class="ops-grid">
            @forelse ($data['records'] ?? [] as $record)
                <div class="ops-card">
                    <strong>{{ $record->asset?->name }} · {{ $record->asset?->unique_asset_id }}</strong>
                    <p>Registered {{ $record->registered_quantity }} · Physical {{ $record->physical_quantity }} · Variance {{ $record->variance }}</p>
                    <p>Working {{ $record->working_quantity }} · Non-Working {{ $record->non_working_quantity }} · Under Repair {{ $record->under_repair_quantity }}</p>
                    <p>{{ optional($record->verified_at)?->format('d M Y H:i') ?: optional($record->verified_on)?->format('d M Y') }} · {{ $record->verifier?->name ?? '—' }} · {{ $record->discrepancy_status }}</p>
                    @if ($record->remarks)<p>{{ $record->remarks }}</p>@endif
                </div>
            @empty
                <div class="ops-card">No stock verification records are available.</div>
            @endforelse
        </div>
    </div>
</x-filament-panels::page>
