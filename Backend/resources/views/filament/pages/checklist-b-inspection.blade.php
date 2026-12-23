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
            <p>Master parameters: {{ $master['total'] }} · Active verified: {{ $master['active'] }} · Draft SOP confirmation pending: {{ $master['draft'] }}</p>
            <p>132 is the ERP master parameter count, not an official government-prescribed question count. Draft SOP parameters remain inactive until applicability is confirmed.</p>
        </div>
        @foreach ($master['parameters'] as $parameter)
            <div class="cb-card">
                <strong>{{ $parameter->code }}</strong>
                <span>{{ $parameter->section?->name_mr }}</span>
                <p class="cb-q">{{ $parameter->question_mr }}</p>
                <p class="cb-q" style="color:#64748B;">{{ $parameter->question_en }}</p>
                <p>{{ $parameter->source_clause }} · {{ $parameter->source_status }} · {{ $parameter->enabled ? 'Enabled' : 'Disabled' }}</p>
            </div>
        @endforeach
    </div>
</x-filament-panels::page>
