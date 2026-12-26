@extends('layouts.app')

@section('title', 'My grades')

@section('content')
    <h1>My grades</h1>

    @if ($entries->isEmpty())
        <p>No grade records yet.</p>
    @else
        <table>
            <thead>
                <tr>
                    <th scope="col">Subject</th>
                    <th scope="col">Term</th>
                    <th scope="col">Section</th>
                    <th scope="col">State</th>
                    <th scope="col">Mark</th>
                    <th scope="col">Normalized %</th>
                    <th scope="col">SEAIT Grade</th>
                    <th scope="col">History</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($entries as $entry)
                    <tr>
                        <td>{{ $entry->subject_code }} — {{ $entry->subject_title }}</td>
                        <td>{{ $entry->term_code }}</td>
                        <td>{{ $entry->section_code }}</td>
                        <td><x-status-badge kind="entry_state" :value="$entry->entry_state" /></td>
                        <td><x-status-badge kind="mark_type" :value="$entry->mark_type" /></td>
                        <td>{{ $entry->percentage_normalized ?? '—' }}</td>
                        <td>{{ $entry->seait_grade ?? '—' }}</td>
                        <td><a href="{{ route('student.grades.history', $entry->grade_entry_id) }}">History</a></td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <p class="note">INC/DR are academic marks and store no numeric percentage or grade.</p>
    @endif
@endsection
