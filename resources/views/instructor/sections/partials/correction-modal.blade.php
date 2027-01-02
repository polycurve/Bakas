{{-- Correction request modal branched on the entry's own formula version.
     Expects: $enrollment, $activeFormula, $errors. --}}
@php
    $modalFormula = $enrollment->entry_formula ?? [
        'is_v2' => (bool) ($activeFormula->is_v2 ?? false),
        'components' => $activeFormula->components ?? [],
    ];
    $modalIsV2 = (bool) ($modalFormula['is_v2'] ?? false);
    $modalCategories = is_array($enrollment->component_scores['categories'] ?? null)
        ? $enrollment->component_scores['categories']
        : [];
@endphp
<x-app-modal id="correction-dialog-{{ $enrollment->enrollment_id }}" :title="'Request correction: '.$enrollment->display_name">
    <form method="POST" enctype="multipart/form-data" action="{{ route('instructor.change-requests.store', $enrollment->grade_entry_id) }}" data-loading-message="Submitting the correction request, please wait.">
        @csrf

        <label for="reason_code_{{ $enrollment->enrollment_id }}">Reason code</label>
        <select id="reason_code_{{ $enrollment->enrollment_id }}" name="reason_code" required @if ($errors->has('reason_code')) aria-invalid="true" aria-describedby="form-errors" @endif>
            <option value="COMPUTATION_ERROR" {{ old('reason_code') === 'COMPUTATION_ERROR' ? 'selected' : '' }}>{{ \App\Support\Ui\StatusCatalog::label('reason_code', 'COMPUTATION_ERROR') }}</option>
            <option value="MISSING_COMPONENT" {{ old('reason_code') === 'MISSING_COMPONENT' ? 'selected' : '' }}>{{ \App\Support\Ui\StatusCatalog::label('reason_code', 'MISSING_COMPONENT') }}</option>
            <option value="CLERICAL_ERROR" {{ old('reason_code') === 'CLERICAL_ERROR' ? 'selected' : '' }}>{{ \App\Support\Ui\StatusCatalog::label('reason_code', 'CLERICAL_ERROR') }}</option>
            <option value="OTHER" {{ old('reason_code') === 'OTHER' ? 'selected' : '' }}>{{ \App\Support\Ui\StatusCatalog::label('reason_code', 'OTHER') }}</option>
        </select>

        <label for="reason_text_{{ $enrollment->enrollment_id }}">Reason</label>
        <textarea id="reason_text_{{ $enrollment->enrollment_id }}" name="reason_text" required maxlength="2000" @if ($errors->has('reason_text')) aria-invalid="true" aria-describedby="form-errors" @endif>{{ old('reason_text') }}</textarea>

        <label for="evidence_reference_{{ $enrollment->enrollment_id }}">Evidence reference (optional)</label>
        <input id="evidence_reference_{{ $enrollment->enrollment_id }}" name="evidence_reference" type="text" maxlength="500" value="{{ old('evidence_reference') }}" @if ($errors->has('evidence_reference')) aria-invalid="true" aria-describedby="form-errors" @endif>

        <label for="evidence_file_{{ $enrollment->enrollment_id }}">Evidence file (optional: PDF, JPG, PNG; max 5 MB)</label>
        <input id="evidence_file_{{ $enrollment->enrollment_id }}" name="evidence_file" type="file" accept=".pdf,.jpg,.jpeg,.png" @if ($errors->has('evidence_file')) aria-invalid="true" aria-describedby="form-errors" @endif>
        <p class="note" data-evidence-upload-note>Uploaded evidence is malware-scanned when a scanner is configured; otherwise it is quarantined as unscanned until scanned clean or the Registrar records a reasoned override. Downloads stay blocked while unscanned.</p>

        <label for="correction_mark_type_{{ $enrollment->enrollment_id }}">Proposed mark type</label>
        <select id="correction_mark_type_{{ $enrollment->enrollment_id }}" name="mark_type" required @if ($errors->has('mark_type')) aria-invalid="true" aria-describedby="form-errors" @endif>
            <option value="NUMERIC" {{ old('mark_type', $enrollment->mark_type ?? 'NUMERIC') === 'NUMERIC' ? 'selected' : '' }}>{{ \App\Support\Ui\StatusCatalog::label('mark_type', 'NUMERIC') }}</option>
            <option value="INC" {{ old('mark_type') === 'INC' ? 'selected' : '' }}>{{ \App\Support\Ui\StatusCatalog::label('mark_type', 'INC') }}</option>
            <option value="DR" {{ old('mark_type') === 'DR' ? 'selected' : '' }}>{{ \App\Support\Ui\StatusCatalog::label('mark_type', 'DR') }}</option>
        </select>

        @if ($modalIsV2)
            <div class="correction-items-list">
                @foreach (($modalFormula['components'] ?? []) as $component)
                    @php
                        $catCode = (string) $component['code'];
                        $catSaved = is_array($modalCategories[$catCode]['items'] ?? null) ? $modalCategories[$catCode]['items'] : [];
                    @endphp
                    <fieldset class="correction-cat-group">
                        <legend>{{ $component['label'] }} ({{ \App\Support\Ui\NumberFormat::weight($component['weight_percent']) }})</legend>
                        @foreach (($component['items'] ?? []) as $item)
                            @php
                                $itemCode = (string) $item['code'];
                                $savedItem = is_array($catSaved[$itemCode] ?? null) ? $catSaved[$itemCode] : [];
                                $itemStatus = old("items.{$catCode}.{$itemCode}.status", strtoupper((string) ($savedItem['status'] ?? 'SCORED')));
                                $itemScore = old("items.{$catCode}.{$itemCode}.score", $itemStatus === 'SCORED' ? (string) ($savedItem['score'] ?? '') : '');
                                $itemNote = old("items.{$catCode}.{$itemCode}.note", (string) ($savedItem['note'] ?? ''));
                            @endphp
                            <div class="correction-item-row">
                                <span class="correction-item-label">{{ $item['label'] }} <span class="muted">({{ $itemCode }}, max {{ $item['maximum_score'] }})</span></span>
                                <div class="correction-item-controls">
                                    <label class="sr-only" for="corr_status_{{ $enrollment->enrollment_id }}_{{ $itemCode }}">Status for {{ $item['label'] }}</label>
                                    <select id="corr_status_{{ $enrollment->enrollment_id }}_{{ $itemCode }}" name="items[{{ $catCode }}][{{ $itemCode }}][status]" data-correction-item-status>
                                        <option value="SCORED" @selected($itemStatus === 'SCORED')>Scored</option>
                                        <option value="EXCUSED" @selected($itemStatus === 'EXCUSED')>Excused</option>
                                    </select>
                                    <label class="sr-only" for="corr_score_{{ $enrollment->enrollment_id }}_{{ $itemCode }}">Score for {{ $item['label'] }}</label>
                                    <input id="corr_score_{{ $enrollment->enrollment_id }}_{{ $itemCode }}"
                                           name="items[{{ $catCode }}][{{ $itemCode }}][score]"
                                           type="number" step="0.00000001" min="0"
                                           max="{{ $item['maximum_score'] }}"
                                           value="{{ $itemScore }}"
                                           data-correction-item-score
                                           placeholder="Score">
                                    <label class="sr-only" for="corr_note_{{ $enrollment->enrollment_id }}_{{ $itemCode }}">Excuse note for {{ $item['label'] }}</label>
                                    <input id="corr_note_{{ $enrollment->enrollment_id }}_{{ $itemCode }}"
                                           name="items[{{ $catCode }}][{{ $itemCode }}][note]"
                                           type="text" maxlength="200"
                                           value="{{ $itemNote }}"
                                           data-correction-item-note
                                           placeholder="Optional excuse note">
                                </div>
                            </div>
                        @endforeach
                    </fieldset>
                @endforeach
            </div>
        @else
            @foreach (($modalFormula['components'] ?? []) as $component)
                @php
                    $cCode = (string) $component['code'];
                    $currentScore = old('scores.'.$cCode, $enrollment->component_scores[$cCode] ?? '');
                @endphp
                <label for="correction_scores_{{ $enrollment->enrollment_id }}_{{ $cCode }}">{{ $component['label'] }} (max {{ $component['maximum_score'] }})</label>
                <input id="correction_scores_{{ $enrollment->enrollment_id }}_{{ $cCode }}"
                       name="scores[{{ $cCode }}]"
                       type="number" step="0.00000001" min="0"
                       max="{{ $component['maximum_score'] }}"
                       value="{{ $currentScore }}" @if ($errors->has('scores')) aria-invalid="true" aria-describedby="form-errors" @endif>
            @endforeach
        @endif

        <p class="note">INC/DR transitions are held pending Registrar policy confirmation. Downgrades of a passing grade are blocked. The request route (pre-deadline vs post-deadline) is chosen from the server timestamp against the section window.</p>

        <button type="submit" data-loading-label="Submitting request…">Submit correction request</button>
    </form>
</x-app-modal>
