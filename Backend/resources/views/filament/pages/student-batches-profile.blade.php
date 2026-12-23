<x-filament-panels::page>
    @include('filament.partials.ops-theme')
    @php $data = $this->payload(); $student = $data['student'] ?? []; $personal = $data['personal'] ?? []; $admission = $data['admission'] ?? []; @endphp
    <div class="ops-wrap">
        <div class="ops-card">
            <strong>{{ $personal['full_name'] ?? $student['full_name'] ?? '' }}</strong>
            <p>{{ $admission['centre'] ?? '' }} · {{ $admission['project'] ?? '' }} · {{ $admission['trade'] ?? '' }}</p>
            <p>{{ $admission['batch'] ?? 'Not assigned' }} · {{ $admission['residential'] ?? '' }} · {{ $student['student_status'] ?? '' }}</p>
            <p>Mobile: {{ $personal['mobile'] ?? '—' }} · Parent: {{ $personal['parent_name'] ?? '—' }}</p>
            <p>{{ $personal['address'] ?? '' }} · {{ $personal['village'] ?? '' }} · {{ $personal['taluka'] ?? '' }} · {{ $personal['district'] ?? '' }}</p>
            <p>Education: {{ $personal['education'] ?? '—' }} · Category: {{ $personal['category'] ?? '—' }}</p>
            <p>Admission Number: {{ $admission['admission_number'] ?? '—' }} · {{ $admission['admission_date'] ?? '—' }} · {{ $admission['admission_status'] ?? '' }}</p>
            <p>PIA: {{ $admission['pia'] ?? '—' }} · Scheme: {{ $admission['scheme'] ?? '—' }}</p>
        </div>
        <div class="ops-note">
            @if (($data['hostel']['status'] ?? null) === 'Not Applicable')
                Hostel: Not Applicable
            @else
                Hostel: {{ $data['hostel']['hostel_name'] ?? '—' }} · Room {{ $data['hostel']['room_number'] ?? '—' }} · {{ $data['hostel']['accommodation_status'] ?? '—' }}
            @endif
        </div>
        <div class="ops-section"><h2>Documents</h2>
            @forelse ($data['documents'] ?? [] as $document)
                <p>{{ $document['label'] }} · {{ $document['original_name'] }}@if (!empty($document['sensitive'])) · Restricted @endif</p>
            @empty
                <p>No admission documents are attached.</p>
            @endforelse
        </div>
        <div class="ops-section"><h2>Attendance</h2>
            @forelse ($data['attendance'] ?? [] as $record)
                <p>{{ optional($record->attendance_date)?->toDateString() }} · {{ $record->status }} · {{ $record->source === 'imported' ? 'Officially imported' : 'Internally recorded' }}</p>
            @empty
                <p>No attendance records.</p>
            @endforelse
        </div>
        <div class="ops-section"><h2>Entitlements</h2>
            @forelse ($data['entitlements'] ?? [] as $record)
                <p>{{ $record->type?->name }} · Distributed {{ $record->distributed_quantity }}</p>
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
        <div class="ops-section"><h2>Assessment</h2>
            @forelse ($data['assessments'] ?? [] as $record)
                <p>Attempt {{ $record->attempt_number }} · {{ $record->status }} · {{ $record->result }}</p>
            @empty
                <p>No assessment records.</p>
            @endforelse
        </div>
        <div class="ops-section"><h2>Certification</h2>
            @forelse ($data['certifications'] ?? [] as $record)
                <p>{{ $record->certificate_number ?? 'Pending certificate' }} · {{ $record->verification_status }}</p>
            @empty
                <p>No certification records.</p>
            @endforelse
        </div>
        <div class="ops-section"><h2>Placement</h2>
            @forelse ($data['placements'] ?? [] as $record)
                <p>{{ $record->company_name }} · {{ $record->job_designation }} · {{ $record->status }}</p>
                @foreach ($record->retentionRecords ?? [] as $retention)
                    <p>Retention {{ optional($retention->tracked_on)?->toDateString() }} · {{ $retention->employment_status }}</p>
                @endforeach
            @empty
                <p>No placement records.</p>
            @endforelse
        </div>
        <div class="ops-section"><h2>Outstanding Assets</h2>
            @forelse ($data['outstanding_assets'] ?? [] as $allocation)
                <p>{{ $allocation->asset?->name }} · {{ $allocation->asset?->unique_asset_id }}</p>
            @empty
                <p>No outstanding allocated assets.</p>
            @endforelse
        </div>
        <div class="ops-section"><h2>Inspection Verification History</h2>
            @forelse ($data['inspection_history'] ?? [] as $inspection)
                <p>{{ $inspection->reference_number }} · {{ $inspection->status }}</p>
            @empty
                <p>No inspection verification history.</p>
            @endforelse
        </div>
        <div class="ops-section"><h2>Student Activity History</h2>
            @forelse ($data['activity'] ?? [] as $activity)
                <p>{{ $activity->action }} · {{ optional($activity->created_at)?->toDateTimeString() }}</p>
            @empty
                <p>No activity history.</p>
            @endforelse
        </div>
    </div>
</x-filament-panels::page>
