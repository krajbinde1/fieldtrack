<x-filament-panels::page>
    @php($report = $this->report())
    <div class="mb-4 rounded-xl bg-white p-4 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
        <p class="text-sm text-gray-600 dark:text-gray-300">
            Read-only audit. Historical payments and wallet ledger entries are not changed.
        </p>
        <p class="mt-2 text-sm">
            Eligible pending payments: <strong>{{ $report['pending_eligible'] ?? 0 }}</strong>
            · Paid expenses reviewed: <strong>{{ $report['paid_reviewed'] ?? 0 }}</strong>
            · Findings: <strong>{{ count($report['findings'] ?? []) }}</strong>
        </p>
    </div>

    <div class="mb-6 overflow-x-auto rounded-xl bg-white p-4 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
        <h2 class="text-base font-semibold">Pending payments eligible for Complete Payment</h2>
        <table class="mt-3 w-full text-sm">
            <thead>
                <tr class="text-left text-gray-500">
                    <th class="py-2 pr-3">Claim</th>
                    <th class="py-2 pr-3">Center</th>
                    <th class="py-2 pr-3">Amount</th>
                    <th class="py-2 pr-3">Suggested method</th>
                    <th class="py-2">Approvals kept</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($report['pending'] ?? [] as $row)
                    <tr class="border-t border-gray-100 dark:border-white/10">
                        <td class="py-2 pr-3">{{ $row['claim_number'] }}</td>
                        <td class="py-2 pr-3">{{ $row['center'] ?? '—' }}</td>
                        <td class="py-2 pr-3">₹{{ $row['amount'] }}</td>
                        <td class="py-2 pr-3">{{ $row['suggested_payment_type'] ?? '—' }}</td>
                        <td class="py-2">{{ $row['approval_count'] }}</td>
                    </tr>
                @empty
                    <tr><td class="py-3 text-gray-500" colspan="5">No director-approved pending payments in this scope.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="overflow-x-auto rounded-xl bg-white p-4 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
        <h2 class="text-base font-semibold">Findings</h2>
        <table class="mt-3 w-full text-sm">
            <thead>
                <tr class="text-left text-gray-500">
                    <th class="py-2 pr-3">Claim</th>
                    <th class="py-2 pr-3">Issue</th>
                    <th class="py-2 pr-3">Stored type</th>
                    <th class="py-2">Verified method</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($report['findings'] ?? [] as $row)
                    <tr class="border-t border-gray-100 dark:border-white/10">
                        <td class="py-2 pr-3">{{ $row['claim_number'] }}</td>
                        <td class="py-2 pr-3">{{ $row['issue'] }}</td>
                        <td class="py-2 pr-3">{{ $row['stored_payment_type'] ?? '—' }}</td>
                        <td class="py-2">{{ $row['verified_method'] ?? 'Review required' }}</td>
                    </tr>
                @empty
                    <tr><td class="py-3 text-gray-500" colspan="4">No payment routing issues found.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</x-filament-panels::page>
