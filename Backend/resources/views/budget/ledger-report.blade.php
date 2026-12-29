<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Budget Ledger</title>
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
    <h1>Budget Ledger</h1>
    <p>Generated {{ $generatedAt }}. Available Budget ₹{{ $summary['available_budget'] ?? '0.00' }}. Reserved Budget ₹{{ $summary['reserved_budget'] ?? '0.00' }}.</p>
    <table>
        <thead>
            <tr>
                <th>Date</th>
                <th>Particulars</th>
                <th class="num">Debit</th>
                <th class="num">Credit</th>
                <th class="num">Running Balance</th>
                <th>Reference</th>
                <th>Entered By</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($entries as $row)
                <tr>
                    <td>{{ $row['date'] }}</td>
                    <td>{{ $row['description'] }}</td>
                    <td class="num">{{ $row['debit'] }}</td>
                    <td class="num">{{ $row['credit'] }}</td>
                    <td class="num">{{ $row['running_balance'] }}</td>
                    <td>{{ $row['reference'] }}</td>
                    <td>{{ $row['entered_by'] ?? '' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</body>
</html>
