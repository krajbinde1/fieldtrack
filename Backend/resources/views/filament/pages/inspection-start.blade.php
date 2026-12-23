<!DOCTYPE html>
<html lang="mr">
<head>
    <meta charset="utf-8">
    <title>Start Inspection</title>
    <style>
        body { font-family: 'Noto Sans Devanagari', Poppins, sans-serif; background: #F7F8F5; color: #18374D; margin: 0; padding: 24px; }
        .card { background: #fff; border: 1px solid #E4E8EC; border-radius: 16px; padding: 16px; margin-bottom: 12px; }
        .badge { display: inline-flex; padding: 6px 10px; border-radius: 999px; font-weight: 700; }
        button, .btn { background: #287D80; color: #fff; border: 0; border-radius: 10px; padding: 10px 14px; font-weight: 700; text-decoration: none; }
        label { display: block; margin: 8px 0; }
    </style>
</head>
<body>
    @php
        $centre = $payload['centre'];
        $batches = $payload['batches'] ?? [];
    @endphp
    <div class="card">
        <h1>Start Inspection</h1>
        <p>{{ $centre['name'] }}</p>
        <span class="badge" style="background: {{ $centre['stage_style']['background'] }}; color: {{ $centre['stage_style']['color'] }};">{{ $centre['stage_label'] }}</span>
        <p>Inspection Date: {{ $payload['inspection_date'] ?? now()->format('d F Y') }}</p>
        <p>Inspector: {{ $payload['inspector_name'] ?? '' }} · {{ $payload['inspector_role'] ?? '' }}</p>
        <p>DDU-GKY 2.0 Maharashtra Compliance</p>
        <p>Common Centre Inspection is completed once. A partial batch inspection does not replace the full centre compliance score.</p>
        @if (empty($batches))
            <p>No active batch has started. Common Centre Inspection can still be completed.</p>
        @endif
    </div>
    <form method="post" action="{{ route('admin.inspection.start.store', $centre['id']) }}" class="card">
        @csrf
        <label>Inspection Type
            <select name="inspection_type">
                <option value="pre_training" @selected(request('inspection_type') === 'pre_training')>Pre-Training Readiness</option>
                <option value="regular" @selected(request('inspection_type', 'regular') === 'regular')>Regular Centre Inspection</option>
            </select>
        </label>
        <label><input type="radio" name="scope" value="common_centre" @checked(empty($batches))> Common Centre Inspection</label>
        <label><input type="radio" name="scope" value="selected_batch"> Individual Batch Inspection</label>
        <label><input type="radio" name="scope" value="full_centre" @checked(!empty($batches))> Complete Centre Inspection</label>
        @foreach ($batches as $batch)
            <div class="card">
                <label>
                    <input type="checkbox" name="batch_ids[]" value="{{ $batch['id'] }}" checked>
                    <strong>{{ $batch['name'] }}</strong>
                </label>
                <p>{{ $batch['trade_name'] }}</p>
                <span class="badge" style="background: {{ $batch['stage_style']['background'] }}; color: {{ $batch['stage_style']['color'] }};">{{ $batch['stage_label'] }}</span>
            </div>
        @endforeach
        <button type="submit">Start Inspection</button>
    </form>
</body>
</html>
