<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Center Budget Report</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #0f172a; }
        h1 { font-size: 16px; margin: 0 0 8px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 1px solid #cbd5e1; padding: 4px 6px; text-align: left; }
        th { background: #f8fafc; }
        td.num, th.num { text-align: right; }
    </style>
</head>
<body>
    <h1>Center Budget & Fund Management</h1>
    <p>From {{ $from ?? '—' }} to {{ $to ?? '—' }}. Generated {{ $generatedAt }}.</p>
    <table>
        <thead>
            <tr>
                <th>Center</th>
                <th class="num">Opening</th>
                <th class="num">Fund Credits</th>
                <th class="num">Income</th>
                <th class="num">Paid</th>
                <th class="num">Reserved</th>
                <th class="num">Withdrawals</th>
                <th class="num">Closing</th>
                <th class="num">Principal</th>
                <th class="num">Period Interest</th>
                <th class="num">Outstanding Interest</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($rows as $row)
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
    <h1 style="margin-top: 16px;">Fund Credits</h1>
    <table>
        <thead>
            <tr>
                <th>Reference</th>
                <th>Date</th>
                <th>UTR</th>
                <th>Mode</th>
                <th class="num">Amount</th>
            </tr>
        </thead>
        <tbody>
            @forelse (($credits ?? []) as $credit)
                <tr>
                    <td>{{ $credit['reference'] }}</td>
                    <td>{{ $credit['credited_on'] }}</td>
                    <td>{{ $credit['utr_display'] ?? '-' }}</td>
                    <td>{{ $credit['payment_mode'] ?? '—' }}</td>
                    <td class="num">{{ $credit['amount'] }}</td>
                </tr>
            @empty
                <tr><td colspan="5">No fund credits.</td></tr>
            @endforelse
        </tbody>
    </table>
</body>
</html>
