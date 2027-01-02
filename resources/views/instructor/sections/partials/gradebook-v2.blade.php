{{-- Two-tier grouped multi-item spreadsheet grid (Excel Gradebook Batch C-2).
     Expects: $section, $activeFormula, $enrollments, $sectionLocked, $errors. --}}
<div class="grid-toolbar" data-grid-toolbar>
    @if (! ($sectionLocked ?? false))
        <div class="grid-toolbar-group" role="group" aria-label="Grid editing actions">
            <button type="button" class="btn-secondary btn-sm" data-expand-all>Expand all</button>
            <button type="button" class="btn-secondary btn-sm" data-collapse-all>Collapse all</button>
            <button type="button" class="btn-secondary btn-sm" data-fill-down title="Copy active cell value down this column (Ctrl+D)">Fill down (Ctrl+D)</button>
            <button type="button" class="btn-secondary btn-sm" data-fill-ungraded>Fill ungraded as 0</button>
        </div>
    @else
        <div class="grid-toolbar-group" role="group" aria-label="Category view controls">
            <button type="button" class="btn-secondary btn-sm" data-expand-all>Expand all</button>
            <button type="button" class="btn-secondary btn-sm" data-collapse-all>Collapse all</button>
        </div>
    @endif
    <div class="grid-legend" aria-label="Cell status codes">
        <span class="grid-legend-item"><span class="item-pill item-pill--missing">M</span> Missing (blocks submit)</span>
        <span class="grid-legend-item"><span class="item-pill item-pill--excused">EX</span> Excused</span>
        <span class="grid-legend-item"><span class="item-pill item-pill--blank">Blank</span> Unscored (blocks submit)</span>
    </div>
</div>

<p class="sr-only" role="status" aria-live="polite" data-grid-announce></p>

<div class="conflict-banner" data-conflict-banner hidden role="alert">
    <x-icon name="shield-alert" :size="20" />
    <div>
        <p class="empty-title">Changes conflict with a newer save.</p>
        <p class="note" data-conflict-text>One or more rows were changed in another tab or window. Reload to continue without overwriting newer data.</p>
    </div>
    <button type="button" class="btn-secondary btn-sm" data-conflict-reload>Reload gradebook</button>
</div>

<div class="mobile-cat-tabs" data-mobile-category-tabs role="tablist" aria-label="Filter gradebook category on small screens">
    <button type="button" role="tab" aria-selected="true" class="mobile-cat-tab is-active" data-mobile-cat="ALL">All</button>
    @foreach ($activeFormula->components as $component)
        <button type="button" role="tab" aria-selected="false" class="mobile-cat-tab" data-mobile-cat="{{ $component['code'] }}">{{ $component['label'] }}</button>
    @endforeach
    <button type="button" role="tab" aria-selected="false" class="mobile-cat-tab" data-mobile-cat="TOTALS">Totals</button>
</div>

