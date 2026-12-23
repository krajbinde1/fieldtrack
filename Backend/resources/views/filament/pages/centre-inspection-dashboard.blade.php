<x-filament-panels::page>
    @php
        $data = $this->dashboard();
        $metrics = $data['metrics'] ?? [];
        $centres = $data['centres'] ?? [];
        $checklistA = $data['checklist_a'] ?? [];
    @endphp
    <style>
        .ci-wrap { font-family: 'Noto Sans Devanagari', Poppins, sans-serif; color: #18374D; }
        .ci-kpis { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 12px; }
        .ci-kpi, .ci-card { background: #fff; border: 1px solid #E4E8EC; border-radius: 16px; padding: 16px; }
        .ci-kpi strong { display: block; font-size: 1.4rem; }
        .ci-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 12px; margin-top: 16px; }
        .ci-badge { display: inline-flex; align-items: center; gap: 6px; padding: 6px 10px; border-radius: 999px; font-weight: 700; white-space: normal; }
        .ci-note { background: #F7F8F5; border-radius: 12px; padding: 12px; margin: 12px 0; color: #64748B; }
        @media (max-width: 800px) { .ci-kpis { grid-template-columns: 1fr; } }
    </style>
    <div class="ci-wrap">
        <div class="ci-note">Internal Compliance Monitoring. This is not an official government-issued grade. SkillNexus does not replace the Kaushal Bharat Inspection App.</div>
        @if (!empty($checklistA['message']))
            <div class="ci-note">{{ $checklistA['message'] }}</div>
        @endif
        <div class="ci-kpis">
            <div class="ci-kpi"><span>Total Centres</span><strong>{{ $metrics['total_centres'] ?? 0 }}</strong></div>
            <div class="ci-kpi"><span>Inspections Completed</span><strong>{{ $metrics['inspections_completed'] ?? 0 }}</strong></div>
            <div class="ci-kpi"><span>Inspections Pending</span><strong>{{ $metrics['inspections_pending'] ?? 0 }}</strong></div>
            <div class="ci-kpi"><span>Current Overall Compliance</span><strong>{{ $metrics['current_overall_compliance'] !== null ? $metrics['current_overall_compliance'].'%' : 'Not Inspected' }}</strong><small>{{ $metrics['current_overall_compliance_note'] ?? '' }}</small></div>
            <div class="ci-kpi"><span>Open Corrective Actions</span><strong>{{ $metrics['open_corrective_actions'] ?? 0 }}</strong></div>
            <div class="ci-kpi"><span>Overdue Corrective Actions</span><strong>{{ $metrics['overdue_corrective_actions'] ?? 0 }}</strong></div>
        </div>
        <div class="ci-grid">
            @forelse ($centres as $centre)
                <div class="ci-card">
                    <h3 style="margin:0 0 8px; white-space: normal;">{{ $centre['name'] }}</h3>
                    <span class="ci-badge" style="background: {{ $centre['stage_style']['background'] }}; color: {{ $centre['stage_style']['color'] }};">{{ $centre['stage_label'] }}</span>
                    <p>Applicable batches: {{ $centre['batch_count'] }}</p>
                    <p>Latest verified compliance: {{ $centre['compliance_label'] }}</p>
                    <p>Open observations: {{ $centre['open_observations'] }}</p>
                    <p>Last inspection: {{ $centre['last_inspection_date'] ?? 'Not Inspected' }}</p>
                    <p>Scope: {{ $centre['scope'] ?? '—' }}</p>
                </div>
            @empty
                <div class="ci-card">No authorised centres are available.</div>
            @endforelse
        </div>
    </div>
</x-filament-panels::page>
