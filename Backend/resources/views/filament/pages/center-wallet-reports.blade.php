<x-filament-panels::page>
    @include('filament.partials.wallet-page-styles')
    @php($report = $this->report())
    <div class="ft-wallet-grid">
        @foreach ([
            'Total funds transferred' => $report['total_funds_received'],
            'Total approved wallet expenses' => $report['total_approved_expenses'],
            'Total funds returned' => $report['total_funds_returned'],
            'Total wallet balance' => $report['current_balance'],
            'Total pending wallet expenses' => $report['pending_expenses'],
        ] as $label => $value)
            <div class="ft-wallet-card">
                <span>{{ $label }}</span>
                <strong>₹{{ number_format((float) $value, 2) }}</strong>
            </div>
        @endforeach
    </div>
    <h2 style="margin:0 0 12px;font-size:16px;font-weight:700;">Centers with low wallet balance</h2>
    <div class="ft-wallet-table-wrap">
        <table class="ft-wallet-table">
            <thead>
                <tr><th>Project</th><th>Center</th><th>Manager</th><th>Balance</th><th>Threshold</th></tr>
            </thead>
            <tbody>
                @php($low = collect($report['centers'])->where('low_balance', true))
                @forelse ($low as $center)
                    <tr>
                        <td>{{ $center['project_name'] }}</td>
                        <td>{{ $center['center_name'] }}</td>
                        <td>{{ $center['center_manager_name'] ?: '—' }}</td>
                        <td>₹{{ number_format((float) $center['current_balance'], 2) }}</td>
                        <td>₹{{ number_format((float) $center['low_balance_threshold'], 2) }}</td>
                    </tr>
                @empty
                    <tr><td class="ft-wallet-muted" colspan="5">No center is below its low balance threshold.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</x-filament-panels::page>
