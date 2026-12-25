<x-filament-panels::page>
    <div style="display:grid;gap:12px;font-family:'Noto Sans Devanagari', Poppins, sans-serif;color:#18374D;">
        @forelse ($this->records() as $inspection)
            @php
                $score = $inspection->scores->firstWhere('score_scope', 'overall_centre');
                $completed = $inspection->isFinalized();
                $submitted = $completed || filled($inspection->submitted_at);
                $completion = $submitted ? null : app(\App\Services\Inspection\InspectionCompletionService::class)->summarize($inspection);
                $canOpenScorecard = $completed || in_array($inspection->status, ['pending_qa_verification', 'pending_coordinator_review'], true);
            @endphp
            <div style="background:#fff;border:1px solid #E4E8EC;border-radius:16px;padding:16px;">
                <strong>{{ $inspection->center?->name }}</strong>
                <p>{{ optional($inspection->submitted_at ?? $inspection->started_at)?->format('d F Y') }} · {{ $inspection->scope === 'selected_batch' ? 'Individual Batch Inspection' : ($inspection->scope === 'common_centre' ? 'Common Centre Inspection' : 'Complete Centre Inspection') }}</p>
                <p>{{ $inspection->inspector?->name }} · {{ $inspection->inspector_designation }}</p>
                <p>{{ $inspection->basic_details['centre_stage'] ?? $inspection->center?->centre_stage }}</p>
                <p>{{ $submitted ? (($score?->scorable ? $score->compliance_percentage.'%' : 'Not Scorable').' · DDU-GKY 2.0 Maharashtra Compliance') : ('Inspection Completion: '.($completion['percentage'] ?? 0).'% · '.($completion['completed'] ?? 0).' of '.($completion['total'] ?? 0).' answered') }}</p>
                <p>{{ $completed ? 'Completed' : ($inspection->status === 'pending_qa_verification' || $inspection->status === 'pending_coordinator_review' ? \App\Support\Inspection\InspectionCatalog::statusLabel($inspection->status) : 'Inspection in Progress') }}</p>
                @if ($canOpenScorecard)
                    <a href="{{ url('/admin/centre-inspection/scorecard/'.$inspection->id) }}">{{ $completed ? 'View Report' : 'Open Review' }}</a>
                    @if ($completed)
                        ·
                        <a href="{{ route('admin.inspection.pdf', $inspection) }}" target="_blank">Share PDF</a>
                    @endif
                @elseif (! $submitted)
                    <a href="{{ url('/admin/centre-inspection/conduct/'.$inspection->id) }}">Resume Inspection</a>
                    ·
                    <a href="{{ url('/admin/centre-inspection/scorecard/'.$inspection->id) }}">View Draft Report</a>
                @endif
            </div>
        @empty
            <div style="background:#fff;border-radius:16px;padding:16px;">Not Inspected</div>
        @endforelse
    </div>
</x-filament-panels::page>
