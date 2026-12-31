<x-filament-panels::page>
    @include('filament.partials.center-budget-page-styles')
    @php($board = $this->board())
    @php($summary = $board['dashboard']['summary'] ?? [])
    @php($report = $board['report']['summary'] ?? [])
    @php($actions = $board['dashboard']['actions'] ?? [])
    @php($pendingCount = (int) ($summary['pending_fund_raise_requests'] ?? 0))
    @php($selectedCenter = collect($board['dashboard']['centers'] ?? [])->firstWhere('id', $centerId))
    @php($exportQuery = array_filter(['center_id' => $centerId, 'from' => $from ?: null, 'to' => $to ?: null, 'transaction_type' => $ledgerType ?: null, 'reference' => $ledgerReference ?: null, 'review_status' => $reviewStatus ?: null]))
    @php($ledgerExportQuery = $this->ledgerExportQuery())
    @php($ledgerBoard = $board['ledger'] ?? [])
    @php($periodTotals = $ledgerBoard['period_totals'] ?? [])
    @php($currentTotals = $ledgerBoard['current'] ?? [])
    @php($ledgerAvailable = $currentTotals['available_budget'] ?? $available)
    @php($ledgerBalance = $currentTotals['balance_outstanding'] ?? $balance)
    @php($ledgerAvailableNegative = \App\Support\Money::compare($ledgerAvailable, '0.00') < 0)
    @php($ledgerAsOn = ! empty($ledgerBoard['as_of']) ? \Illuminate\Support\Carbon::parse($ledgerBoard['as_of'])->format('d-m-Y') : '')
    @php($available = $summary['actual_available_budget'] ?? $summary['available_budget'] ?? '0.00')
    @php($balance = $summary['balance_outstanding'] ?? $summary['outstanding_company_principal'] ?? '0.00')
    @php($availableNegative = \App\Support\Money::compare($available, '0.00') < 0)
    @php($inr = static fn ($amount) => \App\Support\Money::inrIndian($amount ?? '0.00'))
    @php($canTransact = ! empty($actions['credit_approved_fund']) || ! empty($actions['add_income']) || ! empty($actions['execute_withdrawal']))
    @php($periodIncome = $report['total_income'] ?? $summary['total_income_received'] ?? '0.00')
    @php($periodPaid = $report['total_paid_expenses'] ?? $summary['total_paid_expenses'] ?? '0.00')

    <div class="ft-budget-toolbar">
        <div>
            <strong>Financial Reports</strong>
            <div style="display:flex;flex-wrap:wrap;gap:12px;margin-top:8px;">
                <label>Center
                    <select wire:model.live="centerId">
                        <option value="">{{ $board['all_centers_label'] }}</option>
                        @foreach (($board['dashboard']['centers'] ?? []) as $center)
                            <option value="{{ $center->id }}">{{ $center->name }}</option>
                        @endforeach
                    </select>
                </label>
                <label>Financial Year
                    <select wire:model.live="period">
                        <option value="financial_year">Financial Year</option>
                        <option value="this_month">This Month</option>
                        <option value="last_month">Last Month</option>
                        <option value="all_time">All</option>
                        <option value="custom">Custom Date Range</option>
                    </select>
                </label>
                @if ($period === 'custom')
                    <label>From<input type="date" wire:model.live="periodFrom"></label>
                    <label>To<input type="date" wire:model.live="periodTo"></label>
                @endif
            </div>
        </div>
        <div class="ft-budget-actions">
            @if ($canTransact)
                <div class="ft-budget-menu-wrap">
                    <button type="button" class="ft-budget-button" wire:click="openTransactionMenu">+ New Transaction</button>
                    @if ($showTransactionMenu)
                        <div class="ft-budget-menu" role="menu">
                            @if (! empty($actions['credit_approved_fund']))
                                <button type="button" role="menuitem" wire:click="openTransaction('credit')">Credit Fund</button>
                            @endif
                            @if (! empty($actions['add_income']))
                                <button type="button" role="menuitem" wire:click="openTransaction('income')">Add Income</button>
                            @endif
                    @if (! empty($actions['execute_withdrawal']))
                        <button type="button" role="menuitem" wire:click="openTransaction('return')">Return Fund</button>
                    @endif
                        </div>
                    @endif
                </div>
            @endif
        </div>
    </div>

    <nav class="ft-budget-tabs" aria-label="Financial Reports">
        <button type="button" wire:click="$set('tab', 'overview')" class="{{ $tab === 'overview' ? 'is-active' : '' }}">Overview</button>
        <button type="button" wire:click="$set('tab', 'ledger')" class="{{ $tab === 'ledger' ? 'is-active' : '' }}">Budget Ledger</button>
        <button type="button" wire:click="$set('tab', 'expenses')" class="{{ $tab === 'expenses' ? 'is-active' : '' }}">Expense Ledger</button>
    </nav>

    @if ($tab === 'overview')
        @if (empty($summary['activated']))
            <p class="ft-budget-note">Opening balances are unverified. Opening amounts stay excluded until verification and activation. Posted fund credits, income, paid expenses, and fund returns are shown from existing records.</p>
        @endif
        <div class="ft-budget-hero">
            <button type="button" class="ft-budget-card is-available {{ $availableNegative ? 'is-negative' : '' }}" wire:click="openPopup('available')"><span>Available Fund</span><strong>{{ $inr($available) }}</strong><i class="ft-budget-chevron" aria-hidden="true"></i></button>
            <button type="button" class="ft-budget-card is-principal" wire:click="openPopup('balance')"><span>Total Debt</span><strong>{{ $inr($balance) }}</strong><i class="ft-budget-chevron" aria-hidden="true"></i></button>
        </div>
        @php($allCentersOverview = empty($centerId))
        @php($allCentersLoss = \App\Support\Money::compare($report['net_profit_loss'] ?? '0.00', '0.00') < 0)
        <div class="ft-budget-summary">
            <button type="button" class="ft-budget-has-chevron" wire:click="openPopup('income')"><span>Total Income</span><strong @if ($allCentersOverview) style="color:#047857" @endif>{{ $inr($report['total_income'] ?? $periodIncome) }}<i class="ft-budget-chevron" aria-hidden="true"></i></strong></button>
            <button type="button" class="ft-budget-has-chevron" wire:click="openExpenseLedger('')"><span>Total Expenses</span><strong @if ($allCentersOverview) style="color:#b91c1c" @endif>{{ $inr($report['total_expenses'] ?? '0.00') }}<i class="ft-budget-chevron" aria-hidden="true"></i></strong></button>
            @if ($allCentersOverview)
                <button type="button"><span>Total Interest</span><strong style="color:#b45309">{{ $inr($report['total_interest'] ?? $report['accrued_interest'] ?? '0.00') }}</strong></button>
                <button type="button"><span>Net Profit / Loss (Including Interest)</span><strong style="color:{{ $allCentersLoss ? '#b91c1c' : '#047857' }}">{{ $inr($report['net_profit_loss'] ?? '0.00') }}</strong></button>
            @else
                <button type="button"><span>Net Profit / Loss</span><strong>{{ $inr($report['net_profit_loss'] ?? '0.00') }}</strong></button>
            @endif
        </div>
        <div class="ft-budget-expense-grid is-three">
            <button type="button" wire:click="openExpenseLedger('asset')"><span>Asset Expenses</span><strong>{{ $inr($report['asset_expenses'] ?? '0.00') }}</strong></button>
            <button type="button" wire:click="openExpenseLedger('operating')"><span>Operating Expenses</span><strong>{{ $inr($report['operating_expenses'] ?? '0.00') }}</strong></button>
            <button type="button" wire:click="openExpenseLedger('')"><span>Total Expenses</span><strong>{{ $inr($report['total_expenses'] ?? '0.00') }}</strong></button>
        </div>
    @endif

    @if ($tab === 'ledger')
        @if ($centerId)
            <div class="ft-budget-ledger-cards">
                <article><span>Total Debt Received</span><strong>{{ $inr($periodTotals['fund_received'] ?? '0.00') }}</strong></article>
                <article><span>Total Income Received</span><strong>{{ $inr($periodTotals['income_received'] ?? '0.00') }}</strong></article>
                <article><span>Total Interest Paid</span><strong>{{ $inr($periodTotals['interest_returned'] ?? '0.00') }}</strong></article>
                <article><span>Total Principal Repaid</span><strong>{{ $inr($periodTotals['principal_returned'] ?? '0.00') }}</strong></article>
            </div>
            <div class="ft-budget-hero">
                <button type="button" class="ft-budget-card is-available {{ $ledgerAvailableNegative ? 'is-negative' : '' }}" wire:click="openPopup('available')"><span>Available Fund</span><strong>{{ $inr($ledgerAvailable) }}</strong>@if ($ledgerAsOn !== '')<small class="as-on">As on {{ $ledgerAsOn }}</small>@endif<i class="ft-budget-chevron" aria-hidden="true"></i></button>
                <button type="button" class="ft-budget-card is-debt" wire:click="openPopup('balance')"><span>Total Debt (Including Interest)</span><strong>{{ $inr($ledgerBalance) }}</strong>@if ($ledgerAsOn !== '')<small class="as-on">As on {{ $ledgerAsOn }}</small>@endif<i class="ft-budget-chevron" aria-hidden="true"></i></button>
            </div>
            <div class="ft-budget-ledger-meta">
                <span>Current Monthly Interest Rate <strong>{{ $currentTotals['monthly_rate'] ?? $summary['monthly_rate'] ?? '—' }}%</strong></span>
                <span>Total Monthly Interest <strong>{{ $inr($currentTotals['current_monthly_interest'] ?? $summary['current_monthly_interest'] ?? '0.00') }}</strong></span>
            </div>
            @php($legacy = $ledgerBoard['legacy_interest'] ?? [])
            @if (\App\Support\Money::compare($legacy['difference'] ?? '0.00', '0.00') !== 0)
                <p class="ft-budget-note">Legacy daily-interest accrual {{ $inr($legacy['legacy_accrued'] ?? '0.00') }} differs from the current calendar-month calculation {{ $inr($legacy['current_accrued'] ?? '0.00') }}. Settled interest payments were not changed.</p>
            @endif
        @endif
        <div class="ft-budget-filters">
            <label>From Date<input type="date" wire:model.live="ledgerFrom" /></label>
            <label>To Date<input type="date" wire:model.live="ledgerTo" /></label>
            <label>Transaction Type
                <select wire:model.live="ledgerType">
                    <option value="">All Transactions</option>
                    <option value="company_fund_credit">Fund Credit</option>
                    <option value="income_credit">Income Received</option>
                    <option value="interest_payment">Interest Return</option>
                    <option value="partial_principal_return">Partial Principal Return</option>
                    <option value="full_principal_return">Full Principal Return</option>
                </select>
            </label>
            <label>Fund Reference<input type="search" wire:model.live.debounce.400ms="ledgerFundReference" placeholder="FUND-2027-000001" /></label>
        </div>
        <div class="ft-budget-actions">
            @if ($centerId)
                <a class="ft-budget-button" href="{{ route('admin.center-budget.ledger.xlsx', $ledgerExportQuery) }}">Export Excel</a>
                <a class="ft-budget-button is-secondary" href="{{ route('admin.center-budget.ledger.pdf', $ledgerExportQuery) }}">Export PDF</a>
            @endif
        </div>
        <div class="ft-budget-table-wrap">
            <table class="ft-budget-table ft-budget-ledger-table">
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>Particulars</th>
                        <th>Fund Reference</th>
                        <th class="num">Debit</th>
                        <th class="num">Credit</th>
                        <th class="num">Principal O/S</th>
                        <th>Duration</th>
                        <th class="num">Monthly Interest</th>
                        <th class="num">Interest O/S</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                @forelse (($ledgerBoard['entries'] ?? []) as $row)
                    <tr>
                        <td>{{ $row['date'] }}</td>
                        <td>
                            @if (($row['transaction_type'] ?? '') === 'company_fund_credit' && ! empty($row['credit_id']))
                                <button type="button" class="ft-budget-link" wire:click="openCreditDetails({{ $row['credit_id'] }})">{{ $row['particulars'] ?? 'Fund Credit' }}</button>
                            @elseif (in_array($row['transaction_type'] ?? '', ['interest_payment', 'principal_return', 'withdrawal_to_company'], true) && ! empty($row['return_id']))
                                <button type="button" class="ft-budget-link" wire:click="openReturnDetails({{ $row['return_id'] }})">{{ $row['particulars'] ?? $row['description'] }}</button>
                            @else
                                {{ $row['particulars'] ?? $row['description'] }}
                            @endif
                        </td>
                        <td>
                            @if (! empty($row['fund_id']) && ! empty($row['fund_reference']))
                                <button type="button" class="ft-budget-link" wire:click="openFundDetails('{{ $row['fund_id'] }}')">{{ $row['fund_reference'] }}</button>
                            @else
                                {{ $row['fund_reference'] ?: '—' }}
                            @endif
                        </td>
                        <td class="num">{{ \App\Support\Money::compare($row['debit'] ?? '0.00', '0.00') === 0 ? '—' : $inr($row['debit']) }}</td>
                        <td class="num">{{ \App\Support\Money::compare($row['credit'] ?? '0.00', '0.00') === 0 ? '—' : $inr($row['credit']) }}</td>
                        <td class="num">{{ isset($row['principal_outstanding']) ? $inr($row['principal_outstanding']) : '—' }}</td>
                        <td>{{ $row['duration'] ?? '—' }}</td>
                        <td class="num">{{ isset($row['monthly_interest']) ? $inr($row['monthly_interest']) : '—' }}</td>
                        <td class="num">{{ isset($row['interest_outstanding']) ? $inr($row['interest_outstanding']) : '—' }}</td>
                        <td>
                            @if (! empty($row['row_status']))
                                <span class="ft-budget-status is-{{ $row['row_status_code'] ?? 'active' }}">{{ $row['row_status'] }}</span>
                            @else
                                —
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="10" class="ft-budget-muted">{{ $centerId ? 'No ledger entries for the selected filters.' : 'Select a center to view the ledger.' }}</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @if ($centerId)
            <div class="ft-budget-ledger-totals">
                <span>Total Principal Outstanding <strong>{{ $inr($currentTotals['outstanding_company_principal'] ?? '0.00') }}</strong></span>
                <span>Total Monthly Interest <strong>{{ $inr($currentTotals['current_monthly_interest'] ?? '0.00') }}</strong></span>
                <span>Total Interest Outstanding <strong>{{ $inr($currentTotals['outstanding_accrued_interest'] ?? '0.00') }}</strong></span>
                <span>Total Debt (Including Interest) <strong>{{ $inr($ledgerBalance) }}</strong></span>
            </div>
            <p class="ft-budget-muted">Current outstanding totals use only the latest active period of each fund and are independent of the date filters.</p>
        @endif
    @endif

    @if ($tab === 'expenses')
        @php($data = $this->reportData())
        @php($ledger = $this->ledgerBreakdownData())
        @php($moneyColumns = [])
        @foreach ($data['columns'] as $index => $column)
            @if (str_contains($column, 'Amount') || str_contains($column, 'Outstanding') || str_contains($column, 'Interest') || str_contains($column, 'Principal'))
                @php($moneyColumns[] = $index)
            @endif
        @endforeach
        @php($statusIndex = array_search('Payment Status', $data['columns'], true))
        @php($viewIndex = array_search('View Expense', $data['columns'], true))
        @php($wrapColumns = [])
        @foreach ($data['columns'] as $index => $column)
            @if (in_array($column, ['Center', 'Description', 'Vendor', 'Reference', 'Expense Title', 'Vendor / Employee', 'Particulars'], true))
                @php($wrapColumns[] = $index)
            @endif
        @endforeach
        <div class="sn-fin-report">
            <div class="ft-budget-expense-grid is-three">
                <button type="button" wire:click="openExpenseLedger('asset')"><span>Asset Expenses</span><strong>{{ $inr($ledger['breakdown']['asset_expenses'] ?? '0.00') }}</strong></button>
                <button type="button" wire:click="openExpenseLedger('operating')"><span>Operating Expenses</span><strong>{{ $inr($ledger['breakdown']['operating_expenses'] ?? '0.00') }}</strong></button>
                <button type="button" wire:click="openExpenseLedger('')"><span>Total Expenses</span><strong>{{ $inr($ledger['breakdown']['total_expenses'] ?? '0.00') }}</strong></button>
            </div>
            <form class="sn-fin-filters" wire:submit="applyFilters">
                <label>From Date<input type="date" wire:model="expenseFrom" class="sn-fin-control" /></label>
                <label>To Date<input type="date" wire:model="expenseTo" class="sn-fin-control" /></label>
                <label>Expense Type
                    <select wire:model="expenseType" class="sn-fin-control">
                        <option value="">All</option>
                        <option value="asset">Asset</option>
                        <option value="operating">Operating</option>
                    </select>
                </label>
                <label>Expense Category
                    <select wire:model="category" class="sn-fin-control">
                        <option value="">All categories</option>
                        @foreach ($this->categoryOptions() as $code => $label)
                            <option value="{{ $code }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <label>Sort
                    <select wire:model="sort" class="sn-fin-control">
                        <option value="latest">Latest Date</option>
                        <option value="oldest">Oldest Date</option>
                        <option value="highest">Highest Amount</option>
                        <option value="lowest">Lowest Amount</option>
                    </select>
                </label>
                <details>
                    <summary>Advanced Filters</summary>
                    <label>Vendor / Employee<input type="text" wire:model="party" class="sn-fin-control"></label>
                    <label>Payment Mode
                        <select wire:model="expensePaymentMode" class="sn-fin-control">
                            <option value="">All</option>
                            <option value="cash">Cash</option>
                            <option value="neft">NEFT</option>
                            <option value="rtgs">RTGS</option>
                            <option value="imps">IMPS</option>
                            <option value="upi">UPI</option>
                            <option value="cheque">Cheque</option>
                            <option value="bank_transfer">Bank Transfer</option>
                            <option value="wallet">Wallet</option>
                        </select>
                    </label>
                    <label>Search by Expense Title<input type="search" wire:model="search" class="sn-fin-control"></label>
                    <label>Payment ID / Expense ID<input type="text" wire:model="expenseId" class="sn-fin-control"></label>
                    <label>Transaction Reference<input type="text" wire:model="expenseReference" class="sn-fin-control"></label>
                </details>
                <div class="sn-fin-filter-actions">
                    <button type="submit" class="sn-fin-btn is-apply">Apply Filters</button>
                    <button type="button" class="sn-fin-btn is-reset" wire:click="resetFilters">Reset Filters</button>
                </div>
            </form>
            <div class="sn-fin-toolbar">
                <div>
                    <h2>Expense Ledger</h2>
                    <p>{{ $data['total_rows'] }} filtered {{ $data['total_rows'] === 1 ? 'row' : 'rows' }}</p>
                </div>
                <div class="sn-fin-exports">
                    <a class="sn-fin-export is-pdf" href="{{ $this->exportUrl('pdf') }}">PDF Export</a>
                    <a class="sn-fin-export is-excel" href="{{ $this->exportUrl('xlsx') }}">Excel Export</a>
                </div>
            </div>
            @include('filament.pages.partials.expense-financial-table', ['data' => $data, 'moneyColumns' => $moneyColumns, 'statusIndex' => $statusIndex, 'viewIndex' => $viewIndex, 'wrapColumns' => $wrapColumns])
            <div class="sn-fin-pager">
                <span>Page {{ $data['page'] }} of {{ $data['pages'] }}</span>
                <div>
                    <button type="button" wire:click="goToPage({{ $data['page'] - 1 }})" @disabled($data['page'] <= 1)>Previous</button>
                    <button type="button" wire:click="goToPage({{ $data['page'] + 1 }})" @disabled($data['page'] >= $data['pages'])>Next</button>
                </div>
            </div>
        </div>
    @endif

    @if ($popup === 'available')
        <div class="ft-budget-overlay" wire:click.self="closePopup">
            <div class="ft-budget-modal">
                <h3>Available Fund</h3>
                <div class="ft-budget-summary">
                    <button type="button"><span>Verified Opening Budget</span><strong>{{ $inr(! empty($summary['activated']) ? ($summary['opening_available_budget'] ?? '0.00') : '0.00') }}</strong></button>
                    <button type="button"><span>Fund Received</span><strong>{{ $inr($summary['total_company_fund_credited'] ?? '0.00') }}</strong></button>
                    <button type="button"><span>Income Received</span><strong>{{ $inr($summary['total_income_received'] ?? '0.00') }}</strong></button>
                    <button type="button"><span>Paid Expenses</span><strong>{{ $inr($summary['total_paid_expenses'] ?? '0.00') }}</strong></button>
                    <button type="button"><span>Interest Paid</span><strong>{{ $inr($summary['interest_paid'] ?? '0.00') }}</strong></button>
                    <button type="button"><span>Principal Returned</span><strong>{{ $inr($summary['principal_returned'] ?? '0.00') }}</strong></button>
                    <button type="button"><span>Authorized Adjustments</span><strong>{{ $inr($summary['authorized_adjustments'] ?? '0.00') }}</strong></button>
                    <button type="button"><span>Available Fund</span><strong class="{{ $availableNegative ? 'ft-budget-amount is-negative' : '' }}">{{ $inr($available) }}</strong></button>
                </div>
                <button type="button" class="ft-budget-button is-secondary" wire:click="closePopup">Close</button>
            </div>
        </div>
    @endif

    @if ($popup === 'balance')
        <div class="ft-budget-overlay" wire:click.self="closePopup">
            <div class="ft-budget-modal">
                <h3>Total Debt</h3>
                <div class="ft-budget-summary">
                    <button type="button"><span>Fund Received</span><strong>{{ $inr($summary['total_company_fund_credited'] ?? '0.00') }}</strong></button>
                    <button type="button"><span>Fund Returned (Principal)</span><strong>{{ $inr($summary['principal_returned'] ?? '0.00') }}</strong></button>
                </div>
                <div class="ft-budget-hero">
                    <div class="ft-budget-card"><span>Principal Outstanding</span><strong>{{ $inr($summary['outstanding_company_principal'] ?? '0.00') }}</strong></div>
                    <div class="ft-budget-card"><span>Current Interest Rate</span><strong>{{ $summary['monthly_rate'] ?? '—' }}%</strong></div>
                </div>
                <div class="ft-budget-summary">
                    <button type="button"><span>Monthly Interest Amount</span><strong>{{ $inr($summary['current_monthly_interest'] ?? '0.00') }}</strong></button>
                    <button type="button"><span>Total Accrued Interest</span><strong>{{ $inr($summary['total_accrued_interest'] ?? '0.00') }}</strong></button>
                    <button type="button"><span>Interest Recovered</span><strong>{{ $inr($summary['interest_paid'] ?? $summary['interest_settled'] ?? '0.00') }}</strong></button>
                    <button type="button"><span>Interest Outstanding</span><strong>{{ $inr($summary['outstanding_accrued_interest'] ?? '0.00') }}</strong></button>
                    <button type="button"><span>Total Debt</span><strong>{{ $inr($balance) }}</strong></button>
                </div>
                <div class="ft-budget-form-actions">
                    <button type="button" class="ft-budget-button is-secondary ft-budget-review" wire:click="openPopup('funds')">View Fund-wise Details<i class="ft-budget-chevron" aria-hidden="true"></i></button>
                    @if (! empty($actions['execute_withdrawal']))
                        <button type="button" class="ft-budget-button" wire:click="openTransaction('return')">Return Fund</button>
                    @endif
                    <button type="button" class="ft-budget-button is-secondary" wire:click="closePopup">Close</button>
                </div>
            </div>
        </div>
    @endif

    @if ($popup === 'funds')
        <div class="ft-budget-overlay" wire:click.self="closePopup">
            <div class="ft-budget-modal" style="width:min(860px,100%)">
                <h3>Fund-wise Details</h3>
                <div class="ft-budget-table-wrap">
                    <table class="ft-budget-table">
                        <thead><tr><th>Credit Date</th><th class="num">Original Amount</th><th class="num">Principal Returned</th><th class="num">Principal Outstanding</th><th class="num">Interest Accrued</th><th class="num">Interest Paid</th><th class="num">Interest Outstanding</th><th>Through</th><th>Next</th><th>Status</th></tr></thead>
                        <tbody>
                        @forelse (($board['interest']['lots'] ?? []) as $row)
                            <tr>
                                <td>{{ $row['original_credit_date'] ?? '' }}</td>
                                <td class="num">{{ $inr($row['original_amount'] ?? '0.00') }}</td>
                                <td class="num">{{ $inr($row['principal_returned'] ?? '0.00') }}</td>
                                <td class="num">{{ $inr($row['principal_outstanding'] ?? '0.00') }}</td>
                                <td class="num">{{ $inr($row['interest_accrued'] ?? '0.00') }}</td>
                                <td class="num">{{ $inr($row['interest_paid'] ?? '0.00') }}</td>
                                <td class="num">{{ $inr($row['interest_outstanding'] ?? '0.00') }}</td>
                                <td>{{ $row['interest_calculated_through'] ?? '' }}</td>
                                <td>{{ $row['next_interest_calculation_date'] ?? '—' }}</td>
                                <td>{{ $row['status'] ?? '' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="10" class="ft-budget-muted">No fund credits.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
                <button type="button" class="ft-budget-button is-secondary" wire:click="closePopup">Close</button>
            </div>
        </div>
    @endif

    @if ($popup === 'income')
        <div class="ft-budget-overlay" wire:click.self="closePopup">
            <div class="ft-budget-modal" style="width:min(720px,100%)">
                <h3>Income Received</h3>
                <p><strong>Total Income {{ $inr($periodIncome) }}</strong></p>
                <div class="ft-budget-filters">
                    <label>From<input type="date" wire:model.live="from" /></label>
                    <label>To<input type="date" wire:model.live="to" /></label>
                </div>
                @if ($centerId)
                    <a class="ft-budget-button is-secondary" href="{{ route('admin.center-budget.ledger.pdf', $exportQuery + ['transaction_type' => 'income_credit']) }}">Export PDF</a>
                @endif
                <div class="ft-budget-table-wrap">
                    <table class="ft-budget-table">
                        <thead><tr><th>Date</th><th>Source</th><th>Reference</th><th class="num">Amount</th></tr></thead>
                        <tbody>
                        @forelse (($board['period_incomes'] ?? $board['incomes']) as $row)
                            <tr>
                                <td>{{ $row['income_date'] ?? $row['received_on'] ?? '' }}</td>
                                <td>{{ $row['category'] ?? $row['source'] ?? '' }}</td>
                                <td>{{ $row['reference_display'] ?? (($row['reference'] ?? '') !== '' ? $row['reference'] : '-') }}</td>
                                <td class="num">{{ $inr($row['amount'] ?? '0.00') }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="ft-budget-muted">No income recorded.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
                <button type="button" class="ft-budget-button is-secondary" wire:click="closePopup">Close</button>
            </div>
        </div>
    @endif

    @if ($popup === 'expenses')
        @php($paid = $board['paid_expenses'] ?? [])
        <div class="ft-budget-overlay" wire:click.self="closePopup">
            <div class="ft-budget-modal" style="width:min(720px,100%)">
                <h3>Paid Expenses</h3>
                <div class="ft-budget-summary">
                    <button type="button"><span>Total Paid Expenses</span><strong>{{ $inr($paid['total_paid_expenses'] ?? '0.00') }}</strong></button>
                    <button type="button"><span>Asset Expenses</span><strong>{{ $inr($paid['asset_expenses'] ?? '0.00') }}</strong></button>
                    <button type="button"><span>Operating Expenses</span><strong>{{ $inr($paid['operating_expenses'] ?? '0.00') }}</strong></button>
                </div>
                <div class="ft-budget-filters">
                    <label>From<input type="date" wire:model.live="from" /></label>
                    <label>To<input type="date" wire:model.live="to" /></label>
                </div>
                @if ($centerId)
                    <a class="ft-budget-button is-secondary" href="{{ route('admin.center-budget.ledger.pdf', $exportQuery + ['transaction_type' => 'expense_payment']) }}">Export PDF</a>
                @endif
                <div class="ft-budget-table-wrap">
                    <table class="ft-budget-table">
                        <thead><tr><th>Date</th><th>Particulars</th><th>Reference</th><th class="num">Amount</th></tr></thead>
                        <tbody>
                        @forelse (($paid['entries'] ?? []) as $row)
                            <tr>
                                <td>{{ $row['date'] }}</td>
                                <td>{{ $row['description'] }}</td>
                                <td>{{ $row['reference'] }}</td>
                                <td class="num">{{ $inr($row['amount'] ?? '0.00') }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="ft-budget-muted">No paid expenses.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
                <button type="button" class="ft-budget-button is-secondary" wire:click="closePopup">Close</button>
            </div>
        </div>
    @endif

    @if ($popup === 'interest')
        @php($interestSummary = $board['interest']['summary'] ?? $summary)
        <div class="ft-budget-overlay" wire:click.self="closePopup">
            <div class="ft-budget-modal" style="width:min(860px,100%)">
                <h3>Total Interest</h3>
                <div class="ft-budget-summary">
                    <button type="button"><span>Principal Outstanding</span><strong>{{ $inr($interestSummary['outstanding_company_principal'] ?? '0.00') }}</strong></button>
                    <button type="button"><span>Current Interest Rate</span><strong>{{ $interestSummary['monthly_rate'] ?? '—' }}%</strong></button>
                    <button type="button"><span>Monthly Interest Amount</span><strong>{{ $inr($interestSummary['current_monthly_interest'] ?? '0.00') }}</strong></button>
                    <button type="button"><span>Total Accrued Interest</span><strong>{{ $inr($interestSummary['total_accrued_interest'] ?? '0.00') }}</strong></button>
                    <button type="button"><span>Interest Paid</span><strong>{{ $inr($interestSummary['interest_paid'] ?? $interestSummary['interest_settled'] ?? '0.00') }}</strong></button>
                    <button type="button"><span>Interest Outstanding</span><strong>{{ $inr($interestSummary['outstanding_accrued_interest'] ?? '0.00') }}</strong></button>
                </div>
                <div class="ft-budget-filters">
                    <label>From<input type="date" wire:model.live="from" /></label>
                    <label>To<input type="date" wire:model.live="to" /></label>
                </div>
                @if ($centerId)
                    <a class="ft-budget-button is-secondary" href="{{ route('admin.center-budget.interest.pdf', $exportQuery) }}">Export PDF</a>
                @endif
                <div class="ft-budget-table-wrap">
                    <table class="ft-budget-table">
                        <thead><tr><th>Credit Date</th><th>Fund</th><th class="num">Principal Outstanding</th><th class="num">Interest Accrued</th><th class="num">Interest Paid</th><th class="num">Interest Outstanding</th><th>Status</th></tr></thead>
                        <tbody>
                        @forelse (($board['interest']['lots'] ?? []) as $row)
                            <tr>
                                <td>{{ $row['original_credit_date'] ?? '' }}</td>
                                <td>{{ $row['reference'] ?? '' }}</td>
                                <td class="num">{{ $inr($row['principal_outstanding'] ?? '0.00') }}</td>
                                <td class="num">{{ $inr($row['interest_accrued'] ?? '0.00') }}</td>
                                <td class="num">{{ $inr($row['interest_paid'] ?? '0.00') }}</td>
                                <td class="num">{{ $inr($row['interest_outstanding'] ?? '0.00') }}</td>
                                <td>{{ $row['status'] ?? '' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="ft-budget-muted">No fund-wise interest rows.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="ft-budget-table-wrap">
                    <table class="ft-budget-table">
                        <thead><tr><th>Date</th><th>Fund</th><th class="num">Principal Outstanding</th><th class="num">Rate</th><th class="num">Interest Accrued</th></tr></thead>
                        <tbody>
                        @forelse (($board['interest']['history'] ?? []) as $row)
                            <tr>
                                <td>{{ $row['date'] ?? '' }}</td>
                                <td>{{ $row['reference'] ?? '' }}</td>
                                <td class="num">{{ $inr($row['principal_outstanding'] ?? '0.00') }}</td>
                                <td class="num">{{ $row['monthly_rate'] ?? '' }}</td>
                                <td class="num">{{ $inr($row['interest_accrued'] ?? '0.00') }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="ft-budget-muted">No date-wise interest history.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
                <button type="button" class="ft-budget-button is-secondary" wire:click="closePopup">Close</button>
            </div>
        </div>
    @endif

    @if ($popup === 'fund')
        <div class="ft-budget-overlay" wire:click.self="closePopup">
            <div class="ft-budget-modal" style="width:min(760px,100%)">
                <h3>Fund Details</h3>
                @if (! empty($fundDetail['error']))
                    <p class="ft-budget-error">{{ $fundDetail['error'] }}</p>
                @else
                    <div class="ft-budget-summary">
                        <button type="button"><span>Unique Fund Reference</span><strong>{{ $fundDetail['fund_reference'] ?? '—' }}</strong></button>
                        <button type="button"><span>Original Fund Credit Date</span><strong>{{ $fundDetail['original_credit_date'] ?? '—' }}</strong></button>
                        <button type="button"><span>Original Fund Amount</span><strong>{{ $inr($fundDetail['original_amount'] ?? '0.00') }}</strong></button>
                        <button type="button"><span>Principal Returned</span><strong>{{ $inr($fundDetail['principal_returned'] ?? '0.00') }}</strong></button>
                        <button type="button"><span>Principal Outstanding</span><strong>{{ $inr($fundDetail['principal_outstanding'] ?? '0.00') }}</strong></button>
                        <button type="button"><span>Current Interest Rate</span><strong>{{ $fundDetail['monthly_rate'] ?? '—' }}%</strong></button>
                        <button type="button"><span>Monthly Interest</span><strong>{{ $inr($fundDetail['monthly_interest'] ?? '0.00') }}</strong></button>
                        <button type="button"><span>Total Accrued Interest</span><strong>{{ $inr($fundDetail['interest_accrued'] ?? '0.00') }}</strong></button>
                        <button type="button"><span>Interest Recovered</span><strong>{{ $inr($fundDetail['interest_paid'] ?? '0.00') }}</strong></button>
                        <button type="button"><span>Interest Outstanding</span><strong>{{ $inr($fundDetail['interest_outstanding'] ?? '0.00') }}</strong></button>
                        <button type="button"><span>Total Debt</span><strong>{{ $inr($fundDetail['balance_outstanding'] ?? '0.00') }}</strong></button>
                        <button type="button"><span>Fund Status</span><strong>{{ $fundDetail['fund_status'] ?? '—' }}</strong></button>
                        <button type="button"><span>Current Duration</span><strong>{{ $fundDetail['duration'] ?? '—' }}</strong></button>
                        <button type="button"><span>Transaction Reference</span><strong>{{ $fundDetail['transaction_reference'] ?? '—' }}</strong></button>
                    </div>
                    <p><strong>Interest Period History</strong></p>
                    @forelse (($fundDetail['periods'] ?? []) as $period)
                        <p class="ft-budget-muted">{{ $period['start'] }}{{ ! empty($period['end']) ? ' to '.$period['end'] : ' to current' }} · Principal {{ $inr($period['principal'] ?? '0.00') }} · {{ $period['duration'] ?? '0M 0D' }} · Monthly {{ $inr($period['monthly_interest'] ?? '0.00') }} · Accrued {{ $inr($period['interest_accrued'] ?? '0.00') }} · Recovered {{ $inr($period['interest_paid'] ?? '0.00') }} · Outstanding {{ $inr($period['interest_outstanding'] ?? '0.00') }} · {{ $period['status'] ?? '' }}</p>
                    @empty
                        <p class="ft-budget-muted">No interest periods.</p>
                    @endforelse
                    <p><strong>Complete Principal Return History</strong></p>
                    @forelse (($fundDetail['principal_history'] ?? []) as $event)
                        <p class="ft-budget-muted">{{ $event['date'] }} · {{ $event['transaction_reference'] ?? '—' }} · {{ $inr($event['amount'] ?? '0.00') }}</p>
                    @empty
                        <p class="ft-budget-muted">No principal returns.</p>
                    @endforelse
                    <p><strong>Complete Interest Recovery History</strong></p>
                    @forelse (($fundDetail['interest_history'] ?? []) as $event)
                        <p class="ft-budget-muted">{{ $event['date'] }} · {{ $event['transaction_reference'] ?? '—' }} · {{ $inr($event['amount'] ?? '0.00') }}</p>
                    @empty
                        <p class="ft-budget-muted">No interest recoveries.</p>
                    @endforelse
                    @if (! empty($fundDetail['acknowledgement']))
                        <p><strong>Acknowledgement Details</strong></p>
                        <p>Director: {{ $fundDetail['acknowledgement']['director_response']['response_label'] ?? 'Pending' }}</p>
                        <p>Center Coordinator: {{ $fundDetail['acknowledgement']['coordinator_response']['response_label'] ?? 'Pending' }}</p>
                        <p>Status: {{ $fundDetail['acknowledgement']['review_status_label'] ?? 'Pending Review' }}</p>
                        @if (! empty($fundDetail['credit_id']))
                            <button type="button" class="ft-budget-button is-secondary" wire:click="openCreditDetails({{ $fundDetail['credit_id'] }})">Open Acknowledgement</button>
                        @endif
                    @endif
                @endif
                <button type="button" class="ft-budget-button is-secondary" wire:click="closePopup">Close</button>
            </div>
        </div>
    @endif

    @if ($popup === 'interest_breakdown')
        <div class="ft-budget-overlay" wire:click.self="closePopup">
            <div class="ft-budget-modal" style="width:min(640px,100%)">
                <h3>Interest Return Breakdown</h3>
                @if (! empty($interestBreakdown['error']))
                    <p class="ft-budget-error">{{ $interestBreakdown['error'] }}</p>
                @else
                    <p>Transaction Reference <strong>{{ $interestBreakdown['transaction_reference'] ?? '—' }}</strong></p>
                    <p>Interest Returned <strong>{{ $inr($interestBreakdown['amount'] ?? '0.00') }}</strong></p>
                    <div class="ft-budget-table-wrap">
                        <table class="ft-budget-table">
                            <thead><tr><th>Fund Reference</th><th>Date</th><th class="num">Recovered Interest</th></tr></thead>
                            <tbody>
                            @forelse (($interestBreakdown['allocations'] ?? []) as $row)
                                <tr>
                                    <td>
                                        @if (! empty($row['fund_id']))
                                            <button type="button" class="ft-budget-link" wire:click="openFundDetails('{{ $row['fund_id'] }}')">{{ $row['fund_reference'] }}</button>
                                        @else
                                            {{ $row['fund_reference'] ?? '—' }}
                                        @endif
                                    </td>
                                    <td>{{ $row['allocated_on'] ?? '—' }}</td>
                                    <td class="num">{{ $inr($row['amount'] ?? '0.00') }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="3" class="ft-budget-muted">No fund-wise interest allocation is stored for this return.</td></tr>
                            @endforelse
                            </tbody>
                        </table>
                    </div>
                @endif
                <button type="button" class="ft-budget-button is-secondary" wire:click="closePopup">Close</button>
            </div>
        </div>
    @endif

    @if ($popup === 'return')
        <div class="ft-budget-overlay" wire:click.self="closePopup">
            <div class="ft-budget-modal" style="width:min(720px,100%)">
                <h3>Fund Return Details</h3>
                @if (! empty($returnDetail['error']))
                    <p class="ft-budget-error">{{ $returnDetail['error'] }}</p>
                @else
                    <div class="ft-budget-summary">
                        <button type="button"><span>Center</span><strong>{{ $returnDetail['center_name'] ?? '—' }}</strong></button>
                        <button type="button"><span>Return Amount</span><strong>{{ $inr($returnDetail['amount'] ?? '0.00') }}</strong></button>
                        <button type="button"><span>Return Date</span><strong>{{ $returnDetail['withdrawn_on'] ?? '—' }}</strong></button>
                        <button type="button"><span>Interest Payment</span><strong>{{ $inr($returnDetail['interest_paid'] ?? '0.00') }}</strong></button>
                        <button type="button"><span>Principal Return</span><strong>{{ $inr($returnDetail['principal_repaid'] ?? '0.00') }}</strong></button>
                        <button type="button"><span>Returned By</span><strong>{{ $returnDetail['returned_by'] ?? '—' }}</strong></button>
                        <button type="button"><span>Payment Mode</span><strong>{{ $returnDetail['payment_mode'] ?? '—' }}</strong></button>
                        <button type="button"><span>Transaction Reference</span><strong>{{ $returnDetail['utr_display'] ?? $returnDetail['reference'] ?? '—' }}</strong></button>
                        <button type="button"><span>Review Status</span><strong>{{ $returnDetail['review_status_label'] ?? 'Pending Review' }}</strong></button>
                    </div>
                    <p><strong>Director Response:</strong> {{ $returnDetail['director_response']['response_label'] ?? 'Pending' }}
                        @if (! empty($returnDetail['director_response']['responder_name']))
                            · {{ $returnDetail['director_response']['responder_name'] }}
                            · {{ $returnDetail['director_response']['responded_at'] ?? '' }}
                        @endif
                    </p>
                    <p><strong>Center Coordinator Response:</strong> {{ $returnDetail['coordinator_response']['response_label'] ?? 'Pending' }}
                        @if (! empty($returnDetail['coordinator_response']['responder_name']))
                            · {{ $returnDetail['coordinator_response']['responder_name'] }}
                            · {{ $returnDetail['coordinator_response']['responded_at'] ?? '' }}
                        @endif
                    </p>
                    @if (! empty($returnDetail['director_response']['reason']) || ! empty($returnDetail['coordinator_response']['reason']))
                        <p><strong>Disagreement Reason:</strong> {{ $returnDetail['director_response']['reason'] ?? $returnDetail['coordinator_response']['reason'] }}</p>
                    @endif
                    @if (! empty($returnDetail['acknowledgement_history']))
                        <p><strong>Acknowledgement History</strong></p>
                        @foreach ($returnDetail['acknowledgement_history'] as $event)
                            <p class="ft-budget-muted">{{ $event['responded_at'] }} · {{ $event['responder_name'] }} · {{ $event['responder_role_label'] }} · {{ $event['response_label'] }}{{ ! empty($event['reason']) ? ' · '.$event['reason'] : '' }}</p>
                        @endforeach
                    @endif
                    @php($actorRole = auth()->user()?->isDirector() ? 'director' : (auth()->user()?->isCenterCoordinator() ? 'center_coordinator' : null))
                    @php($alreadyResponded = $actorRole === 'director' ? (($returnDetail['director_response']['response'] ?? 'pending') !== 'pending') : ($actorRole === 'center_coordinator' ? (($returnDetail['coordinator_response']['response'] ?? 'pending') !== 'pending') : true))
                    @if (! empty($actions['acknowledge_fund_return']) && ! $alreadyResponded)
                        <label class="is-wide">Disagreement Reason<input wire:model="disagreeReason" /></label>
                        <div class="ft-budget-form-actions">
                            <button type="button" class="ft-budget-button" wire:click="agreeReturn">Agree</button>
                            <button type="button" class="ft-budget-button is-danger" wire:click="disagreeReturn">Disagree</button>
                        </div>
                    @endif
                @endif
                <button type="button" class="ft-budget-button is-secondary" wire:click="closePopup">Close</button>
            </div>
        </div>
    @endif

    @if ($popup === 'credit')
        <div class="ft-budget-overlay" wire:click.self="closePopup">
            <div class="ft-budget-modal" style="width:min(720px,100%)">
                <h3>Fund Credit Details</h3>
                @if (! empty($creditDetail['error']))
                    <p class="ft-budget-error">{{ $creditDetail['error'] }}</p>
                @else
                    <div class="ft-budget-summary">
                        <button type="button"><span>Center</span><strong>{{ $creditDetail['center_name'] ?? '—' }}</strong></button>
                        <button type="button"><span>Fund Reference</span><strong>{{ $creditDetail['fund_reference'] ?? $creditDetail['reference'] ?? '—' }}</strong></button>
                        <button type="button"><span>Fund Amount</span><strong>{{ $inr($creditDetail['amount'] ?? '0.00') }}</strong></button>
                        <button type="button"><span>Actual Credit Date</span><strong>{{ $creditDetail['actual_credit_date'] ?? $creditDetail['credited_on'] ?? '—' }}</strong></button>
                        <button type="button"><span>System Entry Date</span><strong>{{ $creditDetail['system_entry_date'] ?? '—' }}</strong></button>
                        <button type="button"><span>Credited By</span><strong>{{ $creditDetail['credited_by'] ?? '—' }}</strong></button>
                        <button type="button"><span>Interest Rate</span><strong>{{ $creditDetail['monthly_rate'] ?? '—' }}%</strong></button>
                        <button type="button"><span>Monthly Interest Amount</span><strong>{{ $inr($creditDetail['monthly_interest_amount'] ?? '0.00') }}</strong></button>
                        <button type="button"><span>Payment Mode</span><strong>{{ $creditDetail['payment_mode'] ?? '—' }}</strong></button>
                        <button type="button"><span>Transaction Reference</span><strong>{{ $creditDetail['utr_display'] ?? $creditDetail['reference'] ?? '—' }}</strong></button>
                        <button type="button"><span>Remarks</span><strong>{{ $creditDetail['remarks'] ?: '—' }}</strong></button>
                        <button type="button"><span>Review Status</span><strong>{{ $creditDetail['review_status_label'] ?? 'Pending Review' }}</strong></button>
                    </div>
                    <p><strong>Director Response:</strong> {{ $creditDetail['director_response']['response_label'] ?? 'Pending' }}
                        @if (! empty($creditDetail['director_response']['responder_name']))
                            · {{ $creditDetail['director_response']['responder_name'] }}
                            · {{ $creditDetail['director_response']['responded_at'] ?? '' }}
                        @endif
                    </p>
                    <p><strong>Center Coordinator Response:</strong> {{ $creditDetail['coordinator_response']['response_label'] ?? 'Pending' }}
                        @if (! empty($creditDetail['coordinator_response']['responder_name']))
                            · {{ $creditDetail['coordinator_response']['responder_name'] }}
                            · {{ $creditDetail['coordinator_response']['responded_at'] ?? '' }}
                        @endif
                    </p>
                    @if (! empty($creditDetail['director_response']['reason']) || ! empty($creditDetail['coordinator_response']['reason']))
                        <p><strong>Disagreement Reason:</strong> {{ $creditDetail['director_response']['reason'] ?? $creditDetail['coordinator_response']['reason'] }}</p>
                    @endif
                    @if (! empty($creditDetail['acknowledgement_history']))
                        <p><strong>Acknowledgement History</strong></p>
                        @foreach ($creditDetail['acknowledgement_history'] as $event)
                            <p class="ft-budget-muted">{{ $event['responded_at'] }} · {{ $event['responder_name'] }} · {{ $event['responder_role_label'] }} · {{ $event['response_label'] }}{{ ! empty($event['reason']) ? ' · '.$event['reason'] : '' }}</p>
                        @endforeach
                    @endif
                    @php($actorRole = auth()->user()?->isDirector() ? 'director' : (auth()->user()?->isCenterCoordinator() ? 'center_coordinator' : null))
                    @php($alreadyResponded = $actorRole === 'director' ? (($creditDetail['director_response']['response'] ?? 'pending') !== 'pending') : ($actorRole === 'center_coordinator' ? (($creditDetail['coordinator_response']['response'] ?? 'pending') !== 'pending') : true))
                    @if (! empty($actions['acknowledge_fund_credit']) && ! $alreadyResponded)
                        <label class="is-wide">Disagreement Reason<input wire:model="disagreeReason" /></label>
                        <div class="ft-budget-form-actions">
                            <button type="button" class="ft-budget-button" wire:click="agreeCredit">Agree</button>
                            <button type="button" class="ft-budget-button is-danger" wire:click="disagreeCredit">Disagree</button>
                        </div>
                    @endif
                @endif
                <button type="button" class="ft-budget-button is-secondary" wire:click="closePopup">Close</button>
            </div>
        </div>
    @endif

    @if ($showFundRaiseForm && ! empty($actions['request_fund']))
        <div class="ft-budget-overlay" wire:click.self="closeModals">
            <form class="ft-budget-modal" wire:submit.prevent="requestFund">
                <h3>Fund Raise Request</h3>
                @if ($selectedCenter)
                    <p class="ft-budget-center-lock">Center: <strong>{{ $selectedCenter->name }}</strong></p>
                @else
                    <label>Center
                        <select wire:model="centerId">
                            <option value="">Select center</option>
                            @foreach (($board['dashboard']['centers'] ?? []) as $center)
                                <option value="{{ $center->id }}">{{ $center->name }}</option>
                            @endforeach
                        </select>
                    </label>
                @endif
                <div class="ft-budget-modal-grid">
                    <label>Amount<input wire:model="amount" inputmode="decimal" /></label>
                    <label class="is-wide">Remarks<input wire:model="remarks" /></label>
                </div>
                <div class="ft-budget-form-actions">
                    <button type="submit" class="ft-budget-button">Submit Fund Request</button>
                    <button type="button" class="ft-budget-button is-secondary" wire:click="closeModals">Cancel</button>
                </div>
            </form>
        </div>
    @endif

    @if ($showCreditForm && ! empty($actions['credit_approved_fund']))
        <div class="ft-budget-overlay" wire:click.self="closeModals">
            <form class="ft-budget-modal" wire:submit.prevent="creditFund">
                <h3>Credit Fund</h3>
                @if ($selectedCenter)
                    <p class="ft-budget-center-lock">Center: <strong>{{ $selectedCenter->name }}</strong></p>
                @else
                    <label>Center
                        <select wire:model.live="centerId">
                            <option value="">Select center</option>
                            @foreach (($board['dashboard']['centers'] ?? []) as $center)
                                <option value="{{ $center->id }}">{{ $center->name }}</option>
                            @endforeach
                        </select>
                    </label>
                @endif
                <div class="ft-budget-modal-grid">
                    <label>Fund Amount<input wire:model="amount" inputmode="decimal" /></label>
                    <label>Actual Credit Date<input type="date" wire:model="creditDate" max="{{ now('Asia/Kolkata')->toDateString() }}" /></label>
                    <label>System Entry Date<input value="{{ now('Asia/Kolkata')->toDateTimeString() }}" readonly /></label>
                    <label>Applicable Interest Rate<input value="{{ $summary['monthly_rate'] ?? '—' }}%" readonly /></label>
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
                </div>
                <div class="ft-budget-form-actions">
                    <button type="submit" class="ft-budget-button">Credit Fund</button>
                    <button type="button" class="ft-budget-button is-secondary" wire:click="closeModals">Cancel</button>
                </div>
            </form>
        </div>
    @endif

    @if ($showIncomeForm && ! empty($actions['add_income']))
        <div class="ft-budget-overlay" wire:click.self="closeModals">
            <form class="ft-budget-modal" wire:submit.prevent="addIncome">
                <h3>Add Income</h3>
                @if ($selectedCenter)
                    <p class="ft-budget-center-lock">Center: <strong>{{ $selectedCenter->name }}</strong></p>
                @else
                    <label>Center
                        <select wire:model="centerId">
                            <option value="">Select center</option>
                            @foreach (($board['dashboard']['centers'] ?? []) as $center)
                                <option value="{{ $center->id }}">{{ $center->name }}</option>
                            @endforeach
                        </select>
                    </label>
                @endif
                <div class="ft-budget-modal-grid">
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
                </div>
                <div class="ft-budget-form-actions">
                    <button type="submit" class="ft-budget-button">Record Income</button>
                    <button type="button" class="ft-budget-button is-secondary" wire:click="closeModals">Cancel</button>
                </div>
            </form>
        </div>
    @endif

    @if ($showWithdrawalForm && ! empty($actions['execute_withdrawal']))
        <div class="ft-budget-overlay" wire:click.self="closeModals">
            <div class="ft-budget-modal">
                <h3>Return Fund</h3>
                @if ($selectedCenter)
                    <p class="ft-budget-center-lock">Center: <strong>{{ $selectedCenter->name }}</strong></p>
                @endif
                <div class="ft-budget-summary">
                    <button type="button"><span>Available Fund</span><strong class="{{ $availableNegative ? 'ft-budget-amount is-negative' : '' }}">{{ $inr($available) }}</strong></button>
                    <button type="button"><span>Principal Outstanding</span><strong>{{ $inr($summary['outstanding_company_principal'] ?? '0.00') }}</strong></button>
                    <button type="button"><span>Interest Outstanding (All Funds)</span><strong>{{ $inr($summary['outstanding_accrued_interest'] ?? '0.00') }}</strong></button>
                    <button type="button"><span>Total Debt</span><strong>{{ $inr($balance) }}</strong></button>
                </div>
                <form wire:submit.prevent="executeWithdrawal">
                    <div class="ft-budget-modal-grid">
                        <label class="is-wide">Select Fund
                            <select wire:model.live="selectedFundId">
                                <option value="">Select original fund credit</option>
                                @foreach (($board['return_funds'] ?? []) as $fund)
                                    <option value="{{ $fund['fund_id'] }}">{{ $fund['original_credit_date'] }} · {{ $fund['reference'] }} · Original {{ $inr($fund['original_amount'] ?? '0.00') }} · Remaining {{ $inr($fund['remaining_principal'] ?? '0.00') }} · {{ $fund['interest_rate'] ?? '—' }}%</option>
                                @endforeach
                            </select>
                        </label>
                        <label>Return Date<input type="date" wire:model.live="returnDate" /></label>
                        <label>Total Return Amount<input wire:model.live="amount" inputmode="decimal" /></label>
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
                    </div>
                    @if (! empty($returnPreview['error']))
                        <p class="ft-budget-error">{{ $returnPreview['error'] }}</p>
                    @elseif ($returnPreview !== [])
                        <div class="ft-budget-summary">
                            <button type="button"><span>Interest Payment (All Funds)</span><strong>{{ $inr($returnPreview['interest_payment'] ?? '0.00') }}</strong></button>
                            <button type="button"><span>Principal Return (Selected Fund)</span><strong>{{ $inr($returnPreview['principal_return'] ?? '0.00') }}</strong></button>
                            <button type="button"><span>Selected Fund Balance</span><strong>{{ $inr($returnPreview['selected_fund_balance'] ?? '0.00') }}</strong></button>
                            <button type="button"><span>Total Principal Outstanding</span><strong>{{ $inr($returnPreview['total_principal_outstanding'] ?? $returnPreview['principal_outstanding_after'] ?? '0.00') }}</strong></button>
                            <button type="button"><span>Interest Outstanding</span><strong>{{ $inr($returnPreview['interest_outstanding'] ?? $returnPreview['interest_outstanding_after'] ?? '0.00') }}</strong></button>
                            <button type="button"><span>Available Fund After Return</span><strong class="{{ \App\Support\Money::compare($returnPreview['available_budget_after'] ?? '0.00', '0.00') < 0 ? 'ft-budget-amount is-negative' : '' }}">{{ $inr($returnPreview['available_budget_after'] ?? '0.00') }}</strong></button>
                            <button type="button"><span>Total Debt</span><strong>{{ $inr($returnPreview['balance_outstanding'] ?? $returnPreview['balance_outstanding_after'] ?? '0.00') }}</strong></button>
                            <button type="button"><span>New Monthly Interest Amount</span><strong>{{ $inr($returnPreview['new_monthly_interest_amount'] ?? $returnPreview['monthly_interest_after'] ?? '0.00') }}</strong></button>
                        </div>
                    @endif
                    <div class="ft-budget-form-actions">
                        <button type="submit" class="ft-budget-button">Confirm Return</button>
                        <button type="button" class="ft-budget-button is-secondary" wire:click="closeModals">Cancel</button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    @if ($showAuthorizationForm && ! empty($actions['authorize_direct_fund']))
        <div class="ft-budget-overlay" wire:click.self="closeModals">
            <form class="ft-budget-modal" wire:submit.prevent="authorizeDirectFund">
                <h3>Authorize Direct Fund Credit</h3>
                <div class="ft-budget-modal-grid">
                    <label>Amount<input wire:model="amount" inputmode="decimal" /></label>
                    <label class="is-wide">Reason<input wire:model="reason" /></label>
                    <label class="is-wide">Remarks<input wire:model="remarks" /></label>
                </div>
                <div class="ft-budget-form-actions">
                    <button type="submit" class="ft-budget-button">Record Director Authorization</button>
                    <button type="button" class="ft-budget-button is-secondary" wire:click="closeModals">Cancel</button>
                </div>
            </form>
        </div>
    @endif
</x-filament-panels::page>
