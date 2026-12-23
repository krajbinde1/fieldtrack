<x-filament-panels::page>
    @include('filament.partials.ops-theme')
    @php $data = $this->payload(); $metrics = $data['metrics'] ?? []; @endphp
    <div class="ops-wrap">
        <div class="ops-note">Student Dashboard. Assigned-centre permissions apply. Full names and stages wrap.</div>
        <form class="ops-form">
            <div><label>Centre</label><select wire:model.live="center_id"><option value="">All centres</option>@foreach ($data['centres'] ?? [] as $centre)<option value="{{ $centre->id }}">{{ $centre->name }}</option>@endforeach</select></div>
            <div><label>Project / Scheme</label><select wire:model.live="scheme_id"><option value="">All projects</option>@foreach ($data['schemes'] ?? [] as $scheme)<option value="{{ $scheme->id }}">{{ $scheme->name }}</option>@endforeach</select></div>
            <div><label>Batch</label><select wire:model.live="batch_id"><option value="">All batches</option>@foreach ($data['batches'] ?? [] as $batch)<option value="{{ $batch->id }}">{{ $batch->name }}</option>@endforeach</select></div>
            <div><label>Trade</label><select wire:model.live="trade"><option value="">All trades</option>@foreach ($data['trades'] ?? [] as $trade)<option value="{{ $trade }}">{{ $trade }}</option>@endforeach</select></div>
            <div><label>Student Status</label><select wire:model.live="student_status"><option value="">All statuses</option>@foreach ($data['statuses'] ?? [] as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</select></div>
            <div><label>Residential</label><select wire:model.live="is_residential"><option value="">All</option><option value="1">Residential</option><option value="0">Non-Residential</option></select></div>
        </form>
        <div class="ops-kpis">
            @foreach ($metrics as $key => $value)
                <div class="ops-kpi"><span>{{ str_replace('_', ' ', $key) }}</span><strong>{{ is_scalar($value) ? $value : '—' }}</strong></div>
            @endforeach
        </div>
    </div>
</x-filament-panels::page>
