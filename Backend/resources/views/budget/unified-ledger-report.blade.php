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
        .balances { width: 100%; border-collapse: collapse; border-spacing: 0; margin: 0 0 8px; }
        .balances td { border: 0; padding: 8px 10px; width: 50%; vertical-align: middle; }
        .balances .label { display: block; font-size: 8px; font-weight: bold; }
        .balances .value { display: block; font-size: 16px; font-weight: bold; margin-top: 2px; }
        .available { background: #dcfce7; color: #166534; }
        .debt-box { background: #fef2f2; color: #b91c1c; }
        .balances .as-on { display: block; font-size: 8px; margin-top: 2px; }
        .summary { width: 100%; border-collapse: collapse; border-spacing: 0; margin: 0 0 8px; background: #E9EEF4; }
        .summary td { border: 0; padding: 6px 8px; color: #183153; width: 25%; }
        .summary .label { display: block; font-size: 8px; }
        .summary .value { display: block; font-size: 11px; font-weight: bold; }
        .debt { width: 100%; border-collapse: collapse; border-spacing: 0; margin: 0 0 8px; }
        .debt td { border: 0; border-bottom: 1px solid #e6ebf1; padding: 4px 6px; color: #183153; width: 20%; }
        .debt .label { display: block; font-size: 8px; }
        .debt .value { display: block; font-size: 10px; }
        .debt .total { font-weight: bold; }
        table.ledger { width: 100%; border-collapse: collapse; border-spacing: 0; }
        table.ledger thead { display: table-header-group; }
        table.ledger th { background: #E9EEF4; color: #183153; font-weight: bold; text-align: left; padding: 4px 4px; border: 0; border-bottom: 1px solid #c5d0dc; }
        table.ledger td { padding: 3px 4px; border: 0; border-bottom: 1px solid #e6ebf1; vertical-align: top; color: #183153; }
        table.ledger tbody tr:nth-child(even) td { background: #f7f9fb; }
        table.ledger tbody tr:nth-child(odd) td { background: #ffffff; }
        table.ledger .num { text-align: right; white-space: nowrap; }
        table.ledger .nowrap { white-space: nowrap; }
        table.ledger .particulars { width: 18%; }
        table.ledger tr { page-break-inside: avoid; }
        .final-debt { width: 100%; border-collapse: collapse; border-spacing: 0; margin: 10px 0 0; background: #183153; }
        .final-debt td { border: 0; padding: 10px 12px; color: #ffffff; }
        .final-debt .label { font-size: 9px; font-weight: bold; letter-spacing: 0.3px; }
        .final-debt .value { font-size: 16px; font-weight: bold; text-align: right; }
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
    <table class="balances">
        <tr>
            <td class="available">
                <span class="label">Available Fund</span>
                <span class="value">{{ $available_fund }}</span>
                <span class="as-on">As on {{ $calculation_date }}</span>
            </td>
            <td class="debt-box">
                <span class="label">Total Debt (Including Interest)</span>
                <span class="value">{{ $total_debt }}</span>
                <span class="as-on">As on {{ $calculation_date }}</span>
            </td>
        </tr>
    </table>
    <table class="summary">
        <tr>
            <td><span class="label">Total Debt Received</span><span class="value">{{ $period_totals['fund_received'] }}</span></td>
            <td><span class="label">Total Income Received</span><span class="value">{{ $period_totals['income_received'] }}</span></td>
            <td><span class="label">Total Interest Paid</span><span class="value">{{ $period_totals['interest_returned'] }}</span></td>
            <td><span class="label">Total Principal Repaid</span><span class="value">{{ $period_totals['principal_returned'] }}</span></td>
        </tr>
    </table>
    <table class="debt">
        <tr>
            <td><span class="label">Principal Outstanding</span><span class="value">{{ $debt['principal_outstanding'] }}</span></td>
            <td><span class="label">Interest Outstanding</span><span class="value">{{ $debt['interest_outstanding'] }}</span></td>
            <td><span class="label">Total Debt (Including Interest)</span><span class="value total">{{ $debt['total_debt'] }}</span></td>
            <td><span class="label">Monthly Interest Rate</span><span class="value">{{ $debt['monthly_rate'] }}</span></td>
            <td><span class="label">Total Monthly Interest</span><span class="value">{{ $debt['monthly_interest'] }}</span></td>
        </tr>
    </table>
    <table class="ledger">
        <thead>
            <tr>
                <th class="nowrap">Date</th>
                <th class="particulars">Particulars</th>
                <th class="nowrap">Fund Reference</th>
                <th class="num">Debit</th>
                <th class="num">Credit</th>
                <th class="num">Principal O/S</th>
                <th>Duration</th>
                <th class="num">Monthly Interest</th>
                <th class="num">Interest O/S</th>
                <th>Status</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($rows as $row)
                <tr>
                    <td class="nowrap">{{ $row['date'] }}</td>
                    <td class="particulars">{{ $row['particulars'] }}</td>
                    <td class="nowrap">{{ $row['fund_reference'] }}</td>
                    <td class="num">{{ $row['debit'] }}</td>
                    <td class="num">{{ $row['credit'] }}</td>
                    <td class="num">{{ $row['principal_outstanding'] }}</td>
                    <td>{{ $row['duration'] }}</td>
                    <td class="num">{{ $row['monthly_interest'] }}</td>
                    <td class="num">{{ $row['interest_outstanding'] }}</td>
                    <td>{{ $row['status'] }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="10">No budget ledger transactions for the selected filters.</td>
                </tr>
            @endforelse
        </tbody>
    </table>
    <table class="final-debt">
        <tr>
            <td class="label">TOTAL DEBT AS ON {{ $calculation_date }}</td>
            <td class="value">{{ $total_debt }}</td>
        </tr>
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
