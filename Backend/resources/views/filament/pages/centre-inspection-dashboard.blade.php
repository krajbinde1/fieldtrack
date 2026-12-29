<x-filament-panels::page>
    @php
        $data = $this->dashboard();
        $centres = $data['centres'] ?? [];
    @endphp
    <style>
        .ci-wrap { font-family: 'Noto Sans Devanagari', Poppins, sans-serif; color: #18374D; }
        .ci-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 12px; }
        .ci-card { background: #fff; border: 1px solid #E4E8EC; border-radius: 16px; padding: 16px; }
        .ci-badge { display: inline-flex; align-items: center; gap: 6px; padding: 6px 10px; border-radius: 999px; font-weight: 700; white-space: normal; }
        .ci-score { display: flex; align-items: center; gap: 12px; margin: 12px 0; }
        .ci-ring { width: 64px; height: 64px; border-radius: 999px; border: 6px solid #287D80; display: flex; align-items: center; justify-content: center; font-weight: 700; color: #18374D; }
        .ci-actions { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 12px; }
        .ci-actions a, .ci-actions button { border: 0; border-radius: 10px; padding: 8px 12px; font-weight: 700; text-decoration: none; cursor: pointer; }
        .ci-primary { background: #287D80; color: #fff; }
        .ci-secondary { background: #E8EEF2; color: #18374D; }
        .ci-name { margin: 0 0 8px; white-space: normal; overflow-wrap: anywhere; }
    </style>
    <div class="ci-wrap">
        <div class="ci-actions" style="margin-bottom: 16px;">
            @unless (auth()->user()?->isAdmin())
            <a class="{{ in_array(($data['inspection_type'] ?? 'regular'), ['pre_training', 'per', 'training_centre_dd', 'residential_dd'], true) ? 'ci-primary' : 'ci-secondary' }}" href="{{ url('/admin/centre-inspection/pre-training') }}">Pre-Training Readiness</a>
            <a class="{{ ($data['inspection_type'] ?? 'regular') === 'regular' ? 'ci-primary' : 'ci-secondary' }}" href="{{ url('/admin/centre-inspection') }}">Regular Centre Inspection</a>
            @endunless
            @if (in_array(($data['inspection_type'] ?? ''), ['pre_training', 'per', 'training_centre_dd', 'residential_dd'], true))
                <a class="{{ ($data['inspection_type'] ?? '') === 'per' ? 'ci-primary' : 'ci-secondary' }}" href="{{ url('/admin/centre-inspection/pre-training?inspection_type=per') }}">Project Execution Readiness (PER)</a>
                <a class="{{ ($data['inspection_type'] ?? '') === 'training_centre_dd' ? 'ci-primary' : 'ci-secondary' }}" href="{{ url('/admin/centre-inspection/pre-training?inspection_type=training_centre_dd') }}">Due Diligence of Training Centre</a>
                <a class="{{ ($data['inspection_type'] ?? '') === 'residential_dd' ? 'ci-primary' : 'ci-secondary' }}" href="{{ url('/admin/centre-inspection/pre-training?inspection_type=residential_dd') }}">Due Diligence of Residential Facilities</a>
            @endif
        </div>
        <p>DDU-GKY 2.0 Maharashtra Compliance</p>
        <div class="ci-grid">
            @forelse ($centres as $centre)
                <div class="ci-card">
                    <h3 class="ci-name">{{ $centre['name'] }}</h3>
                    <span class="ci-badge" style="background: {{ $centre['stage_style']['background'] }}; color: {{ $centre['stage_style']['color'] }};">{{ $centre['stage_label'] }}</span>
                    <div class="ci-score">
                        <div class="ci-ring">{{ $centre['latest_compliance'] !== null ? rtrim(rtrim(number_format((float) $centre['latest_compliance'], 2, '.', ''), '0'), '.').'%' : '—' }}</div>
                        <div>
                            @if (($centre['inspection_status'] ?? '') === 'Not Inspected')
                                <strong>Not Inspected</strong>
                            @elseif (($centre['score_kind'] ?? '') === 'completion')
                                <strong>Inspection Completion</strong>
                            @elseif (in_array($centre['compliance_label'], ['Not Scorable', 'Partial inspection recorded'], true))
                                <strong>{{ $centre['compliance_label'] }}</strong>
                            @endif
                            <div>{{ ($centre['score_kind'] ?? '') === 'completion' ? 'Inspection Completion' : 'DDU-GKY 2.0 Maharashtra Compliance' }}</div>
                            @if (($centre['score_kind'] ?? '') === 'completion' && !empty($centre['total_master_questions']))
                                <div>{{ $centre['completed_master_questions'] ?? 0 }} of {{ $centre['total_master_questions'] }} answered</div>
                            @elseif (($centre['score_kind'] ?? '') === 'compliance')
                                <div>Inspection Completion: {{ $centre['completion_percentage'] ?? 100 }}%</div>
                            @endif
                        </div>
                    </div>
                    <p>{{ $centre['inspection_type_label'] ?? 'Regular Centre Inspection' }}</p>
                    <p>Last Inspection: {{ $centre['last_inspection_date'] ?? '—' }}</p>
                    @if (!empty($centre['last_inspector_name']))
                        <p>Inspector: {{ $centre['last_inspector_name'] }} · {{ $centre['last_inspector_role'] }}</p>
                    @endif
                    @if (($centre['inspection_status'] ?? '') !== 'Not Inspected')
                        <p>{{ $centre['inspection_status'] }}</p>
                    @endif
                    <div class="ci-actions">
                        @if (!empty($centre['can_open_review']))
                            <a class="ci-primary" href="{{ url('/admin/centre-inspection/scorecard/'.$centre['review_inspection_id']) }}">Open Review</a>
                        @endif
                        @if (!empty($centre['can_view_report']))
                            <a class="ci-secondary" href="{{ url('/admin/centre-inspection/scorecard/'.$centre['last_inspection_id']) }}">View Report</a>
                            <a class="ci-secondary" href="{{ route('admin.inspection.pdf', $centre['last_inspection_id']) }}" target="_blank">View PDF</a>
                            <a class="ci-secondary" href="{{ route('admin.inspection.pdf', $centre['last_inspection_id']) }}">Download PDF</a>
                        @endif
                        @if (!empty($centre['can_continue']))
                            <a class="ci-primary" href="{{ url('/admin/centre-inspection/conduct/'.$centre['draft_inspection_id']) }}">Resume Inspection</a>
                        @elseif (!empty($centre['can_start']))
                            <a class="ci-primary" href="{{ url('/admin/centre-inspection/start/'.$centre['id'].'?inspection_type='.($centre['inspection_type'] ?? 'regular')) }}">{{ $centre['start_label'] ?? 'Start Inspection' }}</a>
                        @endif
                        @if (!empty($centre['can_view_draft_report']))
                            <a class="ci-secondary" href="{{ url('/admin/centre-inspection/scorecard/'.$centre['draft_inspection_id']) }}">View Draft Report</a>
                        @endif
                        <a class="ci-secondary" href="{{ url('/admin/centre-inspection/history?center_id='.$centre['id']) }}">Inspection History</a>
                    </div>
                </div>
            @empty
                <div class="ci-card">No authorised centres are available.</div>
            @endforelse
        </div>
        @if (!empty($data['history']) && auth()->user()?->isAdmin())
            <h2 style="margin:16px 0 8px;">Inspection History</h2>
            <div class="ci-grid">
                @foreach ($data['history'] as $inspection)
                    @php $score = $inspection->scores->firstWhere('score_scope', 'overall_centre'); @endphp
                    <div class="ci-card">
                        <strong>{{ $inspection->center?->name }}</strong>
                        <p>{{ optional($inspection->submitted_at ?? $inspection->started_at)?->format('d M Y') }} · {{ $inspection->inspection_type ?? $inspection->scope }}</p>
                        <p>{{ $inspection->status }} · {{ $score?->compliance_percentage !== null ? $score->compliance_percentage.'%' : '—' }}</p>
                        <a href="{{ url('/admin/centre-inspection/scorecard/'.$inspection->id) }}">View Report</a>
                    </div>
                @endforeach
            </div>
        @endif
    </div>
</x-filament-panels::page>
