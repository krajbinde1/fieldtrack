<x-filament-panels::page>
    <div style="display:grid;gap:12px;font-family:'Noto Sans Devanagari', Poppins, sans-serif;color:#18374D;">
        @forelse ($this->records() as $inspection)
            @php
                $score = $inspection->scores->firstWhere('score_scope', 'overall_centre');
                $completed = $inspection->status === 'submitted';
            @endphp
            <div style="background:#fff;border:1px solid #E4E8EC;border-radius:16px;padding:16px;">
                <strong>{{ $inspection->center?->name }}</strong>
                <p>{{ optional($inspection->submitted_at ?? $inspection->started_at)?->format('d F Y') }} · {{ $inspection->scope === 'selected_batch' ? 'Individual Batch Inspection' : ($inspection->scope === 'common_centre' ? 'Common Centre Inspection' : 'Complete Centre Inspection') }}</p>
                <p>{{ $inspection->inspector?->name }} · {{ $inspection->inspector_designation }}</p>
                <p>{{ $inspection->basic_details['centre_stage'] ?? $inspection->center?->centre_stage }}</p>
                <p>{{ $completed ? ($score?->scorable ? $score->compliance_percentage.'%' : 'Not Scorable') : 'Inspection in Progress' }} · DDU-GKY 2.0 Maharashtra Compliance</p>
                <p>{{ $completed ? 'Completed' : 'Inspection in Progress' }}</p>
                @if ($completed)
                    <a href="{{ url('/admin/centre-inspection/scorecard/'.$inspection->id) }}">View Report</a>
                    ·
                    <a href="{{ route('admin.inspection.pdf', $inspection) }}" target="_blank">Share PDF</a>
                @endif
            </div>
        @empty
            <div style="background:#fff;border-radius:16px;padding:16px;">Not Inspected</div>
        @endforelse
    </div>
</x-filament-panels::page>
