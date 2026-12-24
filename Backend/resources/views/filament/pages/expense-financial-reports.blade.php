<x-filament-panels::page>
    @php
        $data = $this->reportData();
        $moneyColumns = [];
        foreach ($data['columns'] as $index => $column) {
            if (str_contains($column, 'Amount') || str_contains($column, 'Outstanding')) {
                $moneyColumns[] = $index;
            }
        }
        $statusIndex = array_search('Payment Status', $data['columns'], true);
        $wrapColumns = [];
        foreach ($data['columns'] as $index => $column) {
            if (in_array($column, ['Center', 'Description', 'Vendor', 'Reference'], true)) {
                $wrapColumns[] = $index;
            }
        }
    @endphp

    <div class="sn-fin-report">
        <div class="sn-fin-cards">
            <article class="sn-fin-card">
                <span>Total Expenses</span>
                <strong>{{ $data['summary']['total_expenses'] }}</strong>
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
                <span>Total Expense Items</span>
                <strong>{{ $data['summary']['item_count'] }}</strong>
            </article>
        </div>

        <form class="sn-fin-filters" wire:submit="applyFilters">
            <label>Report Type
                <select wire:model="report" class="sn-fin-control">
                    <option value="vendor_outstanding">Vendor Outstanding</option>
                    <option value="vendor_payments">Vendor Payment History</option>
                    <option value="asset_expenses">Asset / Capital Expenses</option>
                    <option value="operating_expenses">Revenue / Operating Expenses</option>
                    <option value="item_wise">Item-wise Expenses</option>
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
            <label>Classification
                <select wire:model="classification" class="sn-fin-control">
                    <option value="">All</option>
                    <option value="asset">Asset</option>
                    <option value="operating">Operating</option>
                </select>
            </label>
            <label class="sn-fin-category">Expense Category
                <input type="search" wire:model.live.debounce.250ms="categorySearch" class="sn-fin-control" placeholder="Search categories" />
                <select wire:model="category" class="sn-fin-control">
                    <option value="">All categories</option>
                    @foreach ($this->categoryOptions() as $code => $label)
                        <option value="{{ $code }}">{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <label>Payment Status
                <select wire:model="paymentStatus" class="sn-fin-control">
                    <option value="">All</option>
                    <option value="unpaid">Pending Payment</option>
                    <option value="paid">Paid</option>
                    <option value="settled_via_wallet">Settled via Wallet</option>
                </select>
            </label>
            <label>From Date
                <input type="date" wire:model="from" class="sn-fin-control" />
            </label>
            <label>To Date
                <input type="date" wire:model="to" class="sn-fin-control" />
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
    </div>
</x-filament-panels::page>
