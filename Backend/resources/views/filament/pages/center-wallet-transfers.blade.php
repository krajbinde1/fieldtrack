<x-filament-panels::page>
    @include('filament.partials.wallet-page-styles')
    <div class="ft-wallet-table-wrap">
        <table class="ft-wallet-table">
            <thead>
                <tr>
                    <th>Date</th><th>Project</th><th>Center</th><th>Manager</th><th>Amount</th><th>Mode</th><th>Reference</th><th>Transaction</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($this->transfers() as $transfer)
                    <tr>
                        <td>{{ $transfer->payment_date?->format('d M Y') }}</td>
                        <td>{{ $transfer->center?->scheme?->name }}</td>
                        <td>{{ $transfer->center?->name }}</td>
                        <td>{{ $transfer->centerManager?->name ?: '—' }}</td>
                        <td>₹{{ number_format((float) $transfer->amount, 2) }}</td>
                        <td>{{ str_replace('_', ' ', $transfer->payment_mode) }}</td>
                        <td>{{ $transfer->payment_reference ?: '—' }}</td>
                        <td>{{ $transfer->transaction?->transaction_number }}</td>
                    </tr>
                @empty
                    <tr><td class="ft-wallet-muted" colspan="8">No fund transfers yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</x-filament-panels::page>
