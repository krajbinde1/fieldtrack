<x-filament-panels::page>
    @include('filament.partials.ops-theme')
    @php
        $data = $this->payload();
        $metrics = $data['metrics'] ?? [];
        $labels = [
            'total_units' => 'Total Asset Units',
            'total_purchase_value' => 'Total Purchase Value',
            'working' => 'Working',
            'non_working' => 'Non-Working',
            'under_repair' => 'Under Repair',
            'allocated' => 'Allocated',
            'transfer_pending' => 'Transfer Pending',
            'warranty_expiring' => 'Warranty Expiring',
        ];
    @endphp
    <div class="ops-wrap">
        <div class="ops-note">Asset Dashboard. Assigned-centre permissions apply. Allocation stays separate from condition counts.</div>
        <div class="ops-kpis">
            @foreach ($labels as $key => $label)
                <div class="ops-kpi"><span>{{ $label }}</span><strong>{{ $key === 'total_purchase_value' ? '₹'.number_format((float) ($metrics[$key] ?? 0), 2) : ($metrics[$key] ?? 0) }}</strong></div>
            @endforeach
        </div>
        @if (!empty($data['note']))
            <div class="ops-note">{{ $data['note'] }}</div>
        @endif
    </div>
</x-filament-panels::page>
