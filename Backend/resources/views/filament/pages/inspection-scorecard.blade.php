<!DOCTYPE html>
<html lang="mr">
<head>
    <meta charset="utf-8">
    <title>DDU-GKY 2.0 Maharashtra Compliance</title>
    <style>
        body { font-family: 'Noto Sans Devanagari', Poppins, sans-serif; background: #F7F8F5; color: #18374D; margin: 0; padding: 24px; }
        .card { background: #fff; border: 1px solid #E4E8EC; border-radius: 16px; padding: 16px; margin-bottom: 12px; }
        a, button { color: #287D80; font-weight: 700; }
        .badge { display: inline-flex; padding: 6px 10px; border-radius: 999px; font-weight: 700; }
    </style>
</head>
<body>
    @php
        $inspection = $payload['inspection'];
        $scores = $payload['scores'];
        $details = $payload['basic_details'] ?? [];
        $permissions = $payload['permissions'] ?? [];
    @endphp
    <div class="card">
        <h1>DDU-GKY 2.0 Maharashtra Compliance</h1>
        <p>{{ $inspection['centre_name'] }}</p>
        <p>{{ $details['centre_stage'] ?? $inspection['centre_stage_label'] }}</p>
        <p>Inspection Date: {{ $inspection['inspection_date'] }}</p>
        <p>{{ $inspection['inspector_name'] }} · {{ $inspection['inspector_designation'] }}</p>
        <p>Scope: {{ $inspection['scope_label'] }}</p>
        <p><strong>Inspection Completion:</strong> {{ $inspection['completion_percentage'] ?? '—' }}%</p>
        <p>{{ $inspection['completed_master_questions'] ?? 0 }} of {{ $inspection['total_master_questions'] ?? $inspection['master_entry_count'] ?? 0 }} answered</p>
        @php $submitted = !empty($inspection['submitted_at']) || !empty($inspection['final_compliance_score']) || in_array($inspection['status'] ?? '', ['submitted', 'finalized', 'pending_qa_verification', 'pending_coordinator_review'], true); @endphp
        @if ($submitted)
            <p><strong>Inspection Completion:</strong> 100%</p>
            <p><strong>Final SOP Compliance Score:</strong> {{ $scores['overall']['display'] }}</p>
            <p>Common Centre Inspection Score: {{ $scores['common']['display'] }}</p>
            <p>Applicable {{ $scores['overall']['applicable_count'] }} · Compliant {{ $scores['overall']['compliant_count'] }} · Non-Compliant {{ $scores['overall']['non_compliant_count'] }} · Not Applicable {{ $scores['overall']['not_applicable_count'] }} · Not Yet Due {{ $scores['overall']['not_yet_due_count'] }}</p>
            <p>
                <a href="{{ route('admin.inspection.pdf', $inspection['id']) }}" target="_blank">View PDF</a>
                ·
                <a href="{{ route('admin.inspection.pdf', $inspection['id']) }}">Download PDF</a>
            </p>
        @else
            <p><strong>Inspection in Progress</strong></p>
            <p><a href="{{ url('/admin/centre-inspection/conduct/'.$inspection['id']) }}">Resume Inspection</a></p>
        @endif
        <p>This compliance percentage is calculated by the application and is not a government-issued grade.</p>
        @if (!empty($permissions['can_qa_verify']))
            <form method="post" action="{{ route('admin.inspection.qa-verify', $inspection['id']) }}">
                @csrf
                <button type="submit">Complete QA Verification</button>
            </form>
        @endif
        @if (!empty($permissions['can_finalize']))
            <form method="post" action="{{ route('admin.inspection.finalize', $inspection['id']) }}">
                @csrf
                <button type="submit">Finalize Internal Inspection</button>
            </form>
            <form method="post" action="{{ route('admin.inspection.return', $inspection['id']) }}">
                @csrf
                <input type="text" name="reason" placeholder="Return reason" required>
                <button type="submit">Return for Correction</button>
            </form>
        @endif
        @if (!empty($permissions['can_review']) && ($inspection['status'] ?? '') === 'pending_coordinator_review')
            <p><a href="{{ url('/admin/centre-inspection/conduct/'.$inspection['id']) }}">Review and correct answers</a></p>
        @endif
    </div>
    @if (!empty($submitted))
    <div class="card">
        <h2>Section-wise Scores</h2>
        @foreach (($scores['sections'] ?? []) as $section)
            <p>{{ $section['section'] }} · {{ $section['score']['display'] ?? '' }}</p>
        @endforeach
    </div>
    @else
    <div class="card">
        <h2>Draft Report</h2>
        @foreach (($payload['answers'] ?? []) as $index => $answer)
            @php
                $repeats = $answer['repeats'] ?? [];
                $units = count($repeats) > 1 ? $repeats : [$answer];
            @endphp
            <div class="card">
                <strong>Question {{ $index + 1 }} · {{ $answer['checklist_id'] ?? $answer['code'] }}</strong>
                <p>{{ $answer['question_en'] }}</p>
                @if (!empty($answer['question_mr'])) <p>{{ $answer['question_mr'] }}</p> @endif
                @foreach ($units as $unit)
                    @if (count($units) > 1) <p><strong>{{ $unit['repeat_label'] ?? 'Response' }}</strong></p> @endif
                    <p>Answer: {{ $unit['status_label'] ?? $unit['status'] ?? '—' }}</p>
                    @if (!empty($unit['actual_value'])) <p>Actual Value: {{ $unit['actual_value'] }} {{ $unit['measurement_unit'] ?? '' }}</p> @endif
                    @if (!empty($unit['values']['details'])) <p>Recorded details: {{ $unit['values']['details'] }}</p> @endif
                    @if (!empty($unit['remarks_mr'])) <p>Remarks: {{ $unit['remarks_mr'] }}</p> @endif
                    @if (!empty($unit['evidence']))
                        <p><strong>Photo Evidence</strong></p>
                    @endif
                    @foreach (($unit['evidence'] ?? []) as $item)
                        <p>
                            <img src="{{ route('admin.inspection.evidence.download', [$inspection['id'], $item['id']]) }}" alt="Photo evidence" style="max-width:180px; max-height:140px; display:block; margin:6px 0;">
                            Photo · {{ $item['captured_at'] ?? '—' }} · GPS: {{ $item['latitude'] ?? '—' }}, {{ $item['longitude'] ?? '—' }} · <a href="{{ route('admin.inspection.evidence.download', [$inspection['id'], $item['id']]) }}" target="_blank">View</a>
                        </p>
                    @endforeach
                @endforeach
            </div>
        @endforeach
    </div>
    @endif
    @if (!empty($submitted))
    <div class="card">
        <h2>Photo Evidence</h2>
        @php $savedPhotos = collect($payload['answers'] ?? [])->flatMap(function ($answer) {
            $repeats = $answer['repeats'] ?? [];
            $units = count($repeats) > 1 ? $repeats : [$answer];
            return collect($units)->flatMap(fn ($unit) => collect($unit['evidence'] ?? [])->map(fn ($item) => $item + ['question_code' => $unit['checklist_id'] ?? $unit['code'] ?? $answer['checklist_id'] ?? $answer['code'] ?? '']));
        }); @endphp
        @forelse ($savedPhotos as $item)
            <p>
                <img src="{{ route('admin.inspection.evidence.download', [$inspection['id'], $item['id']]) }}" alt="Photo evidence" style="max-width:180px; max-height:140px; display:block; margin:6px 0;">
                {{ $item['question_code'] ?? '' }} · Photo · {{ $item['captured_at'] ?? '—' }} · GPS: {{ $item['latitude'] ?? '—' }}, {{ $item['longitude'] ?? '—' }} · <a href="{{ route('admin.inspection.evidence.download', [$inspection['id'], $item['id']]) }}" target="_blank">View</a>
            </p>
        @empty
            <p>No photo evidence saved.</p>
        @endforelse
    </div>
    @foreach ($scores['batches'] as $batch)
        <div class="card">
            <strong>{{ $batch['batch_name'] }}</strong>
            <p>{{ $batch['trade_name'] }} · {{ \App\Support\Inspection\InspectionCatalog::batchStageLabel($batch['batch_stage'] ?? null) }}</p>
            <p>Batch Compliance Score: {{ $batch['score']['display'] }}</p>
            <p>Applicable {{ $batch['score']['applicable_count'] }} · Compliant {{ $batch['score']['compliant_count'] }} · Non-Compliant {{ $batch['score']['non_compliant_count'] }}</p>
        </div>
    @endforeach
    @endif
    <div class="card">
        <h2>Corrective Actions</h2>
        @forelse ($payload['corrective_actions'] as $action)
            <p>{{ $action['observation_mr'] }} · {{ $action['corrective_action_mr'] }} · {{ $action['status'] }} · {{ $action['assignee_name'] ?? '' }} · {{ $action['due_date'] ?? '' }}</p>
            @if (!empty($permissions['can_submit_rectification']) && ($action['status'] ?? '') !== 'resolved')
                <form method="post" action="{{ route('admin.inspection.rectify', $action['id']) }}">
                    @csrf
                    <textarea name="remarks_mr" placeholder="Rectification remarks"></textarea>
                    <button type="submit">Submit Rectification Evidence</button>
                </form>
            @endif
            @if (!empty($permissions['can_review_corrective_action']) && ($action['status'] ?? '') !== 'resolved')
                <form method="post" action="{{ route('admin.inspection.review', $action['id']) }}">
                    @csrf
                    <input type="hidden" name="result" value="resolved">
                    <button type="submit">Resolve</button>
                </form>
                <form method="post" action="{{ route('admin.inspection.review', $action['id']) }}">
                    @csrf
                    <input type="hidden" name="result" value="reopened">
                    <button type="submit">Reopen</button>
                </form>
            @endif
        @empty
            <p>No corrective actions.</p>
        @endforelse
    </div>
    <div class="card">
        <h2>Document Verification</h2>
        @foreach ($payload['documents'] as $document)
            <p>{{ $document['code'] }} · {{ $document['name_mr'] }} · {{ $document['batch_name'] ?? 'Centre' }} · {{ $document['status'] }} · {{ $document['verified_by_name'] ?? '—' }} · {{ $document['verified_at'] ?? '—' }} · {{ $document['remarks_mr'] }}</p>
        @endforeach
    </div>
</body>
</html>
