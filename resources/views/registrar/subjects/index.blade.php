@extends('layouts.app')

@section('title', 'Subjects — BAKAS')

@section('content')
    <div class="page-head">
        <div>
            <h1>Subject catalog</h1>
            <p class="page-subtitle">Subjects are the catalog instructors grade against.</p>
        </div>
    </div>

    <form method="POST" action="{{ route('registrar.subjects.store') }}" class="form-narrow" data-loading-message="Adding the subject — please wait.">
        @csrf

        <label for="department_id">Department</label>
        <select id="department_id" name="department_id" required @if ($errors->has('department_id')) aria-invalid="true" aria-describedby="form-errors" @endif>
            <option value="" disabled {{ old('department_id') === null ? 'selected' : '' }}>— Select department —</option>
            @foreach ($departments as $d)
                <option value="{{ $d->department_id }}" @selected(old('department_id') === $d->department_id)>{{ $d->department_code }} — {{ $d->department_name }}</option>
            @endforeach
        </select>

        <label for="subject_code">Subject code</label>
        <input id="subject_code" name="subject_code" type="text" required maxlength="40" @if ($errors->has('subject_code')) aria-invalid="true" aria-describedby="form-errors" @endif>

        <label for="subject_title">Subject title</label>
        <input id="subject_title" name="subject_title" type="text" required maxlength="180" @if ($errors->has('subject_title')) aria-invalid="true" aria-describedby="form-errors" @endif>

        <label for="units">Units</label>
        <input id="units" name="units" type="number" step="0.01" min="0.01" max="999.99" required @if ($errors->has('units')) aria-invalid="true" aria-describedby="form-errors" @endif>

        <label for="is_academic">Academic</label>
        <select id="is_academic" name="is_academic" required @if ($errors->has('is_academic')) aria-invalid="true" aria-describedby="form-errors" @endif>
            <option value="1" {{ old('is_academic') === null || old('is_academic') === '1' ? 'selected' : '' }}>Yes</option>
            <option value="0" {{ old('is_academic') === '0' ? 'selected' : '' }}>No</option>
        </select>

        <label for="includes_in_gwa">In GWA</label>
        <select id="includes_in_gwa" name="includes_in_gwa" required @if ($errors->has('includes_in_gwa')) aria-invalid="true" aria-describedby="form-errors" @endif>
            <option value="1" {{ old('includes_in_gwa') === null || old('includes_in_gwa') === '1' ? 'selected' : '' }}>Yes</option>
            <option value="0" {{ old('includes_in_gwa') === '0' ? 'selected' : '' }}>No</option>
        </select>

        <label for="is_active">Active</label>
        <select id="is_active" name="is_active" required @if ($errors->has('is_active')) aria-invalid="true" aria-describedby="form-errors" @endif>
            <option value="1" {{ old('is_active') === null || old('is_active') === '1' ? 'selected' : '' }}>Active</option>
            <option value="0" {{ old('is_active') === '0' ? 'selected' : '' }}>Inactive</option>
        </select>

        <button type="submit" data-loading-label="Adding subject…">Add subject</button>
    </form>

    @if ($subjects->isEmpty())
        <div class="empty-state">
            <span class="empty-icon" aria-hidden="true"><x-icon name="book-open" :size="24" /></span>
            <div>
                <p class="empty-title">No subjects yet.</p>
                <p class="note">Add the first subject using the form above.</p>
            </div>
        </div>
    @else
    @include('partials.table-tools')
    <div class="table-wrap">
    <table data-table-enhance>
        <thead>
            <tr>
                <th scope="col">Department</th>
                <th scope="col">Code</th>
                <th scope="col">Title</th>
                <th scope="col" class="col-num">Units</th>
                <th scope="col">Academic</th>
                <th scope="col">In GWA</th>
                <th scope="col">Active</th>
                <th scope="col" class="actions-col">Actions</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($subjects as $subject)
                <tr>
                    <td class="col-nowrap">{{ $subject->department_code }}</td>
                    <td class="col-nowrap">{{ $subject->subject_code }}</td>
                    <td class="col-title" title="{{ $subject->subject_title }}">{{ $subject->subject_title }}</td>
                    <td class="col-num">{{ \App\Support\Ui\NumberFormat::decimal($subject->units, 2) }}</td>
                    <td>{{ $subject->is_academic ? 'Yes' : 'No' }}</td>
                    <td>{{ $subject->includes_in_gwa ? 'Yes' : 'No' }}</td>
                    <td><x-status-badge kind="active" :value="$subject->is_active ? 'ACTIVE' : 'INACTIVE'" /></td>
                    <td class="actions-cell">
                        <x-row-actions>
                            <button type="button" class="row-menu-item" data-modal-open="edit-subject-{{ $subject->subject_id }}"><x-icon name="pencil" :size="16" />Edit subject</button>
                        </x-row-actions>
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
    </div>

    @endif

    @foreach ($subjects as $subject)
        <x-app-modal id="edit-subject-{{ $subject->subject_id }}" :title="'Edit subject — '.$subject->subject_code">
            <form method="POST" action="{{ route('registrar.subjects.update', $subject->subject_id) }}" data-loading-message="Saving the subject — please wait.">
                @method('PATCH')
                @csrf

                <label for="subject_code_{{ $subject->subject_id }}">Code</label>
                <input id="subject_code_{{ $subject->subject_id }}" name="subject_code" type="text"
                       required maxlength="40" value="{{ old('subject_code', $subject->subject_code) }}" @if ($errors->has('subject_code')) aria-invalid="true" aria-describedby="form-errors" @endif>

                <label for="subject_title_{{ $subject->subject_id }}">Title</label>
                <input id="subject_title_{{ $subject->subject_id }}" name="subject_title" type="text"
                       required maxlength="180" value="{{ old('subject_title', $subject->subject_title) }}" @if ($errors->has('subject_title')) aria-invalid="true" aria-describedby="form-errors" @endif>

                <label for="units_{{ $subject->subject_id }}">Units</label>
                <input id="units_{{ $subject->subject_id }}" name="units" type="number"
                       step="0.01" min="0.01" max="999.99" required value="{{ old('units', $subject->units) }}" @if ($errors->has('units')) aria-invalid="true" aria-describedby="form-errors" @endif>

                <label for="department_id_{{ $subject->subject_id }}">Department</label>
                <select id="department_id_{{ $subject->subject_id }}" name="department_id" required @if ($errors->has('department_id')) aria-invalid="true" aria-describedby="form-errors" @endif>
                    @foreach ($departments as $d)
                        <option value="{{ $d->department_id }}" @selected(old('department_id', $subject->department_id) == $d->department_id)>{{ $d->department_code }} — {{ $d->department_name }}</option>
                    @endforeach
                </select>

                <label for="is_academic_{{ $subject->subject_id }}">Academic</label>
                <select id="is_academic_{{ $subject->subject_id }}" name="is_academic" required @if ($errors->has('is_academic')) aria-invalid="true" aria-describedby="form-errors" @endif>
                    <option value="1" {{ old('is_academic', $subject->is_academic) == 1 ? 'selected' : '' }}>Yes</option>
                    <option value="0" {{ old('is_academic', $subject->is_academic) == 0 ? 'selected' : '' }}>No</option>
                </select>

                <label for="includes_in_gwa_{{ $subject->subject_id }}">In GWA</label>
                <select id="includes_in_gwa_{{ $subject->subject_id }}" name="includes_in_gwa" required @if ($errors->has('includes_in_gwa')) aria-invalid="true" aria-describedby="form-errors" @endif>
                    <option value="1" {{ old('includes_in_gwa', $subject->includes_in_gwa) == 1 ? 'selected' : '' }}>Yes</option>
                    <option value="0" {{ old('includes_in_gwa', $subject->includes_in_gwa) == 0 ? 'selected' : '' }}>No</option>
                </select>

                <label for="is_active_{{ $subject->subject_id }}">Active</label>
                <select id="is_active_{{ $subject->subject_id }}" name="is_active" required @if ($errors->has('is_active')) aria-invalid="true" aria-describedby="form-errors" @endif>
                    <option value="1" {{ old('is_active', $subject->is_active) == 1 ? 'selected' : '' }}>Active</option>
                    <option value="0" {{ old('is_active', $subject->is_active) == 0 ? 'selected' : '' }}>Inactive</option>
                </select>

                <button type="submit" data-loading-label="Saving subject…">Save</button>
            </form>
        </x-app-modal>
    @endforeach
@endsection