<div class="gradebook-wrap" tabindex="0" role="region" aria-label="Multi-item gradebook grid scroll area" data-v2-grid-wrap>
    <table class="gradebook-table gradebook-table--v2" data-gradebook-grid data-grid-v2="1">
        <thead>
            <tr class="thead-tier-1">
                <th scope="col" rowspan="2" class="sticky-col" id="col-student">Student</th>
                <th scope="col" rowspan="2" id="col-state">State</th>
                <th scope="col" rowspan="2" id="col-mark">Mark</th>
                @foreach ($activeFormula->components as $catIndex => $component)
                    @php
                        $catCode = (string) $component['code'];
                        $catItems = is_array($component['items'] ?? null) ? $component['items'] : [];
                        $catTone = 'cat-tone-'.($catIndex % 4);
                    @endphp
                    <th scope="colgroup"
                        colspan="{{ count($catItems) + 1 }}"
                        class="cat-band {{ $catTone }}"
                        id="cat-{{ $catCode }}"
                        data-cat-header="{{ $catCode }}"
                        data-cat-full-colspan="{{ count($catItems) + 1 }}">
                        <button type="button"
                                class="cat-toggle"
                                data-category-toggle="{{ $catCode }}"
                                aria-expanded="true"
                                aria-label="Toggle {{ $component['label'] }} item columns">
                            <span class="cat-toggle-chevron" aria-hidden="true">▾</span>
                            <span>{{ $component['label'] }}</span>
                            <span class="th-weight">{{ \App\Support\Ui\NumberFormat::weight($component['weight_percent']) }}</span>
                        </button>
                    </th>
                @endforeach
                <th scope="colgroup" colspan="3" class="computed-band" id="cat-COMPUTED" data-cat-header="COMPUTED">Computed</th>
                <th scope="colgroup" colspan="2" class="attendance-band" id="cat-ATTENDANCE" data-cat-header="ATTENDANCE">Attendance (non-graded, §7.3)</th>
                <th scope="col" rowspan="2" class="actions-col" id="col-actions">Actions</th>
            </tr>
            <tr class="thead-tier-2">
                @foreach ($activeFormula->components as $catIndex => $component)
                    @php
                        $catCode = (string) $component['code'];
                        $catItems = is_array($component['items'] ?? null) ? $component['items'] : [];
                        $catTone = 'cat-tone-'.($catIndex % 4);
                    @endphp
                    @foreach ($catItems as $item)
                        @php
                            $itemCode = (string) $item['code'];
                            $itemMax = \App\Support\Ui\NumberFormat::decimal((string) $item['maximum_score'], 2);
                        @endphp
                        <th scope="col"
                            class="item-col-head {{ $catTone }}"
                            id="item-{{ $itemCode }}"
                            data-cat-col="{{ $catCode }}"
                            title="{{ $item['label'] }} (max {{ $itemMax }})">
                            <span class="item-code">{{ $itemCode }}</span>
                            <span class="th-sub">/{{ rtrim(rtrim($itemMax, '0'), '.') }}</span>
                        </th>
                    @endforeach
                    <th scope="col"
                        class="col-num col-cat-sub {{ $catTone }}"
                        id="sub-{{ $catCode }}"
                        data-cat-sub="{{ $catCode }}"
                        title="{{ $component['label'] }} weighted subtotal">
                        Sub.
                    </th>
                @endforeach
                <th scope="col" class="col-num" id="col-raw" data-total-col="1">Raw %</th>
                <th scope="col" class="col-num" id="col-norm" data-total-col="1" title="Normalized percentage">Norm. %</th>
                <th scope="col" class="col-num" id="col-grade" data-total-col="1">Grade</th>
                <th scope="col" class="col-num" id="col-abs-pct" data-total-col="1" title="Effective absent hours / total class hours">Abs. %</th>
                <th scope="col" id="col-att-status" data-total-col="1">Status</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($enrollments as $enrollment)
                @php
                    $editable = ! ($sectionLocked ?? false) && ($enrollment->entry_state === null || $enrollment->entry_state === 'DRAFT');
                    $formId = 'draft-form-'.$enrollment->enrollment_id;
                    $formAction = $enrollment->grade_entry_id
                        ? route('instructor.grade-entries.update', $enrollment->grade_entry_id)
                        : route('instructor.grade-drafts.store', [$section->section_id, $enrollment->enrollment_id]);
                    $currentMark = $enrollment->mark_type ?? 'NUMERIC';
                    $scoresCategories = is_array($enrollment->component_scores['categories'] ?? null)
                        ? $enrollment->component_scores['categories']
                        : [];
                @endphp
                <tr data-gradebook-row
                    data-enrollment-id="{{ $enrollment->enrollment_id }}"
                    data-editable="{{ $editable ? '1' : '0' }}"
                    data-row-version-hex="{{ $enrollment->row_version_hex ?? '' }}">
                    <th scope="row" class="sticky-col student-cell" id="student-{{ $enrollment->enrollment_id }}">
                        <span class="student-name">{{ $enrollment->display_name }}</span>
                        <span class="student-number">{{ $enrollment->student_number ?? '—' }}</span>
                    </th>
                    <td data-label="State" headers="col-state student-{{ $enrollment->enrollment_id }}" class="mobile-meta-cell">
                        @if ($enrollment->entry_state)
                            <x-status-badge kind="entry_state" :value="$enrollment->entry_state" />
                        @else
                            <span class="muted">—</span>
                        @endif
                    </td>
                    <td data-label="Mark" headers="col-mark student-{{ $enrollment->enrollment_id }}" class="mobile-meta-cell">
                        @if ($editable)
                            <label class="sr-only" for="mark_type_{{ $enrollment->enrollment_id }}">Mark type for {{ $enrollment->display_name }}</label>
                            <select form="{{ $formId }}" id="mark_type_{{ $enrollment->enrollment_id }}" name="mark_type" data-mark-type>
                                <option value="NUMERIC" {{ $currentMark === 'NUMERIC' ? 'selected' : '' }}>{{ \App\Support\Ui\StatusCatalog::label('mark_type', 'NUMERIC') }}</option>
                                <option value="INC" {{ $currentMark === 'INC' ? 'selected' : '' }}>{{ \App\Support\Ui\StatusCatalog::label('mark_type', 'INC') }}</option>
                                <option value="DR" {{ $currentMark === 'DR' ? 'selected' : '' }}>{{ \App\Support\Ui\StatusCatalog::label('mark_type', 'DR') }}</option>
                            </select>
                        @elseif ($enrollment->mark_type)
                            <x-status-badge kind="mark_type" :value="$enrollment->mark_type" />
                        @else
                            <span class="muted">—</span>
                        @endif
                    </td>
                    @foreach ($activeFormula->components as $catIndex => $component)
                        @php
                            $catCode = (string) $component['code'];
                            $catItems = is_array($component['items'] ?? null) ? $component['items'] : [];
                            $catSaved = is_array($scoresCategories[$catCode]['items'] ?? null) ? $scoresCategories[$catCode]['items'] : [];
                        @endphp
                        @foreach ($catItems as $item)
                            @php
                                $itemCode = (string) $item['code'];
                                $itemLabel = (string) $item['label'];
                                $itemMax = (string) $item['maximum_score'];
                                $cell = is_array($catSaved[$itemCode] ?? null) ? $catSaved[$itemCode] : [];
                                $cellStatus = strtoupper((string) ($cell['status'] ?? 'UNSCORED'));
                                $cellScore = $cellStatus === 'SCORED' && isset($cell['score']) ? (string) $cell['score'] : '';
                                $cellNote = $cellStatus === 'EXCUSED' && isset($cell['note']) ? (string) $cell['note'] : '';
                                $displayValue = match ($cellStatus) {
                                    'MISSING' => 'M',
                                    'EXCUSED' => 'EX',
                                    'SCORED' => $cellScore,
                                    default => '',
                                };
                            @endphp
                            <td class="score-cell score-cell--v2"
                                data-label="{{ $component['label'] }}: {{ $itemLabel }} (/{{ rtrim(rtrim(\App\Support\Ui\NumberFormat::decimal($itemMax, 2), '0'), '.') }})"
                                data-cat-col="{{ $catCode }}"
                                data-item-status="{{ $cellStatus }}"
                                headers="cat-{{ $catCode }} item-{{ $itemCode }} student-{{ $enrollment->enrollment_id }}">
                                @if ($editable)
                                    <div class="v2-cell-inner">
                                        <label class="sr-only" for="item_{{ $enrollment->enrollment_id }}_{{ $itemCode }}">{{ $component['label'] }}, {{ $itemLabel }} (max {{ $itemMax }}), {{ $enrollment->display_name }}</label>
                                        <input form="{{ $formId }}"
                                               id="item_{{ $enrollment->enrollment_id }}_{{ $itemCode }}"
                                               type="text"
                                               inputmode="decimal"
                                               autocomplete="off"
                                               value="{{ $displayValue }}"
                                               placeholder="—"
                                               data-score-input
                                               data-v2-input="1"
                                               data-category-code="{{ $catCode }}"
                                               data-item-code="{{ $itemCode }}"
                                               data-item-label="{{ $itemLabel }}"
                                               data-max="{{ $itemMax }}"
                                               data-weight="{{ $component['weight_percent'] }}"
                                               aria-describedby="score-error-{{ $enrollment->enrollment_id }}-{{ $itemCode }}">
                                        <input type="hidden" form="{{ $formId }}" name="items[{{ $catCode }}][{{ $itemCode }}][status]" value="{{ $cellStatus }}" data-item-field="status">
                                        <input type="hidden" form="{{ $formId }}" name="items[{{ $catCode }}][{{ $itemCode }}][score]" value="{{ $cellScore }}" data-item-field="score">
                                        <input type="hidden" form="{{ $formId }}" name="items[{{ $catCode }}][{{ $itemCode }}][note]" value="{{ $cellNote }}" data-item-field="note">
                                        <span class="v2-cell-meta">
                                            @if ($cellStatus === 'MISSING')
                                                <span class="item-pill item-pill--missing" data-status-pill>M</span>
                                            @elseif ($cellStatus === 'EXCUSED')
                                                <span class="item-pill item-pill--excused" data-status-pill>EX</span>
                                            @else
                                                <span class="item-pill" data-status-pill hidden></span>
                                            @endif
                                            <button type="button"
                                                    class="excuse-note-trigger"
                                                    data-excuse-note-btn
                                                    aria-label="Excuse note for {{ $itemLabel }}, {{ $enrollment->display_name }}"
                                                    title="{{ $cellNote !== '' ? $cellNote : 'Add optional excuse note' }}"
                                                    @if ($cellStatus !== 'EXCUSED') hidden @endif>
                                                {{ $cellNote !== '' ? 'Note*' : 'Note' }}
                                            </button>
                                        </span>
                                    </div>
                                    <span class="cell-error" id="score-error-{{ $enrollment->enrollment_id }}-{{ $itemCode }}" data-cell-error role="alert"></span>
                                @else
                                    @if ($cellStatus === 'MISSING')
                                        <span class="item-pill item-pill--missing">M</span>
                                    @elseif ($cellStatus === 'EXCUSED')
                                        <span class="item-pill item-pill--excused" @if ($cellNote !== '') title="{{ $cellNote }}" @endif>EX</span>
                                    @elseif ($cellStatus === 'SCORED')
                                        <span class="locked-score">{{ \App\Support\Ui\NumberFormat::decimal($cellScore, 2) }}</span>
                                    @else
                                        <span class="muted">—</span>
                                    @endif
                                @endif
                            </td>
                        @endforeach
                        <td class="col-num col-cat-sub"
                            data-label="{{ $component['label'] }} subtotal"
                            data-cat-sub="{{ $catCode }}"
                            data-cat-sub-cell="{{ $catCode }}"
                            headers="cat-{{ $catCode }} sub-{{ $catCode }} student-{{ $enrollment->enrollment_id }}">
                            <span class="cat-sub-value" data-cat-sub-value>—</span>
                            <span class="cat-sub-detail" data-cat-sub-detail></span>
                        </td>
                    @endforeach
                    <td data-label="Raw %" data-total-col="1" headers="cat-COMPUTED col-raw student-{{ $enrollment->enrollment_id }}" class="col-num" data-preview-raw>{{ \App\Support\Ui\NumberFormat::rawPercent($enrollment->percentage_raw) }}</td>
                    <td data-label="Normalized %" data-total-col="1" headers="cat-COMPUTED col-norm student-{{ $enrollment->enrollment_id }}" class="col-num" data-preview-normalized>{{ \App\Support\Ui\NumberFormat::normalizedPercent($enrollment->percentage_normalized) }}</td>
                    <td data-label="Grade" data-total-col="1" headers="cat-COMPUTED col-grade student-{{ $enrollment->enrollment_id }}" class="col-num" data-preview-grade>{{ \App\Support\Ui\NumberFormat::grade($enrollment->seait_grade) }}</td>
                    @php($att = $enrollment->attendance)
                    <td data-label="Absence %" data-total-col="1" headers="cat-ATTENDANCE col-abs-pct student-{{ $enrollment->enrollment_id }}" class="col-num">{{ $att['absence_percent'] !== null ? $att['absence_percent'].'%' : '—' }}</td>
                    <td data-label="Attendance status" data-total-col="1" headers="cat-ATTENDANCE col-att-status student-{{ $enrollment->enrollment_id }}"><span class="badge badge--{{ $att['status_tone'] }}">{{ $att['status_label'] }}</span></td>
                    <td data-label="Actions" headers="col-actions student-{{ $enrollment->enrollment_id }}" class="actions-cell">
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
                            <span class="muted">—</span>
                        @endif
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>

