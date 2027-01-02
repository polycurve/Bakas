@extends('layouts.app')

@section('title', 'My grades')

@section('content')
    <div class="page-head">
        <div>
            <h1>My grades</h1>
            <p class="page-subtitle">Submitted or final grades for your enrollments only. Drafts and other students are never shown.</p>
        </div>
    </div>

    @if ($entries->isEmpty())
        <div class="empty-state">
            <span class="empty-icon" aria-hidden="true"><x-icon name="graduation-cap" :size="24" /></span>
            <div>
                <p class="empty-title">No grade records yet.</p>
                <p class="note">Submitted grades will appear here once your instructor completes submission.</p>
                <p><a class="btn-secondary" href="{{ route('dashboard') }}">Back to dashboard</a></p>
            </div>
        </div>
    @else
        <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th scope="col">Subject</th>
                    <th scope="col">Term</th>
                    <th scope="col">Section</th>
                    <th scope="col">State</th>
                    <th scope="col">Mark</th>
                    <th scope="col" class="col-num">Normalized %</th>
                    <th scope="col" class="col-num">Grade</th>
                    <th scope="col" class="actions-col">History</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($entries as $entry)
                    <tr>
                        <td class="col-title" title="{{ $entry->subject_code }}: {{ $entry->subject_title }}">{{ $entry->subject_code }}: {{ $entry->subject_title }}</td>
                        <td class="col-nowrap">{{ $entry->term_code }}</td>
                        <td class="col-nowrap">{{ $entry->section_code }}</td>
                        <td><x-status-badge kind="entry_state" :value="$entry->entry_state" /></td>
                        <td><x-status-badge kind="mark_type" :value="$entry->mark_type" /></td>
                        <td class="col-num">{{ \App\Support\Ui\NumberFormat::normalizedPercent($entry->percentage_normalized) }}</td>
                        <td class="col-num">{{ \App\Support\Ui\NumberFormat::grade($entry->seait_grade) }}</td>
                        <td class="actions-cell"><a href="{{ route('student.grades.history', $entry->grade_entry_id) }}">{{ config('bakas.gradebook.student_item_breakdown_visible', false) ? 'Breakdown & history' : 'History' }}</a></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        </div>

        <p class="note">INC/DR are academic marks and store no numeric percentage or grade.</p>
    @endif
@endsection
