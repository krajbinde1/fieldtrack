<x-filament-panels::page>
    @include('filament.partials.ops-theme')
    @php $data = $this->payload(); @endphp
    <div class="ops-wrap">
        <div class="ops-note">{{ $data['note'] ?? '' }}</div>
        @if (!empty($data['can_manage']))
            <form wire:submit="saveAssessment" class="ops-form">
                <div><label>Batch</label><select wire:model="inspection_batch_id"><option value="">Select batch</option>@foreach ($data['batches'] ?? [] as $batch)<option value="{{ $batch['id'] }}">{{ $batch['name'] }}</option>@endforeach</select></div>
                <div><label>Student</label><select wire:model="admission_id"><option value="">Select student</option>@foreach ($data['students'] ?? [] as $student)<option value="{{ $student['id'] }}">{{ $student['full_name'] }}</option>@endforeach</select></div>
                <div><label>Assessment Type</label><input wire:model="assessment_type"></div>
                <div><label>Assessment Agency</label><input wire:model="assessment_agency"></div>
                <div><label>Scheduled Date</label><input type="date" wire:model="scheduled_on"></div>
                <div><label>Actual Date</label><input type="date" wire:model="actual_on"></div>
                <div><label>Marks</label><input wire:model="marks"></div>
                <div><label>Result</label><input wire:model="result"></div>
                <div><label>Assessment Status</label><select wire:model="status">@foreach ($data['statuses'] ?? [] as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</select></div>
                <div><label>&nbsp;</label><button type="submit">Save Assessment</button></div>
            </form>
            <form wire:submit="saveCertification" class="ops-form">
                <div><label>Student</label><select wire:model="admission_id"><option value="">Select student</option>@foreach ($data['students'] ?? [] as $student)<option value="{{ $student['id'] }}">{{ $student['full_name'] }}</option>@endforeach</select></div>
                <div><label>Assessment Record</label><select wire:model="student_assessment_id"><option value="">Select passed assessment</option>@foreach ($data['assessments'] ?? [] as $assessment)<option value="{{ $assessment->id }}">{{ $assessment->admission?->full_name }} · Attempt {{ $assessment->attempt_number }} · {{ $assessment->status }}</option>@endforeach</select></div>
                <div><label>Certification Agency</label><input wire:model="certification_agency"></div>
                <div><label>Certificate Number</label><input wire:model="certificate_number"></div>
                <div><label>Issue Date</label><input type="date" wire:model="issued_on"></div>
                <div><label>Verification Status</label><select wire:model="verification_status"><option value="pending">Pending</option><option value="verified">Verified</option></select></div>
                <div><label>&nbsp;</label><button type="submit">Save Certification</button></div>
            </form>
        @endif
        @if ($message)<div class="ops-error">{{ $message }}</div>@endif
        <div class="ops-grid">
            @forelse ($data['assessments'] ?? [] as $record)
                <div class="ops-card">
                    <strong>{{ $record->admission?->full_name }}</strong>
                    <p>Attempt {{ $record->attempt_number }} · {{ $record->status }} · {{ $record->result }}</p>
                </div>
            @empty
                <div class="ops-card">No assessment records are available.</div>
            @endforelse
        </div>
        <div class="ops-grid">
            @foreach ($data['certifications'] ?? [] as $record)
                <div class="ops-card">
                    <strong>{{ $record->admission?->full_name }}</strong>
                    <p>{{ $record->certificate_number ?? 'Pending certificate' }} · {{ $record->verification_status }}</p>
                </div>
            @endforeach
        </div>
    </div>
</x-filament-panels::page>
