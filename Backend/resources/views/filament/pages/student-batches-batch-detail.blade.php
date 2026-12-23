<x-filament-panels::page>
    @include('filament.partials.ops-theme')
    @php $data = $this->payload(); $batch = $data['batch'] ?? []; @endphp
    <div class="ops-wrap">
        <div class="ops-card">
            <strong>{{ $batch['centre_name'] ?? $batch['centre'] ?? '' }}</strong>
            <p>{{ $batch['centre_stage'] ?? '' }}</p>
            <p>{{ $batch['name'] ?? '' }} · {{ $batch['batch_number'] ?? '' }} · {{ $batch['trade_name'] ?? '' }}</p>
            <span class="ops-badge" style="background: {{ $batch['stage_style']['background'] ?? '#E5EBF5' }}; color: {{ $batch['stage_style']['color'] ?? '#435C85' }};">{{ $batch['stage_label'] ?? '' }}</span>
            <p>Capacity {{ $batch['approved_capacity'] ?? '—' }} · Enrolled {{ $batch['enrolled_students'] ?? 0 }} · Active {{ $batch['active_students'] ?? 0 }}</p>
            <p>Trainers: {{ collect($batch['trainers'] ?? [])->pluck('name')->implode(', ') ?: '—' }}</p>
            <p>Start {{ $batch['start_date'] ?? '—' }} · Expected completion {{ $batch['scheduled_completion_date'] ?? '—' }}</p>
            <p>Today {{ $batch['today_present'] ?? 0 }}/{{ $batch['today_expected'] ?? 0 }} · Attendance {{ $batch['attendance_percentage'] ?? '—' }}%</p>
            <p>Latest Applicable Inspection Score: {{ $batch['latest_inspection_score'] ?? 'Not Inspected' }} · {{ $batch['latest_inspection_score_label'] ?? 'DDU-GKY 2.0 Maharashtra Compliance' }}</p>
        </div>
        @if ($message)<div class="ops-error">{{ $message }}</div>@endif
        @if (!empty($data['can_manage']))
            <form wire:submit="assignStudents" class="ops-section">
                <h2>Assign eligible students</h2>
                @forelse ($data['eligible_students'] ?? [] as $student)
                    <label class="ops-check"><input type="checkbox" wire:model="admission_ids" value="{{ $student['id'] }}"> {{ $student['full_name'] }}</label>
                @empty
                    <p>No eligible unassigned students are available.</p>
                @endforelse
                <div class="ops-actions"><button type="submit">Assign selected students</button></div>
            </form>
            <form wire:submit="changeStage" class="ops-form">
                <div><label>Batch Stage</label><select wire:model="stage">@foreach ($data['stages'] ?? [] as $key => $stage)<option value="{{ $key }}">{{ $stage['label'] }}</option>@endforeach</select></div>
                <div><label>Reason</label><input wire:model="reason"></div>
                <div><label>&nbsp;</label><button type="submit">Update stage</button></div>
            </form>
        @endif
        <div class="ops-section"><h2>Students</h2>
            <div class="ops-grid">
                @forelse ($data['students'] ?? [] as $student)
                    <div class="ops-card">
                        <strong>{{ $student['full_name'] }}</strong>
                        <p>{{ $student['enrollment_status'] }} · {{ $student['progress_stage'] }}</p>
                    </div>
                @empty
                    <div class="ops-card">No students are assigned to this batch.</div>
                @endforelse
            </div>
        </div>
        <div class="ops-section"><h2>Attendance</h2>
            @forelse ($data['attendance'] ?? [] as $record)
                <p>{{ $record->admission_id }} · {{ optional($record->attendance_date)?->toDateString() }} · {{ $record->status }}</p>
            @empty
                <p>No attendance records.</p>
            @endforelse
        </div>
        <div class="ops-section"><h2>Entitlements</h2>
            @forelse ($data['entitlements'] ?? [] as $record)
                <p>{{ $record->type?->name }} · {{ $record->distributed_quantity }}</p>
            @empty
                <p>No entitlement records.</p>
            @endforelse
        </div>
        <div class="ops-section"><h2>OJT</h2>
            @forelse ($data['ojt'] ?? [] as $record)
                <p>{{ $record->company_name ?? '—' }} · {{ $record->status }}</p>
            @empty
                <p>No OJT records.</p>
            @endforelse
        </div>
        <div class="ops-section"><h2>Assessment & Certification</h2>
            @forelse ($data['assessments'] ?? [] as $record)
                <p>Attempt {{ $record->attempt_number }} · {{ $record->status }}</p>
            @empty
                <p>No assessment records.</p>
            @endforelse
        </div>
        <div class="ops-section"><h2>Placement & Retention</h2>
            @forelse ($data['placements'] ?? [] as $record)
                <p>{{ $record->company_name }} · {{ $record->status }}</p>
            @empty
                <p>No placement records.</p>
            @endforelse
        </div>
        <div class="ops-section"><h2>Inspection History</h2>
            @forelse ($data['inspections'] ?? [] as $inspection)
                <p>{{ $inspection->reference_number }} · {{ $inspection->status }}</p>
            @empty
                <p>No inspection history.</p>
            @endforelse
        </div>
        <div class="ops-section"><h2>Stage History</h2>
            @forelse ($data['stage_history'] ?? [] as $history)
                <p>{{ $history->from_stage }} → {{ $history->to_stage }} · {{ $history->reason }}</p>
            @empty
                <p>No stage changes recorded.</p>
            @endforelse
        </div>
    </div>
</x-filament-panels::page>
