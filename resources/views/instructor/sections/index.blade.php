@extends('layouts.app')

@section('title', 'My sections · BAKAS')

@section('content')
    <div class="page-head">
        <div>
            <h1>My sections</h1>
            <p class="page-subtitle">Sections assigned to you, with submission deadlines and grading entry points. Section status is managed by the Registrar; grade sheet state reflects whether entries are in draft or submitted and locked.</p>
        </div>
    </div>

    @if ($sections->isEmpty())
        <div class="empty-state">
            <span class="empty-icon" aria-hidden="true"><x-icon name="graduation-cap" :size="24" /></span>
            <div>
                <p class="empty-title">No sections are assigned to you.</p>
                <p class="note">When the Registrar assigns you a section, it will appear here with its gradebook and formula tools.</p>
            </div>
        </div>
    @else
        @include('partials.timezone-note')
        <div class="table-wrap">
        <table class="sections-table">
            <thead>
                <tr>
                    <th scope="col">Term</th>
                    <th scope="col">Subject</th>
                    <th scope="col">Section</th>
                    <th scope="col">Status</th>
                    <th scope="col">Grade sheet</th>
                    <th scope="col" class="col-date">Deadline</th>
                    <th scope="col" class="col-date">Cutoff</th>
                    <th scope="col" class="actions-col">Actions</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($sections as $section)
                    <tr>
                        <td class="col-nowrap">{{ $section->term_code }}</td>
                        <td class="col-title" title="{{ $section->subject_code }}: {{ $section->subject_title }}">{{ $section->subject_code }}: {{ $section->subject_title }}</td>
                        <td class="col-nowrap"><a class="table-row-link" href="{{ route('instructor.sections.gradebook', $section->section_id) }}">{{ $section->section_code }}</a></td>
                        <td><x-status-badge kind="section_status" :value="$section->section_status" /></td>
                        <td><x-status-badge kind="grade_sheet_state" :value="$section->grade_sheet_state" /></td>
                        <td class="col-date"><x-human-date :value="$section->grade_submission_deadline_utc" :relative="true" /></td>
                        <td class="col-date"><x-human-date :value="$section->late_change_cutoff_utc" :relative="true" /></td>
                        <td class="actions-cell">
                            <x-row-actions>
                                <a class="row-menu-item" href="{{ route('instructor.sections.gradebook', $section->section_id) }}"><x-icon name="graduation-cap" :size="16" />Gradebook</a>
                                <a class="row-menu-item" href="{{ route('instructor.sections.formulas.index', $section->section_id) }}"><x-icon name="list-checks" :size="16" />Formula</a>
                            </x-row-actions>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        </div>
    @endif
@endsection
