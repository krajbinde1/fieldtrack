<!DOCTYPE html>
<html lang="mr">
<head>
    <meta charset="utf-8">
    <title>{{ $payload['inspection']['inspection_type_label'] ?? 'Centre Inspection' }}</title>
    <style>
        body { font-family: 'Noto Sans Devanagari', Poppins, sans-serif; background: #F7F8F5; color: #18374D; margin: 0; padding: 24px; }
        .card { background: #fff; border: 1px solid #E4E8EC; border-radius: 16px; padding: 16px; margin-bottom: 12px; }
        .q { font-size: 18px; line-height: 1.55; }
        .muted { color: #64748B; }
        button, .btn { background: #287D80; color: #fff; border: 0; border-radius: 10px; padding: 8px 12px; font-weight: 700; }
        select, input, textarea { width: 100%; margin: 6px 0 10px; padding: 8px; border: 1px solid #D7DEE6; border-radius: 8px; }
        .error { color: #A63E3E; }
        .answers { display: flex; flex-wrap: wrap; gap: 8px; margin: 8px 0; }
        .answers label { display: inline-flex; align-items: center; gap: 6px; background: #E8EEF2; border-radius: 10px; padding: 8px 10px; }
    </style>
</head>
<body>
    @php
        $inspection = $payload['inspection'];
        $answers = $payload['answers'] ?? [];
        $staff = $payload['staff'] ?? [];
        $documents = $payload['documents'] ?? [];
        $reusable = $payload['reusable_documents'] ?? [];
        $permissions = $payload['permissions'] ?? [];
        $reviewing = ($inspection['status'] ?? '') === 'pending_coordinator_review';
        $answerChoices = [
            'yes' => 'YES',
            'partially_available' => 'PARTIALLY AVAILABLE',
            'no' => 'NO',
            'not_applicable' => 'NOT APPLICABLE',
            'not_yet_due' => 'NOT YET DUE',
            'not_verified' => 'NOT VERIFIED',
        ];
        $documentChoices = [
            'compliant' => 'YES',
            'non_compliant' => 'NO',
            'not_applicable' => 'NOT APPLICABLE',
            'not_yet_due' => 'NOT YET DUE',
            'not_verified' => 'NOT VERIFIED',
        ];
    @endphp
    <div class="card">
        <h1>{{ $inspection['inspection_type_label'] ?? 'Centre Inspection' }}</h1>
        <p>{{ $inspection['centre_name'] }} · {{ $inspection['status_label'] }}</p>
        <p>DDU-GKY 2.0 Maharashtra Compliance</p>
        <p class="muted">Saved Draft · Resume Inspection</p>
        @if (!empty($error)) <p class="error">{{ $error }}</p> @endif
    </div>

    <div class="card"><h2>Common Centre Inspection</h2></div>
    @foreach ($answers as $answer)
        @if (empty($answer['batch_name']))
            @include('filament.pages.partials.inspection-answer-card', ['answer' => $answer, 'inspection' => $inspection, 'staff' => $staff, 'answerChoices' => $answerChoices, 'reviewing' => $reviewing])
        @endif
    @endforeach

    @foreach (collect($answers)->whereNotNull('batch_name')->groupBy('batch_name') as $batchName => $batchAnswers)
        @php $first = $batchAnswers->first(); @endphp
        <div class="card">
            <h2>{{ $batchName }}</h2>
            <p>{{ $first['trade_name'] ?? '' }} · {{ $first['batch_stage_label'] ?? '' }}</p>
        </div>
        @foreach ($batchAnswers as $answer)
            @include('filament.pages.partials.inspection-answer-card', ['answer' => $answer, 'inspection' => $inspection, 'staff' => $staff, 'answerChoices' => $answerChoices, 'reviewing' => $reviewing])
        @endforeach
    @endforeach

    <div class="card">
        <h2>Document Verification</h2>
        @foreach ($documents as $document)
            <div class="card">
                <strong>{{ $document['code'] }} · {{ $document['name_mr'] }}</strong>
                <p>{{ $document['applicability_scope'] === 'batch' ? ($document['batch_name'] ?? 'Batch') : 'Centre' }} · {{ $document['batch_stage_label'] ?? '' }}</p>
                <p>{{ $document['status'] }} · {{ $document['verified_by_name'] ?? '—' }} · {{ $document['verified_at'] ?? '—' }}</p>
                @if (!empty($document['applicability_reason']))
                    <p>Applicability: {{ $document['applicability_reason'] }}</p>
                @endif
                @if (!empty($document['confidential']))
                    <p>Confidential student document. Restricted access.</p>
                @endif
                <form method="post" action="{{ route('admin.inspection.document', $inspection['id']) }}">
                    @csrf
                    <input type="hidden" name="verification_id" value="{{ $document['id'] }}">
                    <select name="status">
                        @foreach ($documentChoices as $key => $label)
                            <option value="{{ $key }}" @selected(in_array($document['status'], [$key, $key === 'compliant' ? 'yes' : ($key === 'non_compliant' ? 'no' : $key)], true))>{{ $label }}</option>
                        @endforeach
                    </select>
                    <input type="text" name="reference_number" value="{{ $document['reference_number'] }}" placeholder="Reference number">
                    <textarea name="remarks_mr" placeholder="Remarks">{{ $document['remarks_mr'] }}</textarea>
                    @if (empty($document['confidential']))
                        <select name="reuse_verification_id">
                            <option value="">Reuse existing document</option>
                            @foreach ($reusable as $existing)
                                @if (($existing['code'] ?? '') === ($document['code'] ?? ''))
                                    <option value="{{ $existing['verification_id'] }}">{{ $existing['reference_number'] }} · {{ $existing['name_mr'] }}</option>
                                @endif
                            @endforeach
                        </select>
                    @endif
                    <button type="submit">Save Verification</button>
                </form>
                <form method="post" action="{{ route('admin.inspection.document.upload', [$inspection['id'], $document['id']]) }}" enctype="multipart/form-data">
                    @csrf
                    <input type="file" name="file" required>
                    <button type="submit">Upload Document</button>
                </form>
                @if (!empty($document['has_document']))
                    <p><a href="{{ route('admin.inspection.document.download', [$inspection['id'], $document['id']]) }}">Download supporting evidence</a></p>
                @endif
            </div>
        @endforeach
    </div>

    @if (!empty($permissions['can_inspect']))
        <form method="post" action="{{ route('admin.inspection.submit', $inspection['id']) }}" class="card">
            @csrf
            <h2>Review Answers</h2>
            <p>Not Verified blocks final submission.</p>
            <button type="submit">Final Submit</button>
        </form>
    @endif

    @if (!empty($permissions['can_qa_verify']))
        <form method="post" action="{{ route('admin.inspection.qa-verify', $inspection['id']) }}" class="card">
            @csrf
            <h2>QA Verification</h2>
            <p>Center Manager self-inspection cannot substitute for Q Team certification.</p>
            <button type="submit">Complete QA Verification</button>
        </form>
    @endif

    @if (!empty($permissions['can_finalize']))
        <form method="post" action="{{ route('admin.inspection.finalize', $inspection['id']) }}" class="card">
            @csrf
            <h2>Coordinator Review</h2>
            <p>Coordinator finalization is internal ERP approval, not government approval.</p>
            <button type="submit">Finalize Internal Inspection</button>
        </form>
        <form method="post" action="{{ route('admin.inspection.return', $inspection['id']) }}" class="card">
            @csrf
            <textarea name="reason" placeholder="Return reason" required></textarea>
            <button type="submit">Return for Correction</button>
        </form>
    @endif
</body>
</html>
