<x-filament-panels::page>
    @include('filament.partials.ops-theme')
    @php $data = $this->payload(); @endphp
    <div class="ops-wrap">
        <div class="ops-note">{{ $data['note'] ?? '' }}</div>
        @if (!empty($data['can_manage']))
            <form wire:submit="allocateAsset" class="ops-form">
                <div><label>Asset</label><select wire:model="asset_id"><option value="">Select asset</option>@foreach ($data['assets'] ?? [] as $asset)<option value="{{ $asset['id'] }}">{{ $asset['name'] }} · {{ $asset['unique_asset_id'] }}</option>@endforeach</select></div>
                <div><label>Assigned To</label><select wire:model="assignee_type"><option value="student">Student</option><option value="employee">Employee</option></select></div>
                <div><label>Student</label><select wire:model="admission_id"><option value="">Select student</option>@foreach ($data['students'] ?? [] as $student)<option value="{{ $student->id }}">{{ $student->full_name }}</option>@endforeach</select></div>
                <div><label>Employee</label><select wire:model="employee_id"><option value="">Select employee</option>@foreach ($data['employees'] ?? [] as $employee)<option value="{{ $employee->id }}">{{ $employee->full_name }}</option>@endforeach</select></div>
                <div><label>Quantity</label><input type="number" wire:model="quantity"></div>
                <div><label>Expected Return</label><input type="date" wire:model="expected_return_on"></div>
                <div><label>Remarks</label><input wire:model="remarks"></div>
                <div><label>&nbsp;</label><button type="submit">Allocate Asset</button></div>
            </form>
            <form wire:submit="returnAsset" class="ops-form">
                <div><label>Active Allocation</label><select wire:model="return_allocation_id"><option value="">Select allocation</option>@foreach ($data['records'] ?? [] as $record)@if ($record->status === 'allocated')<option value="{{ $record->id }}">{{ $record->asset?->unique_asset_id }} · {{ $record->admission?->full_name ?? $record->employee?->full_name }}</option>@endif @endforeach</select></div>
                <div><label>Condition at Return</label><select wire:model="condition_at_return"><option value="working">Working</option><option value="non_working">Non-Working</option><option value="under_repair">Under Repair</option></select></div>
                <div><label>&nbsp;</label><button type="submit">Return Asset</button></div>
            </form>
        @endif
        @if ($message)<div class="ops-error">{{ $message }}</div>@endif
        <div class="ops-grid">
            @forelse ($data['records'] ?? [] as $record)
                <div class="ops-card">
                    <strong>{{ $record->asset?->name }} · {{ $record->asset?->unique_asset_id }}</strong>
                    <p>{{ $record->assignee_type }} · {{ $record->admission?->full_name ?? $record->employee?->full_name }}</p>
                    <p>{{ $record->status }} · Qty {{ $record->quantity }}</p>
                </div>
            @empty
                <div class="ops-card">No allocation records are available.</div>
            @endforelse
        </div>
    </div>
</x-filament-panels::page>
