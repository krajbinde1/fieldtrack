<x-filament-panels::page>
    @php($board = $this->board())
    @php($summary = $board['dashboard']['summary'] ?? [])
    @php($actions = $board['dashboard']['actions'] ?? [])
    <div class="space-y-4">
        <div class="flex flex-wrap gap-2 items-end">
            <label class="text-sm">Center
                <select wire:model.live="centerId" class="fi-input block mt-1 text-sm">
                    <option value="">All assigned centers</option>
                    @foreach (($board['dashboard']['centers'] ?? []) as $center)
                        <option value="{{ $center->id }}">{{ $center->name }}</option>
                    @endforeach
                </select>
            </label>
            @foreach (['dashboard' => 'Budget Dashboard', 'requests' => 'Fund Raise Requests', 'credits' => 'Fund Credits', 'income' => 'Income Received', 'withdrawals' => 'Budget Withdrawal', 'ledger' => 'Budget Ledger', 'interest' => 'Interest Statement', 'reports' => 'Financial Reports'] as $key => $label)
                <button type="button" wire:click="$set('section', '{{ $key }}')" class="px-3 py-1.5 text-sm rounded {{ $section === $key ? 'bg-primary-600 text-white' : 'bg-gray-100' }}">{{ $label }}</button>
            @endforeach
        </div>

        @if ($section === 'dashboard')
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:8px;">
                <div class="rounded-lg border p-3 bg-emerald-50"><p class="text-xs text-gray-600">Available Budget</p><p class="text-xl font-semibold">₹{{ $summary['available_budget'] ?? '0.00' }}</p></div>
                <div class="rounded-lg border p-3"><p class="text-xs text-gray-600">Company Fund Credited</p><p class="font-semibold">₹{{ $summary['total_company_fund_credited'] ?? '0.00' }}</p></div>
                <div class="rounded-lg border p-3"><p class="text-xs text-gray-600">Income Received</p><p class="font-semibold">₹{{ $summary['total_income_received'] ?? '0.00' }}</p></div>
                <div class="rounded-lg border p-3"><p class="text-xs text-gray-600">Paid Expenses</p><p class="font-semibold">₹{{ $summary['total_paid_expenses'] ?? '0.00' }}</p></div>
                <div class="rounded-lg border p-3"><p class="text-xs text-gray-600">Reserved Budget</p><p class="font-semibold">₹{{ $summary['reserved_budget'] ?? '0.00' }}</p></div>
                <div class="rounded-lg border p-3"><p class="text-xs text-gray-600">Withdrawal to Company</p><p class="font-semibold">₹{{ $summary['total_withdrawal_to_company'] ?? '0.00' }}</p></div>
                <div class="rounded-lg border p-3"><p class="text-xs text-gray-600">Outstanding Principal</p><p class="font-semibold">₹{{ $summary['outstanding_company_principal'] ?? '0.00' }}</p></div>
                <div class="rounded-lg border p-3"><p class="text-xs text-gray-600">Current Monthly Interest</p><p class="font-semibold">₹{{ $summary['current_monthly_interest'] ?? '0.00' }}</p></div>
                <div class="rounded-lg border p-3"><p class="text-xs text-gray-600">Total Accrued Interest</p><p class="font-semibold">₹{{ $summary['total_accrued_interest'] ?? '0.00' }}</p></div>
                <div class="rounded-lg border p-3"><p class="text-xs text-gray-600">Pending Fund Requests</p><p class="font-semibold">{{ $summary['pending_fund_raise_requests'] ?? 0 }}</p></div>
            </div>
            @if (! empty($actions['request_fund']))
                <div class="rounded-lg border p-3 space-y-2">
                    <p class="font-medium">Request Fund</p>
                    <input wire:model="amount" class="fi-input text-sm" placeholder="Amount" />
                    <input wire:model="reason" class="fi-input text-sm w-full" placeholder="Reason" />
                    <button type="button" wire:click="requestFund" class="px-3 py-1.5 text-sm rounded bg-primary-600 text-white">Request Fund</button>
                </div>
            @endif
        @endif

        @if ($section === 'requests')
            <div class="rounded-lg border overflow-x-auto">
                <table class="w-full text-sm">
                    <thead><tr class="text-left"><th class="p-2">Reference</th><th>Center</th><th>Status</th><th>Requested</th><th>Approved</th><th>Credited</th></tr></thead>
                    <tbody>
                    @foreach ($board['requests'] as $row)
                        <tr class="border-t">
                            <td class="p-2"><button type="button" wire:click="$set('requestId', {{ $row['id'] }})">{{ $row['reference'] }}</button></td>
                            <td>{{ $row['center_name'] }}</td>
                            <td>{{ $row['status_label'] }}</td>
                            <td>₹{{ $row['requested_amount'] }}</td>
                            <td>₹{{ $row['approved_amount'] ?? '—' }}</td>
                            <td>₹{{ $row['credited_amount'] }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            @if ($requestId)
                <div class="rounded-lg border p-3 space-y-2">
                    @if (! empty($actions['review_fund_request']) || ! empty($actions['approve_fund_request']))
                    <input wire:model="recommendedAmount" class="fi-input text-sm" placeholder="Recommended / approved amount" />
                    <input wire:model="approvedAmount" class="fi-input text-sm" placeholder="Director approved amount" />
                    <input wire:model="remarks" class="fi-input text-sm w-full" placeholder="Remarks" />
                    @endif
                    @if (! empty($actions['review_fund_request']))
                        <button type="button" wire:click="coordinatorSubmit" class="px-3 py-1.5 text-sm rounded bg-primary-600 text-white">Submit to Director</button>
                        <button type="button" wire:click="coordinatorReturn" class="px-3 py-1.5 text-sm rounded bg-gray-200">Return</button>
                        <button type="button" wire:click="coordinatorReject" class="px-3 py-1.5 text-sm rounded bg-gray-200">Reject</button>
                    @endif
                    @if (! empty($actions['approve_fund_request']))
                        <button type="button" wire:click="directorApprove" class="px-3 py-1.5 text-sm rounded bg-primary-600 text-white">Approve</button>
                        <button type="button" wire:click="directorReject" class="px-3 py-1.5 text-sm rounded bg-gray-200">Reject</button>
                    @endif
                    @php($selected = collect($board['requests'])->firstWhere('id', $requestId))
                    @if (! empty($selected['timeline']))
                        <div class="text-sm space-y-1">
                            <p class="font-medium">Approval timeline</p>
                            @foreach ($selected['timeline'] as $event)
                                <p>{{ $event['acted_at'] }} · {{ $event['acted_by'] }} · {{ $event['action'] }} · Requested ₹{{ $event['requested_amount'] }} · Recommended ₹{{ $event['recommended_amount'] ?? '—' }} · Approved ₹{{ $event['approved_amount'] ?? '—' }} · Credited ₹{{ $event['credited_amount'] ?? '—' }} · {{ $event['remarks'] }}</p>
                            @endforeach
                        </div>
                    @endif
                </div>
            @endif
        @endif

        @if ($section === 'credits' && ! empty($actions['credit_approved_fund']))
            <div class="rounded-lg border p-3 space-y-2">
                <input wire:model="requestId" class="fi-input text-sm" placeholder="Approved Fund Request ID" />
                <input wire:model="amount" class="fi-input text-sm" placeholder="Actual Fund Credit Amount" />
                <input type="date" wire:model="creditDate" class="fi-input text-sm" />
                <input wire:model="utr" class="fi-input text-sm" placeholder="UTR" />
                <input wire:model="remarks" class="fi-input text-sm w-full" placeholder="Remarks" />
                <button type="button" wire:click="creditFund" class="px-3 py-1.5 text-sm rounded bg-primary-600 text-white">Credit Approved Fund</button>
            </div>
        @endif

        @if ($section === 'income' && ! empty($actions['add_income']))
            <div class="rounded-lg border p-3 space-y-2">
                <input wire:model="amount" class="fi-input text-sm" placeholder="Income Amount" />
                <input type="date" wire:model="incomeDate" class="fi-input text-sm" />
                <input wire:model="incomeSource" class="fi-input text-sm" placeholder="Income Source" />
                <input wire:model="utr" class="fi-input text-sm" placeholder="UTR" />
                <input wire:model="remarks" class="fi-input text-sm w-full" placeholder="Remarks" />
                <button type="button" wire:click="addIncome" class="px-3 py-1.5 text-sm rounded bg-primary-600 text-white">Add Income</button>
            </div>
        @endif

        @if ($section === 'withdrawals')
            <div class="rounded-lg border overflow-x-auto">
                <table class="w-full text-sm">
                    <thead><tr class="text-left"><th class="p-2">Reference</th><th>Status</th><th>Requested</th><th>Approved</th></tr></thead>
                    <tbody>
                    @foreach (($board['withdrawals'] ?? []) as $row)
                        <tr class="border-t">
                            <td class="p-2"><button type="button" wire:click="$set('withdrawalId', {{ $row['id'] }})">{{ $row['reference'] }}</button></td>
                            <td>{{ $row['status'] }}</td>
                            <td>₹{{ $row['requested_amount'] }}</td>
                            <td>₹{{ $row['approved_amount'] ?? '—' }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            @if (! empty($actions['withdraw_budget']))
                <div class="rounded-lg border p-3 space-y-2">
                    <input wire:model="amount" class="fi-input text-sm" placeholder="Withdrawal Amount" />
                    <input wire:model="reason" class="fi-input text-sm w-full" placeholder="Reason" />
                    <button type="button" wire:click="requestWithdrawal" class="px-3 py-1.5 text-sm rounded bg-primary-600 text-white">Withdraw Budget to Company</button>
                </div>
            @endif
            @if (! empty($actions['approve_fund_request']) && $withdrawalId)
                <button type="button" wire:click="approveWithdrawal" class="px-3 py-1.5 text-sm rounded bg-primary-600 text-white">Approve Withdrawal</button>
            @endif
            @if (! empty($actions['execute_withdrawal']))
                <div class="rounded-lg border p-3 space-y-2">
                    <input wire:model="withdrawalId" class="fi-input text-sm" placeholder="Approved Withdrawal ID" />
                    <input wire:model="amount" class="fi-input text-sm" placeholder="Withdrawal Amount" />
                    <input type="date" wire:model="creditDate" class="fi-input text-sm" />
                    <input wire:model="utr" class="fi-input text-sm" placeholder="UTR" />
                    <input wire:model="remarks" class="fi-input text-sm w-full" placeholder="Remarks" />
                    <button type="button" wire:click="executeWithdrawal" class="px-3 py-1.5 text-sm rounded bg-primary-600 text-white">Execute Withdrawal</button>
                </div>
            @endif
        @endif

        @if ($section === 'ledger')
            <div class="rounded-lg border overflow-x-auto">
                <table class="w-full text-sm">
                    <thead><tr class="text-left"><th class="p-2">Date</th><th>Transaction Type</th><th>Reference</th><th>Description</th><th>Debit</th><th>Credit</th><th>Running Balance</th></tr></thead>
                    <tbody>
                    @foreach (($board['ledger']['entries'] ?? []) as $row)
                        <tr class="border-t">
                            <td class="p-2">{{ $row['date'] }}</td>
                            <td>{{ $row['transaction_type'] }}</td>
                            <td>{{ $row['reference'] }}</td>
                            <td>{{ $row['description'] }}</td>
                            <td>{{ $row['debit'] }}</td>
                            <td>{{ $row['credit'] }}</td>
                            <td>{{ $row['running_balance'] }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <p class="text-sm font-medium">Active expense reservations</p>
            @foreach (($board['ledger']['reservations'] ?? []) as $row)
                <p class="text-sm">{{ $row['claim_number'] }} · ₹{{ $row['amount'] }}</p>
            @endforeach
        @endif

        @if ($section === 'interest')
            <div class="rounded-lg border overflow-x-auto">
                <table class="w-full text-sm">
                    <thead><tr class="text-left"><th class="p-2">Date</th><th>Type</th><th>Credit</th><th>Repayment</th><th>Outstanding Principal</th><th>Rate</th><th>Accrued Interest</th></tr></thead>
                    <tbody>
                    @foreach (($board['interest']['principal_ledger'] ?? []) as $row)
                        <tr class="border-t">
                            <td class="p-2">{{ $row['fund_credit_date'] ?? $row['principal_repayment_date'] }}</td>
                            <td>{{ $row['transaction_type'] }}</td>
                            <td>{{ $row['fund_credit_amount'] }}</td>
                            <td>{{ $row['principal_repayment_amount'] }}</td>
                            <td>{{ $row['outstanding_principal'] }}</td>
                            <td>{{ $row['interest_rate'] }}%</td>
                            <td>{{ $row['accrued_interest'] }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        @if ($section === 'reports')
            <div class="flex gap-2">
                <input type="date" wire:model.live="from" class="fi-input text-sm" />
                <input type="date" wire:model.live="to" class="fi-input text-sm" />
            </div>
            <div class="rounded-lg border overflow-x-auto">
                <table class="w-full text-sm">
                    <thead><tr class="text-left"><th class="p-2">Center</th><th>Opening</th><th>Fund Credits</th><th>Income</th><th>Paid</th><th>Reserved</th><th>Withdrawals</th><th>Closing</th><th>Principal</th><th>Period Interest</th><th>Outstanding Interest</th></tr></thead>
                    <tbody>
                    @foreach (($board['report']['rows'] ?? []) as $row)
                        <tr class="border-t">
                            <td class="p-2">{{ $row['center_name'] }}</td>
                            <td>{{ $row['opening_budget'] }}</td>
                            <td>{{ $row['company_fund_credits'] }}</td>
                            <td>{{ $row['income_received'] }}</td>
                            <td>{{ $row['paid_expenses'] }}</td>
                            <td>{{ $row['reserved_budget'] }}</td>
                            <td>{{ $row['withdrawals'] }}</td>
                            <td>{{ $row['closing_available_budget'] }}</td>
                            <td>{{ $row['outstanding_principal'] }}</td>
                            <td>{{ $row['interest_accrued_period'] }}</td>
                            <td>{{ $row['outstanding_accrued_interest'] }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <p class="text-xs text-gray-500">Opening balances remain unverified until authorized. Production activation is not performed from this screen automatically.</p>
        @endif
    </div>
</x-filament-panels::page>
