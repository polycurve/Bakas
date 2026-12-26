@extends('layouts.app')

@section('title', 'Gradebook · BAKAS')

@section('content')
    <h1>Gradebook — {{ $section->subject_code }} {{ $section->section_code }} ({{ $section->term_code }})</h1>

    <p class="note">Draft grading only. Submitted grades are locked and require the grade-change workflow.</p>

    <p><a href="{{ route('instructor.sections.formulas.index', $section->section_id) }}">Formula versions</a></p>

    @if (!$activeFormula)
        <p>No active formula version. Create a formula before encoding grades.</p>
    @else
        @if ($enrollments->isEmpty())
            <p>No students enrolled in this section.</p>
        @else
            <table>
                <thead>
                    <tr>
                        <th scope="col">Student</th>
                        <th scope="col">State</th>
                        <th scope="col">Mark</th>
                        <th scope="col">Raw %</th>
                        <th scope="col">Normalized %</th>
                        <th scope="col">SEAIT Grade</th>
                        <th scope="col">Draft form</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($enrollments as $enrollment)
                        <tr>
                            <td>{{ $enrollment->display_name }} ({{ $enrollment->student_number ?? '—' }})</td>
                            <td>@if ($enrollment->entry_state) <x-status-badge kind="entry_state" :value="$enrollment->entry_state" /> @else — @endif</td>
                            <td>@if ($enrollment->mark_type) <x-status-badge kind="mark_type" :value="$enrollment->mark_type" /> @else — @endif</td>
                            <td>{{ $enrollment->percentage_raw ?? '—' }}</td>
                            <td>{{ $enrollment->percentage_normalized ?? '—' }}</td>
                            <td>{{ $enrollment->seait_grade ?? '—' }}</td>
                            <td>
                                @if (($enrollment->entry_state === null || $enrollment->entry_state === 'DRAFT') && $activeFormula)
                                    <form method="POST"
                                          action="{{ $enrollment->grade_entry_id ? route('instructor.grade-entries.update', $enrollment->grade_entry_id) : route('instructor.grade-drafts.store', [$section->section_id, $enrollment->enrollment_id]) }}">
                                        @method('PUT')
                                        @csrf

                                        <label for="mark_type_{{ $enrollment->enrollment_id }}">Mark type</label>
                                        <select id="mark_type_{{ $enrollment->enrollment_id }}" name="mark_type">
                                            <option value="NUMERIC" {{ old('mark_type', $enrollment->mark_type ?? 'NUMERIC') === 'NUMERIC' ? 'selected' : '' }}>{{ \App\Support\Ui\StatusCatalog::label('mark_type', 'NUMERIC') }}</option>
                                            <option value="INC" {{ old('mark_type', $enrollment->mark_type ?? 'NUMERIC') === 'INC' ? 'selected' : '' }}>{{ \App\Support\Ui\StatusCatalog::label('mark_type', 'INC') }}</option>
                                            <option value="DR" {{ old('mark_type', $enrollment->mark_type ?? 'NUMERIC') === 'DR' ? 'selected' : '' }}>{{ \App\Support\Ui\StatusCatalog::label('mark_type', 'DR') }}</option>
                                        </select>

                                        @foreach ($activeFormula->components as $component)
                                            <label for="scores_{{ $enrollment->enrollment_id }}_{{ $component['code'] }}">{{ $component['label'] }} (max {{ $component['maximum_score'] }}, weight {{ $component['weight_percent'] }}%)</label>
                                            <input id="scores_{{ $enrollment->enrollment_id }}_{{ $component['code'] }}"
                                                   name="scores[{{ $component['code'] }}]"
                                                   type="number" step="0.00000001" min="0"
                                                   max="{{ $component['maximum_score'] }}"
                                                   value="{{ old('scores.'.$component['code'], $enrollment->component_scores[$component['code']] ?? '') }}">
                                        @endforeach

                                        <p class="note">INC/DR marks store no numeric percentage.</p>

                                        <button type="submit">Save draft</button>
                                    </form>
                                @elseif ($enrollment->entry_state !== null)
                                    <span>Locked <x-status-badge kind="entry_state" :value="$enrollment->entry_state" /></span>

                                    @if (in_array($enrollment->entry_state, ['SUBMITTED', 'FINAL'], true) && $enrollment->grade_entry_id)
                                        <details>
                                            <summary>Request correction</summary>

                                            <form method="POST" enctype="multipart/form-data" action="{{ route('instructor.change-requests.store', $enrollment->grade_entry_id) }}">
                                                @csrf

                                                <label for="reason_code_{{ $enrollment->enrollment_id }}">Reason code</label>
                                                <select id="reason_code_{{ $enrollment->enrollment_id }}" name="reason_code" required>
                                                    <option value="COMPUTATION_ERROR" {{ old('reason_code') === 'COMPUTATION_ERROR' ? 'selected' : '' }}>{{ \App\Support\Ui\StatusCatalog::label('reason_code', 'COMPUTATION_ERROR') }}</option>
                                                    <option value="MISSING_COMPONENT" {{ old('reason_code') === 'MISSING_COMPONENT' ? 'selected' : '' }}>{{ \App\Support\Ui\StatusCatalog::label('reason_code', 'MISSING_COMPONENT') }}</option>
                                                    <option value="CLERICAL_ERROR" {{ old('reason_code') === 'CLERICAL_ERROR' ? 'selected' : '' }}>{{ \App\Support\Ui\StatusCatalog::label('reason_code', 'CLERICAL_ERROR') }}</option>
                                                    <option value="OTHER" {{ old('reason_code') === 'OTHER' ? 'selected' : '' }}>{{ \App\Support\Ui\StatusCatalog::label('reason_code', 'OTHER') }}</option>
                                                </select>

                                                <label for="reason_text_{{ $enrollment->enrollment_id }}">Reason</label>
                                                <textarea id="reason_text_{{ $enrollment->enrollment_id }}" name="reason_text" required maxlength="2000">{{ old('reason_text') }}</textarea>

                                                <label for="evidence_reference_{{ $enrollment->enrollment_id }}">Evidence reference (optional)</label>
                                                <input id="evidence_reference_{{ $enrollment->enrollment_id }}" name="evidence_reference" type="text" maxlength="500" value="{{ old('evidence_reference') }}">

                                                <label for="evidence_file_{{ $enrollment->enrollment_id }}">Evidence file (optional: PDF, JPG, PNG; max 5 MB)</label>
                                                <input id="evidence_file_{{ $enrollment->enrollment_id }}" name="evidence_file" type="file" accept=".pdf,.jpg,.jpeg,.png">

                                                <label for="mark_type_{{ $enrollment->enrollment_id }}">Proposed mark type</label>
                                                <select id="mark_type_{{ $enrollment->enrollment_id }}" name="mark_type" required>
                                                    <option value="NUMERIC" {{ old('mark_type', 'NUMERIC') === 'NUMERIC' ? 'selected' : '' }}>{{ \App\Support\Ui\StatusCatalog::label('mark_type', 'NUMERIC') }}</option>
                                                    <option value="INC" {{ old('mark_type') === 'INC' ? 'selected' : '' }}>{{ \App\Support\Ui\StatusCatalog::label('mark_type', 'INC') }}</option>
                                                    <option value="DR" {{ old('mark_type') === 'DR' ? 'selected' : '' }}>{{ \App\Support\Ui\StatusCatalog::label('mark_type', 'DR') }}</option>
                                                </select>

                                                @if ($activeFormula)
                                                    @foreach ($activeFormula->components as $component)
                                                        <label for="scores_{{ $enrollment->enrollment_id }}_{{ $component['code'] }}">{{ $component['label'] }} (max {{ $component['maximum_score'] }})</label>
                                                        <input id="scores_{{ $enrollment->enrollment_id }}_{{ $component['code'] }}"
                                                               name="scores[{{ $component['code'] }}]"
                                                               type="number" step="0.00000001" min="0"
                                                               max="{{ $component['maximum_score'] }}"
                                                               value="{{ old('scores.'.$component['code']) }}">
                                                    @endforeach
                                                @endif

                                                <p class="note">INC/DR transitions are held pending Registrar policy confirmation. Downgrades of a passing grade are blocked. The request route (pre-deadline vs post-deadline) is chosen from the server timestamp against the section window.</p>

                                                <button type="submit">Submit correction request</button>
                                            </form>
                                        </details>
                                    @endif
                                @else
                                    <span>Create a formula to encode grades.</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    @endif

    @if ($activeFormula)
        <section class="panel" aria-labelledby="submit-heading">
            <h2 id="submit-heading">Submit grade sheet</h2>
            <p class="note">
                Submission locks every draft grade in this section and appends one tamper-evident ledger event per grade entry in a single transaction.
                It requires a fresh 6-digit TOTP code. After submission, changes require the grade-change workflow.
            </p>
            <form method="POST" action="{{ route('instructor.sections.submit', $section->section_id) }}">
                @csrf
                <label for="attestation">Attestation</label>
                <textarea id="attestation" name="attestation" rows="3" required maxlength="500">{{ old('attestation') }}</textarea>
                <label for="totp_code">Authentication code (fresh 6-digit TOTP)</label>
                <input id="totp_code" name="totp_code" type="text" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" required>
                <button type="submit">Submit and lock grades</button>
            </form>
        </section>
    @endif
@endsection
