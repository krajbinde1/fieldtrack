<x-filament-panels::page>
    @include('filament.partials.ops-theme')
    @php $data = $this->payload(); $metrics = $data['metrics'] ?? []; @endphp
    <div class="ops-wrap">
        <div class="ops-note">Batches use the same stage source as Centre Inspection. Full batch, centre, trade and stage names wrap. Capacity, duration and due dates must come from verified project requirements.</div>
        <div class="ops-kpis">
            @foreach ($metrics as $key => $value)
                <div class="ops-kpi"><span>{{ str_replace('_', ' ', $key) }}</span><strong>{{ is_scalar($value) ? $value : '—' }}</strong></div>
            @endforeach
        </div>
        @if (!empty($data['can_manage']))
            <form wire:submit="createBatch" class="ops-form">
                <div><label>Centre</label><select wire:model="center_id"><option value="">Select centre</option>@foreach ($data['centres'] ?? [] as $centre)<option value="{{ $centre->id }}">{{ $centre->name }}</option>@endforeach</select></div>
                <div><label>Scheme Version</label><input wire:model="scheme_version"></div>
                <div><label>Trade Full Name</label><input wire:model="trade_name"></div>
                <div><label>QP Code</label><input wire:model="qp_code"></div>
                <div><label>Batch Full Name</label><input wire:model="name"></div>
                <div><label>Batch Number</label><input wire:model="batch_number"></div>
                <div><label>Approved Capacity</label><input type="number" wire:model="approved_capacity"></div>
                <div><label>Start Date</label><input type="date" wire:model="start_date"></div>
                <div><label>Scheduled Completion</label><input type="date" wire:model="scheduled_completion_date"></div>
                <div><label>Training Hours</label><input type="number" wire:model="training_hours"></div>
                <div><label>Assigned Trainer</label><select wire:model="trainer_id"><option value="">Select trainer</option>@foreach ($data['trainers'] ?? [] as $trainer)<option value="{{ $trainer->id }}">{{ $trainer->full_name }}</option>@endforeach</select></div>
                <div><label>OJT Applicable</label><select wire:model="has_ojt"><option value="1">Yes</option><option value="0">No</option></select></div>
                <div><label>OJT Start</label><input type="date" wire:model="ojt_start_date"></div>
                <div><label>OJT End</label><input type="date" wire:model="ojt_end_date"></div>
                <div><label>Assessment Schedule</label><input type="date" wire:model="assessment_scheduled_on"></div>
                <div><label>Placement Due</label><input type="date" wire:model="placement_due_on"></div>
                <div><label>Retention Due</label><input type="date" wire:model="post_placement_due_on"></div>
                <div><label>Residential Mix</label><select wire:model="residential_mix"><option value="non_residential">Non-Residential</option><option value="residential">Residential</option><option value="mixed">Mixed</option></select></div>
                <div><label>&nbsp;</label><button type="submit">Create Batch</button></div>
            </form>
        @endif
        @if ($message)<div class="ops-error">{{ $message }}</div>@endif
        <div class="ops-grid">
            @forelse ($data['batches'] ?? [] as $batch)
                <div class="ops-card">
                    <strong>{{ $batch['name'] }}</strong>
                    <p>{{ $batch['centre'] }} · {{ $batch['trade_name'] }}</p>
                    <span class="ops-badge" style="background: {{ $batch['stage_style']['background'] }}; color: {{ $batch['stage_style']['color'] }};">{{ $batch['stage_label'] }}</span>
                    <p>Batch Number: {{ $batch['batch_number'] ?? '—' }}</p>
                    <p><a href="{{ url('/admin/student-batches/batch-detail?batch='.$batch['id']) }}">Open batch detail</a></p>
                </div>
            @empty
                <div class="ops-card">No batches are available for the assigned centres.</div>
            @endforelse
        </div>
    </div>
</x-filament-panels::page>
