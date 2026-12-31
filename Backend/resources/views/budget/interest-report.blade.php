<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Interest Statement</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #0f172a; }
        h1 { font-size: 16px; margin: 0 0 8px; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 12px; }
        th, td { border: 1px solid #cbd5e1; padding: 4px 6px; text-align: left; }
        th { background: #f8fafc; }
        td.num, th.num { text-align: right; }
    </style>
</head>
<body>
    <h1>Interest Statement</h1>
    <p>Generated {{ $generatedAt }}. Principal Outstanding ₹{{ $summary['outstanding_company_principal'] ?? '0.00' }}. Rate {{ $summary['monthly_rate'] ?? '—' }}%. Monthly Interest ₹{{ $summary['current_monthly_interest'] ?? '0.00' }}. Accrued ₹{{ $summary['total_accrued_interest'] ?? '0.00' }}. Paid ₹{{ $summary['interest_paid'] ?? $summary['interest_settled'] ?? '0.00' }}. Outstanding ₹{{ $summary['outstanding_accrued_interest'] ?? '0.00' }}.</p>
    <h2>Fund-wise Interest</h2>
    <table>
        <thead>
            <tr>
                <th>Credit Date</th>
                <th>Fund</th>
                <th class="num">Original Amount</th>
                <th class="num">Principal Outstanding</th>
                <th class="num">Interest Accrued</th>
                <th class="num">Interest Paid</th>
                <th class="num">Interest Outstanding</th>
                <th>Status</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($lots as $row)
                <tr>
                    <td>{{ $row['original_credit_date'] ?? '' }}</td>
                    <td>{{ $row['reference'] ?? '' }}</td>
                    <td class="num">{{ $row['original_amount'] ?? '0.00' }}</td>
                    <td class="num">{{ $row['principal_outstanding'] ?? '0.00' }}</td>
                    <td class="num">{{ $row['interest_accrued'] ?? '0.00' }}</td>
                    <td class="num">{{ $row['interest_paid'] ?? '0.00' }}</td>
                    <td class="num">{{ $row['interest_outstanding'] ?? '0.00' }}</td>
                    <td>{{ $row['status'] ?? '' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
    <h2>Date-wise Interest History</h2>
    <table>
        <thead>
            <tr>
                <th>Date</th>
                <th>Fund</th>
                <th class="num">Principal Outstanding</th>
                <th class="num">Rate</th>
                <th class="num">Interest Accrued</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($history as $row)
                <tr>
                    <td>{{ $row['date'] ?? '' }}</td>
                    <td>{{ $row['reference'] ?? '' }}</td>
                    <td class="num">{{ $row['principal_outstanding'] ?? '0.00' }}</td>
                    <td class="num">{{ $row['monthly_rate'] ?? '' }}</td>
                    <td class="num">{{ $row['interest_accrued'] ?? '0.00' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</body>
</html>
