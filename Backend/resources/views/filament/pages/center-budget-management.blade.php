<x-filament-panels::page>
    @include('filament.partials.center-budget-page-styles')
    @php($board = $this->board())
    @php($summary = $board['dashboard']['summary'] ?? [])
    @php($actions = $board['dashboard']['actions'] ?? [])
    @php($exportQuery = array_filter(['center_id' => $centerId, 'from' => $from ?: null, 'to' => $to ?: null, 'transaction_type' => $ledgerType ?: null, 'reference' => $ledgerReference ?: null]))

    <div class="ft-budget-toolbar">
        <label>Center
            <select wire:model.live="centerId">
                <option value="">{{ $board['all_centers_label'] }}</option>
                @foreach (($board['dashboard']['centers'] ?? []) as $center)
                    <option value="{{ $center->id }}">{{ $center->name }}</option>
                @endforeach
            </select>
        </label>
    </div>

    @unless ($board['uses_admin_tabs'])
        <nav class="ft-budget-tabs" aria-label="Center Budget">
            @foreach (['dashboard' => 'Budget Dashboard', 'requests' => 'Fund Raise Requests', 'credits' => 'Fund Credits', 'income' => 'Income Received', 'withdrawals' => 'Budget Withdrawal', 'ledger' => 'Budget Ledger', 'interest' => 'Interest Statement', 'reports' => 'Financial Reports'] as $key => $label)
                <button type="button" wire:click="$set('section', '{{ $key }}')" class="{{ $section === $key ? 'is-active' : '' }}">{{ $label }}</button>
            @endforeach
        </nav>
    @endunless

    @if ($section === 'dashboard')
        @if (empty($summary['activated']))
            <p class="ft-budget-note">Opening balances are unverified. Dashboard amounts are loaded from the budget calculator and stay at the verified opening position until activation.</p>
        @endif
        <div class="ft-budget-grid">
            <div class="ft-budget-card is-primary"><span>Available Budget</span><strong>₹{{ $summary['available_budget'] ?? '0.00' }}</strong></div>
            <div class="ft-budget-card"><span>Company Fund Credited</span><strong>₹{{ $summary['total_company_fund_credited'] ?? '0.00' }}</strong></div>
            <div class="ft-budget-card"><span>Income Received</span><strong>₹{{ $summary['total_income_received'] ?? '0.00' }}</strong></div>
            <div class="ft-budget-card"><span>Paid Expenses</span><strong>₹{{ $summary['total_paid_expenses'] ?? '0.00' }}</strong></div>
            <div class="ft-budget-card"><span>Reserved Budget</span><strong>₹{{ $summary['reserved_budget'] ?? '0.00' }}</strong></div>
            <div class="ft-budget-card"><span>Withdrawal to Company</span><strong>₹{{ $summary['total_withdrawal_to_company'] ?? '0.00' }}</strong></div>
            <div class="ft-budget-card"><span>Outstanding Company Fund</span><strong>₹{{ $summary['outstanding_company_principal'] ?? '0.00' }}</strong></div>
            <div class="ft-budget-card"><span>Current Monthly Interest</span><strong>₹{{ $summary['current_monthly_interest'] ?? '0.00' }}</strong></div>
            <div class="ft-budget-card"><span>Total Accrued Interest</span><strong>₹{{ $summary['total_accrued_interest'] ?? '0.00' }}</strong></div>
            <div class="ft-budget-card"><span>Pending Fund Requests</span><strong>{{ $summary['pending_fund_raise_requests'] ?? 0 }}</strong></div>
        </div>
        @if (! empty($actions['request_fund']) && empty($actions['initiate_fund_raise_request']))
            <form class="ft-budget-form" wire:submit.prevent="requestFund">
                <label>Amount<input wire:model="amount" inputmode="decimal" /></label>
                <label class="is-wide">Reason<input wire:model="reason" /></label>
                <div class="ft-budget-form-actions">
                    <button type="submit" class="ft-budget-button">Request Fund</button>
                </div>
            </form>
        @endif
        @if (! empty($actions['initiate_fund_raise_request']))
            <div class="ft-budget-actions">
                <button type="button" class="ft-budget-button" wire:click="openFundRaiseForm">+ Fund Raise Request</button>
            </div>
            @if ($showFundRaiseForm)
                <form class="ft-budget-form" wire:submit.prevent="requestFund">
                    <label>Center
                        <select wire:model="centerId">
                            <option value="">Select center</option>
                            @foreach (($board['dashboard']['centers'] ?? []) as $center)
                                <option value="{{ $center->id }}">{{ $center->name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label>Amount<input wire:model="amount" inputmode="decimal" /></label>
                    <label class="is-wide">Remarks<input wire:model="remarks" /></label>
                    <div class="ft-budget-form-actions">
                        <button type="submit" class="ft-budget-button">Submit Fund Raise Request</button>
                    </div>
                </form>
            @endif
        @endif
    @endif

    @if ($section === 'requests')
        @if (! empty($actions['initiate_fund_raise_request']))
            <div class="ft-budget-actions">
                <button type="button" class="ft-budget-button" wire:click="openFundRaiseForm">+ Fund Raise Request</button>
            </div>
            @if ($showFundRaiseForm)
                <form class="ft-budget-form" wire:submit.prevent="requestFund">
                    <label>Center
                        <select wire:model="centerId">
                            <option value="">Select center</option>
                            @foreach (($board['dashboard']['centers'] ?? []) as $center)
                                <option value="{{ $center->id }}">{{ $center->name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label>Amount<input wire:model="amount" inputmode="decimal" /></label>
                    <label class="is-wide">Remarks<input wire:model="remarks" /></label>
                    <div class="ft-budget-form-actions">
                        <button type="submit" class="ft-budget-button">Submit Fund Raise Request</button>
                    </div>
                </form>
            @endif
        @endif
        <div class="ft-budget-table-wrap">
            <table class="ft-budget-table">
                <thead><tr><th>Reference</th><th>Center</th><th>Status</th><th class="num">Requested</th><th class="num">Approved</th><th class="num">Credited</th></tr></thead>
                <tbody>
                @forelse ($board['requests'] as $row)
                    <tr>
                        <td><button type="button" class="ft-budget-button is-secondary" wire:click="$set('requestId', {{ $row['id'] }})">{{ $row['reference'] }}</button></td>
                        <td>{{ $row['center_name'] }}</td>
                        <td><span class="ft-budget-status">{{ $row['status_label'] }}</span></td>
                        <td class="num">₹{{ $row['requested_amount'] }}</td>
                        <td class="num">₹{{ $row['approved_amount'] ?? '—' }}</td>
                        <td class="num">₹{{ $row['credited_amount'] }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="ft-budget-muted">No fund raise requests.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @if ($requestId)
            @php($selected = collect($board['requests'])->firstWhere('id', $requestId))
            <div class="ft-budget-form">
                @if (! empty($actions['review_fund_request']) || ! empty($actions['approve_fund_request']))
                    <label>Recommended amount<input wire:model="recommendedAmount" /></label>
                    <label>Approved amount<input wire:model="approvedAmount" /></label>
                    <label class="is-wide">Remarks<input wire:model="remarks" /></label>
                @endif
                <div class="ft-budget-form-actions">
                    @if (! empty($actions['review_fund_request']) && in_array($selected['status'] ?? '', ['pending_center_coordinator', 'returned_for_correction'], true))
                        <button type="button" wire:click="coordinatorSubmit" class="ft-budget-button">Approve</button>
                        <button type="button" wire:click="coordinatorReturn" class="ft-budget-button is-secondary">Return</button>
                        <button type="button" wire:click="coordinatorReject" class="ft-budget-button is-danger">Reject</button>
                    @endif
                    @if (! empty($actions['approve_fund_request']) && ($selected['status'] ?? '') === 'pending_director_approval')
                        <button type="button" wire:click="directorApprove" class="ft-budget-button">Approve</button>
                        <button type="button" wire:click="directorReject" class="ft-budget-button is-danger">Reject</button>
                    @endif
                </div>
                @if (! empty($selected['timeline']))
                    <div class="is-wide">
                        <p><strong>Approval history</strong></p>
                        @foreach ($selected['timeline'] as $event)
                            <p class="ft-budget-muted">{{ $event['acted_at'] }} · {{ $event['acted_by'] }} · {{ $event['action'] }} · Requested ₹{{ $event['requested_amount'] }} · Recommended ₹{{ $event['recommended_amount'] ?? '—' }} · Approved ₹{{ $event['approved_amount'] ?? '—' }} · Credited ₹{{ $event['credited_amount'] ?? '—' }} · {{ $event['remarks'] }}</p>
                        @endforeach
                    </div>
                @endif
            </div>
        @endif
    @endif

    @if ($section === 'credits')
        <div class="ft-budget-actions">
            @if (! empty($actions['credit_approved_fund']))
                <button type="button" class="ft-budget-button" wire:click="openCreditForm">+ Add Fund</button>
            @endif
            @if (! empty($actions['authorize_direct_fund']))
                <button type="button" class="ft-budget-button is-secondary" wire:click="$toggle('showAuthorizationForm')">Authorize Direct Fund Credit</button>
            @endif
        </div>
        @if ($showCreditForm && ! empty($actions['credit_approved_fund']))
            <form class="ft-budget-form" wire:submit.prevent="creditFund">
                <label>Center
                    <select wire:model.live="centerId">
                        <option value="">Select center</option>
                        @foreach (($board['dashboard']['centers'] ?? []) as $center)
                            <option value="{{ $center->id }}">{{ $center->name }}</option>
                        @endforeach
                    </select>
                </label>
                <label>Credit source
                    <select wire:model.live="creditSource">
                        <option value="request">Approved Fund Raise Request</option>
                        <option value="direct">Director-authorized Direct Fund Credit</option>
                    </select>
                </label>
                @if ($creditSource === 'direct')
                    @php($validAuthorizations = $this->validDirectAuthorizations())
                    <label>Direct Fund Authorization
                        <select wire:model="authorizationId">
                            <option value="">Select authorization</option>
                            @foreach ($validAuthorizations as $row)
                                <option value="{{ $row['id'] }}">{{ $row['reference'] }} · {{ $row['authorized_by'] ?: 'Director' }} · ₹{{ $row['remaining_amount'] }} remaining</option>
                            @endforeach
                        </select>
                    </label>
                    @if ($validAuthorizations === [])
                        <p class="ft-budget-muted is-wide">No Director-authorized Direct Fund Credit is available for the selected center.</p>
                    @endif
                @else
                    @php($validRequests = $this->validPendingCredits())
                    <label>Approved Fund Raise Request
                        <select wire:model="requestId">
                            <option value="">Select request</option>
                            @foreach ($validRequests as $row)
                                <option value="{{ $row['id'] }}">{{ $row['reference'] }} · ₹{{ $row['remaining_approved'] }} remaining</option>
                            @endforeach
                        </select>
                    </label>
                @endif
                <label>Amount<input wire:model="amount" inputmode="decimal" /></label>
                <label>Credit Date<input type="date" wire:model="creditDate" /></label>
                <label>Payment Mode
                    <select wire:model.live="paymentMode">
                        <option value="bank_transfer">Bank Transfer</option>
                        <option value="neft">NEFT</option>
                        <option value="rtgs">RTGS</option>
                        <option value="imps">IMPS</option>
                        <option value="upi">UPI</option>
                        <option value="cheque">Cheque</option>
                        <option value="cash">Cash</option>
                    </select>
                </label>
                @if ($paymentMode !== 'cash')
                    <label>{{ $this->referenceLabel() }}<input wire:model="utr" /></label>
                @endif
                <label class="is-wide">Remarks<input wire:model="remarks" /></label>
                <label class="is-wide">Supporting Document (optional)<input type="file" wire:model="supportingDocument" /></label>
                <div class="ft-budget-form-actions">
                    <button type="submit" class="ft-budget-button" wire:loading.attr="disabled" wire:target="creditFund">Credit Fund</button>
                </div>
            </form>
        @endif
        @if ($showAuthorizationForm && ! empty($actions['authorize_direct_fund']))
            <form class="ft-budget-form" wire:submit.prevent="authorizeDirectFund">
                <label>Amount<input wire:model="amount" inputmode="decimal" /></label>
                <label class="is-wide">Reason<input wire:model="reason" /></label>
                <label class="is-wide">Remarks<input wire:model="remarks" /></label>
                <div class="ft-budget-form-actions">
                    <button type="submit" class="ft-budget-button">Record Director Authorization</button>
                </div>
            </form>
        @endif
        <div class="ft-budget-table-wrap">
            <table class="ft-budget-table">
                <thead><tr><th>Reference</th><th>Date</th><th>UTR</th><th>Mode</th><th class="num">Amount</th></tr></thead>
                <tbody>
                @forelse ($board['credits'] as $row)
                    <tr>
                        <td>{{ $row['reference'] }}</td>
                        <td>{{ $row['credited_on'] }}</td>
                        <td>{{ $row['utr_display'] ?? ($row['utr'] ?: '-') }}</td>
                        <td>{{ $row['payment_mode'] ?? '—' }}</td>
                        <td class="num">₹{{ $row['amount'] }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="ft-budget-muted">No fund credits posted.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    @endif

    @if ($section === 'income')
        @if (! empty($actions['add_income']))
            <div class="ft-budget-actions">
                <button type="button" class="ft-budget-button" wire:click="openIncomeForm">+ Add Income</button>
            </div>
        @endif
        @if ($showIncomeForm && ! empty($actions['add_income']))
            <form class="ft-budget-form" wire:submit.prevent="addIncome">
                <label>Center
                    <select wire:model="centerId">
                        <option value="">Select center</option>
                        @foreach (($board['dashboard']['centers'] ?? []) as $center)
                            <option value="{{ $center->id }}">{{ $center->name }}</option>
                        @endforeach
                    </select>
                </label>
                <label>Amount<input wire:model="amount" inputmode="decimal" /></label>
                <label>Income Date<input type="date" wire:model="incomeDate" /></label>
                <label>Income Source<input wire:model="incomeSource" /></label>
                <label>Payment Mode
                    <select wire:model.live="paymentMode">
                        <option value="bank_transfer">Bank Transfer</option>
                        <option value="neft">NEFT</option>
                        <option value="rtgs">RTGS</option>
                        <option value="imps">IMPS</option>
                        <option value="upi">UPI</option>
                        <option value="cheque">Cheque</option>
                        <option value="cash">Cash</option>
                    </select>
                </label>
                @if ($paymentMode !== 'cash')
                    <label>{{ $this->referenceLabel() }}<input wire:model="utr" /></label>
                @endif
                <label class="is-wide">Remarks<input wire:model="remarks" /></label>
                <label class="is-wide">Supporting Document (optional)<input type="file" wire:model="supportingDocument" /></label>
                <div class="ft-budget-form-actions">
                    <button type="submit" class="ft-budget-button">Record Income</button>
                </div>
            </form>
        @endif
        <div class="ft-budget-table-wrap">
            <table class="ft-budget-table">
                <thead><tr><th>Date</th><th>Source</th><th>Reference</th><th class="num">Amount</th><th>Status</th></tr></thead>
                <tbody>
                @forelse ($board['incomes'] as $row)
                    <tr>
                        <td>{{ $row['income_date'] ?? $row['received_on'] ?? '' }}</td>
                        <td>{{ $row['category'] ?? $row['source'] ?? '' }}</td>
                        <td>{{ $row['reference_display'] ?? (($row['reference'] ?? '') !== '' ? $row['reference'] : '-') }}</td>
                        <td class="num">₹{{ $row['amount'] ?? '0.00' }}</td>
                        <td>{{ $row['status'] ?? '' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="ft-budget-muted">No income recorded.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    @endif

    @if ($section === 'withdrawals')
        @if (! empty($actions['withdraw_budget']))
            <div class="ft-budget-actions">
                <button type="button" class="ft-budget-button" wire:click="$toggle('showWithdrawalForm')">+ Request Withdrawal</button>
            </div>
        @endif
        @if ($showWithdrawalForm && ! empty($actions['withdraw_budget']))
            <form class="ft-budget-form" wire:submit.prevent="requestWithdrawal">
                <label>Center
                    <select wire:model="centerId">
                        <option value="">Select center</option>
                        @foreach (($board['dashboard']['centers'] ?? []) as $center)
                            <option value="{{ $center->id }}">{{ $center->name }}</option>
                        @endforeach
                    </select>
                </label>
                <label>Withdrawal Amount<input wire:model="amount" inputmode="decimal" /></label>
                <label class="is-wide">Reason<input wire:model="reason" /></label>
                <div class="ft-budget-form-actions">
                    <button type="submit" class="ft-budget-button">Submit Withdrawal Request</button>
                </div>
            </form>
        @endif
        <div class="ft-budget-table-wrap">
            <table class="ft-budget-table">
                <thead><tr><th>Reference</th><th>Status</th><th class="num">Requested</th><th class="num">Approved</th></tr></thead>
                <tbody>
                @forelse (($board['withdrawals'] ?? []) as $row)
                    <tr>
                        <td><button type="button" class="ft-budget-button is-secondary" wire:click="$set('withdrawalId', {{ $row['id'] }})">{{ $row['reference'] }}</button></td>
                        <td><span class="ft-budget-status">{{ $row['status'] }}</span></td>
                        <td class="num">₹{{ $row['requested_amount'] }}</td>
                        <td class="num">₹{{ $row['approved_amount'] ?? '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="ft-budget-muted">No withdrawal requests.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @if (! empty($actions['approve_fund_request']) && $withdrawalId)
            <div class="ft-budget-form">
                <label>Approved amount<input wire:model="amount" /></label>
                <label class="is-wide">Remarks<input wire:model="remarks" /></label>
                <div class="ft-budget-form-actions">
                    <button type="button" wire:click="approveWithdrawal" class="ft-budget-button">Approve Withdrawal</button>
                    <button type="button" wire:click="rejectWithdrawal" class="ft-budget-button is-danger">Reject Withdrawal</button>
                </div>
            </div>
        @endif
        @if (! empty($actions['execute_withdrawal']))
            <form class="ft-budget-form" wire:submit.prevent="executeWithdrawal">
                <label>Approval Reference
                    <select wire:model="withdrawalId">
                        <option value="">Select approved withdrawal</option>
                        @foreach (($board['withdrawals'] ?? []) as $row)
                            @if ($row['status'] === 'approved_pending_execution')
                                <option value="{{ $row['id'] }}">{{ $row['reference'] }} · ₹{{ $row['approved_amount'] }}</option>
                            @endif
                        @endforeach
                    </select>
                </label>
                <label>Withdrawal Amount<input wire:model="amount" /></label>
                <label>Payment Date<input type="date" wire:model="creditDate" /></label>
                <label>Payment Mode
                    <select wire:model.live="paymentMode">
                        <option value="bank_transfer">Bank Transfer</option>
                        <option value="neft">NEFT</option>
                        <option value="rtgs">RTGS</option>
                        <option value="imps">IMPS</option>
                        <option value="upi">UPI</option>
                        <option value="cheque">Cheque</option>
                        <option value="cash">Cash</option>
                    </select>
                </label>
                @if ($paymentMode !== 'cash')
                    <label>{{ $this->referenceLabel() }}<input wire:model="utr" /></label>
                @endif
                <label class="is-wide">Remarks<input wire:model="remarks" /></label>
                <div class="ft-budget-form-actions">
                    <button type="submit" class="ft-budget-button">Execute Withdrawal</button>
                </div>
            </form>
        @endif
    @endif

    @if ($section === 'ledger')
        <div class="ft-budget-filters">
            <label>From<input type="date" wire:model.live="from" /></label>
            <label>To<input type="date" wire:model.live="to" /></label>
            <label>Transaction type
                <select wire:model.live="ledgerType">
                    <option value="">All types</option>
                    <option value="opening_balance">Opening Balance</option>
                    <option value="company_fund_credit">Fund Credit</option>
                    <option value="income_credit">Income</option>
                    <option value="expense_payment">Expense</option>
                    <option value="withdrawal_to_company">Withdrawal</option>
                </select>
            </label>
            <label>Reference<input wire:model.live="ledgerReference" /></label>
        </div>
        <div class="ft-budget-actions">
            @if ($centerId)
                <a class="ft-budget-button" href="{{ route('admin.center-budget.ledger.xlsx', $exportQuery) }}">Export Excel</a>
                <a class="ft-budget-button is-secondary" href="{{ route('admin.center-budget.ledger.pdf', $exportQuery) }}">Export PDF</a>
            @endif
        </div>
        <div class="ft-budget-table-wrap">
            <table class="ft-budget-table">
                <thead><tr><th>Date</th><th>Particulars</th><th class="num">Debit</th><th class="num">Credit</th><th class="num">Running Balance</th><th>Reference</th><th>Entered By</th></tr></thead>
                <tbody>
                @forelse (($board['ledger']['entries'] ?? []) as $row)
                    <tr>
                        <td>{{ $row['date'] }}</td>
                        <td>{{ $row['description'] }}</td>
                        <td class="num">{{ $row['debit'] }}</td>
                        <td class="num">{{ $row['credit'] }}</td>
                        <td class="num">{{ $row['running_balance'] }}</td>
                        <td>{{ $row['reference'] }}</td>
                        <td>{{ $row['entered_by'] ?? '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="ft-budget-muted">No ledger entries for the selected filters.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <p class="ft-budget-muted">Running Balance is the posted ledger balance. Available Budget equals Running Balance minus Reserved Budget.</p>
        <p><strong>Active expense reservations</strong></p>
        @forelse (($board['ledger']['reservations'] ?? []) as $row)
            <p class="ft-budget-muted">{{ $row['claim_number'] }} · ₹{{ $row['amount'] }}</p>
        @empty
            <p class="ft-budget-muted">No active reservations.</p>
        @endforelse
    @endif

    @if ($section === 'interest')
        @php($statement = $board['interest']['statement'] ?? [])
        <div class="ft-budget-filters">
            <label>From<input type="date" wire:model.live="from" /></label>
            <label>To<input type="date" wire:model.live="to" /></label>
        </div>
        <div class="ft-budget-grid">
            <div class="ft-budget-card"><span>Opening Principal</span><strong>₹{{ $statement['opening_principal'] ?? '0.00' }}</strong></div>
            <div class="ft-budget-card"><span>Fund Credits</span><strong>₹{{ $statement['fund_credits'] ?? '0.00' }}</strong></div>
            <div class="ft-budget-card"><span>Principal Repayments</span><strong>₹{{ $statement['principal_repayments'] ?? '0.00' }}</strong></div>
            <div class="ft-budget-card"><span>Closing Principal</span><strong>₹{{ $statement['closing_principal'] ?? '0.00' }}</strong></div>
            <div class="ft-budget-card"><span>Interest Rate</span><strong>{{ $statement['interest_rate'] ?? '2.00' }}%</strong></div>
            <div class="ft-budget-card"><span>Interest Period</span><strong>{{ ($statement['interest_period_from'] ?? 'Opening') }} – {{ $statement['interest_period_to'] ?? '' }}</strong></div>
            <div class="ft-budget-card"><span>Interest Accrued</span><strong>₹{{ $statement['interest_accrued'] ?? '0.00' }}</strong></div>
            <div class="ft-budget-card"><span>Total Accrued Interest</span><strong>₹{{ $statement['total_accrued_interest'] ?? '0.00' }}</strong></div>
            <div class="ft-budget-card"><span>Interest Paid</span><strong>₹{{ $statement['interest_paid'] ?? '0.00' }}</strong></div>
            <div class="ft-budget-card"><span>Outstanding Interest</span><strong>₹{{ $statement['outstanding_interest'] ?? '0.00' }}</strong></div>
        </div>
        <div class="ft-budget-table-wrap">
            <table class="ft-budget-table">
                <thead><tr><th>Date</th><th>Type</th><th class="num">Credit</th><th class="num">Repayment</th><th class="num">Outstanding Company Fund</th><th>Rate</th><th class="num">Accrued Interest</th></tr></thead>
                <tbody>
                @forelse (($board['interest']['principal_ledger'] ?? []) as $row)
                    <tr>
                        <td>{{ $row['fund_credit_date'] ?? $row['principal_repayment_date'] }}</td>
                        <td>{{ $row['transaction_type'] }}</td>
                        <td class="num">{{ $row['fund_credit_amount'] }}</td>
                        <td class="num">{{ $row['principal_repayment_amount'] }}</td>
                        <td class="num">{{ $row['outstanding_principal'] }}</td>
                        <td>{{ $row['interest_rate'] }}%</td>
                        <td class="num">{{ $row['accrued_interest'] }}</td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="ft-budget-muted">No principal movements.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    @endif

    @if ($section === 'reports')
        <div class="ft-budget-filters">
            <label>From<input type="date" wire:model.live="from" /></label>
            <label>To<input type="date" wire:model.live="to" /></label>
        </div>
        <div class="ft-budget-actions">
            <a class="ft-budget-button" href="{{ route('admin.center-budget.report.xlsx', $exportQuery) }}">Export Excel</a>
            <a class="ft-budget-button is-secondary" href="{{ route('admin.center-budget.report.pdf', $exportQuery) }}">Export PDF</a>
        </div>
        <div class="ft-budget-table-wrap">
            <table class="ft-budget-table">
                <thead><tr><th>Center</th><th class="num">Opening</th><th class="num">Fund Credits</th><th class="num">Income</th><th class="num">Paid</th><th class="num">Reserved</th><th class="num">Withdrawals</th><th class="num">Closing</th><th class="num">Principal</th><th class="num">Period Interest</th><th class="num">Outstanding Interest</th></tr></thead>
                <tbody>
                @foreach (($board['report']['rows'] ?? []) as $row)
                    <tr>
                        <td>{{ $row['center_name'] }}</td>
                        <td class="num">{{ $row['opening_budget'] }}</td>
                        <td class="num">{{ $row['company_fund_credits'] }}</td>
                        <td class="num">{{ $row['income_received'] }}</td>
                        <td class="num">{{ $row['paid_expenses'] }}</td>
                        <td class="num">{{ $row['reserved_budget'] }}</td>
                        <td class="num">{{ $row['withdrawals'] }}</td>
                        <td class="num">{{ $row['closing_available_budget'] }}</td>
                        <td class="num">{{ $row['outstanding_principal'] }}</td>
                        <td class="num">{{ $row['interest_accrued_period'] }}</td>
                        <td class="num">{{ $row['outstanding_accrued_interest'] }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        <div class="ft-budget-table-wrap">
            <table class="ft-budget-table">
                <thead><tr><th>Reference</th><th>Date</th><th>UTR</th><th>Mode</th><th class="num">Amount</th></tr></thead>
                <tbody>
                @forelse (($board['report']['credits'] ?? []) as $row)
                    <tr>
                        <td>{{ $row['reference'] }}</td>
                        <td>{{ $row['credited_on'] }}</td>
                        <td>{{ $row['utr_display'] ?? '-' }}</td>
                        <td>{{ $row['payment_mode'] ?? '—' }}</td>
                        <td class="num">₹{{ $row['amount'] }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="ft-budget-muted">No fund credits in this report.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <p class="ft-budget-muted">Opening balances remain unverified until authorized. Production activation is not performed from this screen automatically.</p>
    @endif
</x-filament-panels::page>
