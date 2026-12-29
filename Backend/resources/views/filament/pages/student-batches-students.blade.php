<x-filament-panels::page>
    @include('filament.partials.ops-theme')
    @php $data = $this->payload(); $metrics = $data['metrics'] ?? []; @endphp
    <div class="ops-wrap">
        <div class="ops-note">Students. Assigned-centre permissions apply. Full names and stages wrap.</div>
        <div class="ops-kpis">
            <div class="ops-kpi"><span>Total students</span><strong>{{ $metrics['total_students'] ?? 0 }}</strong></div>
            <div class="ops-kpi"><span>Active students</span><strong>{{ $metrics['active_students'] ?? 0 }}</strong></div>
            <div class="ops-kpi"><span>Confirmed admissions</span><strong>{{ $metrics['total_students'] ?? 0 }}</strong></div>
        </div>
        <div class="ops-grid">
            @forelse ($data['students'] ?? [] as $student)
                <div class="ops-card">
                    <strong>{{ $student['full_name'] }}</strong>
                    <p>{{ $student['centre'] }} · {{ $student['project'] }}</p>
                    <p>{{ $student['batch'] ?? 'Not assigned' }} · {{ $student['trade'] }}</p>
                    <p>{{ $student['student_status'] }} · {{ $student['residential'] ? 'Residential' : 'Non-Residential' }}</p>
                    <p><a href="{{ url('/admin/student-batches/student-profile?admission='.$student['id']) }}">Open student profile</a></p>
                </div>
            @empty
                <div class="ops-card">No confirmed Admission records are available for the assigned centres.</div>
            @endforelse
        </div>
    </div>
</x-filament-panels::page>
