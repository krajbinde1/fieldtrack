<x-filament-panels::page>
    @php($report = $this->report())
    @if ($report['warning'])
        <div class="mb-4 rounded-xl bg-amber-50 px-4 py-3 text-sm text-amber-800 ring-1 ring-amber-200 dark:bg-amber-500/10 dark:text-amber-200 dark:ring-amber-400/30">
            One or more expenses are Approved – Pending Payment, but no active Finance Team user is assigned to that center.
        </div>
    @endif

    <div class="rounded-xl bg-white p-4 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
        <h2 class="text-base font-semibold">Center-wise Payment Summary</h2>
        <div class="mt-3 overflow-x-auto">
            <table class="w-full text-sm">
                <thead>
                    <tr class="text-left text-gray-500 dark:text-gray-400">
                        <th class="py-2 pr-3">Center</th>
                        <th class="py-2 pr-3">Payments</th>
                        <th class="py-2">Amount</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($report['centers'] as $row)
                        <tr class="border-t border-gray-100 dark:border-white/10">
                            <td class="py-2 pr-3">{{ $row['center'] }}</td>
                            <td class="py-2 pr-3">{{ $row['payments'] }}</td>
                            <td class="py-2">₹{{ $row['amount'] }}</td>
                        </tr>
                    @empty
                        <tr><td class="py-3 text-gray-500" colspan="3">No completed payments in your scope.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="mt-4 grid gap-4 lg:grid-cols-2">
        <div class="rounded-xl bg-white p-4 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
            <h2 class="text-base font-semibold">Pending Payments</h2>
            <div class="mt-3 overflow-x-auto">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="text-left text-gray-500 dark:text-gray-400">
                            <th class="py-2 pr-3">Claim</th>
                            <th class="py-2 pr-3">Center</th>
                            <th class="py-2">Amount</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($report['pending'] as $claim)
                            <tr class="border-t border-gray-100 dark:border-white/10">
                                <td class="py-2 pr-3">{{ $claim->claim_number }}</td>
                                <td class="py-2 pr-3">{{ $claim->center?->name ?? '—' }}</td>
                                <td class="py-2">₹{{ number_format((float) $claim->total_amount, 2) }}</td>
                            </tr>
                        @empty
                            <tr><td class="py-3 text-gray-500" colspan="3">No expenses are waiting for payment.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        <div class="rounded-xl bg-white p-4 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
            <h2 class="text-base font-semibold">Completed Payments</h2>
            <div class="mt-3 overflow-x-auto">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="text-left text-gray-500 dark:text-gray-400">
                            <th class="py-2 pr-3">Center</th>
                            <th class="py-2 pr-3">Paid by</th>
                            <th class="py-2 pr-3">Date</th>
                            <th class="py-2">Reference</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($report['payments'] as $payment)
                            <tr class="border-t border-gray-100 dark:border-white/10">
                                <td class="py-2 pr-3">{{ $payment->claim?->center?->name ?? '—' }}</td>
                                <td class="py-2 pr-3">{{ $payment->paid_by_name }}</td>
                                <td class="py-2 pr-3">{{ $payment->paid_on?->format('d M Y') ?? '—' }}</td>
                                <td class="py-2">{{ $payment->reference_number ?: '—' }}</td>
                            </tr>
                        @empty
                            <tr><td class="py-3 text-gray-500" colspan="4">No payments recorded yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</x-filament-panels::page>
