@extends('layouts.app')

@section('title', 'My deadlines and incomplete marks · BAKAS')

@section('content')
    <div class="page-head">
        <div>
            <h1>My deadlines and incomplete marks</h1>
            <p class="page-subtitle">Your own enrollments only. INC/DR are academic mark types; BAKAS records no
            INC completion deadline and applies no automatic conversion.</p>
        </div>
    </div>

    <section class="panel" aria-labelledby="my-deadlines-heading">
        <h2 id="my-deadlines-heading">My section deadlines</h2>

        @if ($ownSections->isEmpty())
            <div class="empty-state">
                <span class="empty-icon" aria-hidden="true"><x-icon name="calendar-clock" :size="24" /></span>
                <div>
                    <p class="empty-title">You are not enrolled in any sections.</p>
                    <p class="note">Deadlines for your sections will appear here once you enroll.</p>
                </div>
            </div>
        @else
            @include('partials.timezone-note')
            <div class="table-wrap">
            <table>
                <caption class="note">Submission deadlines for your enrolled sections and your current mark in each.</caption>
                <thead>
                    <tr>
                        <th scope="col">Subject / Section / Term</th>
                        <th scope="col">Submission deadline</th>
                        <th scope="col">Late-change cutoff</th>
                        <th scope="col">Deadline status</th>
                        <th scope="col" class="col-num">My mark</th>
                        @if (config('bakas.gradebook.student_attendance_visible', false))
                            <th scope="col" class="col-num" data-student-attendance>Attendance (non-graded)</th>
                        @endif
                    </tr>
                </thead>
                <tbody>
                    @foreach ($ownSections as $row)
                        <tr>
                            <td class="col-nowrap">{{ $row->subject_code }} / {{ $row->section_code }} / {{ $row->term_code }}</td>
                            <td class="col-nowrap"><x-human-date :value="$row->grade_submission_deadline_utc" :relative="true" /></td>
                            <td class="col-nowrap"><x-human-date :value="$row->late_change_cutoff_utc" :relative="true" /></td>
                            <td><x-status-badge kind="deadline_status" :value="$row->deadline_status" /></td>
                            <td class="col-num">
                                @if ($row->mark_type === null)
                                    No grade recorded yet
                                @elseif ($row->mark_type === 'NUMERIC')
                                    {{ \App\Support\Ui\NumberFormat::grade($row->seait_grade) }} <x-status-badge kind="entry_state" :value="$row->entry_state" />
                                @else
                                    <x-status-badge kind="mark_type" :value="$row->mark_type" /> <x-status-badge kind="entry_state" :value="$row->entry_state" />
                                @endif
                            </td>
                            @if (config('bakas.gradebook.student_attendance_visible', false))
                                <td class="col-num" data-student-attendance>
                                    @if ($row->attendance !== null && $row->attendance['absence_percent'] !== null)
                                        {{ $row->attendance['effective_absent_hours'] }} hrs ({{ $row->attendance['absence_percent'] }}%)
                                        <span class="badge badge--{{ $row->attendance['status_tone'] }}">{{ $row->attendance['status_label'] }}</span>
                                    @elseif ($row->attendance !== null)
                                        {{ $row->attendance['effective_absent_hours'] }} hrs <span class="muted">(total hours not set)</span>
                                    @else
                                        —
                                    @endif
                                </td>
                            @endif
                        </tr>
                    @endforeach
                </tbody>
            </table>
            </div>
        @endif
    </section>

    <section class="panel" aria-labelledby="my-inc-heading">
        <h2 id="my-inc-heading">My INC / DR marks</h2>

        @if ($ownIncomplete->isEmpty())
            <div class="empty-state">
                <span class="empty-icon" aria-hidden="true"><x-icon name="file-text" :size="24" /></span>
                <div>
                    <p class="empty-title">You have no INC or DR marks.</p>
                </div>
            </div>
        @else
            <div class="table-wrap">
            <table>
                <caption class="note">Your grade entries with INC or DR mark type.</caption>
                <thead>
                    <tr>
                        <th scope="col">Subject / Section</th>
                        <th scope="col">Mark type</th>
                        <th scope="col">Entry state</th>
                        <th scope="col">Submitted</th>
                        <th scope="col">Section deadline</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($ownIncomplete as $entry)
                        <tr>
                            <td class="col-nowrap">{{ $entry->subject_code }} / {{ $entry->section_code }}</td>
                            <td><x-status-badge kind="mark_type" :value="$entry->mark_type" /></td>
                            <td><x-status-badge kind="entry_state" :value="$entry->entry_state" /></td>
                            <td class="col-nowrap"><x-human-date :value="$entry->submitted_at_utc" :relative="true" /></td>
                            <td class="col-nowrap"><x-human-date :value="$entry->grade_submission_deadline_utc" :relative="true" /></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            </div>
        @endif
    </section>
@endsection
