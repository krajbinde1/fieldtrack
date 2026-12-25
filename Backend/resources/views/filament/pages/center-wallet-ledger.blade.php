<x-filament-panels::page>
    @include('filament.partials.wallet-tabs')
    <form method="get" class="ft-wallet-filters">
        <label>Center
            <select name="center">
                <option value="">Select</option>
                @foreach ($this->centers() as $center)
                    <option value="{{ $center['id'] }}" @selected((int) $centerId === (int) $center['id'])>{{ $center['label'] }}</option>
                @endforeach
            </select>
        </label>
        <label>Financial year
            <input name="financial_year" value="{{ $financialYear }}" placeholder="2026">
        </label>
        <label>From
            <input type="date" name="from" value="{{ $from }}">
        </label>
        <label>To
            <input type="date" name="to" value="{{ $to }}">
        </label>
        <label>Transaction type
            <select name="transaction_type">
                <option value="">All</option>
                @foreach ($this->typeOptions() as $value => $label)
                    <option value="{{ $value }}" @selected($transactionType === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <label>Credit / Debit
            <select name="entry_type">
                <option value="">All</option>
                @foreach ($this->entryOptions() as $value => $label)
                    <option value="{{ $value }}" @selected($entryType === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <label>Reference
            <input name="reference" value="{{ $reference }}">
        </label>
        <div style="display:flex;align-items:end;">
            <button class="ft-wallet-button">View Ledger</button>
        </div>
    </form>

    @php($ledger = $this->ledger())
    @if ($ledger)
        <div class="ft-wallet-actions">
            <a href="{{ route('admin.wallet-ledger.pdf', ['center' => $centerId] + request()->query()) }}">Download PDF</a>
            <a href="{{ route('admin.wallet-ledger.xlsx', ['center' => $centerId] + request()->query()) }}">Download Excel</a>
            <a target="_blank" href="{{ route('admin.wallet-ledger.print', ['center' => $centerId] + request()->query()) }}">Print Ledger</a>
        </div>
        <div class="ft-wallet-grid">
            <div class="ft-wallet-card"><span>Opening Balance</span><strong>₹{{ number_format((float) $ledger['opening_balance'], 2) }}</strong></div>
            <div class="ft-wallet-card"><span>Total Credit</span><strong class="ft-wallet-credit">₹{{ number_format((float) $ledger['total_credit'], 2) }}</strong></div>
            <div class="ft-wallet-card"><span>Total Debit</span><strong class="ft-wallet-debit">₹{{ number_format((float) $ledger['total_debit'], 2) }}</strong></div>
            <div class="ft-wallet-card"><span>Available Balance</span><strong>₹{{ number_format((float) ($ledger['available_balance'] ?? $ledger['closing_balance']), 2) }}</strong></div>
            <div class="ft-wallet-card"><span>Closing</span><strong>₹{{ number_format((float) $ledger['closing_balance'], 2) }}</strong></div>
        </div>
        <div class="ft-wallet-table-wrap">
            <table class="ft-wallet-table">
                <thead>
                    <tr>
                        <th>Claim</th>
                        <th>Center</th>
                        <th>Expense Type</th>
                        <th>Category</th>
                        <th>Date</th>
                        <th>Description</th>
                        <th class="num">Credit Amount (₹)</th>
                        <th class="num">Debit Amount (₹)</th>
                        <th class="num">Running Balance (₹)</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($ledger['rows'] as $row)
                        <tr>
                            <td>
                                {{ $row['claim'] ?? '' }}
                                @if (!empty($row['transaction_number']) || !empty($row['posting_date']))
                                    <div class="ft-wallet-support">{{ $row['transaction_number'] }}@if (!empty($row['transaction_number']) && !empty($row['posting_date'])) · @endif{{ !empty($row['posting_date']) ? 'Posted '.$row['posting_date'] : '' }}</div>
                                @endif
                            </td>
                            <td>{{ $row['center'] ?? '' }}</td>
                            <td>{{ $row['expense_type'] ?? '' }}</td>
                            <td>{{ $row['category'] ?? '' }}</td>
                            <td>{{ $row['display_date'] ?? '' }}</td>
                            <td class="ft-wallet-wrap">{{ $row['description'] ?? '' }}</td>
                            <td class="num ft-wallet-credit">{{ ($row['credit'] ?? '') !== '' ? '₹'.number_format((float) $row['credit'], 2) : '' }}</td>
                            <td class="num ft-wallet-debit">{{ ($row['debit'] ?? '') !== '' ? '₹'.number_format((float) $row['debit'], 2) : '' }}</td>
                            <td class="num">₹{{ number_format((float) $row['running_balance'], 2) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @else
        <p class="ft-wallet-muted">Select a center to view its ledger.</p>
    @endif
</x-filament-panels::page>
