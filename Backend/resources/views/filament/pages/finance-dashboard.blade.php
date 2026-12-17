<x-filament-panels::page>
    @php($stats = $this->stats())
    <div class="grid gap-4 md:grid-cols-3">
        <div class="rounded-xl bg-white p-4 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
            <p class="text-sm text-gray-500 dark:text-gray-400">Total Assigned Centers</p>
            <p class="mt-1 text-2xl font-semibold">{{ $stats['assigned_centers'] ?? 0 }}</p>
        </div>
        <div class="rounded-xl bg-white p-4 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
            <p class="text-sm text-gray-500 dark:text-gray-400">Pending Payment Count</p>
            <p class="mt-1 text-2xl font-semibold">{{ $stats['pending_count'] ?? 0 }}</p>
        </div>
        <div class="rounded-xl bg-white p-4 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
            <p class="text-sm text-gray-500 dark:text-gray-400">Total Pending Payment Amount</p>
            <p class="mt-1 text-2xl font-semibold">₹{{ $stats['pending_amount'] ?? '0.00' }}</p>
        </div>
        <div class="rounded-xl bg-white p-4 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
            <p class="text-sm text-gray-500 dark:text-gray-400">Paid Expenses Count</p>
            <p class="mt-1 text-2xl font-semibold">{{ $stats['paid_count'] ?? 0 }}</p>
        </div>
        <div class="rounded-xl bg-white p-4 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
            <p class="text-sm text-gray-500 dark:text-gray-400">Total Paid Amount</p>
            <p class="mt-1 text-2xl font-semibold">₹{{ $stats['paid_amount'] ?? '0.00' }}</p>
        </div>
    </div>

    <div class="mt-6 grid gap-4 lg:grid-cols-2">
        <div class="rounded-xl bg-white p-4 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
            <h2 class="text-base font-semibold">Recent Payments</h2>
            <div class="mt-3 overflow-x-auto">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="text-left text-gray-500 dark:text-gray-400">
                            <th class="py-2 pr-3">Center</th>
                            <th class="py-2 pr-3">Amount</th>
                            <th class="py-2 pr-3">Date</th>
                            <th class="py-2">Reference</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($stats['recent'] ?? [] as $payment)
                            <tr class="border-t border-gray-100 dark:border-white/10">
                                <td class="py-2 pr-3">{{ $payment->claim?->center?->name ?? '—' }}</td>
                                <td class="py-2 pr-3">₹{{ number_format((float) $payment->amount, 2) }}</td>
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
                        @forelse ($stats['centers'] ?? [] as $row)
                            <tr class="border-t border-gray-100 dark:border-white/10">
                                <td class="py-2 pr-3">{{ $row['center'] }}</td>
                                <td class="py-2 pr-3">{{ $row['payments'] }}</td>
                                <td class="py-2">₹{{ $row['amount'] }}</td>
                            </tr>
                        @empty
                            <tr><td class="py-3 text-gray-500" colspan="3">No center payments yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</x-filament-panels::page>
