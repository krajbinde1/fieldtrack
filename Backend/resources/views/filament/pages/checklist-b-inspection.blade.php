<x-filament-panels::page>
    @php $master = $this->master(); @endphp
    <style>
        .cb-wrap { font-family: 'Noto Sans Devanagari', Poppins, sans-serif; color: #18374D; }
        .cb-card { background:#fff; border:1px solid #E4E8EC; border-radius:16px; padding:16px; margin-bottom:12px; }
        .cb-q { white-space: normal; line-height: 1.6; }
    </style>
    <div class="cb-wrap">
        <div class="cb-card">
            <p>DDU-GKY 2.0 Maharashtra Compliance Inspection · Version {{ $master['version'] }}</p>
            <p>Unified Checklist B · {{ $master['total'] }} Marathi parameters · one inspection · one Internal Compliance Score</p>
            <p>All applicable parameters are available for internal inspection. Source references and verification status remain in the backend master for administrative records. This is not an official government-issued grade.</p>
        </div>
        @foreach ($master['parameters'] as $parameter)
            <div class="cb-card">
                <strong>{{ $parameter->code }}</strong>
                <span>{{ $parameter->section?->name_mr }}</span>
                <p class="cb-q">{{ $parameter->question_mr }}</p>
                <p class="cb-q" style="color:#64748B;">{{ $parameter->question_en }}</p>
                <p>{{ $parameter->source_clause }} · {{ $parameter->source_status }}</p>
            </div>
        @endforeach
    </div>
</x-filament-panels::page>
