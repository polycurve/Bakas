@extends('layouts.app')

@section('title', 'Section roster · BAKAS')

@section('content')
    <div class="page-head">
        <div>
            <h1>Roster: {{ $section->section_code }}</h1>
            <p class="page-subtitle">Subject: {{ $section->subject_code }} · Term: {{ $section->term_code }}</p>
        </div>
    </div>

    @if (!empty($section->instructor_name))
        <p>Instructor: {{ $section->instructor_name }}</p>
    @endif

    <form method="POST" action="{{ route('registrar.sections.enrollments.store', $section->section_id) }}" class="form-narrow" data-loading-message="Adding the student to the roster, please wait.">
        @csrf

        <label for="student_user_id">Student</label>
        <select id="student_user_id" name="student_user_id" required data-searchable-select data-placeholder="Search by name or student number…" data-empty-message="No matching students." data-invalid-message="Select a student from the list." @if ($errors->has('student_user_id')) aria-invalid="true" aria-describedby="form-errors" @endif>
            <option value="">Select student</option>
            @foreach ($students as $s)
                <option value="{{ $s->user_id }}" @selected(old('student_user_id') === $s->user_id)>{{ $s->display_name }} ({{ $s->student_number }})</option>
            @endforeach
        </select>

        <label for="enrollment_status">Enrollment status</label>
        <select id="enrollment_status" name="enrollment_status" required @if ($errors->has('enrollment_status')) aria-invalid="true" aria-describedby="form-errors" @endif>
            <option value="ENROLLED" @selected(old('enrollment_status') === 'ENROLLED')>{{ \App\Support\Ui\StatusCatalog::label('enrollment_status', 'ENROLLED') }}</option>
            <option value="DROPPED" @selected(old('enrollment_status') === 'DROPPED')>{{ \App\Support\Ui\StatusCatalog::label('enrollment_status', 'DROPPED') }}</option>
            <option value="WITHDRAWN" @selected(old('enrollment_status') === 'WITHDRAWN')>{{ \App\Support\Ui\StatusCatalog::label('enrollment_status', 'WITHDRAWN') }}</option>
            <option value="COMPLETED" @selected(old('enrollment_status') === 'COMPLETED')>{{ \App\Support\Ui\StatusCatalog::label('enrollment_status', 'COMPLETED') }}</option>
        </select>

        <button type="submit" data-loading-label="Adding to roster…">Add to roster</button>
    </form>

    @if ($enrollments->isEmpty())
        <div class="empty-state">
            <span class="empty-icon" aria-hidden="true"><x-icon name="users" :size="24" /></span>
            <div>
                <p class="empty-title">No students on the roster yet.</p>
                <p class="note">Add a student using the form above.</p>
            </div>
        </div>
    @else
    @include('partials.table-tools')
    @include('partials.timezone-note')
    <div class="table-wrap">
    <table data-table-enhance>
        <thead>
            <tr>
                <th scope="col">Student</th>
                <th scope="col">Student number</th>
                <th scope="col">Status</th>
                <th scope="col">Enrolled</th>
                <th scope="col" class="actions-col">Actions</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($enrollments as $enrollment)
                <tr>
                    <td>{{ $enrollment->display_name }}</td>
                    <td class="col-nowrap">{{ $enrollment->student_number ?? '—' }}</td>
                    <td><x-status-badge kind="enrollment_status" :value="$enrollment->enrollment_status" /></td>
                    <td class="col-nowrap"><x-human-date :value="$enrollment->enrolled_at_utc" :relative="true" /></td>
                    <td class="actions-cell">
                        <x-row-actions>
                            <button type="button" class="row-menu-item" data-modal-open="edit-enrollment-{{ $enrollment->enrollment_id }}"><x-icon name="pencil" :size="16" />Change status</button>
                        </x-row-actions>
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
    </div>

    @endif

    @foreach ($enrollments as $enrollment)
        <x-app-modal id="edit-enrollment-{{ $enrollment->enrollment_id }}" :title="'Change status: '.$enrollment->display_name">
            <form method="POST" action="{{ route('registrar.sections.enrollments.update', [$section->section_id, $enrollment->enrollment_id]) }}" data-loading-message="Updating the enrollment, please wait.">
                @method('PATCH')
                @csrf

                <label for="enrollment_status_{{ $enrollment->enrollment_id }}">Status</label>
                <select id="enrollment_status_{{ $enrollment->enrollment_id }}" name="enrollment_status" required @if ($errors->has('enrollment_status')) aria-invalid="true" aria-describedby="form-errors" @endif>
                    <option value="ENROLLED" @selected(old('enrollment_status', $enrollment->enrollment_status) === 'ENROLLED')>{{ \App\Support\Ui\StatusCatalog::label('enrollment_status', 'ENROLLED') }}</option>
                    <option value="DROPPED" @selected(old('enrollment_status', $enrollment->enrollment_status) === 'DROPPED')>{{ \App\Support\Ui\StatusCatalog::label('enrollment_status', 'DROPPED') }}</option>
                    <option value="WITHDRAWN" @selected(old('enrollment_status', $enrollment->enrollment_status) === 'WITHDRAWN')>{{ \App\Support\Ui\StatusCatalog::label('enrollment_status', 'WITHDRAWN') }}</option>
                    <option value="COMPLETED" @selected(old('enrollment_status', $enrollment->enrollment_status) === 'COMPLETED')>{{ \App\Support\Ui\StatusCatalog::label('enrollment_status', 'COMPLETED') }}</option>
                </select>

                <button type="submit" data-loading-label="Updating enrollment…">Update</button>
            </form>
        </x-app-modal>
    @endforeach

    <p><a href="{{ route('registrar.sections.index') }}">Back to sections</a></p>
@endsection
