<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #111; }
        h1 { font-size: 16px; margin: 0 0 8px; }
        table { width: 100%; border-collapse: collapse; margin-top: 12px; }
        th, td { border: 1px solid #d1d5db; padding: 4px 6px; text-align: left; }
        th { background: #f3f4f6; }
        .note { margin-top: 8px; color: #92400e; }
        .muted { color: #4b5563; font-size: 10px; margin-top: 12px; }
    </style>
</head>
<body>
    <h1>{{ $title }}</h1>
    <p>{{ $generatedAt }}</p>
    @if($note !== '')
        <p class="note">{{ $note }}</p>
    @endif
    <table>
        <tr>
            @foreach($columns as $column)
                <th>{{ $column }}</th>
            @endforeach
        </tr>
        @foreach($rows as $row)
            <tr>
                @foreach($row as $cell)
                    <td>{{ $cell }}</td>
                @endforeach
            </tr>
        @endforeach
    </table>
    @if($totals !== [])
        <p>
            @foreach($totals as $label => $value)
                <strong>{{ $label }}:</strong> {{ $value }}
            @endforeach
        </p>
    @endif
    <p class="muted">{{ config('brand.product_name') }} payroll report. Statutory figures are configured amounts, not a legal compliance certificate.</p>
</body>
</html>
