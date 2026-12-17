<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #111; }
        h1 { font-size: 16px; margin: 0; }
        table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        th, td { border: 1px solid #d1d5db; padding: 4px 6px; }
        th { background: #f3f4f6; }
        .right { text-align: right; }
        .draft { color: #b45309; font-weight: bold; }
    </style>
</head>
<body>
    <h1>{{ $employer }}</h1>
    <p>{{ $center }} · Payroll {{ $period }} · <span class="{{ $draft ? 'draft' : '' }}">{{ $statusLabel }}</span></p>
    <p>Generated {{ $generatedAt }} · Employees {{ $rows->count() }} · Net payable {{ $net }}</p>
    <table>
        <thead>
            <tr>
                <th>Sr</th><th>Code</th><th>Name</th><th>Designation</th><th>Monthly</th><th>Days</th><th>Payable</th>
                <th>Attendance deduction</th><th>Earned</th><th>Additional</th><th>Statutory</th><th>Advance</th><th>Other</th><th>Net</th><th>Payment</th>
            </tr>
        </thead>
        <tbody>
            @foreach($rows as $index => $line)
                <tr>
                    <td>{{ $index + 1 }}</td>
                    <td>{{ $line->employee_code }}</td>
                    <td>{{ $line->employee_name }}</td>
                    <td>{{ $line->designation }}</td>
                    <td class="right">{{ $line->monthly_gross }}</td>
                    <td>{{ $line->snapshot['calendar_days'] ?? '' }}</td>
                    <td>{{ $line->snapshot['payable_days'] ?? '' }}</td>
                    <td class="right">{{ $line->attendance_deduction }}</td>
                    <td class="right">{{ $line->earned_salary }}</td>
                    <td class="right">{{ $line->additional_earnings }}</td>
                    <td class="right">{{ $line->statutory_deduction }}</td>
                    <td class="right">{{ $line->advance_recovery }}</td>
                    <td class="right">{{ $line->other_deductions }}</td>
                    <td class="right">{{ $line->net_payable }}</td>
                    <td>{{ $line->payment_status }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
    <p>This is a generic payroll sheet. Statutory figures are administrator-configured amounts, not unverified legal rates.</p>
</body>
</html>
