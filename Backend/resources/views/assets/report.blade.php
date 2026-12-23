<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <style>
        body { font-family: DejaVu Sans, sans-serif; color: #18374D; font-size: 12px; }
        h1 { font-size: 18px; }
        table { width: 100%; border-collapse: collapse; }
        td { border: 1px solid #D7DEE6; padding: 6px; }
    </style>
</head>
<body>
    <h1>{{ $title }}</h1>
    <p>Condition and allocation are separate dimensions. Allocated units are not added to working stock.</p>
    <table>
        @foreach ($rows as $row)
            <tr>
                @foreach ($row as $cell)
                    <td>{{ $cell }}</td>
                @endforeach
            </tr>
        @endforeach
    </table>
</body>
</html>