@if (! ($sectionLocked ?? false))
    <x-app-modal id="fill-zero-modal" title="Fill ungraded and missing cells with 0?">
        <p data-fill-zero-summary>This action will set ungraded or missing cells in editable numeric rows to 0.</p>
        <p class="note">Excused cells and locked rows will not be changed. Changes save as draft immediately after confirmation.</p>
        <div class="modal-actions">
            <button type="button" class="button-danger" data-fill-zero-confirm>Fill with 0</button>
            <button type="button" class="btn-secondary" data-modal-close>Cancel</button>
        </div>
    </x-app-modal>

    <x-app-modal id="fill-down-modal" title="Overwrite existing scores below?">
        <p data-fill-down-summary>Some cells below already have values. Do you want to replace them?</p>
        <div class="modal-actions">
            <button type="button" class="btn-primary" data-fill-down-confirm>Overwrite cells</button>
            <button type="button" class="btn-secondary" data-modal-close>Cancel</button>
        </div>
    </x-app-modal>

    <x-app-modal id="excuse-note-modal" title="Optional excuse note">
        <p class="note" data-excuse-note-target>Add a short optional note (maximum 200 characters). Notes are excluded from grade calculations and student views.</p>
        <label for="excuse-note-input">Excuse note</label>
        <textarea id="excuse-note-input" rows="3" maxlength="200" data-excuse-note-input placeholder="e.g. Medical certificate submitted"></textarea>
        <div class="modal-actions">
            <button type="button" data-excuse-note-save>Save note</button>
            <button type="button" class="btn-secondary" data-excuse-note-clear>Clear</button>
            <button type="button" class="btn-secondary" data-modal-close>Cancel</button>
        </div>
    </x-app-modal>
@endif
