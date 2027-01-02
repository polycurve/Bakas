@extends('layouts.app')

@section('title', 'Deadlines and INC register · BAKAS')

@section('content')
    <div class="page-head">
        <div>
            <h1>{{ $title }}</h1>
            <p class="page-subtitle">{{ $scopeNote }} Alert-only view: late markers are derived from recorded
            timestamps; this page never converts marks or changes grades.</p>
        </div>
    </div>

    <section class="panel" aria-labelledby="section-deadlines-heading">
        <h2 id="section-deadlines-heading">Section deadlines</h2>

        @if ($sections->isEmpty())
            <div class="empty-state">
                <span class="empty-icon" aria-hidden="true"><x-icon name="calendar-clock" :size="24" /></span>
                <div>
                    <p class="empty-title">No sections in scope.</p>
                </div>
            </div>
        @else
            @include('partials.timezone-note')
            <div class="table-wrap">
            <table>
                <caption class="note">Official grade-submission deadlines with enrollment and grade-entry counts.</caption>
                <thead>
                    <tr>
                        <th scope="col">Section</th>
                        <th scope="col">Subject / Term</th>
                        <th scope="col">Instructor</th>
                        <th scope="col">Submission deadline</th>
                        <th scope="col">Late-change cutoff</th>
                        <th scope="col">Status</th>
                        <th scope="col" class="col-num">Enrolled / Draft / Submitted</th>
                        <th scope="col" class="col-num">INC / DR</th>
                        <th scope="col" class="col-num">Attendance flags</th>
                        <th scope="col">Alert</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($sections as $section)
                        <tr>
                            <td class="col-nowrap">{{ $section->section_code }} <x-status-badge kind="section_status" :value="$section->section_status" /></td>
                            <td class="col-nowrap">{{ $section->subject_code }} / {{ $section->term_code }}</td>
                            <td class="col-title" title="{{ $section->instructor_name }}">{{ $section->instructor_name }}</td>
                            <td class="col-nowrap"><x-human-date :value="$section->grade_submission_deadline_utc" :relative="true" /></td>
                            <td class="col-nowrap"><x-human-date :value="$section->late_change_cutoff_utc" :relative="true" /></td>
                            <td><x-status-badge kind="deadline_status" :value="$section->deadline_status" /></td>
                            <td class="col-num">{{ $section->enrolled_count }} / {{ $section->draft_count }} / {{ $section->submitted_count }}</td>
                            <td class="col-num">{{ $section->inc_count }} / {{ $section->dr_count }}</td>
                            <td class="col-num">
                                @if ($section->attendance_flag_count > 0)
                                    <span class="badge badge--danger">{{ $section->attendance_flag_count }} ≥20% flagged</span>
                                @else
                                    0
                                @endif
                                @if ($section->attendance_exempted_count > 0)
                                    <span class="note">({{ $section->attendance_exempted_count }} exempted)</span>
                                @endif
                            </td>
                            <td>
                                @if ($section->late_submitted_count > 0)
                                    Late submissions recorded ({{ $section->late_submitted_count }})
                                @endif
                                @if ($section->at_risk && $section->late_submitted_count === 0)
                                    Drafts remain past deadline
                                @endif
                                @if (! $section->at_risk):
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            </div>
        @endif
    </section>

    <section class="panel" aria-labelledby="inc-register-heading">
        <h2 id="inc-register-heading">INC register</h2>

        <p class="note">
            INC is an academic mark type, not a lifecycle state. BAKAS records no INC completion
            deadline and applies no automatic conversion: no approved institutional INC rule has
            been supplied (blueprint §10.5), so completion deadlines are not invented here.
        </p>

        @if ($incEntries->isEmpty())
            <div class="empty-state">
                <span class="empty-icon" aria-hidden="true"><x-icon name="file-text" :size="24" /></span>
                <div>
                    <p class="empty-title">No INC entries in scope.</p>
                </div>
            </div>
        @else
            <div class="table-wrap">
            <table>
                <caption class="note">Grade entries currently marked INC.</caption>
                <thead>
                    <tr>
                        <th scope="col">Student</th>
                        <th scope="col">Subject / Section / Term</th>
                        <th scope="col">Entry state</th>
                        <th scope="col">Submitted</th>
                        <th scope="col">Section deadline</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($incEntries as $entry)
                        <tr>
                            <td>{{ $entry->student_name }} ({{ $entry->student_number ?? '—' }})</td>
                            <td class="col-nowrap">{{ $entry->subject_code }} / {{ $entry->section_code }} / {{ $entry->term_code }}</td>
                            <td><x-status-badge kind="entry_state" :value="$entry->entry_state" /></td>
                            <td class="col-nowrap"><x-human-date :value="$entry->submitted_at_utc" :relative="true" /></td>
                            <td class="col-nowrap"><x-human-date :value="$entry->grade_submission_deadline_utc" :relative="true" /></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            </div>

            {{ $incEntries->links() }}
        @endif
    </section>
@endsection
