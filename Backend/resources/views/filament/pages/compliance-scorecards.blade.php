<x-filament-panels::page>
    <div style="display:grid;gap:12px;">
        @forelse ($this->records() as $score)
            <div style="background:#fff;border:1px solid #E4E8EC;border-radius:16px;padding:16px;color:#18374D;">
                <strong>{{ $score->inspection?->center?->name }}</strong>
                <p>{{ $score->inspection?->reference_number }} · {{ $score->score_scope }} · {{ $score->stage_code }}</p>
                <p>Applicable {{ $score->applicable_count }} · Compliant {{ $score->compliant_count }} · Non-Compliant {{ $score->non_compliant_count }}</p>
                <p>Not Applicable {{ $score->not_applicable_count }} · Not Yet Due {{ $score->not_yet_due_count }} · Not Verified {{ $score->not_verified_count }}</p>
                <p>Internal Compliance Score: {{ $score->scorable ? $score->compliance_percentage.'%' : 'Not Scorable' }}</p>
                <p>{{ $score->calculation['formula'] ?? '' }} · {{ $score->calculation['numerator'] ?? 0 }}/{{ $score->calculation['denominator'] ?? 0 }}</p>
            </div>
        @empty
            <div style="background:#fff;border-radius:16px;padding:16px;">Not Inspected</div>
        @endforelse
    </div>
</x-filament-panels::page>
