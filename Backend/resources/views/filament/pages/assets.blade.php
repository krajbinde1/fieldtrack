<x-filament-panels::page>
    @include('filament.partials.ops-theme')
    @php
        $data = $this->payload();
        $metrics = $data['metrics'] ?? [];
        $links = [
            ['Domain Lab Equipment', url('/admin/assets/domain-lab')],
            ['Asset Register', url('/admin/assets/register')],
            ['Asset Allocation', url('/admin/assets/allocation')],
            ['Asset Transfer', url('/admin/assets/transfer')],
            ['Repair & Maintenance', url('/admin/assets/repair')],
            ['Stock Verification', url('/admin/assets/verification')],
            ['Asset Reports', url('/admin/assets/reports')],
        ];
    @endphp
    <div class="ops-wrap">
        <div class="ops-kpis">
            <div class="ops-kpi"><span>Total Asset Units</span><strong>{{ $metrics['total_units'] ?? 0 }}</strong></div>
            <div class="ops-kpi"><span>Working</span><strong>{{ $metrics['working'] ?? 0 }}</strong></div>
            <div class="ops-kpi"><span>Non-Working</span><strong>{{ $metrics['non_working'] ?? 0 }}</strong></div>
            <div class="ops-kpi"><span>Under Repair</span><strong>{{ $metrics['under_repair'] ?? 0 }}</strong></div>
        </div>
        @if (!empty($data['can_register']))
            <div class="ops-actions" style="margin-top: 16px;">
                <a href="{{ url('/admin/assets/register/create') }}">+ Add Asset</a>
            </div>
        @endif
        <div class="ops-section">
            @foreach ($links as [$label, $href])
                <a href="{{ $href }}" class="ops-card" style="display:flex; justify-content:space-between; align-items:center; text-decoration:none; color:inherit; margin-top:8px; padding:12px 14px;">
                    <strong>{{ $label }}</strong>
                    <span>›</span>
                </a>
            @endforeach
        </div>
    </div>
</x-filament-panels::page>
