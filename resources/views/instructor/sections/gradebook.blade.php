@extends('layouts.app')

@section('title', 'Gradebook · BAKAS')

@section('content')
    <div class="page-head">
        <div>
            <h1>Gradebook: {{ $section->subject_code }} {{ $section->section_code }} ({{ $section->term_code }})</h1>
            <p class="page-subtitle">Draft grading only. Submitted grades are locked and require the grade-change workflow.</p>
        </div>
    </div>

    <div class="gradebook-head">
        <div>
            <p class="gradebook-links">
                <a href="{{ route('instructor.sections.formulas.index', $section->section_id) }}"><x-icon name="list-checks" :size="16" />Formula versions</a>
                @if ($activeFormula)
                    <a href="{{ route('instructor.sections.submit.review', $section->section_id) }}"><x-icon name="badge-check" :size="16" />Review and submit grade sheet</a>
                @endif
            </p>
        </div>

        @if ($activeFormula)
            <div class="formula-summary" data-formula-summary>
                <span class="formula-summary-title"><x-icon name="list-checks" :size="16" />{{ $activeFormula->formula_name }} <span class="formula-version">v{{ $activeFormula->version_no }}</span></span>
                <span class="formula-chips">
                    @foreach ($activeFormula->components as $component)
                        @if ($activeFormula->is_v2 ?? false)
                            <span class="formula-chip">{{ $component['label'] }} {{ \App\Support\Ui\NumberFormat::weight($component['weight_percent']) }} <span class="formula-chip-max">{{ count($component['items'] ?? []) }} item(s)</span></span>
                        @else
                            <span class="formula-chip">{{ $component['label'] }} {{ \App\Support\Ui\NumberFormat::weight($component['weight_percent']) }} <span class="formula-chip-max">max {{ \App\Support\Ui\NumberFormat::decimal($component['maximum_score'], 2) }}</span></span>
                        @endif
                    @endforeach
                </span>
            </div>
        @endif
    </div>

    @if (!$activeFormula)
        <div class="empty-state">
            <span class="empty-icon" aria-hidden="true"><x-icon name="list-checks" :size="24" /></span>
            <div>
                <p class="empty-title">No active formula version. Create a formula before encoding grades.</p>
                <p class="note">Open <a href="{{ route('instructor.sections.formulas.index', $section->section_id) }}">Formula versions</a> to create one.</p>
            </div>
        </div>
    @elseif ($activeFormula->is_v2 ?? false)
        <div class="empty-state" data-v2-formula-pending>
            <span class="empty-icon" aria-hidden="true"><x-icon name="list-checks" :size="24" /></span>
            <div>
                <p class="empty-title">Multi-item formula (v2) is active for this section.</p>
                <p class="note">Engine and T-SQL recomputation (Batch C-1) are enabled. The interactive multi-item spreadsheet grid arrives in Batch C-2.</p>
            </div>
        </div>
    @else
        @if ($sectionLocked ?? false)
            <div class="locked-banner" data-section-locked role="status">
                <x-icon name="lock-keyhole" :size="20" />
                <div>
                    <p class="empty-title">This grade sheet has been submitted and locked.</p>
                    <p class="note">Direct draft edits and autosave are disabled. Use the grade-change workflow to request a correction.</p>
                </div>
            </div>
        @endif
        @if ($enrollments->isEmpty())
            <div class="empty-state">
                <span class="empty-icon" aria-hidden="true"><x-icon name="graduation-cap" :size="24" /></span>
                <div>
                    <p class="empty-title">No students enrolled in this section.</p>
                    <p class="note">Students appear here after the Registrar adds them to the section roster.</p>
                </div>
            </div>
        @else
            <section class="panel gradebook-panel" aria-labelledby="gradebook-grid-heading">
                <h2 id="gradebook-grid-heading" class="sr-only">Gradebook grid</h2>

                <div class="completeness" data-completeness-meter>
                    <div class="completeness-head">
                        <span><x-icon name="badge-check" :size="16" />Completeness: <strong>{{ $completeness['submitted'] }} of {{ $completeness['total'] }}</strong> entries submitted or final</span>
                        <span class="completeness-counts">Missing: {{ $completeness['missing'] }} · Drafts: {{ $completeness['draft'] }} · Submitted or final: {{ $completeness['submitted'] }}</span>
                    </div>
                    <div class="progress-track" role="progressbar" aria-label="Grade sheet completeness" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $completeness['percent'] }}">
                        <span class="progress-fill" style="width: {{ $completeness['percent'] }}%"></span>
                    </div>
                </div>

                @if (! ($sectionLocked ?? false))
                    <p class="autosave-status" data-autosave-indicator data-state="idle" role="status" aria-live="polite">
                        <x-icon name="save" :size="16" /><span data-autosave-text>Autosave ready. Edits save after you pause</span>
                    </p>
                @endif

                <div class="gradebook-wrap" tabindex="0" role="region" aria-label="Gradebook grid scroll area">
                    <table class="gradebook-table" data-gradebook-grid>
                        <thead>
                            <tr>
                                <th scope="col" class="sticky-col">Student</th>
                                <th scope="col">State</th>
                                <th scope="col">Mark</th>
                                @foreach ($activeFormula->components as $component)
                                    <th scope="col">{{ $component['label'] }} <span class="th-sub">{{ \App\Support\Ui\NumberFormat::weight($component['weight_percent']) }} · max {{ \App\Support\Ui\NumberFormat::decimal($component['maximum_score'], 2) }}</span></th>
                                @endforeach
                                <th scope="col" class="col-num">Raw %</th>
                                <th scope="col" class="col-num" title="Normalized percentage">Norm. %</th>
                                <th scope="col" class="col-num">Grade</th>
                                <th scope="col" class="actions-col">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($enrollments as $enrollment)
                                @php
                                    $editable = ! ($sectionLocked ?? false) && ($enrollment->entry_state === null || $enrollment->entry_state === 'DRAFT') && $activeFormula;
                                    $formId = 'draft-form-'.$enrollment->enrollment_id;
                                    $formAction = $enrollment->grade_entry_id
                                        ? route('instructor.grade-entries.update', $enrollment->grade_entry_id)
                                        : route('instructor.grade-drafts.store', [$section->section_id, $enrollment->enrollment_id]);
                                    $currentMark = old('mark_type', $enrollment->mark_type ?? 'NUMERIC');
                                @endphp
                                <tr data-gradebook-row data-enrollment-id="{{ $enrollment->enrollment_id }}" data-editable="{{ $editable ? '1' : '0' }}">
                                    <th scope="row" class="sticky-col student-cell">
                                        <span class="student-name">{{ $enrollment->display_name }}</span>
                                        <span class="student-number">{{ $enrollment->student_number ?? '—' }}</span>
                                    </th>
                                    <td data-label="State">
                                        @if ($enrollment->entry_state)
                                            <x-status-badge kind="entry_state" :value="$enrollment->entry_state" />
                                        @else
                                            —
                                        @endif
                                    </td>
                                    <td data-label="Mark">
                                        @if ($editable)
                                            <label class="sr-only" for="mark_type_{{ $enrollment->enrollment_id }}">Mark type for {{ $enrollment->display_name }}</label>
                                            <select form="{{ $formId }}" id="mark_type_{{ $enrollment->enrollment_id }}" name="mark_type" data-mark-type @if ($errors->has('mark_type')) aria-invalid="true" aria-describedby="form-errors" @endif>
                                                <option value="NUMERIC" {{ $currentMark === 'NUMERIC' ? 'selected' : '' }}>{{ \App\Support\Ui\StatusCatalog::label('mark_type', 'NUMERIC') }}</option>
                                                <option value="INC" {{ $currentMark === 'INC' ? 'selected' : '' }}>{{ \App\Support\Ui\StatusCatalog::label('mark_type', 'INC') }}</option>
                                                <option value="DR" {{ $currentMark === 'DR' ? 'selected' : '' }}>{{ \App\Support\Ui\StatusCatalog::label('mark_type', 'DR') }}</option>
                                            </select>
                                        @elseif ($enrollment->mark_type)
                                            <x-status-badge kind="mark_type" :value="$enrollment->mark_type" />
                                        @else
                                            —
                                        @endif
                                    </td>
                                    @foreach ($activeFormula->components as $component)
                                        @php
                                            $code = $component['code'];
                                            $scoreValue = old('scores.'.$code, $enrollment->component_scores[$code] ?? '');
                                            $hasScore = $scoreValue !== '' && $scoreValue !== null && is_numeric($scoreValue);
                                            $subtotal = $hasScore && (float) $component['maximum_score'] > 0
                                                ? number_format(((float) $scoreValue / (float) $component['maximum_score']) * (float) $component['weight_percent'], 2)
                                                : null;
                                        @endphp
                                        <td class="score-cell" data-label="{{ $component['label'] }}">
                                            @if ($editable)
                                                <label class="sr-only" for="scores_{{ $enrollment->enrollment_id }}_{{ $code }}">{{ $component['label'] }} for {{ $enrollment->display_name }} (max {{ $component['maximum_score'] }})</label>
                                                <input form="{{ $formId }}"
                                                       id="scores_{{ $enrollment->enrollment_id }}_{{ $code }}"
                                                       name="scores[{{ $code }}]"
                                                       type="number" step="0.00000001" min="0"
                                                       max="{{ $component['maximum_score'] }}"
                                                       value="{{ $scoreValue }}"
                                                       data-score-input
                                                       data-component="{{ $code }}"
                                                       data-max="{{ $component['maximum_score'] }}"
                                                       data-weight="{{ $component['weight_percent'] }}"
                                                       aria-describedby="score-error-{{ $enrollment->enrollment_id }}-{{ $code }}"
                                                       @if ($errors->has('scores')) aria-invalid="true" @endif>
                                                <span class="subtotal" data-component-subtotal>{{ $subtotal !== null ? $subtotal.' pts' : '—' }}</span>
                                                <span class="cell-error" id="score-error-{{ $enrollment->enrollment_id }}-{{ $code }}" data-cell-error role="alert"></span>
                                            @else
                                                <span class="locked-score">{{ $enrollment->component_scores[$code] ?? '—' }}</span>
                                            @endif
                                        </td>
                                    @endforeach
                                    <td data-label="Raw %" class="col-num" data-preview-raw>{{ \App\Support\Ui\NumberFormat::rawPercent($enrollment->percentage_raw) }}</td>
                                    <td data-label="Normalized %" class="col-num" data-preview-normalized>{{ \App\Support\Ui\NumberFormat::normalizedPercent($enrollment->percentage_normalized) }}</td>
                                    <td data-label="Grade" class="col-num" data-preview-grade>{{ \App\Support\Ui\NumberFormat::grade($enrollment->seait_grade) }}</td>
                                    <td data-label="Actions" class="actions-cell">
                                        @if ($editable)
                                            <form id="{{ $formId }}" method="POST" action="{{ $formAction }}" class="draft-form" data-gradebook-form>
                                                @method('PUT')
                                                @csrf
                                                <button type="submit" data-save-draft data-loading-label="Saving draft…"><x-icon name="save" :size="16" />Save draft</button>
                                                <span class="autosave-note">Autosaves after edits</span>
                                            </form>
                                        @elseif ($enrollment->entry_state !== null)
                                            <div class="gradebook-locked-actions">
                                                <span class="locked-label">Locked <x-status-badge kind="entry_state" :value="$enrollment->entry_state" /></span>

                                                @if (in_array($enrollment->entry_state, ['SUBMITTED', 'FINAL'], true) && $enrollment->grade_entry_id)
                                                    <x-row-actions>
                                                        <button type="button" class="row-menu-item" data-modal-open="correction-dialog-{{ $enrollment->enrollment_id }}"><x-icon name="pencil" :size="16" />Request correction</button>
                                                    </x-row-actions>
                                                @endif
                                            </div>
                                        @else
                                            <span>Create a formula to encode grades.</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                @foreach ($enrollments as $enrollment)
                    @if (in_array($enrollment->entry_state, ['SUBMITTED', 'FINAL'], true) && $enrollment->grade_entry_id)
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
                                                                                <option value="NUMERIC" {{ old('mark_type', 'NUMERIC') === 'NUMERIC' ? 'selected' : '' }}>{{ \App\Support\Ui\StatusCatalog::label('mark_type', 'NUMERIC') }}</option>
                                                                                <option value="INC" {{ old('mark_type') === 'INC' ? 'selected' : '' }}>{{ \App\Support\Ui\StatusCatalog::label('mark_type', 'INC') }}</option>
                                                                                <option value="DR" {{ old('mark_type') === 'DR' ? 'selected' : '' }}>{{ \App\Support\Ui\StatusCatalog::label('mark_type', 'DR') }}</option>
                                                                            </select>
                    
                                                                            @foreach ($activeFormula->components as $component)
                                                                                <label for="correction_scores_{{ $enrollment->enrollment_id }}_{{ $component['code'] }}">{{ $component['label'] }} (max {{ $component['maximum_score'] }})</label>
                                                                                <input id="correction_scores_{{ $enrollment->enrollment_id }}_{{ $component['code'] }}"
                                                                                       name="scores[{{ $component['code'] }}]"
                                                                                       type="number" step="0.00000001" min="0"
                                                                                       max="{{ $component['maximum_score'] }}"
                                                                                       value="{{ old('scores.'.$component['code']) }}" @if ($errors->has('scores')) aria-invalid="true" aria-describedby="form-errors" @endif>
                                                                            @endforeach
                    
                                                                            <p class="note">INC/DR transitions are held pending Registrar policy confirmation. Downgrades of a passing grade are blocked. The request route (pre-deadline vs post-deadline) is chosen from the server timestamp against the section window.</p>
                    
                                                                            <button type="submit" data-loading-label="Submitting request…">Submit correction request</button>
                                                                        </form>
                        </x-app-modal>
                    @endif
                @endforeach

                <script type="application/json" id="gradebook-config" data-gradebook-config nonce="{{ $cspNonce ?? '' }}">{!! json_encode([
                    'components' => array_map(static fn (array $component): array => [
                        'code' => (string) $component['code'],
                        'label' => (string) $component['label'],
                        'maximum_score' => (string) $component['maximum_score'],
                        'weight_percent' => (string) $component['weight_percent'],
                    ], $activeFormula->components),
                    'bands' => $gradeBands,
                    'converter_version' => $converterVersion,
                ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) !!}</script>
            </section>

            @push('scripts')
                @vite('resources/js/gradebook.js')
            @endpush
        @endif
    @endif
@endsection
