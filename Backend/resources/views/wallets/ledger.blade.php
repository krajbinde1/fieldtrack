<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Center Wallet Ledger — {{ $ledger['center_name'] }}</title>
    <style>
        @page { margin: 12mm 10mm 16mm; }
        body { font-family: DejaVu Sans, sans-serif; color: #0f172a; font-size: 10px; }
        h1 { font-size: 18px; margin: 0; color: #0B2D6B; }
        h2 { font-size: 13px; margin: 2px 0 0; }
        .meta { width: 100%; margin: 12px 0; border-collapse: collapse; }
        .meta td { padding: 3px 8px 3px 0; vertical-align: top; }
        .label { color: #64748b; width: 140px; }
        table.ledger { width: 100%; border-collapse: collapse; }
        table.ledger th { background: #0B2D6B; color: #fff; text-align: left; padding: 5px 4px; font-size: 8.5px; }
        table.ledger td { border-bottom: 1px solid #e2e8f0; padding: 4px; vertical-align: top; word-wrap: break-word; }
        .support { display: block; margin-top: 2px; color: #64748b; font-size: 8px; }
        .wrap { max-width: 140px; }
        .num { text-align: right; font-variant-numeric: tabular-nums; }
        .credit { color: #047857; }
        .debit { color: #b91c1c; }
        .totals td { font-weight: 700; border-top: 2px solid #0B2D6B; }
        .actions { margin: 12px 0; }
        @media print { .actions { display: none; } }
    </style>
</head>
<body>
    @if (!empty($print))
        <div class="actions">
            <button onclick="window.print()">Print ledger</button>
        </div>
    @endif
    <h1>{{ config('brand.product_name') }}</h1>
    <h2>Center Wallet Ledger</h2>
    <table class="meta">
        <tr><td class="label">Project</td><td>{{ $ledger['project_name'] ?: '—' }}</td><td class="label">Period</td><td>{{ $ledger['from_date'] }} to {{ $ledger['to_date'] }}</td></tr>
        <tr><td class="label">Center</td><td>{{ $ledger['center_name'] }}</td><td class="label">Opening Balance</td><td class="num">{{ number_format((float) $ledger['opening_balance'], 2) }}</td></tr>
        <tr><td class="label">Center Code</td><td>{{ $ledger['center_code'] }}</td><td class="label">Total Credit</td><td class="num">{{ number_format((float) $ledger['total_credit'], 2) }}</td></tr>
        <tr><td class="label">Center Manager</td><td>{{ $ledger['center_manager_name'] ?: '—' }}</td><td class="label">Total Debit</td><td class="num">{{ number_format((float) $ledger['total_debit'], 2) }}</td></tr>
        <tr><td class="label">Financial Year</td><td>{{ $ledger['financial_year'] }}</td><td class="label">Closing Balance</td><td class="num">{{ number_format((float) $ledger['closing_balance'], 2) }}</td></tr>
        <tr><td class="label">Available Balance</td><td class="num">{{ number_format((float) ($ledger['available_balance'] ?? $ledger['closing_balance']), 2) }}</td><td class="label"></td><td></td></tr>
    </table>
    <table class="ledger">
        <thead>
            <tr>
                <th>Claim</th>
                <th>Center</th>
                <th>Expense Type</th>
                <th>Category</th>
                <th>Date</th>
                <th class="num">Debit Amount (₹)</th>
                <th>Description</th>
                <th class="num">Credit Amount (₹)</th>
                <th class="num">Running Balance (₹)</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($ledger['rows'] as $row)
                <tr>
                    <td>
                        {{ $row['claim'] ?? '' }}
                        @if (!empty($row['transaction_number']) || !empty($row['posting_date']))
                            <span class="support">{{ $row['transaction_number'] }}@if (!empty($row['transaction_number']) && !empty($row['posting_date'])) · @endif{{ !empty($row['posting_date']) ? 'Posted '.$row['posting_date'] : '' }}</span>
                        @endif
                    </td>
                    <td>{{ $row['center'] ?? '' }}</td>
                    <td>{{ $row['expense_type'] ?? '' }}</td>
                    <td>{{ $row['category'] ?? '' }}</td>
                    <td>{{ $row['display_date'] ?? '' }}</td>
                    <td class="num debit">{{ ($row['debit'] ?? '') !== '' ? number_format((float) $row['debit'], 2) : '' }}</td>
                    <td class="wrap">{{ $row['description'] ?? '' }}</td>
                    <td class="num credit">{{ ($row['credit'] ?? '') !== '' ? number_format((float) $row['credit'], 2) : '' }}</td>
                    <td class="num">{{ number_format((float) $row['running_balance'], 2) }}</td>
                </tr>
            @endforeach
            <tr class="totals">
                <td colspan="5">Closing Balance</td>
                <td class="num">{{ number_format((float) $ledger['total_debit'], 2) }}</td>
                <td></td>
                <td class="num">{{ number_format((float) $ledger['total_credit'], 2) }}</td>
                <td class="num">{{ number_format((float) $ledger['closing_balance'], 2) }}</td>
            </tr>
        </tbody>
    </table>
</body>
</html>
