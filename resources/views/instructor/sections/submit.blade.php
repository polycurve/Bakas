@extends('layouts.app')

@section('title', 'Review and attest grade sheet · BAKAS')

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
            <h1>Review and attest grade sheet</h1>
            <p class="page-subtitle">
                {{ $sectionLabel }} ({{ $section->term_code }}):
                section status <x-status-badge kind="section_status" :value="$section->section_status" />
            </p>
        </div>
    </div>

    @if ($activeFormula === null)
        <section class="panel">
        <div class="empty-state">
            <span class="empty-icon" aria-hidden="true"><x-icon name="list-checks" :size="24" /></span>
            <div>
                <p class="empty-title">No active formula version exists for this section.</p>
                <p class="note">Create a formula before submitting grades.</p>
            </div>
        </div>
        </section>
    @else
        <section class="panel" aria-labelledby="roster-summary-heading">
            <h2 id="roster-summary-heading">Roster summary</h2>

            <dl class="meta">
                <dt>Formula version</dt>
                <dd>{{ $activeFormula->formula_name }} (version {{ $activeFormula->version_no }})</dd>
                <dt>Submission deadline</dt>
                <dd><x-human-date :value="$section->grade_submission_deadline_utc" :relative="true" /></dd>
                <dt>Late-change cutoff</dt>
                <dd><x-human-date :value="$section->late_change_cutoff_utc" :relative="true" /></dd>
            </dl>

            @include('partials.timezone-note')

            <ul class="stat-grid">
                <li class="stat-card">
                    <span class="stat-value">{{ $enrolledCount }}</span>
                    <span class="stat-label">Enrolled students</span>
                </li>
                <li class="stat-card">
                    <span class="stat-value">{{ $missingCount }}</span>
                    <span class="stat-label">Missing entries</span>
                </li>
                <li class="stat-card">
                    <span class="stat-value">{{ $draftCount }}</span>
                    <span class="stat-label">Draft entries</span>
                </li>
                <li class="stat-card">
                    <span class="stat-value">{{ $submittedCount }}</span>
                    <span class="stat-label">Submitted or final entries</span>
                </li>
            </ul>

            @if ($roster->isEmpty())
                <div class="empty-state">
                    <span class="empty-icon" aria-hidden="true"><x-icon name="users" :size="24" /></span>
                    <div>
                        <p class="empty-title">No enrolled students in this section.</p>
                    </div>
                </div>
            @else
                <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th scope="col">Student</th>
                            <th scope="col">Entry state</th>
                            <th scope="col">Mark type</th>
                            <th scope="col">Normalized %</th>
                            <th scope="col">Grade</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($roster as $row)
                            <tr>
                                <td>{{ $row->display_name }} ({{ $row->student_number ?? '—' }})</td>
                                <td>
                                    @if ($row->entry_state === null)
                                        <span class="note">Not started</span>
                                    @else
                                        <x-status-badge kind="entry_state" :value="$row->entry_state" />
                                    @endif
                                </td>
                                <td>@if ($row->mark_type) <x-status-badge kind="mark_type" :value="$row->mark_type" /> @else — @endif</td>
                                <td class="col-num">{{ \App\Support\Ui\NumberFormat::normalizedPercent($row->percentage_normalized) }}</td>
                                <td class="col-num">{{ \App\Support\Ui\NumberFormat::grade($row->seait_grade) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                </div>
            @endif

            @if ($missingCount > 0)
                <p class="note">
                    Every enrolled student must have a grade entry before submission.
                    Missing entries: {{ $missingCount }}.
                </p>
            @endif
            @if ($draftCount > 0)
                <p class="note">
                    Draft entries will be locked and submitted: {{ $draftCount }}.
                </p>
            @endif
        </section>

        @if (! empty($attendanceWarnings))
            <section class="panel attendance-warning-callout" data-attendance-warning-callout role="region" aria-labelledby="attendance-warning-heading">
                <h2 id="attendance-warning-heading"><x-icon name="triangle-alert" :size="20" />Attendance review warning (non-graded, §7.1.3 &amp; §7.3)</h2>
                <p class="note">
                    The following student(s) have incurred <strong>20% or more</strong> absences (including tardiness equivalents) without an approved College Dean exemption (§7.1.3).
                    This callout is a <strong>warning only</strong>: submitting preserves your recorded academic grades and never auto-changes any grade to 5.0 (§7.3).
                </p>
                <div class="table-wrap">
                    <table>
                        <thead>
                            <tr>
                                <th scope="col">Student</th>
                                <th scope="col" class="col-num">Abs. / Total</th>
                                <th scope="col" class="col-num">Abs. %</th>
                                <th scope="col">Exemption</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($attendanceWarnings as $warn)
                                <tr>
                                    <td>{{ $warn->display_name }} ({{ $warn->student_number ?? '—' }})</td>
                                    <td class="col-num">{{ $warn->attendance['effective_absent_hours'] }} / {{ $warn->attendance['total_class_hours'] }}</td>
                                    <td class="col-num"><span class="badge badge--{{ $warn->attendance['status_tone'] }}">{{ $warn->attendance['absence_percent'] }}%</span></td>
                                    <td><x-status-badge kind="attendance_exemption_status" :value="$warn->attendance_exemption_status" /></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <p class="note"><a href="{{ route('instructor.sections.attendance.index', $section->section_id) }}">Open Attendance page to update hours or request a College Dean exemption</a>.</p>
            </section>
        @endif

        <section class="panel" aria-labelledby="attestation-heading">
            <h2 id="attestation-heading">Attestation</h2>

            <p class="note">
                Submission locks every draft grade in this section and appends one tamper-evident ledger event
                per grade entry in a single transaction. It requires a fresh 6-digit TOTP code. After submission,
                changes require the grade-change workflow.
            </p>

            <form method="POST" action="{{ route('instructor.sections.submit', $section->section_id) }}" data-loading-message="Submitting and locking the grade sheet, please wait.">
                @csrf

                <label for="attestation">Attestation</label>
                <textarea id="attestation" name="attestation" rows="3" required maxlength="500" @if ($errors->has('attestation')) aria-invalid="true" aria-describedby="form-errors" @endif>{{ old('attestation') }}</textarea>

                <label for="totp_code">Authentication code (fresh 6-digit TOTP)</label>
                <input id="totp_code" name="totp_code" type="text" inputmode="numeric" pattern="\s*([0-9]\s*){6}" maxlength="16" autocomplete="one-time-code" required @if ($errors->has('totp_code')) aria-invalid="true" aria-describedby="form-errors" @endif>

                <button type="submit" data-loading-label="Submitting grade sheet…">Submit and lock grades</button>
            </form>
        </section>
    @endif

    <p class="note"><a href="{{ route('instructor.sections.gradebook', $section->section_id) }}">Back to gradebook</a></p>
@endsection
