@extends('layouts.app')

@section('title', 'Attendance (non-graded) · BAKAS')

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
            <h1>Attendance: {{ $sectionLabel }} ({{ $section->term_code }})</h1>
            <p class="page-subtitle">Non-graded semester attendance summary. Completely separate from grade computation and sealed ledger hashes.</p>
        </div>
    </div>

    <div class="gradebook-head">
        <p class="gradebook-links">
            <a href="{{ route('instructor.sections.gradebook', $section->section_id) }}"><x-icon name="table-2" :size="16" />Back to gradebook</a>
            <a href="{{ route('instructor.sections.submit.review', $section->section_id) }}"><x-icon name="badge-check" :size="16" />Review and submit grade sheet</a>
        </p>
    </div>

    <section class="panel" aria-labelledby="attendance-policy-heading">
        <h2 id="attendance-policy-heading">Policy notice (SEAIT Student Handbook 2026)</h2>
        <p class="note">
            <strong>§7.1.3 (Maximum Allowable Absences):</strong> A student incurring absences (including absences converted from tardiness per §7.1.1) in <strong>20% or more</strong> of total class hours is flagged for review. A faculty member may request an exemption, subject to the <strong>College Dean's approval</strong>.
        </p>
        <p class="note">
            <strong>§7.3 (No Grade Adjustments):</strong> Attendance is strictly non-graded. It never adds or deducts points from component scores, normalized percentages, final grades, or sealed grade content hashes.
        </p>
    </section>

    <section class="panel" aria-labelledby="total-hours-heading">
        <h2 id="total-hours-heading">Section total class hours</h2>
        <form method="POST" action="{{ route('instructor.sections.attendance.hours', $section->section_id) }}" class="form-inline" data-loading-message="Saving section total class hours, please wait.">
            @csrf
            @method('PUT')
            <div class="field">
                <label for="total_class_hours">Total semester class hours</label>
                <input id="total_class_hours"
                       name="total_class_hours"
                       type="number"
                       step="0.01"
                       min="0.01"
                       max="9999.99"
                       value="{{ old('total_class_hours', $section->total_class_hours !== null ? number_format((float) $section->total_class_hours, 2, '.', '') : '') }}"
                       placeholder="e.g. 54.00"
                       @if ($errors->has('total_class_hours')) aria-invalid="true" aria-describedby="form-errors" @endif>
            </div>
            <button type="submit" data-loading-label="Saving hours…"><x-icon name="save" :size="16" />Save total hours</button>
        </form>
        @if ($section->total_class_hours === null)
            <p class="note">Set total class hours to enable exact ≥20% absence percentage calculations.</p>
        @endif

        <ul class="stat-grid">
            <li class="stat-card">
                <span class="stat-value">{{ $enrollments->count() }}</span>
                <span class="stat-label">Students</span>
            </li>
            <li class="stat-card">
                <span class="stat-value">{{ $flaggedCount }}</span>
                <span class="stat-label">Active ≥20% flags</span>
            </li>
            <li class="stat-card">
                <span class="stat-value">{{ $requestedCount }}</span>
                <span class="stat-label">Pending Dean requests</span>
            </li>
            <li class="stat-card">
                <span class="stat-value">{{ $exemptedCount }}</span>
                <span class="stat-label">Dean-exempted</span>
            </li>
        </ul>
    </section>

    <section class="panel" aria-labelledby="attendance-roster-heading">
        <h2 id="attendance-roster-heading">Student attendance summaries (non-graded, §7.3)</h2>

        @if ($enrollments->isEmpty())
            <div class="empty-state">
                <span class="empty-icon" aria-hidden="true"><x-icon name="users" :size="24" /></span>
                <div>
                    <p class="empty-title">No students enrolled in this section.</p>
                </div>
            </div>
        @else
            <div class="table-wrap attendance-table-wrap" tabindex="0" role="region" aria-label="Attendance summary table">
                <table>
                    <thead>
                        <tr>
                            <th scope="col">Student</th>
                            <th scope="col">Direct absent hrs</th>
                            <th scope="col">Tardy eq. absent hrs</th>
                            <th scope="col" class="col-num">Total abs.</th>
                            <th scope="col" class="col-num">Abs. %</th>
                            <th scope="col">Attendance status</th>
                            <th scope="col">Exemption</th>
                            <th scope="col" class="actions-col">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($enrollments as $row)
                            @php
                                $att = $row->attendance;
                                $formId = 'attendance-form-'.$row->enrollment_id;
                            @endphp
                            <tr data-attendance-row data-enrollment-id="{{ $row->enrollment_id }}">
                                <th scope="row" class="student-cell">
                                    <span class="student-name">{{ $row->display_name }}</span>
                                    <span class="student-number">{{ $row->student_number ?? '—' }}</span>
                                </th>
                                <td>
                                    <label class="sr-only" for="absent_hours_{{ $row->enrollment_id }}">Direct absent hours for {{ $row->display_name }}</label>
                                    <input form="{{ $formId }}"
                                           id="absent_hours_{{ $row->enrollment_id }}"
                                           name="absent_hours"
                                           type="number"
                                           step="0.01"
                                           min="0"
                                           max="9999.99"
                                           required
                                           value="{{ $att['absent_hours'] }}"
                                           class="input-compact">
                                </td>
                                <td>
                                    <label class="sr-only" for="tardy_absent_hours_{{ $row->enrollment_id }}">Tardy-equivalent absent hours for {{ $row->display_name }}</label>
                                    <input form="{{ $formId }}"
                                           id="tardy_absent_hours_{{ $row->enrollment_id }}"
                                           name="tardy_absent_hours"
                                           type="number"
                                           step="0.01"
                                           min="0"
                                           max="9999.99"
                                           required
                                           value="{{ $att['tardy_absent_hours'] }}"
                                           class="input-compact">
                                </td>
                                <td class="col-num">{{ $att['effective_absent_hours'] }}</td>
                                <td class="col-num">{{ $att['absence_percent'] !== null ? $att['absence_percent'].'%' : '—' }}</td>
                                <td>
                                    <span class="badge badge--{{ $att['status_tone'] }}">{{ $att['status_label'] }}</span>
                                </td>
                                <td>
                                    <x-status-badge kind="attendance_exemption_status" :value="$row->attendance_exemption_status" />
                                    @if ($row->attendance_exemption_reason)
                                        <p class="note">{{ $row->attendance_exemption_reason }}</p>
                                    @endif
                                    @if ($row->decided_by_name)
                                        <p class="note">Decided by {{ $row->decided_by_name }}</p>
                                    @endif
                                </td>
                                <td class="actions-cell">
                                    <div class="attendance-row-actions">
                                        <form id="{{ $formId }}" method="POST" action="{{ route('instructor.sections.attendance.update', [$section->section_id, $row->enrollment_id]) }}" class="draft-form" data-loading-message="Saving attendance summary, please wait.">
                                            @csrf
                                            @method('PUT')
                                            <button type="submit" class="btn-sm" data-loading-label="Saving…"><x-icon name="save" :size="16" />Save hours</button>
                                        </form>
                                        @if ($row->attendance_exemption_status !== 'APPROVED')
                                            <button type="button" class="btn-secondary btn-sm" data-modal-open="exemption-modal-{{ $row->enrollment_id }}">Request Dean exemption</button>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @foreach ($enrollments as $row)
                @if ($row->attendance_exemption_status !== 'APPROVED')
                    <x-app-modal id="exemption-modal-{{ $row->enrollment_id }}" title="Request Dean attendance exemption">
                        <p class="note">
                            Submit an exemption request for <strong>{{ $row->display_name }}</strong> under SEAIT Student Handbook 2026 §7.1.3. The College Dean must approve this request with fresh TOTP. Academic grades are never changed by attendance exemptions (§7.3).
                        </p>
                        @if ($section->college_dean_user_id === null)
                            <p class="note"><strong>Note:</strong> No College Dean is currently assigned to this section. The request will remain visible in the department Dean's queue until assigned.</p>
                        @endif
                        <form method="POST" action="{{ route('instructor.sections.attendance.request-exemption', [$section->section_id, $row->enrollment_id]) }}" data-loading-message="Sending exemption request to the College Dean, please wait.">
                            @csrf
                            <label for="exemption_reason_{{ $row->enrollment_id }}">Justification / supporting details</label>
                            <textarea id="exemption_reason_{{ $row->enrollment_id }}" name="reason" rows="3" maxlength="500" required placeholder="e.g. Medical leave with clinic certification"></textarea>
                            <div class="modal-actions">
                                <button type="submit" data-loading-label="Sending request…">Submit request</button>
                                <button type="button" class="btn-secondary" data-modal-close>Cancel</button>
                            </div>
                        </form>
                    </x-app-modal>
                @endif
            @endforeach
        @endif
    </section>
@endsection
