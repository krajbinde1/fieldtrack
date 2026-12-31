<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Budget Ledger</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 9px; color: #0f172a; }
        h1 { font-size: 15px; margin: 0 0 6px; }
        p { margin: 0 0 6px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 1px solid #cbd5e1; padding: 3px 4px; text-align: left; }
        th { background: #f8fafc; }
        td.num, th.num { text-align: right; }
    </style>
</head>
<body>
    <h1>Budget Ledger</h1>
    <p>Generated {{ $generatedAt }}.</p>
    <p>
        Selected-period totals:
        Fund Received {{ $periodTotals['fund_received'] ?? '0.00' }},
        Income Received {{ $periodTotals['income_received'] ?? '0.00' }},
        Interest Returned {{ $periodTotals['interest_returned'] ?? '0.00' }},
        Principal Returned {{ $periodTotals['principal_returned'] ?? '0.00' }}.
    </p>
    <p>
        Current balances:
        Available Budget {{ $current['available_budget'] ?? '0.00' }},
        Balance Outstanding {{ $current['balance_outstanding'] ?? '0.00' }},
        Monthly Interest Rate {{ $current['monthly_rate'] ?? '—' }}%,
        Total Monthly Interest {{ $current['current_monthly_interest'] ?? '0.00' }},
        Total Principal Outstanding {{ $current['outstanding_company_principal'] ?? '0.00' }},
        Total Interest Outstanding {{ $current['outstanding_accrued_interest'] ?? '0.00' }}.
        Current outstanding balances are independent of the selected transaction dates.
    </p>
    <p>
        Filters:
        From {{ $filters['from'] ?: 'All' }},
        To {{ $filters['to'] ?: 'All' }},
        Type {{ $filters['transaction_type'] ?: 'All Transactions' }},
        Fund Reference {{ $filters['fund_reference'] ?: 'All' }},
        Fund Status {{ $filters['fund_status'] ?: 'All' }},
        Acknowledgement {{ $filters['review_status'] ?: 'All' }}.
    </p>
    <table>
        <thead>
            <tr>
                <th>Transaction Date</th>
                <th>Particulars</th>
                <th>Fund Reference</th>
                <th>Transaction Reference</th>
                <th class="num">Debit</th>
                <th class="num">Credit</th>
                <th class="num">Principal Outstanding</th>
                <th class="num">Monthly Interest</th>
                <th class="num">Interest Outstanding</th>
                <th>Fund Status</th>
                <th>Acknowledgement Status</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($entries as $row)
                <tr>
                    <td>{{ $row['date'] }}</td>
                    <td>{{ $row['description'] }}</td>
                    <td>{{ $row['fund_reference'] ?: '—' }}</td>
                    <td>{{ $row['transaction_reference'] ?? $row['reference'] ?? '—' }}</td>
                    <td class="num">{{ $row['debit'] }}</td>
                    <td class="num">{{ $row['credit'] }}</td>
                    <td class="num">{{ $row['principal_outstanding'] ?? '—' }}</td>
                    <td class="num">{{ $row['monthly_interest'] ?? '—' }}</td>
                    <td class="num">{{ $row['interest_outstanding'] ?? '—' }}</td>
                    <td>{{ (($row['transaction_type'] ?? '') === 'company_fund_credit') ? ($row['fund_status'] ?? '—') : '—' }}</td>
                    <td>{{ $row['review_status_label'] ?? '—' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</body>
</html>
