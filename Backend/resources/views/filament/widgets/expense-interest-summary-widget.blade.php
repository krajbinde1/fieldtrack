<x-filament-widgets::widget>
    @php($summary = $this->summary())
    <div class="rounded-xl border bg-white p-4">
        <div class="mb-3 flex items-center justify-between">
            <h2 class="text-base font-semibold">Expense & Interest Summary</h2>
            <a href="{{ $summary['url'] ?? '#' }}" class="text-sm text-primary-600">Open details</a>
        </div>
        <div class="grid gap-3 md:grid-cols-4 text-sm">
            <div>Total Paid Expenses<br><strong>₹{{ $summary['total_paid_expenses'] ?? '0.00' }}</strong></div>
            <div>Total Income Received<br><strong>₹{{ $summary['total_income_received'] ?? '0.00' }}</strong></div>
            <div>Total Adjusted Income<br><strong>₹{{ $summary['total_adjusted_income'] ?? '0.00' }}</strong></div>
            <div>Total Unadjusted Income<br><strong>₹{{ $summary['total_unadjusted_income'] ?? '0.00' }}</strong></div>
            <div>Interest Closed Principal<br><strong>₹{{ $summary['interest_closed_principal'] ?? '0.00' }}</strong></div>
            <div>Interest Active Principal<br><strong>₹{{ $summary['interest_active_principal'] ?? '0.00' }}</strong></div>
            <div>Total Accrued Interest<br><strong>₹{{ $summary['total_accrued_interest'] ?? '0.00' }}</strong></div>
            <div>Total Expenses Including Interest<br><strong>₹{{ $summary['total_expenses_including_interest'] ?? '0.00' }}</strong></div>
            <div>Net Outstanding Including Interest<br><strong>₹{{ $summary['net_outstanding_including_interest'] ?? '0.00' }}</strong></div>
            <div>Current Monthly Interest<br><strong>₹{{ $summary['current_monthly_interest'] ?? '0.00' }}</strong></div>
            <div>Paid Dates Pending Verification<br><strong>{{ $summary['paid_dates_pending_verification'] ?? 0 }}</strong></div>
        </div>
        @if (! empty($summary['centers']))
            <table class="mt-3 w-full text-sm">
                <thead>
                    <tr>
                        <th class="text-left">Center</th>
                        <th class="text-right">Paid expenses</th>
                        <th class="text-right">Active principal</th>
                        <th class="text-right">Accrued interest</th>
                        <th class="text-right">Pending dates</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($summary['centers'] as $center)
                        <tr>
                            <td>{{ $center['center_name'] }}</td>
                            <td class="text-right">₹{{ $center['total_paid_expenses'] }}</td>
                            <td class="text-right">₹{{ $center['interest_active_principal'] }}</td>
                            <td class="text-right">₹{{ $center['total_accrued_interest'] }}</td>
                            <td class="text-right">{{ $center['paid_dates_pending_verification'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>
</x-filament-widgets::widget>
