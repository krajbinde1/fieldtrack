<!DOCTYPE html>
<html lang="mr">
<head>
    <meta charset="utf-8">
    <style>
        @font-face { font-family: 'NotoSansDevanagari'; src: url('{{ $fontRegular }}'); font-weight: 400; }
        @font-face { font-family: 'NotoSansDevanagari'; src: url('{{ $fontBold }}'); font-weight: 700; }
        body { font-family: 'NotoSansDevanagari', DejaVu Sans, sans-serif; color: #18374D; font-size: 12px; line-height: 1.55; }
        h1, h2, h3 { color: #18374D; margin: 0 0 8px; }
        .muted { color: #64748B; }
        .badge { display: inline-block; padding: 4px 10px; border-radius: 999px; font-weight: 700; }
        table { width: 100%; border-collapse: collapse; margin: 10px 0 16px; }
        th, td { border: 1px solid #D7DEE6; padding: 6px 8px; vertical-align: top; }
        th { background: #F7F8F5; text-align: left; }
        .decl { margin-top: 18px; padding: 10px; background: #F7F8F5; }
        .page-break { page-break-before: always; }
    </style>
</head>
<body>
    <h1>DDU-GKY 2.0 MAHARASHTRA</h1>
    <h2>प्रशिक्षण केंद्र अनुपालन निरीक्षण अहवाल</h2>
    <p class="muted">Internal Compliance Score. This is not an official government-issued grade.</p>
    <p><strong>PIA:</strong> {{ $inspection->basic_details['pia_legal_name'] ?? 'माहिती उपलब्ध नाही' }}</p>
    <p><strong>Project:</strong> {{ $inspection->center?->scheme?->name }} · <strong>Sanction:</strong> {{ $inspection->basic_details['sanction_number'] ?? '—' }}</p>
    <p><strong>Centre:</strong> {{ $inspection->center?->name }} · {{ $inspection->center?->address }}</p>
    <p><strong>Centre Stage:</strong> {{ $inspection->basic_details['centre_stage'] ?? '' }}</p>
    <p><strong>Reference:</strong> {{ $inspection->reference_number }} · <strong>Date:</strong> {{ optional($inspection->submitted_at ?? $inspection->started_at)?->format('d M Y H:i') }}</p>
    <p><strong>Inspector:</strong> {{ $inspection->inspector?->name }} · {{ $inspection->inspector_designation }}</p>
    <p><strong>Checklist Version:</strong> {{ $inspection->version?->version }} · <strong>Scope:</strong> {{ $inspection->scope }}</p>

    <h3>1. सेंटरची सामान्य तपासणी</h3>
    <table>
        <thead><tr><th>कोड</th><th>प्रश्न</th><th>स्थिती</th><th>संदर्भ</th></tr></thead>
        <tbody>
        @foreach ($inspection->answers->whereNull('inspection_batch_id') as $answer)
            <tr>
                <td>{{ $answer->parameter?->code }}</td>
                <td>{{ $answer->parameter?->question_mr }}</td>
                <td>{{ $answers[$answer->status]['label_mr'] ?? $answer->status }}</td>
                <td>{{ $answer->parameter?->source_clause }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>

    <h3>2. बॅचनुसार तपासणी</h3>
    @foreach ($inspection->answers->whereNotNull('inspection_batch_id')->groupBy('inspection_batch_id') as $batchAnswers)
        @php $batch = $batchAnswers->first()?->batch; @endphp
        <p><strong>{{ $batch?->name }}</strong> · {{ $batch?->trade_name }} · {{ \App\Support\Inspection\InspectionCatalog::batchStageLabel($batch?->batch_stage) }}</p>
        <table>
            <thead><tr><th>कोड</th><th>प्रश्न</th><th>स्थिती</th></tr></thead>
            <tbody>
            @foreach ($batchAnswers as $answer)
                <tr>
                    <td>{{ $answer->parameter?->code }}</td>
                    <td>{{ $answer->parameter?->question_mr }}</td>
                    <td>{{ $answers[$answer->status]['label_mr'] ?? $answer->status }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    @endforeach

    <h3>3. टप्प्यानुसार अनुपालन गुणपत्रक</h3>
    @foreach ($scores['batches'] as $batchScore)
        <p><strong>{{ $batchScore['batch_name'] }}</strong> · Individual Batch Score: {{ $batchScore['score']['display'] }} ({{ $batchScore['score']['compliant_count'] }}/{{ $batchScore['score']['applicable_count'] }})</p>
        @foreach ($batchScore['stage_scores'] as $rule => $stageScore)
            <p>{{ $rule }}: {{ $stageScore['display'] }} ({{ $stageScore['compliant_count'] }}/{{ $stageScore['applicable_count'] }})</p>
        @endforeach
    @endforeach

    <h3>4. एकत्रित सेंटर अनुपालन गुणपत्रक</h3>
    <p>Common Centre Inspection Score: {{ $scores['common']['display'] }} ({{ $scores['common']['compliant_count'] }}/{{ $scores['common']['applicable_count'] }})</p>
    <p>Internal Compliance Score: {{ $scores['overall']['display'] }} ({{ $scores['overall']['compliant_count'] }}/{{ $scores['overall']['applicable_count'] }})</p>
    <p class="muted">{{ $scores['overall']['calculation']['formula'] }}</p>

    <h3>5. निरीक्षणामध्ये आढळलेल्या त्रुटी</h3>
    @foreach ($inspection->answers->where('status', 'non_compliant') as $answer)
        <p><strong>{{ $answer->parameter?->code }}</strong> — {{ $answer->observation_mr }}</p>
    @endforeach

    <h3>6. सुधारात्मक कार्यवाही</h3>
    @foreach ($inspection->correctiveActions as $action)
        <p>{{ $action->corrective_action_mr }} · {{ $action->status }}</p>
    @endforeach

    <h3>7. आवश्यक पुरावे</h3>
    <p>Supporting evidence is stored against the inspection record. Confidential candidate documents are not included in this general report.</p>

    <h3>8. निरीक्षकाची माहिती आणि स्वाक्षरी</h3>
    <p>{{ $inspection->inspector?->name }} · {{ $inspection->inspector_designation }}</p>
    <p>स्वाक्षरी: ______________________</p>
    <div class="decl">Internal Compliance Score. This is not an official government-issued grade.</div>
</body>
</html>
