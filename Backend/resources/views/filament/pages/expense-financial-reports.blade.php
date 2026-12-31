<x-filament-panels::page>
    @php
        $data = $this->reportData();
        $moneyColumns = [];
        foreach ($data['columns'] as $index => $column) {
            if (str_contains($column, 'Amount') || str_contains($column, 'Outstanding') || str_contains($column, 'Interest') || str_contains($column, 'Principal')) {
                $moneyColumns[] = $index;
            }
        }
        $statusIndex = array_search('Payment Status', $data['columns'], true);
        $viewIndex = array_search('View Expense', $data['columns'], true);
        $wrapColumns = [];
        foreach ($data['columns'] as $index => $column) {
            if (in_array($column, ['Center', 'Description', 'Vendor', 'Reference', 'Particulars'], true)) {
                $wrapColumns[] = $index;
            }
        }
    @endphp

    <div class="sn-fin-report">
        @if ($this->paidBreakdown && ! in_array($this->report, ['asset_expenses', 'operating_expenses'], true))
            @php($paid = $this->paidBreakdownData())
            <h2>Total Paid Expenses</h2>
            <p>{{ app(\App\Services\Finance\CenterFinancialReportService::class)->inr($paid['total_paid_expenses'] ?? '0.00') }}</p>
            <div class="sn-fin-cards">
                <a class="sn-fin-card is-paid" href="{{ \App\Filament\Pages\ExpenseFinancialReports::getUrl(['paid' => 1, 'report' => 'asset_expenses', 'center_id' => $this->centerId, 'period' => $this->period, 'from' => $this->from, 'to' => $this->to]) }}">
                    <span>Asset Expenses</span>
                    <strong>{{ app(\App\Services\Finance\CenterFinancialReportService::class)->inr($paid['asset']['amount'] ?? '0.00') }}</strong>
                    <small>{{ $paid['asset']['count'] ?? 0 }} paid transactions ›</small>
                </a>
                <a class="sn-fin-card" href="{{ \App\Filament\Pages\ExpenseFinancialReports::getUrl(['paid' => 1, 'report' => 'operating_expenses', 'center_id' => $this->centerId, 'period' => $this->period, 'from' => $this->from, 'to' => $this->to]) }}">
                    <span>Operating Expenses</span>
                    <strong>{{ app(\App\Services\Finance\CenterFinancialReportService::class)->inr($paid['operating']['amount'] ?? '0.00') }}</strong>
                    <small>{{ $paid['operating']['count'] ?? 0 }} paid transactions ›</small>
                </a>
            </div>
            <div class="sn-fin-exports">
                <a class="sn-fin-export is-pdf" href="{{ $this->exportUrl('pdf') }}">PDF</a>
            </div>
        @elseif ($this->paidBreakdown)
            <h2>{{ $data['title'] }}</h2>
            <p>{{ app(\App\Services\Finance\CenterFinancialReportService::class)->inr($data['summary']['paid_amount'] ?? '0.00') }}</p>
            <div class="sn-fin-exports">
                <a class="sn-fin-export is-pdf" href="{{ $this->exportUrl('pdf') }}">PDF</a>
            </div>
            @include('filament.pages.partials.expense-financial-table', ['data' => $data, 'moneyColumns' => $moneyColumns, 'statusIndex' => $statusIndex, 'viewIndex' => $viewIndex, 'wrapColumns' => $wrapColumns])
        @elseif ($this->ledgerBreakdown)
            @php($ledger = $this->ledgerBreakdownData())
            <div class="sn-fin-cards">
                <a class="sn-fin-card" href="{{ \App\Filament\Pages\ExpenseFinancialReports::getUrl(['ledger' => 1, 'report' => 'asset_expenses', 'center_id' => $this->centerId, 'period' => $this->period, 'from' => $this->from, 'to' => $this->to]) }}"><span>Asset Expenses</span><strong>{{ app(\App\Services\Finance\CenterFinancialReportService::class)->inr($ledger['breakdown']['asset_expenses'] ?? '0.00') }}</strong></a>
                <a class="sn-fin-card" href="{{ \App\Filament\Pages\ExpenseFinancialReports::getUrl(['ledger' => 1, 'report' => 'operating_expenses', 'center_id' => $this->centerId, 'period' => $this->period, 'from' => $this->from, 'to' => $this->to]) }}"><span>Operating Expenses</span><strong>{{ app(\App\Services\Finance\CenterFinancialReportService::class)->inr($ledger['breakdown']['operating_expenses'] ?? '0.00') }}</strong></a>
                <article class="sn-fin-card"><span>Accrued Interest</span><strong>{{ app(\App\Services\Finance\CenterFinancialReportService::class)->inr($ledger['breakdown']['accrued_interest'] ?? '0.00') }}</strong></article>
                <article class="sn-fin-card"><span>Total Expenses</span><strong>{{ app(\App\Services\Finance\CenterFinancialReportService::class)->inr($ledger['breakdown']['total_expenses'] ?? '0.00') }}</strong></article>
            </div>
            <form class="sn-fin-filters" wire:submit="applyFilters">
                <label>From Date<input type="date" wire:model="from" class="sn-fin-control" /></label>
                <label>To Date<input type="date" wire:model="to" class="sn-fin-control" /></label>
                <label>Expense Type
                    <select wire:model="expenseType" class="sn-fin-control">
                        <option value="">All</option>
                        <option value="asset">Asset</option>
                        <option value="operating">Operating</option>
                        <option value="interest">Interest</option>
                    </select>
                </label>
                <label>Payment Status
                    <select wire:model="paymentStatus" class="sn-fin-control">
                        <option value="">All</option>
                        <option value="paid">Paid</option>
                        <option value="unpaid">Unpaid</option>
                        <option value="partially_paid">Partially Paid</option>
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
                <label>Date Basis
                    <select wire:model="dateBasis" class="sn-fin-control">
                        <option value="expense_date">Expense Date</option>
                        <option value="payment_date">Payment Date</option>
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
                        <select wire:model="paymentMode" class="sn-fin-control">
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
                    <label>Expense ID<input type="text" wire:model="expenseId" class="sn-fin-control"></label>
                    <label>Transaction Reference<input type="text" wire:model="reference" class="sn-fin-control"></label>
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
                    <a class="sn-fin-export is-pdf" href="{{ $this->exportUrl('pdf') }}">PDF</a>
                    <a class="sn-fin-export is-excel" href="{{ $this->exportUrl('xlsx') }}">Excel</a>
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
        @else
        <div class="sn-fin-cards">
            <article class="sn-fin-card">
                <span>Total Original Expenses</span>
                <strong>{{ $data['summary']['total_original_expenses'] ?? $data['summary']['total_expenses'] }}</strong>
            </article>
            <article class="sn-fin-card is-paid">
                <span>Paid Amount</span>
                <strong>{{ $data['summary']['paid_amount'] }}</strong>
            </article>
            <article class="sn-fin-card is-pending">
                <span>Pending Payment</span>
                <strong>{{ $data['summary']['pending_payment'] }}</strong>
            </article>
            <article class="sn-fin-card">
                <span>Total Accrued Interest</span>
                <strong>{{ $data['summary']['total_accrued_interest'] ?? '₹0.00' }}</strong>
            </article>
            <article class="sn-fin-card">
                <span>Total Expenses Including Interest</span>
                <strong>{{ $data['summary']['total_expenses_including_interest'] ?? $data['summary']['total_expenses'] }}</strong>
            </article>
            <article class="sn-fin-card">
                <span>Total Expense Items</span>
                <strong>{{ $data['summary']['item_count'] }}</strong>
            </article>
        </div>
        @if (isset($data['summary']['total_income_received']))
            <div class="sn-fin-cards">
                <article class="sn-fin-card"><span>Total Income Received</span><strong>{{ $data['summary']['total_income_received'] }}</strong></article>
                <article class="sn-fin-card"><span>Adjusted Principal</span><strong>{{ $data['summary']['adjusted_principal'] ?? '₹0.00' }}</strong></article>
                <article class="sn-fin-card"><span>Remaining Active Principal</span><strong>{{ $data['summary']['remaining_active_principal'] ?? '₹0.00' }}</strong></article>
                <article class="sn-fin-card"><span>Net Outstanding Including Interest</span><strong>{{ $data['summary']['net_outstanding_including_interest'] ?? '₹0.00' }}</strong></article>
                <article class="sn-fin-card"><span>Paid Date Verification Pending Amount</span><strong>{{ $data['summary']['paid_date_verification_pending_amount'] ?? '₹0.00' }}</strong></article>
            </div>
        @endif
        <p>Calculation as-of date: {{ $data['summary']['as_of'] ?? ($data['as_of'] ?? now('Asia/Kolkata')->toDateString()) }}@if(!empty($data['from']) || !empty($data['to'])) · Reporting period: {{ $data['from'] ?: 'start' }} to {{ $data['to'] ?: 'today' }}@endif</p>
        @if (! empty($data['summary']['unverified_principal']))
            <div class="sn-fin-cards">
                <article class="sn-fin-card">
                    <span>Unverified Principal</span>
                    <strong>{{ $data['summary']['unverified_principal'] }}</strong>
                </article>
                <article class="sn-fin-card">
                    <span>Unallocated Income</span>
                    <strong>{{ $data['summary']['unallocated_income'] }}</strong>
                </article>
                <article class="sn-fin-card">
                    <span>Net Outstanding Including Interest</span>
                    <strong>{{ $data['summary']['net_outstanding_including_interest'] }}</strong>
                </article>
                <article class="sn-fin-card">
                    <span>Current Monthly Interest</span>
                    <strong>{{ $data['summary']['current_monthly_interest'] }}</strong>
                </article>
            </div>
            <p>{{ $data['summary']['lifetime_note'] }}</p>
        @endif

        <form class="sn-fin-filters" wire:submit="applyFilters">
            <label>Report Type
                <select wire:model="report" class="sn-fin-control">
                    <option value="item_wise">All Expenses</option>
                    <option value="asset_expenses">Asset / Capital Expenses</option>
                    <option value="operating_expenses">Revenue / Operating Expenses</option>
                    <option value="interest">Expense Interest</option>
                </select>
            </label>
            <label>Project
                <select wire:model="schemeId" class="sn-fin-control">
                    <option value="">All projects</option>
                    @foreach ($this->projectOptions() as $project)
                        <option value="{{ $project->id }}">{{ $project->name }}</option>
                    @endforeach
                </select>
            </label>
            <label>Center
                <select wire:model="centerId" class="sn-fin-control">
                    <option value="">All centers</option>
                    @foreach ($this->centerOptions() as $center)
                        <option value="{{ $center->id }}">{{ $center->name }}</option>
                    @endforeach
                </select>
            </label>
            <label>Vendor
                <select wire:model="vendorId" class="sn-fin-control">
                    <option value="">All vendors</option>
                    @foreach ($this->vendorOptions() as $vendor)
                        <option value="{{ $vendor->id }}">{{ $vendor->name }}</option>
                    @endforeach
                </select>
            </label>
            <label>Expense Category
                <select wire:model="category" class="sn-fin-control" aria-label="Expense Category">
                    <option value="">All categories</option>
                    @foreach ($this->categoryOptions() as $code => $label)
                        <option value="{{ $code }}">{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <label>Expense Type
                <select wire:model="expenseType" class="sn-fin-control">
                    <option value="">All</option>
                    <option value="asset">Asset</option>
                    <option value="operating">Operating</option>
                    <option value="interest">Interest</option>
                </select>
            </label>
            <label>Payment Status
                <select wire:model="paymentStatus" class="sn-fin-control">
                    <option value="">All</option>
                    <option value="unpaid">Unpaid</option>
                    <option value="paid">Paid</option>
                    <option value="partially_paid">Partially Paid</option>
                    <option value="settled_via_wallet">Settled via Wallet</option>
                </select>
            </label>
            <label>Date Basis
                <select wire:model="dateBasis" class="sn-fin-control">
                    <option value="expense_date">Expense Date</option>
                    <option value="payment_date">Payment Date</option>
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
                <label>Search by Expense Title<input type="search" wire:model="search" class="sn-fin-control"></label>
                <label>Expense ID<input type="text" wire:model="expenseId" class="sn-fin-control"></label>
                <label>Transaction Reference<input type="text" wire:model="reference" class="sn-fin-control"></label>
            </details>
            <label>From Date
                <input type="date" wire:model="from" class="sn-fin-control" />
            </label>
            <label>To Date
                <input type="date" wire:model="to" class="sn-fin-control" />
            </label>
            <label>Calculation as-of date
                <input type="date" wire:model="asOf" class="sn-fin-control" />
            </label>
            <label>Income From
                <input type="date" wire:model="incomeFrom" class="sn-fin-control" />
            </label>
            <label>Income To
                <input type="date" wire:model="incomeTo" class="sn-fin-control" />
            </label>
            <label>Interest Status
                <select wire:model="interestStatus" class="sn-fin-control">
                    <option value="">All</option>
                    <option value="paid_date_verification_pending">Paid Date Verification Pending</option>
                    <option value="interest_active">Interest Active</option>
                    <option value="partially_closed">Partially Closed</option>
                    <option value="interest_closed">Interest Closed</option>
                </select>
            </label>
            <div class="sn-fin-filter-actions">
                <button type="submit" class="sn-fin-btn is-apply">Apply Filters</button>
                <button type="button" class="sn-fin-btn is-reset" wire:click="resetFilters">Reset Filters</button>
            </div>
        </form>

        <div class="sn-fin-toolbar">
            <div>
                <h2>{{ $data['title'] }}</h2>
                <p>{{ $data['total_rows'] }} filtered {{ $data['total_rows'] === 1 ? 'row' : 'rows' }}</p>
            </div>
            <div class="sn-fin-exports">
                <a class="sn-fin-export is-pdf" href="{{ $this->exportUrl('pdf') }}">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 3h7l5 5v13a1 1 0 0 1-1 1H7a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1zm7 1.5V9h4.5M8.5 13h7M8.5 16.5h5"/></svg>
                    PDF
                </a>
                <a class="sn-fin-export is-excel" href="{{ $this->exportUrl('xlsx') }}">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 5.5A1.5 1.5 0 0 1 5.5 4H14v16H5.5A1.5 1.5 0 0 1 4 18.5v-13zM14 4h4.5A1.5 1.5 0 0 1 20 5.5v13a1.5 1.5 0 0 1-1.5 1.5H14M8 9l3 6m0-6-3 6"/></svg>
                    Excel
                </a>
            </div>
        </div>

        <div class="sn-fin-table-wrap">
            <table class="sn-fin-table">
                <thead>
                    <tr>
                        @foreach ($data['columns'] as $index => $column)
                            <th @class(['is-money' => in_array($index, $moneyColumns, true)])>{{ $column }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @forelse ($data['rows'] as $row)
                        <tr>
                            @foreach ($row as $index => $cell)
                                <td @class([
                                    'is-money' => in_array($index, $moneyColumns, true),
                                    'is-wrap' => in_array($index, $wrapColumns, true),
                                ])>
                                    @if ($statusIndex === $index)
                                        <span @class([
                                            'sn-fin-badge',
                                            'is-paid' => $cell === 'Paid',
                                            'is-pending' => $cell === 'Pending Payment',
                                            'is-wallet' => $cell === 'Settled via Wallet',
                                            'is-rejected' => $cell === 'Rejected',
                                        ])>{{ $cell }}</span>
                                    @elseif ($viewIndex === $index && $cell !== '')
                                        <a href="{{ \App\Filament\Resources\ExpenseClaims\ExpenseClaimResource::getUrl('view', ['record' => $cell]) }}">View Expense</a>
                                    @else
                                        {{ $cell }}
                                    @endif
                                </td>
                            @endforeach
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ max(count($data['columns']), 1) }}" class="sn-fin-empty">No rows for the selected filters.</td>
                        </tr>
                    @endforelse
                </tbody>
                @if (! empty($data['totals']))
                    <tfoot>
                        <tr>
                            @foreach ($data['totals'] as $index => $cell)
                                <td @class(['is-money' => in_array($index, $moneyColumns, true)])>{{ $cell }}</td>
                            @endforeach
                        </tr>
                    </tfoot>
                @endif
            </table>
        </div>

        <div class="sn-fin-pager">
            <span>Page {{ $data['page'] }} of {{ $data['pages'] }}</span>
            <div>
                <button type="button" wire:click="goToPage({{ $data['page'] - 1 }})" @disabled($data['page'] <= 1)>Previous</button>
                <button type="button" wire:click="goToPage({{ $data['page'] + 1 }})" @disabled($data['page'] >= $data['pages'])>Next</button>
            </div>
        </div>
        @endif
    </div>
</x-filament-panels::page>
