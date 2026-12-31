<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $title }}</title>
    <style>
        @page { margin: 18px 16px 32px; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 8.5px; color: #183153; margin: 0; }
        .header { width: 100%; border-collapse: collapse; border-spacing: 0; margin: 0 0 8px; }
        .header td { border: 0; padding: 0; vertical-align: middle; }
        .logo { height: 36px; }
        h1 { font-size: 15px; margin: 0 0 2px; color: #183153; letter-spacing: 0.4px; }
        .brand { font-size: 10px; font-weight: bold; color: #183153; }
        .meta { width: 100%; border-collapse: collapse; border-spacing: 0; margin: 0 0 8px; }
        .meta td { border: 0; padding: 1px 8px 1px 0; color: #183153; }
        .summary { width: 100%; border-collapse: collapse; border-spacing: 0; margin: 0 0 8px; background: #E9EEF4; }
        .summary td { border: 0; padding: 6px 8px; color: #183153; width: 33.33%; }
        .summary .label { display: block; font-size: 8px; }
        .summary .value { display: block; font-size: 11px; }
        .summary .total { font-weight: bold; }
        table.ledger { width: 100%; border-collapse: collapse; border-spacing: 0; }
        table.ledger thead { display: table-header-group; }
        table.ledger th { background: #E9EEF4; color: #183153; font-weight: bold; text-align: left; padding: 4px 4px; border: 0; border-bottom: 1px solid #c5d0dc; }
        table.ledger td { padding: 3px 4px; border: 0; border-bottom: 1px solid #e6ebf1; vertical-align: top; color: #183153; }
        table.ledger tbody tr:nth-child(even) td { background: #f7f9fb; }
        table.ledger tbody tr:nth-child(odd) td { background: #ffffff; }
        table.ledger .num { text-align: right; white-space: nowrap; }
        table.ledger .nowrap { white-space: nowrap; }
        table.ledger .particulars { width: 24%; }
        table.ledger tr { page-break-inside: avoid; }
        table.ledger tfoot td { background: #E9EEF4; color: #183153; font-weight: bold; border: 0; padding: 5px 4px; }
        .footer-space { height: 8px; }
    </style>
</head>
<body>
    <table class="header">
        <tr>
            <td style="width: 52px;">
                @if (! empty($logo))
                    <img class="logo" src="{{ $logo }}" alt="SkillNexus ERP">
                @endif
            </td>
            <td>
                <div class="brand">SkillNexus ERP</div>
                <h1>{{ $title }}</h1>
            </td>
        </tr>
    </table>
    <table class="meta">
        <tr>
            <td><strong>Organization Name:</strong> {{ $organization_name }}</td>
            <td><strong>Center Name:</strong> {{ $center_name }}</td>
        </tr>
        <tr>
            <td><strong>Financial Year:</strong> {{ $financial_year }}</td>
            <td><strong>Report Period:</strong> {{ $period_label }}</td>
        </tr>
        <tr>
            <td colspan="2"><strong>Generated Date:</strong> {{ $generated_at }}</td>
        </tr>
    </table>
    <table class="summary">
        <tr>
            <td><span class="label">Asset Expenses</span><span class="value">{{ $summary['asset_expenses'] }}</span></td>
            <td><span class="label">Operating Expenses</span><span class="value">{{ $summary['operating_expenses'] }}</span></td>
            <td><span class="label">Total Expenses</span><span class="value total">{{ $summary['total_expenses'] }}</span></td>
        </tr>
    </table>
    <table class="ledger">
        <thead>
            <tr>
                <th class="nowrap">Payment ID</th>
                <th class="nowrap">Expense Date</th>
                <th class="particulars">Particulars</th>
                <th>Type</th>
                <th>Category</th>
                <th>Vendor</th>
                <th class="num">Amount</th>
                <th class="nowrap">Payment Date</th>
                <th>Payment Mode</th>
                <th>Payment Status</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($rows as $row)
                <tr>
                    <td class="nowrap">{{ $row['payment_reference'] }}</td>
                    <td class="nowrap">{{ $row['expense_date'] }}</td>
                    <td class="particulars">{{ $row['particulars'] }}</td>
                    <td>{{ $row['expense_type'] }}</td>
                    <td>{{ $row['category'] }}</td>
                    <td>{{ $row['vendor'] }}</td>
                    <td class="num">{{ $row['amount'] }}</td>
                    <td class="nowrap">{{ $row['payment_date'] }}</td>
                    <td>{{ $row['payment_mode'] }}</td>
                    <td>{{ $row['payment_status'] }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="10">No paid expense payments for the selected filters.</td>
                </tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr>
                <td colspan="6">Grand Total</td>
                <td class="num">{{ $grand_total }}</td>
                <td colspan="3"></td>
            </tr>
        </tfoot>
    </table>
    <script type="text/php">
        if (isset($pdf)) {
            $pdf->page_script(function ($pageNumber, $pageCount, $canvas, $fontMetrics) {
                $font = $fontMetrics->getFont('DejaVu Sans', 'normal');
                $text = 'SkillNexus ERP    System Generated Report    Page '.$pageNumber.' of '.$pageCount;
                $canvas->text(16, 575, $text, $font, 8, [0.09, 0.19, 0.33]);
            });
        }
    </script>
</body>
</html>
