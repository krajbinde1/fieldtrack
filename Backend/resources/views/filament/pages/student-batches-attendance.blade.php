<x-filament-panels::page>
    @include('filament.partials.ops-theme')
    @php $data = $this->payload(); $metrics = $data['metrics'] ?? []; @endphp
    <div class="ops-wrap">
        <div class="ops-note">{{ $data['note'] ?? 'Student Attendance' }}</div>
        <div class="ops-kpis">
            @foreach ($metrics as $key => $value)
                <div class="ops-kpi"><span>{{ str_replace('_', ' ', $key) }}</span><strong>{{ is_scalar($value) ? $value : '—' }}</strong></div>
            @endforeach
        </div>
        @if (!empty($data['can_record']))
            <form wire:submit="recordAttendance" class="ops-form">
                <div><label>Batch</label><select wire:model="inspection_batch_id"><option value="">Select batch</option>@foreach ($data['batches'] ?? [] as $batch)<option value="{{ $batch['id'] }}">{{ $batch['name'] }} · {{ $batch['centre'] }}</option>@endforeach</select></div>
                <div><label>Student</label><select wire:model="admission_id"><option value="">Select student</option>@foreach ($data['students'] ?? [] as $student)<option value="{{ $student['id'] }}">{{ $student['full_name'] }}</option>@endforeach</select></div>
                <div><label>Date</label><input type="date" wire:model="attendance_date"></div>
                <div><label>Status</label><select wire:model="status"><option value="present">Present</option><option value="absent">Absent</option></select></div>
                <div><label>Source</label><select wire:model="source"><option value="internal">Internally recorded</option><option value="imported">Officially imported</option></select></div>
                <div><label>Correction Reason</label><input wire:model="reason"></div>
                <div><label>&nbsp;</label><button type="submit">Save attendance</button></div>
            </form>
        @endif
        @if ($message)<div class="ops-error">{{ $message }}</div>@endif
        <div class="ops-grid">
            @forelse ($data['records'] ?? [] as $record)
                <div class="ops-card">
                    <strong>{{ $record->admission?->full_name }}</strong>
                    <p>{{ optional($record->attendance_date)?->toDateString() }} · {{ $record->status }}</p>
                    <p>Source: {{ $record->source === 'imported' ? 'Officially imported' : 'Internally recorded' }}</p>
                </div>
            @empty
                <div class="ops-card">No student attendance records are available.</div>
            @endforelse
        </div>
    </div>
</x-filament-panels::page>
