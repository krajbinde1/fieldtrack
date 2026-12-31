<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $title }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; }
        h1 { font-size: 16px; margin-bottom: 8px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 1px solid #ccc; padding: 4px 6px; text-align: left; }
        th { background: #f3f4f6; }
    </style>
</head>
<body>
    <h1>{{ $title }}</h1>
    <p>Generated: {{ $generatedAt }}</p>
    @if (! empty($as_of) || ! empty($summary['as_of']))
        <p>Calculation as-of date: {{ $as_of ?? $summary['as_of'] }}</p>
    @endif
    @if (! empty($summary))
        <p>
            Total Expenses: {{ $summary['total_expenses_including_interest'] ?? $summary['total_original_expenses'] ?? $summary['paid_amount'] ?? '' }}
            · Paid Amount: {{ $summary['paid_amount'] ?? '' }}
        </p>
    @endif
    <table>
        <thead>
        <tr>
            @foreach ($columns as $column)
                <th>{{ $column }}</th>
            @endforeach
        </tr>
        </thead>
        <tbody>
        @foreach ($rows as $row)
            <tr>
                @foreach ($row as $cell)
                    <td>{{ $cell }}</td>
                @endforeach
            </tr>
        @endforeach
        </tbody>
        @if (!empty($totals))
            <tfoot>
            <tr>
                @foreach ($totals as $cell)
                    <td><strong>{{ $cell }}</strong></td>
                @endforeach
            </tr>
            </tfoot>
        @endif
    </table>
</body>
</html>