<div class="card">
    <strong>{{ $answer['code'] }}</strong>
    <p class="q">{{ $answer['question_mr'] }}</p>
    <p>{{ $answer['question_en'] ?? '' }}</p>
    <p class="muted">{{ $answer['required_standard'] ?? $answer['source_clause'] }}</p>
    @if (!empty($answer['applicability_reason']) && !empty($answer['excluded']))
        <p class="muted">Excluded: {{ $answer['applicability_reason'] }}</p>
    @endif
    @if (($answer['answer_mode'] ?? '') === 'measurable')
        <p>Required as per SOP: {{ $answer['required_value'] ?? 'Pending official confirmation' }} {{ $answer['measurement_unit'] ?? '' }}</p>
        <p>Actual: {{ $answer['actual_value'] ?? '—' }} · Shortfall: {{ $answer['shortfall'] ?? '—' }}</p>
        <p>Automatic Result: {{ $answer['status_label'] ?? $answer['status'] }}</p>
    @endif
    <form method="post" action="{{ route('admin.inspection.answer', $inspection['id']) }}">
        @csrf
        <input type="hidden" name="answer_id" value="{{ $answer['id'] }}">
        @if (($answer['answer_mode'] ?? '') === 'measurable')
            <input type="number" step="0.01" name="length" value="{{ $answer['values']['length'] ?? '' }}" placeholder="Length">
            <input type="number" step="0.01" name="width" value="{{ $answer['values']['width'] ?? '' }}" placeholder="Width">
            <input type="number" step="0.01" name="actual" value="{{ $answer['actual_value'] ?? ($answer['values']['actual'] ?? '') }}" placeholder="Actual">
            <input type="number" step="0.01" name="functional_quantity" value="{{ $answer['values']['functional_quantity'] ?? '' }}" placeholder="Functional quantity">
        @endif
        <div class="answers">
            @foreach ($answerChoices as $key => $label)
                <label><input type="radio" name="status" value="{{ $key }}" @checked(($answer['status'] ?? '') === $key || ($key === 'yes' && ($answer['status'] ?? '') === 'compliant') || ($key === 'no' && ($answer['status'] ?? '') === 'non_compliant'))> {{ $label }}</label>
            @endforeach
        </div>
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
        @if (!empty($reviewing))
            <textarea name="correction_reason" placeholder="Coordinator correction reason" required></textarea>
        @endif
        <button type="submit">Save Answer</button>
    </form>
</div>
