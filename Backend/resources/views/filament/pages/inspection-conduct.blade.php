<!DOCTYPE html>
<html lang="mr">
<head>
    <meta charset="utf-8">
    <title>Centre Inspection</title>
    <style>
        body { font-family: 'Noto Sans Devanagari', Poppins, sans-serif; background: #F7F8F5; color: #18374D; margin: 0; padding: 24px; }
        .card { background: #fff; border: 1px solid #E4E8EC; border-radius: 16px; padding: 16px; margin-bottom: 12px; }
        .q { font-size: 18px; line-height: 1.55; }
        .muted { color: #64748B; }
        button, .btn { background: #287D80; color: #fff; border: 0; border-radius: 10px; padding: 8px 12px; font-weight: 700; }
        select, input, textarea { width: 100%; margin: 6px 0 10px; padding: 8px; border: 1px solid #D7DEE6; border-radius: 8px; }
        .error { color: #A63E3E; }
    </style>
</head>
<body>
    @php
        $inspection = $payload['inspection'];
        $answers = $payload['answers'] ?? [];
        $staff = $payload['staff'] ?? [];
        $documents = $payload['documents'] ?? [];
        $reusable = $payload['reusable_documents'] ?? [];
        $meta = $payload['answers_meta'] ?? [];
    @endphp
    <div class="card">
        <h1>Centre Inspection</h1>
        <p>{{ $inspection['centre_name'] }} · {{ $inspection['status_label'] }}</p>
        <p>DDU-GKY 2.0 Maharashtra Compliance</p>
        <p class="muted">Saved Draft · Resume Inspection</p>
        @if (!empty($error)) <p class="error">{{ $error }}</p> @endif
    </div>

    <div class="card"><h2>Common Centre Inspection</h2></div>
    @foreach ($answers as $answer)
        @if (empty($answer['batch_name']))
            <div class="card">
                <strong>{{ $answer['code'] }}</strong>
                <p class="q">{{ $answer['question_mr'] }}</p>
                <p class="muted">{{ $answer['source_clause'] }}</p>
                <form method="post" action="{{ route('admin.inspection.answer', $inspection['id']) }}">
                    @csrf
                    <input type="hidden" name="answer_id" value="{{ $answer['id'] }}">
                    <select name="status">
                        @foreach ($meta as $key => $status)
                            <option value="{{ $key }}" @selected($answer['status'] === $key)>{{ $status['label_en'] }} – {{ $status['label_mr'] }}</option>
                        @endforeach
                    </select>
                    <textarea name="remarks_mr" placeholder="Remarks">{{ $answer['remarks_mr'] }}</textarea>
                    <textarea name="observation_mr" placeholder="Observation (Marathi)">{{ $answer['observation_mr'] }}</textarea>
                    <textarea name="corrective_action_mr" placeholder="Corrective Action (Marathi)">{{ $answer['corrective_action_mr'] }}</textarea>
                    <select name="responsible_user_id">
                        <option value="">Responsible person</option>
                        @foreach ($staff as $person)
                            <option value="{{ $person['id'] }}" @selected((int) ($answer['responsible_user_id'] ?? 0) === (int) $person['id'])>{{ $person['name'] }} · {{ $person['role'] }}</option>
                        @endforeach
                    </select>
                    <input type="date" name="corrective_due_date" value="{{ $answer['corrective_due_date'] }}">
                    <button type="submit">Save Answer</button>
                </form>
            </div>
        @endif
    @endforeach

    @foreach (collect($answers)->whereNotNull('batch_name')->groupBy('batch_name') as $batchName => $batchAnswers)
        @php $first = $batchAnswers->first(); @endphp
        <div class="card">
            <h2>{{ $batchName }}</h2>
            <p>{{ $first['trade_name'] ?? '' }} · {{ $first['batch_stage_label'] ?? '' }}</p>
        </div>
        @foreach ($batchAnswers as $answer)
            <div class="card">
                <strong>{{ $answer['code'] }}</strong>
                <p class="q">{{ $answer['question_mr'] }}</p>
                <form method="post" action="{{ route('admin.inspection.answer', $inspection['id']) }}">
                    @csrf
                    <input type="hidden" name="answer_id" value="{{ $answer['id'] }}">
                    <select name="status">
                        @foreach ($meta as $key => $status)
                            <option value="{{ $key }}" @selected($answer['status'] === $key)>{{ $status['label_en'] }} – {{ $status['label_mr'] }}</option>
                        @endforeach
                    </select>
                    <textarea name="remarks_mr" placeholder="Remarks">{{ $answer['remarks_mr'] }}</textarea>
                    <textarea name="observation_mr" placeholder="Observation (Marathi)">{{ $answer['observation_mr'] }}</textarea>
                    <textarea name="corrective_action_mr" placeholder="Corrective Action (Marathi)">{{ $answer['corrective_action_mr'] }}</textarea>
                    <select name="responsible_user_id">
                        <option value="">Responsible person</option>
                        @foreach ($staff as $person)
                            <option value="{{ $person['id'] }}" @selected((int) ($answer['responsible_user_id'] ?? 0) === (int) $person['id'])>{{ $person['name'] }} · {{ $person['role'] }}</option>
                        @endforeach
                    </select>
                    <input type="date" name="corrective_due_date" value="{{ $answer['corrective_due_date'] }}">
                    <button type="submit">Save Answer</button>
                </form>
            </div>
        @endforeach
    @endforeach

    <div class="card">
        <h2>Document Verification</h2>
        @foreach ($documents as $document)
            <div class="card">
                <strong>{{ $document['code'] }} · {{ $document['name_mr'] }}</strong>
                <p>{{ $document['status'] }} · {{ $document['verified_by_name'] ?? '—' }} · {{ $document['verified_at'] ?? '—' }}</p>
                <form method="post" action="{{ route('admin.inspection.document', $inspection['id']) }}">
                    @csrf
                    <input type="hidden" name="verification_id" value="{{ $document['id'] }}">
                    <select name="status">
                        @foreach ($meta as $key => $status)
                            <option value="{{ $key }}" @selected($document['status'] === $key)>{{ $status['label_en'] }} – {{ $status['label_mr'] }}</option>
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

    <form method="post" action="{{ route('admin.inspection.submit', $inspection['id']) }}" class="card">
        @csrf
        <h2>Review Answers</h2>
        <p>Not Verified blocks final submission.</p>
        <button type="submit">Final Submit</button>
    </form>
</body>
</html>
