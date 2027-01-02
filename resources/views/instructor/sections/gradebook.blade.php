@extends('layouts.app')

@section('title', 'Gradebook · BAKAS')

@section('content')
    @php
        $subjectCode = (string) $section->subject_code;
        $sectionCode = (string) $section->section_code;
        $sectionLabel = preg_match('/^'.preg_quote($subjectCode, '/').'(?:[\s\-_\/]|$)/i', $sectionCode) === 1
            ? $sectionCode
            : trim($subjectCode.' '.$sectionCode);
    @endphp
    <div class="page-head">
        <div>
            <h1>Gradebook: {{ $sectionLabel }} ({{ $section->term_code }})</h1>
            <p class="page-subtitle">Draft grading only. Submitted grades are locked and require the grade-change workflow.</p>
        </div>
    </div>

    <div class="gradebook-head">
        <div>
            <p class="gradebook-links">
                <a href="{{ route('instructor.sections.formulas.index', $section->section_id) }}"><x-icon name="list-checks" :size="16" />Formula versions</a>
                <a href="{{ route('instructor.sections.attendance.index', $section->section_id) }}"><x-icon name="calendar-clock" :size="16" />Attendance (non-graded)</a>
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

                @if ($activeFormula->is_v2 ?? false)
                    @include('instructor.sections.partials.gradebook-v2')
                @else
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
                                <th scope="col" class="attendance-band" title="Non-graded attendance summary (SEAIT Handbook §7.3)">Attendance (non-graded, §7.3)</th>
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
                                <tr data-gradebook-row data-enrollment-id="{{ $enrollment->enrollment_id }}" data-editable="{{ $editable ? '1' : '0' }}" data-row-version-hex="{{ $enrollment->row_version_hex ?? '' }}">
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
                                    <td data-label="Attendance (non-graded, §7.3)" class="attendance-summary-cell">
                                        @php($att = $enrollment->attendance)
                                        <span class="att-pct">{{ $att['absence_percent'] !== null ? $att['absence_percent'].'%' : '—' }}</span>
                                        <span class="badge badge--{{ $att['status_tone'] }}">{{ $att['status_label'] }}</span>
                                    </td>
                                    <td data-label="Actions" class="actions-cell">
                                        @if ($editable)
                                            <form id="{{ $formId }}" method="POST" action="{{ $formAction }}" class="draft-form" data-gradebook-form>
                                                @method('PUT')
                                                @csrf
                                                <input type="hidden" name="row_version_hex" value="{{ $enrollment->row_version_hex ?? '' }}" data-row-version>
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
                @endif

                @foreach ($enrollments as $enrollment)
                    @if (in_array($enrollment->entry_state, ['SUBMITTED', 'FINAL'], true) && $enrollment->grade_entry_id)
                        @include('instructor.sections.partials.correction-modal')
                    @endif
                @endforeach

                <script type="application/json" id="gradebook-config" data-gradebook-config nonce="{{ $cspNonce ?? '' }}">{!! json_encode([
                    'formula_type' => (string) ($activeFormula->formula_type ?? \App\Support\Grades\FormulaEngine::FORMULA_TYPE),
                    'is_v2' => (bool) ($activeFormula->is_v2 ?? false),
                    'section_id' => (int) $section->section_id,
                    'batch_draft_url' => route('instructor.grade-drafts.batch', $section->section_id),
                    'csrf_token' => csrf_token(),
                    'components' => array_map(static function (array $component) use ($activeFormula): array {
                        if ($activeFormula->is_v2 ?? false) {
                            return [
                                'code' => (string) $component['code'],
                                'label' => (string) $component['label'],
                                'weight_percent' => (string) $component['weight_percent'],
                                'aggregation' => (string) ($component['aggregation'] ?? 'TOTAL_POINTS'),
                                'items' => array_map(static fn (array $item): array => [
                                    'code' => (string) $item['code'],
                                    'label' => (string) $item['label'],
                                    'maximum_score' => (string) $item['maximum_score'],
                                ], is_array($component['items'] ?? null) ? $component['items'] : []),
                            ];
                        }

                        return [
                            'code' => (string) $component['code'],
                            'label' => (string) $component['label'],
                            'maximum_score' => (string) $component['maximum_score'],
                            'weight_percent' => (string) $component['weight_percent'],
                        ];
                    }, $activeFormula->components),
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
