@extends('layouts.app')

@section('title', 'Class sections · BAKAS')

@section('content')
    <div class="page-head">
        <div>
            <h1>Class sections</h1>
            <p class="page-subtitle">Sections assign an instructor, Program Head and College Dean to a class.</p>
        </div>
    </div>

    <form method="POST" action="{{ route('registrar.sections.store') }}" class="form-narrow">
        @csrf

        <label for="term_id">Term</label>
        <select id="term_id" name="term_id" required @if ($errors->has('term_id')) aria-invalid="true" aria-describedby="form-errors" @endif>
            <option value="" disabled {{ old('term_id') === null ? 'selected' : '' }}>— Select term —</option>
            @foreach ($terms as $t)
                <option value="{{ $t->term_id }}" @selected(old('term_id') === $t->term_id)>{{ $t->term_code }} — {{ $t->semester_name }}</option>
            @endforeach
        </select>

        <label for="subject_id">Subject</label>
        <select id="subject_id" name="subject_id" required @if ($errors->has('subject_id')) aria-invalid="true" aria-describedby="form-errors" @endif>
            <option value="" disabled {{ old('subject_id') === null ? 'selected' : '' }}>— Select subject —</option>
            @foreach ($subjects as $s)
                <option value="{{ $s->subject_id }}" @selected(old('subject_id') === $s->subject_id)>{{ $s->subject_code }} — {{ $s->subject_title }}</option>
            @endforeach
        </select>

        <label for="department_id">Department</label>
        <select id="department_id" name="department_id" required @if ($errors->has('department_id')) aria-invalid="true" aria-describedby="form-errors" @endif>
            <option value="" disabled {{ old('department_id') === null ? 'selected' : '' }}>— Select department —</option>
            @foreach ($departments as $d)
                <option value="{{ $d->department_id }}" @selected(old('department_id') === $d->department_id)>{{ $d->department_code }}</option>
            @endforeach
        </select>

        <label for="section_code">Section code</label>
        <input id="section_code" name="section_code" type="text" required maxlength="40" @if ($errors->has('section_code')) aria-invalid="true" aria-describedby="form-errors" @endif>

        <label for="instructor_user_id">Instructor</label>
        <select id="instructor_user_id" name="instructor_user_id" required @if ($errors->has('instructor_user_id')) aria-invalid="true" aria-describedby="form-errors" @endif>
            <option value="" disabled {{ old('instructor_user_id') === null ? 'selected' : '' }}>— Select instructor —</option>
            @foreach ($instructors as $i)
                <option value="{{ $i->user_id }}" @selected(old('instructor_user_id') === $i->user_id)>{{ $i->display_name }} ({{ $i->email }})</option>
            @endforeach
        </select>

        <label for="program_head_user_id">Program head</label>
        <select id="program_head_user_id" name="program_head_user_id" @if ($errors->has('program_head_user_id')) aria-invalid="true" aria-describedby="form-errors" @endif>
            <option value="" {{ old('program_head_user_id') === null ? 'selected' : '' }}>— Select —</option>
            @foreach ($programHeads as $p)
                <option value="{{ $p->user_id }}" @selected(old('program_head_user_id') === $p->user_id)>{{ $p->display_name }} ({{ $p->email }})</option>
            @endforeach
        </select>

        <label for="college_dean_user_id">College dean</label>
        <select id="college_dean_user_id" name="college_dean_user_id" @if ($errors->has('college_dean_user_id')) aria-invalid="true" aria-describedby="form-errors" @endif>
            <option value="" {{ old('college_dean_user_id') === null ? 'selected' : '' }}>— Select —</option>
            @foreach ($deans as $d)
                <option value="{{ $d->user_id }}" @selected(old('college_dean_user_id') === $d->user_id)>{{ $d->display_name }} ({{ $d->email }})</option>
            @endforeach
        </select>

        <label for="grade_submission_deadline_utc">Grade submission deadline (UTC)</label>
        <input id="grade_submission_deadline_utc" name="grade_submission_deadline_utc" type="datetime-local" required @if ($errors->has('grade_submission_deadline_utc')) aria-invalid="true" aria-describedby="form-errors" @endif>
        <p class="note">Deadlines are entered and stored in UTC.</p>

        <label for="late_change_cutoff_utc">Late change cutoff (UTC)</label>
        <input id="late_change_cutoff_utc" name="late_change_cutoff_utc" type="datetime-local" required @if ($errors->has('late_change_cutoff_utc')) aria-invalid="true" aria-describedby="form-errors" @endif>
        <p class="note">Late change cutoff may be at most 14 days after the grade submission deadline (SEAIT Student Handbook 2026 §7.3.5).</p>

        <label for="section_status">Status</label>
        <select id="section_status" name="section_status" required @if ($errors->has('section_status')) aria-invalid="true" aria-describedby="form-errors" @endif>
            <option value="DRAFT" @selected(old('section_status') === 'DRAFT')>{{ \App\Support\Ui\StatusCatalog::label('section_status', 'DRAFT') }}</option>
            <option value="OPEN" @selected(old('section_status') === 'OPEN')>{{ \App\Support\Ui\StatusCatalog::label('section_status', 'OPEN') }}</option>
            <option value="LOCKED" @selected(old('section_status') === 'LOCKED')>{{ \App\Support\Ui\StatusCatalog::label('section_status', 'LOCKED') }}</option>
            <option value="CLOSED" @selected(old('section_status') === 'CLOSED')>{{ \App\Support\Ui\StatusCatalog::label('section_status', 'CLOSED') }}</option>
        </select>

        <button type="submit" data-loading-label="Adding section…">Add section</button>
    </form>

    @if ($sections->isEmpty())
        <div class="empty-state">
            <span class="empty-icon" aria-hidden="true"><x-icon name="layers" :size="24" /></span>
            <div>
                <p class="empty-title">No class sections yet.</p>
                <p class="note">Add the first section using the form above.</p>
            </div>
        </div>
    @else
    @include('partials.table-tools')
    @include('partials.timezone-note')
    <div class="table-wrap">
    <table data-table-enhance>
        <thead>
            <tr>
                <th scope="col">Term</th>
                <th scope="col">Subject</th>
                <th scope="col">Section</th>
                <th scope="col">Instructor</th>
                <th scope="col">Status</th>
                <th scope="col" class="col-date">Submission deadline</th>
                <th scope="col" class="col-date">Cutoff</th>
                <th scope="col" class="actions-col">Actions</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($sections as $section)
                <tr>
                    <td class="col-nowrap">{{ $section->term_code }}</td>
                    <td class="col-nowrap">{{ $section->subject_code }}</td>
                    <td class="col-nowrap">{{ $section->section_code }}</td>
                    <td class="col-title" title="{{ $section->instructor_name }}">{{ $section->instructor_name ?? '—' }}</td>
                    <td><x-status-badge kind="section_status" :value="$section->section_status" /></td>
                    <td class="col-date"><x-human-date :value="$section->grade_submission_deadline_utc" :relative="true" /></td>
                    <td class="col-date"><x-human-date :value="$section->late_change_cutoff_utc" :relative="true" /></td>
                    <td class="actions-cell">
                        <x-row-actions>
                            <a class="row-menu-item" href="{{ route('registrar.sections.enrollments', $section->section_id) }}"><x-icon name="users" :size="16" />Roster</a>
                            <button type="button" class="row-menu-item" data-modal-open="edit-section-{{ $section->section_id }}"><x-icon name="pencil" :size="16" />Edit section</button>
                        </x-row-actions>
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
    </div>

    @endif

    @foreach ($sections as $section)
        <x-app-modal id="edit-section-{{ $section->section_id }}" :title="'Edit section — '.$section->section_code">
            <form method="POST" action="{{ route('registrar.sections.update', $section->section_id) }}" data-loading-message="Saving the section — please wait.">
                @method('PATCH')
                @csrf

                <label for="term_id_{{ $section->section_id }}">Term</label>
                <select id="term_id_{{ $section->section_id }}" name="term_id" required @if ($errors->has('term_id')) aria-invalid="true" aria-describedby="form-errors" @endif>
                    <option value="" {{ old('term_id') === null ? 'selected' : '' }}>— Select term —</option>
                    @foreach ($terms as $t)
                        <option value="{{ $t->term_id }}" @selected(old('term_id', $section->term_id) == $t->term_id)>{{ $t->term_code }} — {{ $t->semester_name }}</option>
                    @endforeach
                </select>

                <label for="subject_id_{{ $section->section_id }}">Subject</label>
                <select id="subject_id_{{ $section->section_id }}" name="subject_id" required @if ($errors->has('subject_id')) aria-invalid="true" aria-describedby="form-errors" @endif>
                    <option value="" {{ old('subject_id') === null ? 'selected' : '' }}>— Select subject —</option>
                    @foreach ($subjects as $s)
                        <option value="{{ $s->subject_id }}" @selected(old('subject_id', $section->subject_id) == $s->subject_id)>{{ $s->subject_code }} — {{ $s->subject_title }}</option>
                    @endforeach
                </select>

                <label for="department_id_{{ $section->section_id }}">Department</label>
                <select id="department_id_{{ $section->section_id }}" name="department_id" required @if ($errors->has('department_id')) aria-invalid="true" aria-describedby="form-errors" @endif>
                    <option value="" {{ old('department_id') === null ? 'selected' : '' }}>— Select department —</option>
                    @foreach ($departments as $d)
                        <option value="{{ $d->department_id }}" @selected(old('department_id', $section->department_id) == $d->department_id)>{{ $d->department_code }}</option>
                    @endforeach
                </select>

                <label for="instructor_user_id_{{ $section->section_id }}">Instructor</label>
                <select id="instructor_user_id_{{ $section->section_id }}" name="instructor_user_id" required @if ($errors->has('instructor_user_id')) aria-invalid="true" aria-describedby="form-errors" @endif>
                    <option value="" {{ old('instructor_user_id') === null ? 'selected' : '' }}>— Select instructor —</option>
                    @foreach ($instructors as $i)
                        <option value="{{ $i->user_id }}" @selected(old('instructor_user_id', $section->instructor_user_id) == $i->user_id)>{{ $i->display_name }} ({{ $i->email }})</option>
                    @endforeach
                </select>

                <label for="program_head_user_id_{{ $section->section_id }}">Program head</label>
                <select id="program_head_user_id_{{ $section->section_id }}" name="program_head_user_id" @if ($errors->has('program_head_user_id')) aria-invalid="true" aria-describedby="form-errors" @endif>
                    <option value="" {{ old('program_head_user_id') === null ? 'selected' : '' }}>— Select —</option>
                    @foreach ($programHeads as $p)
                        <option value="{{ $p->user_id }}" @selected(old('program_head_user_id', $section->program_head_user_id) == $p->user_id)>{{ $p->display_name }} ({{ $p->email }})</option>
                    @endforeach
                </select>

                <label for="college_dean_user_id_{{ $section->section_id }}">College dean</label>
                <select id="college_dean_user_id_{{ $section->section_id }}" name="college_dean_user_id" @if ($errors->has('college_dean_user_id')) aria-invalid="true" aria-describedby="form-errors" @endif>
                    <option value="" {{ old('college_dean_user_id') === null ? 'selected' : '' }}>— Select —</option>
                    @foreach ($deans as $d)
                        <option value="{{ $d->user_id }}" @selected(old('college_dean_user_id', $section->college_dean_user_id) == $d->user_id)>{{ $d->display_name }} ({{ $d->email }})</option>
                    @endforeach
                </select>

                <label for="section_code_{{ $section->section_id }}">Section code</label>
                <input id="section_code_{{ $section->section_id }}" name="section_code" type="text"
                       required maxlength="40"
                       value="{{ old('section_code', $section->section_code) }}" @if ($errors->has('section_code')) aria-invalid="true" aria-describedby="form-errors" @endif>

                <label for="grade_submission_deadline_utc_{{ $section->section_id }}">Deadline (UTC)</label>
                <input type="datetime-local"
                       id="grade_submission_deadline_utc_{{ $section->section_id }}"
                       name="grade_submission_deadline_utc"
                       value="{{ $section->grade_submission_deadline_utc !== null ? str_replace(' ', 'T', substr((string) old('grade_submission_deadline_utc', $section->grade_submission_deadline_utc), 0, 16)) : '' }}" @if ($errors->has('grade_submission_deadline_utc')) aria-invalid="true" aria-describedby="form-errors" @endif>

                <label for="late_change_cutoff_utc_{{ $section->section_id }}">Cutoff (UTC)</label>
                <input type="datetime-local"
                       id="late_change_cutoff_utc_{{ $section->section_id }}"
                       name="late_change_cutoff_utc"
                       value="{{ $section->late_change_cutoff_utc !== null ? str_replace(' ', 'T', substr((string) old('late_change_cutoff_utc', $section->late_change_cutoff_utc), 0, 16)) : '' }}" @if ($errors->has('late_change_cutoff_utc')) aria-invalid="true" aria-describedby="form-errors" @endif>
                <p class="note">Deadlines are entered and stored in UTC. Late change cutoff may be at most 14 days after the grade submission deadline (SEAIT Student Handbook 2026 §7.3.5).</p>

                <label for="section_status_{{ $section->section_id }}">Status</label>
                <select id="section_status_{{ $section->section_id }}" name="section_status" required @if ($errors->has('section_status')) aria-invalid="true" aria-describedby="form-errors" @endif>
                    <option value="DRAFT" @selected(old('section_status', $section->section_status) === 'DRAFT')>{{ \App\Support\Ui\StatusCatalog::label('section_status', 'DRAFT') }}</option>
                    <option value="OPEN" @selected(old('section_status', $section->section_status) === 'OPEN')>{{ \App\Support\Ui\StatusCatalog::label('section_status', 'OPEN') }}</option>
                    <option value="LOCKED" @selected(old('section_status', $section->section_status) === 'LOCKED')>{{ \App\Support\Ui\StatusCatalog::label('section_status', 'LOCKED') }}</option>
                    <option value="CLOSED" @selected(old('section_status', $section->section_status) === 'CLOSED')>{{ \App\Support\Ui\StatusCatalog::label('section_status', 'CLOSED') }}</option>
                </select>

                <button type="submit" data-loading-label="Saving section…">Save section</button>
            </form>
        </x-app-modal>
    @endforeach
@endsection
