<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 12px; color: #111; }
        h1 { font-size: 18px; margin: 0; }
        table { width: 100%; border-collapse: collapse; margin-top: 12px; }
        th, td { border: 1px solid #d1d5db; padding: 6px 8px; text-align: left; }
        th { background: #f3f4f6; }
        .right { text-align: right; }
        .muted { color: #4b5563; font-size: 10px; margin-top: 16px; }
        .draft { color: #b45309; font-weight: bold; }
    </style>
</head>
<body>
    @if(! empty($logo))
        <img src="{{ $logo }}" alt="Employer logo" style="height:48px">
    @endif
    <h1>{{ $employer }}</h1>
    @if(! empty($address))<p>{{ $address }}</p>@endif
    @if(! empty($contact))<p>{{ $contact }}</p>@endif
    @if(! empty($registration))<p>{{ $registration }}</p>@endif
    <p>{{ $center }} · Salary slip {{ $month }} · {{ $slip }}</p>
    <p class="{{ $draft ? 'draft' : '' }}">Status: {{ $statusLabel }}</p>
    <table>
        <tr><th>Employee</th><td>{{ $line->employee_name }}</td><th>Code</th><td>{{ $line->employee_code }}</td></tr>
        <tr><th>Designation</th><td>{{ $line->designation }}</td><th>Joining date</th><td>{{ $joining }}</td></tr>
        <tr><th>Calendar days</th><td>{{ $snapshot['calendar_days'] ?? '' }}</td><th>Payable days</th><td>{{ $snapshot['payable_days'] ?? '' }}</td></tr>
    </table>
    <table>
        <tr><th>Earnings</th><th class="right">Amount</th><th>Deductions</th><th class="right">Amount</th></tr>
        <tr><td>Earned salary</td><td class="right">{{ $line->earned_salary }}</td><td>Attendance deduction</td><td class="right">{{ $line->attendance_deduction }}</td></tr>
        <tr><td>Incentive</td><td class="right">{{ $line->incentive }}</td><td>Statutory deductions</td><td class="right">{{ $line->statutory_deduction }}</td></tr>
        <tr><td>Bonus</td><td class="right">{{ $line->bonus }}</td><td>Advance recovery</td><td class="right">{{ $line->advance_recovery }}</td></tr>
        <tr><td>Additional earnings</td><td class="right">{{ $snapshot['additional_earnings'] ?? '0.00' }}</td><td>Other deductions</td><td class="right">{{ $line->other_deductions }}</td></tr>
        <tr><th>Gross earnings</th><th class="right">{{ $gross }}</th><th>Total deductions</th><th class="right">{{ $deductions }}</th></tr>
    </table>
    <p><strong>Net payable: {{ $line->net_payable }}</strong></p>
    <p>Employer contribution (not deducted): {{ $line->employer_contribution }}</p>
    @if($paymentDate)
        <p>Payment date: {{ $paymentDate }} @if($reference) · Reference {{ $reference }} @endif</p>
    @endif
    <p class="muted">Computer-generated salary slip. {{ $snapshot['statutory_note'] ?? '' }}</p>
</body>
</html>
