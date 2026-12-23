<x-filament-panels::page>
    @include('filament.partials.ops-theme')
    @php $data = $this->payload(); @endphp
    <div class="ops-wrap">
        <div class="ops-note">{{ $data['note'] ?? '' }}</div>
        @if (!empty($data['can_manage']))
            <form wire:submit="distribute" class="ops-form">
                <div><label>Batch</label><select wire:model="inspection_batch_id"><option value="">Select batch</option>@foreach ($data['batches'] ?? [] as $batch)<option value="{{ $batch['id'] }}">{{ $batch['name'] }}</option>@endforeach</select></div>
                <div><label>Entitlement</label><select wire:model="entitlement_code">@foreach ($data['types'] ?? [] as $type)<option value="{{ $type->code }}">{{ $type->name }}</option>@endforeach</select></div>
                <div><label>Quantity</label><input type="number" wire:model="quantity"></div>
                <div><label>Distribution Date</label><input type="date" wire:model="distributed_on"></div>
                <div><label>Tablet Asset</label><select wire:model="asset_id"><option value="">Select only for tablet</option>@foreach ($data['tablets'] ?? [] as $asset)<option value="{{ $asset['id'] }}">{{ $asset['name'] }} · {{ $asset['unique_asset_id'] }}</option>@endforeach</select></div>
                <div><label>Acknowledgement</label><select wire:model="acknowledged"><option value="0">Not recorded</option><option value="1">Acknowledged</option></select></div>
                <div style="grid-column: 1 / -1;">
                    <label>Students</label>
                    @foreach ($data['students'] ?? [] as $student)
                        <label class="ops-check"><input type="checkbox" wire:model="admission_ids" value="{{ $student['id'] }}"> {{ $student['full_name'] }} · {{ $student['batch'] ?? 'Not assigned' }}</label>
                    @endforeach
                </div>
                <div><label>&nbsp;</label><button type="submit">Confirm Distribution</button></div>
            </form>
        @endif
        @if ($message)<div class="ops-error">{{ $message }}</div>@endif
        <div class="ops-grid">
            @foreach ($data['types'] ?? [] as $type)
                <div class="ops-card"><strong>{{ $type->name }}</strong><p>{{ $type->links_asset_allocation ? 'Linked to Asset Allocation' : 'Quantity from project requirement' }}</p></div>
            @endforeach
        </div>
        <div class="ops-grid">
            @forelse ($data['records'] ?? [] as $record)
                <div class="ops-card">
                    <strong>{{ $record->admission?->full_name }}</strong>
                    <p>{{ $record->type?->name }} · Distributed {{ $record->distributed_quantity }}</p>
                    <p>{{ optional($record->distributed_on)?->toDateString() }}</p>
                </div>
            @empty
                <div class="ops-card">No entitlement distributions are recorded.</div>
            @endforelse
        </div>
    </div>
</x-filament-panels::page>
