<x-filament-panels::page>
    @include('filament.partials.ops-theme')
    @php $data = $this->payload(); @endphp
    <div class="ops-wrap">
        <div class="ops-note">{{ $data['note'] ?? '' }}</div>
        @if (!empty($data['can_manage']))
            <form wire:submit="savePlacement" class="ops-form">
                <div><label>Batch</label><select wire:model="inspection_batch_id"><option value="">Select batch</option>@foreach ($data['batches'] ?? [] as $batch)<option value="{{ $batch['id'] }}">{{ $batch['name'] }}</option>@endforeach</select></div>
                <div><label>Student</label><select wire:model="admission_id"><option value="">Select student</option>@foreach ($data['students'] ?? [] as $student)<option value="{{ $student['id'] }}">{{ $student['full_name'] }}</option>@endforeach</select></div>
                <div><label>Company Name</label><input wire:model="company_name"></div>
                <div><label>Job Designation</label><input wire:model="job_designation"></div>
                <div><label>Job Location</label><input wire:model="job_location"></div>
                <div><label>Joining Date</label><input type="date" wire:model="joining_on"></div>
                <div><label>Monthly Salary</label><input wire:model="monthly_salary"></div>
                <div><label>Employment Type</label><input wire:model="employment_type"></div>
                <div><label>Placement Status</label><select wire:model="status">@foreach ($data['statuses'] ?? [] as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</select></div>
                <div><label>&nbsp;</label><button type="submit">Save Placement</button></div>
            </form>
            <form wire:submit="saveRetention" class="ops-form">
                <div><label>Employment Record</label><select wire:model="student_placement_id"><option value="">Select placement</option>@foreach ($data['records'] ?? [] as $record)<option value="{{ $record->id }}">{{ $record->admission?->full_name }} · {{ $record->company_name }}</option>@endforeach</select></div>
                <div><label>Tracking Date</label><input type="date" wire:model="tracked_on"></div>
                <div><label>Employment Status</label><input wire:model="employment_status"></div>
                <div><label>Confirmation Source</label><input wire:model="confirmation_source"></div>
                <div><label>Next Tracking Due</label><input type="date" wire:model="next_tracking_due_on"></div>
                <div><label>Remarks</label><input wire:model="remarks"></div>
                <div><label>&nbsp;</label><button type="submit">Save Retention</button></div>
            </form>
        @endif
        @if ($message)<div class="ops-error">{{ $message }}</div>@endif
        <div class="ops-grid">
            @forelse ($data['records'] ?? [] as $record)
                <div class="ops-card">
                    <strong>{{ $record->admission?->full_name }}</strong>
                    <p>{{ $record->company_name }} · {{ $record->job_designation }}</p>
                    <p>{{ $record->status }} · Retention records: {{ $record->retentionRecords?->count() ?? 0 }}</p>
                </div>
            @empty
                <div class="ops-card">No placement records are available.</div>
            @endforelse
        </div>
    </div>
</x-filament-panels::page>
