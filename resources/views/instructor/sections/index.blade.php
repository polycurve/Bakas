@extends('layouts.app')

@section('title', 'My sections · BAKAS')

@section('content')
    <h1>My sections</h1>

    @if ($sections->isEmpty())
        <p>No sections are assigned to you.</p>
    @else
        <table>
            <thead>
                <tr>
                    <th scope="col">Term</th>
                    <th scope="col">Subject</th>
                    <th scope="col">Section</th>
                    <th scope="col">Status</th>
                    <th scope="col">Submission deadline (UTC)</th>
                    <th scope="col">Cutoff (UTC)</th>
                    <th scope="col">Actions</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($sections as $section)
                    <tr>
                        <td>{{ $section->term_code }}</td>
                        <td>{{ $section->subject_code }} — {{ $section->subject_title }}</td>
                        <td>{{ $section->section_code }}</td>
                        <td>{{ $section->section_status }}</td>
                        <td>{{ $section->grade_submission_deadline_utc !== null ? str_replace(' ', 'T', substr((string) $section->grade_submission_deadline_utc, 0, 16)) : '—' }}</td>
                        <td>{{ $section->late_change_cutoff_utc !== null ? str_replace(' ', 'T', substr((string) $section->late_change_cutoff_utc, 0, 16)) : '—' }}</td>
                        <td>
                            <a href="{{ route('instructor.sections.gradebook', $section->section_id) }}">Gradebook</a><br>
                            <a href="{{ route('instructor.sections.formulas.index', $section->section_id) }}">Formula</a>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
@endsection
