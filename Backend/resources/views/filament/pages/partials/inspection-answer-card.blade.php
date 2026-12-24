<div class="card" style="border: 1.5px solid #18374D; border-radius: 12px;">
    <strong>Question · {{ $answer['checklist_id'] ?? $answer['code'] }}</strong>
    <p class="q">{{ $answer['question_en'] }}</p>
    @if (!empty($answer['question_mr']))
        <p>{{ $answer['question_mr'] }}</p>
    @endif
    <div style="background:#EEF3F7;border:1px solid #D5DEE7;border-radius:10px;padding:10px;margin:8px 0;">
        <strong>Required SOP Standard</strong>
        <p>{{ $answer['required_standard_en'] ?? $answer['required_standard'] ?? '' }}</p>
        @if (!empty($answer['required_standard_mr']))
            <p>{{ $answer['required_standard_mr'] }}</p>
        @endif
        @if (!empty($answer['sf_number']) || !empty($answer['sf_reference']) || !empty($answer['item_number']))
            <p>SF No.: {{ $answer['sf_number'] ?? $answer['sf_reference'] }}@if (!empty($answer['item_number'])) · Item {{ $answer['item_number'] }}@endif</p>
        @endif
    </div>
    @if (!empty($answer['applicability_reason']) && !empty($answer['excluded']))
        <p class="muted">Excluded: {{ $answer['applicability_reason'] }}</p>
    @endif
    <form method="post" action="{{ route('admin.inspection.answer', $inspection['id']) }}">
        @csrf
        <input type="hidden" name="answer_id" value="{{ $answer['id'] }}">
        <input type="hidden" name="draft" value="1">
        @if (($answer['answer_mode'] ?? '') === 'measurable')
            <div style="display:flex;gap:8px;">
                <label style="flex:1;">Required Quantity / Area
                    <input type="text" value="{{ $answer['required_value'] ?? '—' }} {{ $answer['measurement_unit'] ?? '' }}" readonly>
                </label>
                <label style="flex:1;">Actual Quantity / Area
                    <input type="number" step="0.01" name="actual" value="{{ $answer['actual_value'] ?? ($answer['values']['actual'] ?? '') }}">
                </label>
            </div>
            <input type="number" step="0.01" name="length" value="{{ $answer['values']['length'] ?? '' }}" placeholder="Length">
            <input type="number" step="0.01" name="width" value="{{ $answer['values']['width'] ?? '' }}" placeholder="Width">
            <input type="number" step="0.01" name="functional_quantity" value="{{ $answer['values']['functional_quantity'] ?? '' }}" placeholder="Functional quantity">
        @endif
        <div class="answers" style="display:block;border:1px solid #D5DEE7;border-radius:10px;padding:8px;">
            <strong>Compliance Status</strong>
            <label style="display:flex;color:#246B47;"><input type="radio" name="status" value="yes" @checked(in_array($answer['status'] ?? '', ['yes', 'compliant'], true))> Yes</label>
            <label style="display:flex;color:#A63E3E;"><input type="radio" name="status" value="no" @checked(in_array($answer['status'] ?? '', ['no', 'non_compliant'], true))> No</label>
            @if (!empty($answer['allows_partial']))
                <label style="display:flex;color:#956820;"><input type="radio" name="status" value="partially_available" @checked(($answer['status'] ?? '') === 'partially_available')> Partially Available</label>
            @endif
        </div>
        @if (!in_array($answer['status'] ?? 'not_verified', ['not_verified'], true))
            <textarea name="remarks_mr" placeholder="{{ in_array($answer['status'] ?? '', ['yes', 'compliant'], true) ? 'Remarks (optional)' : 'Remarks' }}">{{ $answer['remarks_mr'] }}</textarea>
        @endif
        @if (!empty($reviewing))
            <textarea name="correction_reason" placeholder="Coordinator correction reason" required></textarea>
        @endif
        <button type="submit">Save as Draft</button>
    </form>
    @if (!empty($answer['evidence']))
        <div style="border:1.2px solid #18374D;border-radius:10px;padding:10px;margin-top:8px;">
            <strong>Photo Evidence</strong>
            @foreach ($answer['evidence'] as $item)
                <p>Captured: {{ $item['captured_at'] ?? '—' }} · GPS: {{ $item['latitude'] ?? '—' }}, {{ $item['longitude'] ?? '—' }}</p>
                <p><a href="{{ $item['url'] }}">View Photo</a></p>
            @endforeach
        </div>
    @endif
</div>
