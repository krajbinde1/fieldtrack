<x-filament-panels::page>
    @include('filament.partials.ops-theme')
    @php $data = $this->payload(); @endphp
    <div class="ops-wrap">
        <div class="ops-note">OJT requirements activate only when the batch course conditions and schedule make them applicable.</div>
        @if (!empty($data['can_manage']))
            <form wire:submit="saveOjt" class="ops-form">
                <div><label>Batch</label><select wire:model="inspection_batch_id"><option value="">Select batch</option>@foreach ($data['batches'] ?? [] as $batch)<option value="{{ $batch['id'] }}">{{ $batch['name'] }}</option>@endforeach</select></div>
                <div><label>Student</label><select wire:model="admission_id"><option value="">Select student</option>@foreach ($data['students'] ?? [] as $student)<option value="{{ $student['id'] }}">{{ $student['full_name'] }}</option>@endforeach</select></div>
                <div><label>Company/Organization</label><input wire:model="company_name"></div>
                <div><label>Location</label><input wire:model="location"></div>
                <div><label>OJT Supervisor</label><input wire:model="supervisor_name"></div>
                <div><label>Planned Start</label><input type="date" wire:model="planned_start_on"></div>
                <div><label>Actual Joining</label><input type="date" wire:model="actual_joining_on"></div>
                <div><label>Planned Completion</label><input type="date" wire:model="planned_completion_on"></div>
                <div><label>Actual Completion</label><input type="date" wire:model="actual_completion_on"></div>
                <div><label>Duration/Hours</label><input type="number" wire:model="duration_hours"></div>
                <div><label>Stipend/Entitlement</label><input wire:model="stipend_note"></div>
                <div><label>OJT Status</label><select wire:model="status">@foreach ($data['statuses'] ?? [] as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</select></div>
                <div><label>Remarks</label><input wire:model="remarks"></div>
                <div><label>&nbsp;</label><button type="submit">Save OJT</button></div>
            </form>
        @endif
        @if ($message)<div class="ops-error">{{ $message }}</div>@endif
        <div class="ops-grid">
            @forelse ($data['records'] ?? [] as $record)
                <div class="ops-card">
                    <strong>{{ $record->admission?->full_name }}</strong>
                    <p>{{ $record->company_name ?? '—' }} · {{ $record->status }}</p>
                </div>
            @empty
                <div class="ops-card">No OJT records are available.</div>
            @endforelse
        </div>
    </div>
</x-filament-panels::page>
