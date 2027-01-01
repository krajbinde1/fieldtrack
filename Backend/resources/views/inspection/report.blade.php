<!DOCTYPE html>
<html lang="mr">
<head>
    <meta charset="utf-8">
    <style>
        @font-face { font-family: 'NotoSansDevanagari'; src: url('{{ $fontRegular }}'); font-weight: 400; }
        @font-face { font-family: 'NotoSansDevanagari'; src: url('{{ $fontBold }}'); font-weight: 700; }
        @page { margin: 28px 24px 48px; }
        body { font-family: 'NotoSansDevanagari', DejaVu Sans, sans-serif; color: #18374D; font-size: 12px; line-height: 1.55; }
        h1, h2, h3 { color: #18374D; margin: 0 0 8px; }
        .muted { color: #64748B; }
        .logo { height: 42px; }
        table { width: 100%; border-collapse: collapse; margin: 10px 0 16px; page-break-inside: auto; }
        thead { display: table-header-group; }
        tr { page-break-inside: avoid; }
        th, td { border: 1px solid #D7DEE6; padding: 6px 8px; vertical-align: top; }
        th { background: #F7F8F5; text-align: left; }
        .code { white-space: nowrap; width: 58px; }
        .status { width: 110px; }
        .footer { position: fixed; bottom: -28px; left: 0; right: 0; font-size: 10px; color: #64748B; }
        .pagenum:before { content: counter(page); }
        .keep { page-break-inside: avoid; }
    </style>
</head>
<body>
    <div class="footer">
        This compliance percentage is calculated by SkillNexus for monitoring purposes and is not an official government-issued grade.
        · Page <span class="pagenum"></span>
    </div>
    @if (!empty($logo) && file_exists($logo))
        <img class="logo" src="{{ $logo }}" alt="SkillNexus ERP">
    @endif
    <h1>DDU-GKY 2.0 MAHARASHTRA COMPLIANCE</h1>
    <h2>{{ ($inspection->inspection_type ?? 'regular') === 'pre_training' ? 'Pre-Training Readiness Report' : 'Regular Centre Inspection Report' }}</h2>
    <p><strong>PIA:</strong> {{ $inspection->basic_details['pia_legal_name'] ?? 'माहिती उपलब्ध नाही' }}</p>
    <p><strong>Project:</strong> {{ $inspection->center?->scheme?->name }} · {{ $inspection->center?->scheme?->code }}</p>
    <p><strong>Inspection Type:</strong> {{ ($inspection->inspection_type ?? 'regular') === 'pre_training' ? 'Pre-Training Readiness' : 'Regular Centre Inspection' }}</p>
    <p><strong>Centre:</strong> {{ $inspection->center?->name }}</p>
    <p><strong>Address:</strong> {{ $inspection->center?->address ?: ($inspection->basic_details['centre_address'] ?? 'माहिती उपलब्ध नाही') }}</p>
    <p><strong>Centre Stage:</strong> {{ $inspection->basic_details['centre_stage'] ?? '' }}</p>
    <p><strong>Inspection Scope:</strong> {{ $inspection->scope === 'selected_batch' ? 'Individual Batch Inspection' : ($inspection->scope === 'common_centre' ? 'Common Centre Inspection' : 'Complete Centre Inspection') }}</p>
    <p><strong>Date:</strong> {{ optional($inspection->submitted_at ?? $inspection->started_at)?->format('d F Y H:i') }}</p>
    <p><strong>Inspector:</strong> {{ $inspection->inspector?->name }} · {{ $inspection->inspector_designation }}</p>
    <p><strong>QA Verification:</strong> {{ $inspection->qaVerifier?->name ?? '—' }} · {{ optional($inspection->qa_verified_at)?->format('d F Y H:i') }}</p>
    <p><strong>Coordinator Review:</strong> {{ $inspection->coordinatorReviewer?->name ?? $inspection->finalizer?->name ?? '—' }} · {{ optional($inspection->finalized_at ?? $inspection->coordinator_reviewed_at)?->format('d F Y H:i') }}</p>
    <p><strong>Inspection Completion:</strong> {{ $inspection->submitted_at || $inspection->isFinalized() ? '100%' : 'In Progress' }}</p>
    <p><strong>DDU-GKY 2.0 Maharashtra Compliance:</strong> {{ $scores['overall']['display'] }}</p>
    @if (!empty($scores['overall']['mandatory_total']))
        <p><strong>Mandatory Checks:</strong> {{ $scores['overall']['mandatory_passed'] }} / {{ $scores['overall']['mandatory_total'] }} · Readiness Status: {{ $scores['overall']['readiness_status'] }}</p>
    @endif
    <p>Common Centre Inspection Score: {{ $scores['common']['display'] }} ({{ $scores['common']['compliant_count'] }}/{{ $scores['common']['applicable_count'] }})</p>
    <p>Applicable {{ $scores['overall']['applicable_count'] }} · Compliant {{ $scores['overall']['compliant_count'] }} · Non-Compliant {{ $scores['overall']['non_compliant_count'] }} · Not Applicable {{ $scores['overall']['not_applicable_count'] }} · Not Yet Due {{ $scores['overall']['not_yet_due_count'] }}</p>

    <h3>विभागनिहाय निकाल</h3>
    <table>
        <thead><tr><th>विभाग</th><th>गुण</th><th>लागू</th><th>नियमानुसार</th><th>नियमानुसार नाही</th></tr></thead>
        <tbody>
        @foreach (($scores['sections'] ?? []) as $sectionScore)
            <tr>
                <td>{{ $sectionScore['section'] }}</td>
                <td>{{ $sectionScore['score']['display'] ?? '' }}</td>
                <td>{{ $sectionScore['score']['applicable_count'] ?? 0 }}</td>
                <td>{{ $sectionScore['score']['compliant_count'] ?? 0 }}</td>
                <td>{{ $sectionScore['score']['non_compliant_count'] ?? 0 }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>

    <h3>1. सेंटरची सामान्य तपासणी</h3>
    <table>
        <thead><tr><th class="code">कोड</th><th>प्रश्न</th><th>Required</th><th>Actual</th><th>Shortfall</th><th class="status">स्थिती</th><th>संदर्भ</th></tr></thead>
        <tbody>
        @foreach ($inspection->answers->whereNull('inspection_batch_id') as $answer)
            <tr>
                <td class="code">{{ $answer->parameter?->code }}</td>
                <td>{{ $answer->parameter?->question_mr }}@if($answer->parameter?->question_en && $answer->parameter?->question_mr !== $answer->parameter?->question_en)<br><span class="muted">{{ $answer->parameter?->question_en }}</span>@endif</td>
                <td>{{ $answer->required_value ?? '—' }} {{ $answer->measurement_unit }}</td>
                <td>{{ $answer->actual_value ?? '—' }}</td>
                <td>{{ $answer->shortfall ?? '—' }}</td>
                <td class="status">{{ $answers[$answer->status]['label_en'] ?? $answer->status }}</td>
                <td>{{ $answer->parameter?->source_clause }}</td>
            </tr>
            @if (in_array($answer->status, ['non_compliant', 'no', 'partially_available'], true))
                <tr>
                    <td class="code"></td>
                    <td colspan="3">निरीक्षण: {{ $answer->observation_mr }} · सुधारणा: {{ $answer->corrective_action_mr }}</td>
                </tr>
            @endif
        @endforeach
        </tbody>
    </table>

    <h3>2. बॅचनुसार तपासणी</h3>
    @foreach ($inspection->answers->whereNotNull('inspection_batch_id')->groupBy('inspection_batch_id') as $batchAnswers)
        @php $batch = $batchAnswers->first()?->batch; @endphp
        @php
            $frozenBatch = collect($scores['batches'] ?? [])->firstWhere('batch_id', $batch?->id);
            $batchStage = $frozenBatch['batch_stage'] ?? $batch?->batch_stage;
        @endphp
        <p class="keep"><strong>{{ $batch?->name }}</strong> · {{ $batch?->trade_name }} · {{ \App\Support\Inspection\InspectionCatalog::batchStageLabel($batchStage) }}</p>
        <table>
            <thead><tr><th class="code">कोड</th><th>प्रश्न</th><th class="status">स्थिती</th></tr></thead>
            <tbody>
            @foreach ($batchAnswers as $answer)
                <tr>
                    <td class="code">{{ $answer->parameter?->code }}</td>
                    <td>{{ $answer->parameter?->question_mr }}</td>
                    <td class="status">{{ $answers[$answer->status]['label_mr'] ?? $answer->status }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    @endforeach

    <h3>3. बॅच गुणपत्रक</h3>
    @foreach ($scores['batches'] as $batchScore)
        <p><strong>{{ $batchScore['batch_name'] }}</strong> · {{ $batchScore['trade_name'] ?? '' }} · {{ \App\Support\Inspection\InspectionCatalog::batchStageLabel($batchScore['batch_stage'] ?? null) }} · {{ $batchScore['score']['display'] }}</p>
    @endforeach

    <h3>4. सुधारात्मक कार्यवाही</h3>
    @forelse ($inspection->correctiveActions as $action)
        <p>{{ $action->observation_mr }} · {{ $action->corrective_action_mr }} · {{ $action->status }}</p>
    @empty
        <p>कोणतीही खुली सुधारात्मक कार्यवाही नाही.</p>
    @endforelse

    <h3>5. दस्तऐवज पडताळणी</h3>
    @foreach ($inspection->documentVerifications as $document)
        <p>{{ $document->type?->code }} · {{ $document->type?->name_mr }} · {{ $document->batch?->name }} · {{ $answers[$document->status]['label_mr'] ?? $document->status }} · {{ $document->verifier?->name }} · {{ optional($document->verified_at)?->format('d F Y') }} · {{ $document->remarks_mr }} @if(in_array($document->type?->code, ['DOC05','DOC06'], true)) · गोपनीय विद्यार्थी दस्तऐवज @endif</p>
    @endforeach

    <h3>6. पुरावे</h3>
    @forelse ($inspection->evidence as $item)
        <div class="keep">
            <p>{{ $item->question_code ?: $item->original_name }} · {{ $item->kind }} · {{ optional($item->captured_at)?->format('d M Y H:i') }} · GPS: {{ $item->latitude ?? '—' }}, {{ $item->longitude ?? '—' }}</p>
            @php
                $photoSrc = null;
                if ($item->kind === 'photo' && \Illuminate\Support\Facades\Storage::disk($item->disk)->exists($item->path)) {
                    $photoSrc = 'data:'.($item->mime_type ?: 'image/jpeg').';base64,'.base64_encode(\Illuminate\Support\Facades\Storage::disk($item->disk)->get($item->path));
                }
            @endphp
            @if ($photoSrc)
                <p><img src="{{ $photoSrc }}" alt="Photo evidence" style="max-width:240px; max-height:180px;"></p>
            @endif
        </div>
    @empty
        <p>कोणतेही अतिरिक्त पुरावे जोडलेले नाहीत.</p>
    @endforelse

    <h3>7. निरीक्षकाची माहिती आणि स्वाक्षरी</h3>
    <p>{{ $inspection->inspector?->name }} · {{ $inspection->inspector_designation }}</p>
    <p>स्वाक्षरी: ______________________</p>
    <p class="muted">This compliance percentage is calculated by the application and is not a government-issued grade.</p>
</body>
</html>
