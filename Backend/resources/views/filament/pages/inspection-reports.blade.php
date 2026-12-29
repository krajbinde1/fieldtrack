<x-filament-panels::page>
    <div style="display:grid;gap:10px;">
        @forelse ($this->records() as $inspection)
            @php
                $score = $inspection->scores->firstWhere('score_scope', 'overall_centre');
                $openActions = $inspection->correctiveActions->where('status', '!=', 'resolved')->count();
            @endphp
            <div style="background:#fff;border:1px solid #E4E8EC;border-radius:10px;padding:10px 12px;color:#18374D;">
                <strong>{{ $inspection->center?->name }}</strong>
                <p>{{ optional($inspection->submitted_at)->format('d M Y') }} · {{ $inspection->inspection_type ?? $inspection->scope }} · {{ $inspection->reference_number }}</p>
                <p>Compliance: {{ $score?->scorable ? $score->compliance_percentage.'%' : '—' }} · Corrective actions: {{ $openActions }} open / {{ $inspection->correctiveActions->count() }} total</p>
                <a href="{{ url('/admin/centre-inspection/scorecard/'.$inspection->id) }}">View Report</a>
                ·
                <a href="{{ route('admin.inspection.pdf', $inspection) }}" target="_blank">PDF download</a>
                ·
                <a href="{{ url('/admin/centre-inspection/corrective-actions') }}">Corrective Actions</a>
            </div>
        @empty
            <div style="background:#fff;border-radius:10px;padding:12px;">Not Inspected</div>
        @endforelse
    </div>
</x-filament-panels::page>
