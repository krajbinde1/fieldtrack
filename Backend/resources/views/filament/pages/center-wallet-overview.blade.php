<x-filament-panels::page>
    @include('filament.partials.wallet-tabs')
    @php($summary = $this->summary())
    <div class="ft-wallet-grid">
        @foreach ([
            'Opening Balance' => $summary['opening_balance'] ?? '0.00',
            'Total Credit' => $summary['total_credit'] ?? '0.00',
            'Total Debit' => $summary['total_debit'] ?? '0.00',
            'Available Balance' => $summary['available_balance'] ?? '0.00',
            'Funds transferred' => $summary['total_funds_received'] ?? '0.00',
            'Approved wallet expenses' => $summary['total_approved_expenses'] ?? '0.00',
            'Funds returned' => $summary['total_funds_returned'] ?? '0.00',
            'Wallet balance' => $summary['current_balance'] ?? '0.00',
            'Pending wallet expenses' => $summary['pending_expenses'] ?? '0.00',
            'Low balance centers' => $summary['low_balance_centers'] ?? 0,
        ] as $label => $value)
            <div class="ft-wallet-card">
                <span>{{ $label }}</span>
                <strong>{{ $label === 'Low balance centers' ? $value : '₹'.number_format((float) $value, 2) }}</strong>
            </div>
        @endforeach
    </div>
    {{ $this->table }}
</x-filament-panels::page>
