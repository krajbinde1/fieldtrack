<!DOCTYPE html>
<html lang="mr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $payload['inspection']['inspection_type_label'] ?? 'Centre Inspection' }}</title>
    <style>
        body { font-family: 'Noto Sans Devanagari', Poppins, sans-serif; background: #F7F8F5; color: #18374D; margin: 0; padding: 20px 20px 96px; }
        .card, .q-card, .section-card { background: #fff; border: 1px solid #D5DEE7; border-radius: 14px; padding: 14px; margin-bottom: 10px; }
        .q-card { border: 1.5px solid #18374D; }
        .q { font-size: 16px; line-height: 1.5; font-weight: 600; margin: 6px 0; }
        .q-mr { font-size: 16px; line-height: 1.5; margin: 4px 0 8px; }
        .q-meta { font-weight: 700; color: #18374D; }
        .q-ref, .muted { color: #64748B; }
        .sop { background: #EEF3F7; border: 1px solid #D5DEE7; border-radius: 10px; padding: 10px; margin: 8px 0; }
        button, .btn { background: #287D80; color: #fff; border: 0; border-radius: 10px; padding: 8px 12px; font-weight: 700; text-decoration: none; display: inline-flex; align-items: center; }
        .btn-secondary { background: #E8EEF2; color: #18374D; }
        select, input, textarea { width: 100%; margin: 6px 0 10px; padding: 8px; border: 1px solid #D7DEE6; border-radius: 8px; box-sizing: border-box; }
        .error { color: #A63E3E; }
        .answers { display: flex; flex-wrap: wrap; gap: 8px; margin: 8px 0; }
        .answers label { display: inline-flex; align-items: center; gap: 6px; background: #E8EEF2; border-radius: 10px; padding: 8px 10px; }
        .answers .yes { color: #246B47; }
        .answers .no { color: #A63E3E; }
        .answers .partial { color: #956820; }
        .measure { display: flex; gap: 8px; flex-wrap: wrap; }
        .measure label { flex: 1; min-width: 160px; }
        .progress { height: 8px; background: #E4EAF3; border-radius: 999px; overflow: hidden; margin: 8px 0; }
        .progress > span { display: block; height: 100%; background: #287D80; }
        .status { display: inline-flex; padding: 4px 8px; border-radius: 999px; font-weight: 700; font-size: 12px; }
        .status-not { background: #E8EEF2; color: #52657C; }
        .status-progress { background: #FAEFD9; color: #956820; }
        .status-done { background: #E5F3E9; color: #246B47; }
        .section-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 10px; }
        .section-card { text-decoration: none; color: inherit; display: block; }
        .bottom-bar { position: fixed; left: 0; right: 0; bottom: 0; background: #fff; border-top: 1px solid #D5DEE7; padding: 10px 16px; display: flex; gap: 8px; justify-content: space-between; z-index: 20; }
        .bottom-bar button, .bottom-bar a { flex: 1; justify-content: center; }
        .unit { border-top: 1px solid #E4E8EC; margin-top: 10px; padding-top: 10px; }
        .photos { border: 1px solid #D5DEE7; border-radius: 10px; padding: 10px; margin-top: 8px; }
        #inspection-photo-input { position: absolute; width: 1px; height: 1px; opacity: 0; overflow: hidden; }
        a.section-card:hover { border-color: #287D80; }
    </style>
</head>
<body>
    @php
        $inspection = $payload['inspection'];
        $answers = $payload['answers'] ?? [];
        $sectionProgress = $payload['section_progress'] ?? [];
        $staff = $payload['staff'] ?? [];
        $documents = $payload['documents'] ?? [];
        $reusable = $payload['reusable_documents'] ?? [];
        $permissions = $payload['permissions'] ?? [];
        $reviewing = ($inspection['status'] ?? '') === 'pending_coordinator_review';
        $answered = (int) ($inspection['completed_master_questions'] ?? 0);
        $total = (int) ($inspection['total_master_questions'] ?? count($answers));
        $remaining = (int) ($inspection['remaining_master_questions'] ?? max(0, $total - $answered));
        $completion = $inspection['completion_percentage'] ?? 0;
        $openSection = is_numeric($sectionIndex ?? null) ? (int) $sectionIndex : null;
        $grouped = [];
        foreach ($answers as $index => $answer) {
            $name = $answer['section_en'] ?: ($answer['section'] ?? 'Section');
            $grouped[$name][] = $answer + ['_number' => $index + 1];
        }
        $sectionNames = array_keys($grouped);
        $currentSectionName = ($openSection !== null && isset($sectionNames[$openSection])) ? $sectionNames[$openSection] : null;
        $currentAnswers = $currentSectionName ? $grouped[$currentSectionName] : [];
        $inProgress = empty($inspection['submitted_at']);
        $domainLab = $payload['erp_assist']['domain_lab_equipment']['equipment'] ?? ($payload['erp_assist']['centre_assets']['domain_lab_equipment']['equipment'] ?? []);
        $domainLabNote = $payload['erp_assist']['domain_lab_equipment']['note'] ?? ($payload['erp_assist']['centre_assets']['domain_lab_equipment']['note'] ?? 'Domain Lab Equipment quantities are a reference only. Independently verify the equipment before recording inspection answers.');
    @endphp

    <div class="card">
        <h1>{{ $inspection['inspection_type_label'] ?? 'Centre Inspection' }}</h1>
        <p>{{ $inspection['centre_name'] }} · {{ $inspection['status_label'] }}</p>
        <p><strong>Inspection Completion:</strong> {{ $completion }}%</p>
        <p>Answered Questions / Total Questions: {{ $answered }} / {{ $total }}</p>
        <p>Remaining Questions: {{ $remaining }}</p>
        <div class="progress"><span style="width: {{ min(100, (float) $completion) }}%"></span></div>
        @if (!empty($error)) <p class="error">{{ $error }}</p> @endif
        @if ($currentSectionName)
            <p><a href="{{ url('/admin/centre-inspection/conduct/'.$inspection['id']) }}">Back to sections</a></p>
            <h2>{{ $currentSectionName }}</h2>
        @endif
    </div>

    @if (!empty($domainLab))
        <div class="card">
            <h2>Domain Lab Equipment Reference</h2>
            <p class="muted">{{ $domainLabNote }}</p>
            @foreach ($domainLab as $row)
                <p><strong>{{ $row['equipment_name'] ?? '' }}</strong> · {{ $row['job_role'] ?? '' }} · Required {{ $row['required_quantity'] ?? 0 }} · Actual {{ $row['actual_quantity'] ?? 0 }} · Working {{ $row['working_quantity'] ?? 0 }} · {{ $row['status'] ?? '' }}</p>
            @endforeach
        </div>
    @endif

    @if ($currentSectionName === null)
        <div class="section-grid">
            @foreach ($sectionProgress as $section)
                @php
                    $statusClass = ($section['status'] ?? '') === 'Completed' ? 'status-done' : ((($section['status'] ?? '') === 'In Progress') ? 'status-progress' : 'status-not');
                @endphp
                <a class="section-card" href="{{ url('/admin/centre-inspection/conduct/'.$inspection['id'].'?section='.$section['index']) }}">
                    <strong>{{ $section['section'] }}</strong>
                    <p>{{ $section['answered'] }} / {{ $section['total'] }}</p>
                    <div class="progress"><span style="width: {{ min(100, (float) ($section['percentage'] ?? 0)) }}%"></span></div>
                    <span class="status {{ $statusClass }}">{{ $section['status'] }}</span>
                </a>
            @endforeach
        </div>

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
                            <option value="compliant" @selected(in_array($document['status'], ['compliant', 'yes'], true))>YES</option>
                            <option value="non_compliant" @selected(in_array($document['status'], ['non_compliant', 'no'], true))>NO</option>
                            <option value="not_applicable" @selected(($document['status'] ?? '') === 'not_applicable')>NOT APPLICABLE</option>
                            <option value="not_yet_due" @selected(($document['status'] ?? '') === 'not_yet_due')>NOT YET DUE</option>
                            <option value="not_verified" @selected(($document['status'] ?? '') === 'not_verified')>NOT VERIFIED</option>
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
                <h2>Submit Inspection</h2>
                <p>Submit is available after 100% valid completion.</p>
                <button type="submit" @disabled(empty($inspection['completion_complete']))>Submit Inspection</button>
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
    @else
        <form method="post" action="{{ route('admin.inspection.section', $inspection['id']) }}" id="section-form">
            @csrf
            <input type="hidden" name="section" value="{{ $openSection }}">
            <input type="hidden" name="next" id="section-next" value="{{ $openSection }}">
            @foreach ($currentAnswers as $answer)
                @include('filament.pages.partials.inspection-answer-card', [
                    'answer' => $answer,
                    'inspection' => $inspection,
                    'staff' => $staff,
                    'reviewing' => $reviewing,
                    'permissions' => $permissions,
                    'questionNumber' => $answer['_number'],
                    'sectionIndex' => $openSection,
                ])
            @endforeach
            <div class="bottom-bar">
                @if ($openSection > 0)
                    <button type="submit" class="btn-secondary" onclick="document.getElementById('section-next').value='{{ $openSection - 1 }}'">Previous Section</button>
                @else
                    <button type="submit" class="btn-secondary" onclick="document.getElementById('section-next').value='workspace'">Previous Section</button>
                @endif
                <button type="submit" onclick="document.getElementById('section-next').value='{{ $openSection }}'">Save as Draft</button>
                @if ($openSection < count($sectionNames) - 1)
                    <button type="submit" onclick="document.getElementById('section-next').value='{{ $openSection + 1 }}'">Next Section</button>
                @else
                    <button type="submit" onclick="document.getElementById('section-next').value='workspace'">Next Section</button>
                @endif
            </div>
        </form>
        <input type="file" id="inspection-photo-input" accept="image/*" capture="environment">
        <script>
            const inspectionPhotoInput = document.getElementById('inspection-photo-input');
            let inspectionPhotoAnswerId = null;
            let inspectionPhotoReplaceId = null;
            async function persistInspectionSectionDraft() {
                const form = document.getElementById('section-form');
                if (!form) return;
                const body = new FormData(form);
                body.set('next', body.get('section') || '');
                await fetch(form.action, { method: 'POST', body, credentials: 'same-origin' });
            }
            function captureInspectionPhoto(answerId, replaceId) {
                inspectionPhotoAnswerId = answerId;
                inspectionPhotoReplaceId = replaceId || null;
                inspectionPhotoInput.value = '';
                inspectionPhotoInput.click();
            }
            async function deleteInspectionPhoto(evidenceId) {
                await persistInspectionSectionDraft();
                const body = new FormData();
                body.append('_token', '{{ csrf_token() }}');
                const response = await fetch('{{ url('/admin/centre-inspection/conduct/'.$inspection['id'].'/evidence') }}/' + evidenceId + '/delete', {
                    method: 'POST',
                    body,
                    credentials: 'same-origin',
                    headers: { 'Accept': 'application/json' },
                });
                if (!response.ok) {
                    alert('Photo could not be deleted.');
                    return;
                }
                window.location.reload();
            }
            inspectionPhotoInput?.addEventListener('change', async () => {
                const file = inspectionPhotoInput.files && inspectionPhotoInput.files[0];
                if (!file || !inspectionPhotoAnswerId) return;
                if (!navigator.geolocation) {
                    alert('GPS location is required to capture inspection evidence.');
                    return;
                }
                navigator.geolocation.getCurrentPosition(async (position) => {
                    await persistInspectionSectionDraft();
                    const body = new FormData();
                    body.append('_token', '{{ csrf_token() }}');
                    body.append('file', file);
                    body.append('answer_id', inspectionPhotoAnswerId);
                    body.append('latitude', position.coords.latitude);
                    body.append('longitude', position.coords.longitude);
                    body.append('location_accuracy', position.coords.accuracy || '');
                    body.append('captured_at', new Date().toISOString());
                    body.append('client_upload_id', (window.crypto && crypto.randomUUID) ? crypto.randomUUID() : String(Date.now()));
                    if (inspectionPhotoReplaceId) body.append('replace_evidence_id', inspectionPhotoReplaceId);
                    const response = await fetch('{{ url('/admin/centre-inspection/conduct/'.$inspection['id'].'/evidence') }}', {
                        method: 'POST',
                        body,
                        credentials: 'same-origin',
                        headers: { 'Accept': 'application/json' },
                    });
                    if (!response.ok) {
                        const payload = await response.json().catch(() => ({}));
                        alert(payload.message || (payload.errors && Object.values(payload.errors)[0] && Object.values(payload.errors)[0][0]) || 'Photo evidence upload failed.');
                        return;
                    }
                    window.location.reload();
                }, () => alert('A valid GPS location could not be obtained. Retry capture.'), { enableHighAccuracy: true });
            });
        </script>
    @endif
</body>
</html>
