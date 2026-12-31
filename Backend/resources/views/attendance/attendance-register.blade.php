<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $title }}</title>
    <style>
        @page { margin: 18px 16px 28px; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 9px; color: #183153; margin: 0; }
        h1 { font-size: 15px; margin: 0 0 2px; }
        .brand { font-size: 10px; font-weight: bold; }
        .meta { margin: 0 0 8px; color: #183153; }
        table { width: 100%; border-collapse: collapse; }
        th { background: #E9EEF4; text-align: left; padding: 4px; border-bottom: 1px solid #c5d0dc; }
        td { padding: 3px 4px; border-bottom: 1px solid #e6ebf1; }
    </style>
</head>
<body>
    <table style="width: 100%; border-collapse: collapse; margin: 0 0 8px;">
        <tr>
            <td style="width: 52px; border: 0;">
                @if (! empty($logo))
                    <img src="{{ $logo }}" alt="SkillNexus ERP" style="height: 36px;">
                @endif
            </td>
            <td style="border: 0;">
                <div class="brand">SkillNexus ERP</div>
                <h1>{{ $title }}</h1>
            </td>
        </tr>
    </table>
    <p class="meta">
        <strong>Organization Name:</strong> {{ $organization_name }}
        · <strong>Center Name:</strong> {{ $center_name }}
        · <strong>Employee:</strong> {{ $employee_name }}
        · <strong>Reporting Period:</strong> {{ $period }}
        · <strong>Generated:</strong> {{ $generated_at }}
    </p>
    <table>
        <thead>
            <tr>
                <th>Attendance Date</th>
                <th>Employee Name</th>
                <th>Punch In</th>
                <th>Punch Out</th>
                <th>Working Hours</th>
                <th>Attendance Status</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($rows as $row)
                <tr>
                    <td>{{ $row['attendance_date'] }}</td>
                    <td>{{ $row['employee_name'] }}</td>
                    <td>{{ $row['punch_in_label'] ?? '—' }}</td>
                    <td>{{ $row['punch_out_label'] ?? '—' }}</td>
                    <td>{{ $row['working_hours'] ?? '—' }}</td>
                    <td>{{ $row['status_label'] }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</body>
</html>
