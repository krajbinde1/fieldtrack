<x-filament-panels::page>
    @php($stats = $this->stats())
    <div class="sn-finance-stats">
        <div class="sn-finance-stat">
            <p class="sn-finance-label">Total Assigned Centers</p>
            <p class="sn-finance-value">{{ $stats['assigned_centers'] ?? 0 }}</p>
        </div>
        <div class="sn-finance-stat">
            <p class="sn-finance-label">Pending Payments</p>
            <p class="sn-finance-value">{{ $stats['pending_count'] ?? 0 }}</p>
        </div>
        <div class="sn-finance-stat">
            <p class="sn-finance-label">Total Pending Amount</p>
            <p class="sn-finance-value">₹{{ $stats['pending_amount'] ?? '0.00' }}</p>
        </div>
        <div class="sn-finance-stat">
            <p class="sn-finance-label">Paid Payments</p>
            <p class="sn-finance-value">{{ $stats['paid_count'] ?? 0 }}</p>
        </div>
        <div class="sn-finance-stat">
            <p class="sn-finance-label">Total Paid Amount</p>
            <p class="sn-finance-value">₹{{ $stats['paid_amount'] ?? '0.00' }}</p>
        </div>
        <a class="sn-finance-stat" href="{{ \App\Filament\Pages\CenterBudgetManagement::getUrl() }}">
            <p class="sn-finance-label">Available Budget</p>
            <p class="sn-finance-value">{{ $stats['available_budget'] ?? ($stats['total_original_expenses'] ?? '₹0.00') }}</p>
            <p class="sn-finance-label">Original Expenses: {{ $stats['total_original_expenses'] ?? '₹0.00' }}</p>
            <p class="sn-finance-label">Outstanding Principal: {{ $stats['outstanding_company_principal'] ?? '₹0.00' }}</p>
            <p class="sn-finance-label">As of {{ $stats['interest_as_of'] ?? now('Asia/Kolkata')->toDateString() }}</p>
        </a>
    </div>

    <p class="sn-finance-wallet-link">
        <a href="{{ \App\Filament\Pages\CenterWalletOverview::getUrl() }}">Center Wallet</a>
        ·
        <a href="{{ \App\Filament\Pages\CenterBudgetManagement::getUrl() }}">Center Budget & Fund Management</a>
    </p>

    <div class="sn-finance-panels">
        <section class="sn-finance-card">
            <h2>Payment History</h2>
            <div class="sn-sheet-scroll">
                <table class="sn-sheet is-fit">
                    <thead>
                        <tr>
                            <th>Center</th>
                            <th class="sn-num">Amount</th>
                            <th>Date</th>
                            <th>Reference</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($stats['recent_settlements'] ?? [] as $payment)
                            <tr>
                                <td class="sn-name">{{ $payment['center_name'] ?? '—' }}</td>
                                <td class="sn-num">₹{{ number_format((float) ($payment['amount'] ?? 0), 2) }}</td>
                                <td>{{ filled($payment['paid_on'] ?? null) ? \Illuminate\Support\Carbon::parse($payment['paid_on'])->format('d M Y') : '—' }}</td>
                                <td>{{ $payment['reference_number'] ?: '—' }}</td>
                            </tr>
                        @empty
                            <tr><td class="py-3 text-gray-500" colspan="4">No payments recorded yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
        <section class="sn-finance-card">
            <h2>Center-wise Payment Summary</h2>
            <div class="sn-sheet-scroll">
                <table class="sn-sheet is-fit">
                    <thead>
                        <tr>
                            <th>Center</th>
                            <th class="sn-num">Payments</th>
                            <th class="sn-num">Amount</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($stats['centers'] ?? [] as $row)
                            <tr>
                                <td class="sn-name">{{ $row['center'] }}</td>
                                <td class="sn-num">{{ $row['payments'] }}</td>
                                <td class="sn-num">₹{{ $row['amount'] }}</td>
                            </tr>
                        @empty
                            <tr><td class="py-3 text-gray-500" colspan="3">No center payments yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</x-filament-panels::page>
