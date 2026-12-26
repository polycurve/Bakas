@extends('layouts.app')

@section('title', 'My deadlines and incomplete marks · BAKAS')

@section('content')
    <h1>My deadlines and incomplete marks</h1>

    <p class="note">Your own enrollments only. INC/DR are academic mark types; BAKAS records no
    INC completion deadline and applies no automatic conversion.</p>

    <section class="panel" aria-labelledby="my-deadlines-heading">
        <h2 id="my-deadlines-heading">My section deadlines</h2>

        @if ($ownSections->isEmpty())
            <p>You are not enrolled in any sections.</p>
        @else
            <table>
                <caption class="note">Submission deadlines for your enrolled sections and your current mark in each.</caption>
                <thead>
                    <tr>
                        <th scope="col">Subject / Section / Term</th>
                        <th scope="col">Submission deadline (UTC)</th>
                        <th scope="col">Late-change cutoff (UTC)</th>
                        <th scope="col">Deadline status</th>
                        <th scope="col">My mark</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($ownSections as $row)
                        <tr>
                            <td>{{ $row->subject_code }} / {{ $row->section_code }} / {{ $row->term_code }}</td>
                            <td>{{ $row->grade_submission_deadline_utc }}</td>
                            <td>{{ $row->late_change_cutoff_utc }}</td>
                            <td><x-status-badge kind="deadline_status" :value="$row->deadline_status" /></td>
                            <td>
                                @if ($row->mark_type === null)
                                    No grade recorded yet
                                @elseif ($row->mark_type === 'NUMERIC')
                                    {{ $row->seait_grade ?? '—' }} <x-status-badge kind="entry_state" :value="$row->entry_state" />
                                @else
                                    <x-status-badge kind="mark_type" :value="$row->mark_type" /> <x-status-badge kind="entry_state" :value="$row->entry_state" />
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </section>

    <section class="panel" aria-labelledby="my-inc-heading">
        <h2 id="my-inc-heading">My INC / DR marks</h2>

        @if ($ownIncomplete->isEmpty())
            <p>You have no INC or DR marks.</p>
        @else
            <table>
                <caption class="note">Your grade entries with INC or DR mark type.</caption>
                <thead>
                    <tr>
                        <th scope="col">Subject / Section</th>
                        <th scope="col">Mark type</th>
                        <th scope="col">Entry state</th>
                        <th scope="col">Submitted (UTC)</th>
                        <th scope="col">Section deadline (UTC)</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($ownIncomplete as $entry)
                        <tr>
                            <td>{{ $entry->subject_code }} / {{ $entry->section_code }}</td>
                            <td><x-status-badge kind="mark_type" :value="$entry->mark_type" /></td>
                            <td><x-status-badge kind="entry_state" :value="$entry->entry_state" /></td>
                            <td>{{ $entry->submitted_at_utc ?? '—' }}</td>
                            <td>{{ $entry->grade_submission_deadline_utc }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </section>
@endsection
