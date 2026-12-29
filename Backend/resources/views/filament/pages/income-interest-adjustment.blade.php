<x-filament-panels::page>
    @php($data = $this->pageData())
    <style>
        .sn-interest { display: grid; gap: 16px; font-size: 14px; }
        .sn-interest-row { display: flex; flex-wrap: wrap; gap: 12px; align-items: end; }
        .sn-interest label { display: grid; gap: 4px; }
        .sn-interest input, .sn-interest select { min-width: 180px; border: 1px solid #d1d5db; border-radius: 6px; padding: 6px 8px; }
        .sn-interest button { border: 1px solid #d1d5db; border-radius: 6px; padding: 6px 10px; background: #fff; }
        .sn-interest .is-primary { background: #1d4ed8; color: #fff; border-color: #1d4ed8; }
        .sn-interest-cards { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 12px; }
        .sn-interest-cards div, .sn-interest form, .sn-interest table { background: #fff; }
        .sn-interest-cards div { border: 1px solid #e5e7eb; border-radius: 8px; padding: 12px; }
        .sn-interest table { width: 100%; border-collapse: collapse; }
        .sn-interest th, .sn-interest td { text-align: left; padding: 8px; border-bottom: 1px solid #e5e7eb; }
        .sn-interest form { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 12px; align-items: end; }
    </style>
    <div class="sn-interest">
        <div class="sn-interest-row">
            <label>Center
                <select wire:model.live="centerId" class="mt-1 block min-w-56 rounded border px-2 py-1">
                    <option value="">Select center</option>
                    @foreach ($this->centerOptions() as $center)
                        <option value="{{ $center->id }}">{{ $center->name }}</option>
                    @endforeach
                </select>
            </label>
            @unless (auth()->user()?->isAdmin())
            <div class="sn-interest-row">
                <button type="button" wire:click="$set('section', 'receipts')" class="rounded border px-3 py-1">Income Receipts</button>
                <button type="button" wire:click="$set('section', 'adjust')" class="rounded border px-3 py-1">Interest Adjustment</button>
                <button type="button" wire:click="$set('section', 'history')" class="rounded border px-3 py-1">Adjustment History</button>
                <button type="button" wire:click="$set('section', 'dates')" class="rounded border px-3 py-1">Paid Date Verification</button>
            </div>
            @endunless
        </div>

        <div class="sn-interest-cards">
            <div class="rounded border p-3"><div>Total income received</div><strong>₹{{ $data['income']['total_income_received'] }}</strong></div>
            <div class="rounded border p-3"><div>Total adjusted income</div><strong>₹{{ $data['income']['total_adjusted_income'] }}</strong></div>
            <div class="rounded border p-3"><div>Available unadjusted income</div><strong>₹{{ $data['income']['available_unadjusted_income'] }}</strong></div>
        </div>

        @if ($section === 'receipts')
            @if ($data['can_record'])
                <form wire:submit="saveIncome" class="grid gap-3 md:grid-cols-3 text-sm">
                    <label>Income amount<input wire:model="incomeAmount" class="mt-1 block w-full rounded border px-2 py-1" /></label>
                    <label>Actual income received date<input type="date" wire:model="incomeDate" class="mt-1 block w-full rounded border px-2 py-1" /></label>
                    <label>Income source<input wire:model="incomeSource" class="mt-1 block w-full rounded border px-2 py-1" /></label>
                    <label>Payment reference / UTR<input wire:model="incomeReference" class="mt-1 block w-full rounded border px-2 py-1" /></label>
                    <label class="md:col-span-2">Remarks<input wire:model="incomeRemarks" class="mt-1 block w-full rounded border px-2 py-1" /></label>
                    <label>Supporting document<input type="file" wire:model="incomeDocument" accept=".pdf,.jpg,.jpeg,.png" /></label>
                    <button type="submit" class="is-primary">Save income receipt</button>
                </form>
            @endif
            <table class="w-full text-sm">
                <thead><tr><th class="text-left">Date</th><th class="text-left">Source</th><th class="text-left">Reference</th><th class="text-left">Document</th><th class="text-right">Amount</th><th class="text-right">Available</th></tr></thead>
                <tbody>
                    @forelse ($data['income']['receipts'] as $receipt)
                        <tr>
                            <td>{{ $receipt['income_date'] }}</td>
                            <td>{{ $receipt['source'] }}</td>
                            <td>{{ $receipt['reference'] ?: '—' }}</td>
                            <td>
                                @forelse (($receipt['documents'] ?? []) as $document)
                                    {{ $document['original_name'] ?? 'Document' }}@if (! $loop->last), @endif
                                @empty
                                    —
                                @endforelse
                            </td>
                            <td class="text-right">₹{{ $receipt['amount'] }}</td>
                            <td class="text-right">₹{{ $receipt['available_amount'] }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6">No income receipts for this center.</td></tr>
                    @endforelse
                </tbody>
            </table>
        @endif

        @if ($section === 'adjust')
            <div class="grid gap-3 md:grid-cols-3 text-sm">
                <label>Income receipt
                    <select wire:model.live="incomeId" class="mt-1 block w-full rounded border px-2 py-1">
                        <option value="">Select receipt</option>
                        @foreach ($data['income']['receipts'] as $receipt)
                            <option value="{{ $receipt['id'] }}">{{ $receipt['income_date'] }} · ₹{{ $receipt['available_amount'] }} · {{ $receipt['reference'] ?: $receipt['source'] }}</option>
                        @endforeach
                    </select>
                </label>
                <label>Adjustment date<input type="date" wire:model.live="effectiveDate" class="mt-1 block w-full rounded border px-2 py-1" /></label>
                <label>Auto amount<input wire:model="autoAmount" class="mt-1 block w-full rounded border px-2 py-1" /></label>
            </div>
            @if ($data['can_record'])
                <div class="flex gap-2">
                    <button type="button" wire:click="$set('mode', 'manual')" class="rounded border px-3 py-1">Manual Adjustment</button>
                    <button type="button" wire:click="suggestFifo" class="rounded border px-3 py-1">Auto Adjustment (Oldest Expense First)</button>
                </div>
            @endif
            <table class="w-full text-sm">
                <thead>
                    <tr>
                        <th class="text-left">Reference</th>
                        <th class="text-left">Title</th>
                        <th>Paid date</th>
                        <th class="text-right">Paid</th>
                        <th class="text-right">Adjusted</th>
                        <th class="text-right">Active</th>
                        <th class="text-right">Interest</th>
                        <th>Status</th>
                        <th>Adjustment</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($data['eligible'] as $expense)
                        <tr>
                            <td>{{ $expense['claim_number'] }}</td>
                            <td>{{ $expense['title'] }}</td>
                            <td>{{ $expense['actual_paid_date'] }}</td>
                            <td class="text-right">₹{{ $expense['original_paid_amount'] }}</td>
                            <td class="text-right">₹{{ $expense['adjusted_principal'] }}</td>
                            <td class="text-right">₹{{ $expense['active_principal'] }}</td>
                            <td class="text-right">₹{{ $expense['accrued_interest'] }}</td>
                            <td>{{ $expense['interest_status_label'] }}</td>
                            <td><input wire:model.live="allocations.{{ $expense['expense_claim_id'] }}" class="w-28 rounded border px-2 py-1" @disabled(! $data['can_record']) /></td>
                        </tr>
                    @empty
                        <tr><td colspan="9">No verified paid expenses are available for adjustment.</td></tr>
                    @endforelse
                </tbody>
            </table>
            @if ($data['preview'])
                <div class="grid gap-3 md:grid-cols-4 text-sm">
                    <div>Total selected adjustment<br><strong>₹{{ $data['preview']['total_selected_adjustment'] }}</strong></div>
                    <div>Remaining unadjusted income<br><strong>₹{{ $data['preview']['remaining_unadjusted_income'] }}</strong></div>
                    <div>Remaining interest-active principal<br><strong>₹{{ $data['preview']['remaining_interest_active_principal'] }}</strong></div>
                    <div>Revised monthly interest<br><strong>₹{{ $data['preview']['revised_monthly_interest'] }}</strong></div>
                </div>
            @endif
            @if ($data['can_record'])
                @if (! $confirming)
                    <button type="button" wire:click="reviewAdjustment" class="is-primary">Review adjustment</button>
                @else
                    <p>Confirm this allocation before saving. Interest will stop on the allocated principal from the adjustment date.</p>
                    <button type="button" wire:click="confirmAdjustment" class="is-primary">Confirm and save</button>
                    <button type="button" wire:click="$set('confirming', false)" class="rounded border px-3 py-2">Back</button>
                @endif
            @endif
        @endif

        @if ($section === 'history')
            @forelse ($data['history'] as $row)
                <div class="rounded border p-3 text-sm">
                    <strong>{{ $row['reference'] }}</strong> · {{ $row['effective_date'] }} · ₹{{ $row['total_amount'] }} · {{ $row['created_by'] }}
                    <ul>
                        @foreach ($row['lines'] as $line)
                            <li>
                                {{ $line['claim_number'] }} · ₹{{ $line['amount'] }} · {{ $line['income_reference'] ?: 'Income #'.$line['income_id'] }}
                                @if (! empty($line['reversal']['status']))
                                    · Reversal {{ $line['reversal']['status'] }}
                                    @if ($data['can_authorize'] && ($line['reversal']['status'] ?? '') === 'requested')
                                        <button type="button" wire:click="authorizeReversal({{ $line['reversal']['id'] }})" class="underline">Authorize</button>
                                    @endif
                                    @if ($data['can_record'] && ($line['reversal']['status'] ?? '') === 'authorized')
                                        <button type="button" wire:click="executeReversal({{ $line['reversal']['id'] }})" class="underline">Execute</button>
                                    @endif
                                @elseif ($data['can_record'])
                                    <button type="button" wire:click="$set('reversalLineId', {{ $line['id'] }})" class="underline">Request reversal</button>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </div>
            @empty
                <p>No adjustments recorded.</p>
            @endforelse
            @if ($data['can_record'] && $reversalLineId)
                <form wire:submit="requestReversal" class="grid gap-3 md:grid-cols-3 text-sm">
                    <label>Effective reversal date<input type="date" wire:model="reversalDate" class="mt-1 block w-full rounded border px-2 py-1" /></label>
                    <label>Reason<input wire:model="reversalReason" class="mt-1 block w-full rounded border px-2 py-1" /></label>
                    <button type="submit" class="is-primary">Request reversal</button>
                </form>
            @endif
            @if ($data['can_change_rate'])
                <form wire:submit="saveRate" class="grid gap-3 md:grid-cols-4 text-sm">
                    <label>Monthly interest rate<input wire:model="rate" class="mt-1 block w-full rounded border px-2 py-1" /></label>
                    <label>Effective date<input type="date" wire:model="rateDate" class="mt-1 block w-full rounded border px-2 py-1" /></label>
                    <label>Reason<input wire:model="rateReason" class="mt-1 block w-full rounded border px-2 py-1" /></label>
                    <button type="submit" class="rounded border px-3 py-2">Save interest rate</button>
                </form>
            @endif
        @endif

        @if ($section === 'dates')
            <table class="w-full text-sm">
                <thead><tr><th class="text-left">Center</th><th class="text-left">Expense</th><th>Recorded date</th><th>Actual paid date</th><th>Status</th><th>History</th></tr></thead>
                <tbody>
                    @foreach ($data['paid'] as $row)
                        <tr>
                            <td>{{ $row['center_name'] }}</td>
                            <td>{{ $row['claim_number'] }}</td>
                            <td>{{ $row['recorded_paid_date'] ?: '—' }}</td>
                            <td>{{ $row['actual_paid_date'] ?: 'Pending verification' }}</td>
                            <td>{{ $row['interest_status_label'] }}</td>
                            <td><button type="button" wire:click="$set('historyClaimId', {{ $row['id'] }})" class="underline">View</button></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            @if ($historyClaimId)
                <div class="rounded border p-3 text-sm">
                    <strong>Paid date correction history</strong>
                    @forelse ($data['paid_history'] as $audit)
                        <div>{{ $audit['updated_at'] }} · {{ $audit['updated_by'] }} · {{ $audit['previous_paid_date'] ?: 'Pending' }} → {{ $audit['actual_paid_date'] }} · {{ $audit['reason'] }}</div>
                    @empty
                        <div>No paid date corrections recorded.</div>
                    @endforelse
                </div>
            @endif
            @if ($data['can_record'])
                <form wire:submit="updatePaidDate" class="grid gap-3 md:grid-cols-4 text-sm">
                    <label>Expense
                        <select wire:model="paidClaimId" class="mt-1 block w-full rounded border px-2 py-1">
                            <option value="">Select expense</option>
                            @foreach ($data['paid'] as $row)
                                <option value="{{ $row['id'] }}">{{ $row['claim_number'] }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label>Actual paid date<input type="date" wire:model="paidDate" class="mt-1 block w-full rounded border px-2 py-1" /></label>
                    <label>Reason<input wire:model="paidReason" class="mt-1 block w-full rounded border px-2 py-1" /></label>
                    <button type="submit" class="is-primary">Update Paid Date</button>
                </form>
            @endif
        @endif
    </div>
</x-filament-panels::page>
