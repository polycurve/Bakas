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
                            <td>{{ $enrollment->entry_state ?? '—' }}</td>
                            <td>{{ $enrollment->mark_type ?? '—' }}</td>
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
                                            <option value="NUMERIC" {{ old('mark_type', $enrollment->mark_type ?? 'NUMERIC') === 'NUMERIC' ? 'selected' : '' }}>NUMERIC</option>
                                            <option value="INC" {{ old('mark_type', $enrollment->mark_type ?? 'NUMERIC') === 'INC' ? 'selected' : '' }}>INC</option>
                                            <option value="DR" {{ old('mark_type', $enrollment->mark_type ?? 'NUMERIC') === 'DR' ? 'selected' : '' }}>DR</option>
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
                                    <span>Locked ({{ $enrollment->entry_state }})</span>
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
