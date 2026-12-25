@php
    $repeats = $answer['repeats'] ?? [];
    $units = count($repeats) > 1 ? $repeats : [$answer];
    $questionNumber = $questionNumber ?? ($answer['checklist_id'] ?? $answer['code']);
    $sf = $answer['sf_number'] ?? $answer['sf_reference'] ?? '';
    $sectionName = $answer['section_en'] ?? $answer['section'] ?? '';
    $itemNumber = $answer['item_number'] ?? '';
    $sopEn = trim((string) ($answer['required_standard_en'] ?? $answer['required_standard'] ?? ''));
    $sopMr = trim((string) ($answer['required_standard_mr'] ?? ''));
    $sectionIndex = $sectionIndex ?? request('section');
@endphp
<div class="q-card">
    <div class="q-meta">Question {{ $questionNumber }} · {{ $answer['checklist_id'] ?? $answer['code'] }}</div>
    <p class="q-ref">SF No.: {{ $sf !== '' ? $sf : '—' }}@if ($sectionName !== '') · {{ $sectionName }}@endif @if ($itemNumber !== '') · Item {{ $itemNumber }}@endif</p>
    <p class="q">{{ $answer['question_en'] }}</p>
    @if (!empty($answer['question_mr']))
        <p class="q-mr">{{ $answer['question_mr'] }}</p>
    @endif
    @if ($sopEn !== '' || $sopMr !== '')
        <div class="sop">
            <strong>Required SOP Standard</strong>
            @if ($sopEn !== '')
                <p>{{ $sopEn }}</p>
            @endif
            @if ($sopMr !== '' && $sopMr !== $sopEn)
                <p class="q-mr">{{ $sopMr }}</p>
            @endif
        </div>
    @endif
    @if (!empty($answer['applicability_reason']) && !empty($answer['excluded']))
        <p class="muted">Excluded: {{ $answer['applicability_reason'] }}</p>
    @endif

    @foreach ($units as $unit)
        @php
            $unitId = $unit['id'];
            $prefix = 'answers['.$unitId.']';
            $status = $unit['status'] ?? '';
            $selected = in_array($status, ['yes', 'compliant'], true) ? 'yes' : (in_array($status, ['no', 'non_compliant'], true) ? 'no' : (in_array($status, ['partially_available', 'not_applicable'], true) ? $status : ''));
            $requiresYesNo = ($unit['requires_yes_no'] ?? true) !== false;
            $requiresDetails = !empty($unit['requires_details']);
            $measurable = ($unit['answer_mode'] ?? '') === 'measurable';
            $options = $unit['selection_options'] ?? [];
            $detailsValue = $unit['values']['details'] ?? $unit['values']['selection'] ?? $unit['values']['amount'] ?? '';
        @endphp
        <div class="unit">
            @if (count($units) > 1)
                <strong>{{ $unit['repeat_label'] ?? $unit['unit_key'] ?? 'Response' }}</strong>
            @endif
            <input type="hidden" name="{{ $prefix }}[last_answer_id]" value="{{ $unitId }}">
            @if ($measurable)
                <div class="measure">
                    @if (!empty($unit['required_value']))
                        <label>Required as per SOP
                            <input type="text" value="{{ $unit['required_value'] }} {{ $unit['measurement_unit'] ?? '' }}" readonly>
                        </label>
                    @endif
                    <label>Actual Available
                        <input type="number" step="0.01" name="{{ $prefix }}[actual]" value="{{ $unit['actual_value'] ?? ($unit['values']['actual'] ?? '') }}">
                    </label>
                </div>
                @if (in_array($unit['measurement_unit'] ?? '', ['sq_ft', 'sq. ft.', 'sq_m'], true) || str_contains((string) ($unit['calculation_rule'] ?? ''), 'sqft') || str_contains((string) ($unit['calculation_rule'] ?? ''), 'area'))
                    <input type="number" step="0.01" name="{{ $prefix }}[length]" value="{{ $unit['values']['length'] ?? '' }}" placeholder="Length">
                    <input type="number" step="0.01" name="{{ $prefix }}[width]" value="{{ $unit['values']['width'] ?? '' }}" placeholder="Width">
                @endif
                @if (($unit['calculation_rule'] ?? '') === 'functional_minimum')
                    <input type="number" step="0.01" name="{{ $prefix }}[functional_quantity]" value="{{ $unit['values']['functional_quantity'] ?? '' }}" placeholder="Functional quantity">
                @endif
            @endif
            @if ($requiresDetails || $options !== [])
                @if ($options !== [])
                    <select name="{{ $prefix }}[selection]">
                        <option value="">Select</option>
                        @foreach ($options as $option)
                            <option value="{{ $option }}" @selected((string) $detailsValue === (string) $option)>{{ $option }}</option>
                        @endforeach
                    </select>
                    <input type="hidden" name="{{ $prefix }}[details]" value="{{ $detailsValue }}">
                @else
                    <textarea name="{{ $prefix }}[details]" placeholder="Recorded details">{{ $detailsValue }}</textarea>
                @endif
            @endif
            @if ($requiresYesNo)
                <div class="answers">
                    <label class="yes"><input type="radio" name="{{ $prefix }}[status]" value="yes" @checked($selected === 'yes')> Yes</label>
                    <label class="no"><input type="radio" name="{{ $prefix }}[status]" value="no" @checked($selected === 'no')> No</label>
                    @if (!empty($unit['allows_partial']))
                        <label class="partial"><input type="radio" name="{{ $prefix }}[status]" value="partially_available" @checked($selected === 'partially_available')> Partially Available</label>
                    @endif
                    @if (!empty($unit['allows_na']))
                        <label><input type="radio" name="{{ $prefix }}[status]" value="not_applicable" @checked($selected === 'not_applicable')> Not Applicable</label>
                    @endif
                </div>
            @endif
            <textarea name="{{ $prefix }}[remarks_mr]" placeholder="Remarks">{{ $unit['remarks_mr'] ?? '' }}</textarea>
            @if (!empty($reviewing))
                <textarea name="{{ $prefix }}[correction_reason]" placeholder="Coordinator correction reason"></textarea>
            @endif
            <div class="photos">
                <strong>Photo Evidence</strong>
                <p class="muted">Camera Only · Automatic GPS Location · Automatic Date & Time</p>
                @if (!empty($permissions['can_inspect']))
                    <p>
                        <button type="button" onclick="captureInspectionPhoto({{ $unitId }})">{{ empty($unit['evidence']) ? 'Capture Photo' : 'Add Photo' }}</button>
                    </p>
                @endif
                @foreach (($unit['evidence'] ?? []) as $item)
                    <p>
                        <img src="{{ route('admin.inspection.evidence.download', [$inspection['id'], $item['id']]) }}" alt="Photo evidence" style="max-width:160px; max-height:120px; display:block; margin:6px 0;">
                    </p>
                    <p>Captured: {{ $item['captured_at'] ?? '—' }} · GPS: {{ $item['latitude'] ?? '—' }}, {{ $item['longitude'] ?? '—' }}</p>
                    <p>
                        <a href="{{ route('admin.inspection.evidence.download', [$inspection['id'], $item['id']]) }}" target="_blank">View</a>
                        @if (!empty($permissions['can_inspect']))
                            · <button type="button" class="btn-secondary" onclick="captureInspectionPhoto({{ $unitId }}, {{ $item['id'] }})">Retake</button>
                            · <button type="button" class="btn-secondary" onclick="deleteInspectionPhoto({{ $item['id'] }})">Delete</button>
                        @endif
                    </p>
                @endforeach
            </div>
        </div>
    @endforeach
</div>
