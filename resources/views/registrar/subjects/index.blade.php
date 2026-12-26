@extends('layouts.app')

@section('title', 'Subjects · BAKAS')

@section('content')
    <h1>Subject catalog</h1>

    <form method="POST" action="{{ route('registrar.subjects.store') }}">
        @csrf

        <label for="department_id">Department</label>
        <select id="department_id" name="department_id" required>
            <option value="" disabled {{ old('department_id') === null ? 'selected' : '' }}>— Select department —</option>
            @foreach ($departments as $d)
                <option value="{{ $d->department_id }}" @selected(old('department_id') === $d->department_id)>{{ $d->department_code }} — {{ $d->department_name }}</option>
            @endforeach
        </select>

        <label for="subject_code">Subject code</label>
        <input id="subject_code" name="subject_code" type="text" required maxlength="40">

        <label for="subject_title">Subject title</label>
        <input id="subject_title" name="subject_title" type="text" required maxlength="180">

        <label for="units">Units</label>
        <input id="units" name="units" type="number" step="0.01" min="0.01" max="999.99" required>

        <label for="is_academic">Academic</label>
        <select id="is_academic" name="is_academic" required>
            <option value="1" {{ old('is_academic') === null || old('is_academic') === '1' ? 'selected' : '' }}>Yes</option>
            <option value="0" {{ old('is_academic') === '0' ? 'selected' : '' }}>No</option>
        </select>

        <label for="includes_in_gwa">In GWA</label>
        <select id="includes_in_gwa" name="includes_in_gwa" required>
            <option value="1" {{ old('includes_in_gwa') === null || old('includes_in_gwa') === '1' ? 'selected' : '' }}>Yes</option>
            <option value="0" {{ old('includes_in_gwa') === '0' ? 'selected' : '' }}>No</option>
        </select>

        <label for="is_active">Active</label>
        <select id="is_active" name="is_active" required>
            <option value="1" {{ old('is_active') === null || old('is_active') === '1' ? 'selected' : '' }}>Active</option>
            <option value="0" {{ old('is_active') === '0' ? 'selected' : '' }}>Inactive</option>
        </select>

        <button type="submit">Add subject</button>
    </form>

    <table>
        <thead>
            <tr>
                <th scope="col">Department</th>
                <th scope="col">Code</th>
                <th scope="col">Title</th>
                <th scope="col">Units</th>
                <th scope="col">Academic</th>
                <th scope="col">In GWA</th>
                <th scope="col">Active</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($subjects as $subject)
                <tr>
                    <td>{{ $subject->department_code }}</td>
                    <td>{{ $subject->subject_code }}</td>
                    <td>
                        <form method="POST" action="{{ route('registrar.subjects.update', $subject->subject_id) }}">
                            @method('PATCH')
                            @csrf

                            <label for="subject_code_{{ $subject->subject_id }}">Code</label>
                            <input id="subject_code_{{ $subject->subject_id }}" name="subject_code" type="text"
                                   required maxlength="40" value="{{ old('subject_code', $subject->subject_code) }}">

                            <label for="subject_title_{{ $subject->subject_id }}">Title</label>
                            <input id="subject_title_{{ $subject->subject_id }}" name="subject_title" type="text"
                                   required maxlength="180" value="{{ old('subject_title', $subject->subject_title) }}">

                            <label for="units_{{ $subject->subject_id }}">Units</label>
                            <input id="units_{{ $subject->subject_id }}" name="units" type="number"
                                   step="0.01" min="0.01" max="999.99" required value="{{ old('units', $subject->units) }}">

                            <label for="department_id_{{ $subject->subject_id }}">Department</label>
                            <select id="department_id_{{ $subject->subject_id }}" name="department_id" required>
                                @foreach ($departments as $d)
                                    <option value="{{ $d->department_id }}" @selected(old('department_id', $subject->department_id) == $d->department_id)>{{ $d->department_code }} — {{ $d->department_name }}</option>
                                @endforeach
                            </select>

                            <label for="is_academic_{{ $subject->subject_id }}">Academic</label>
                            <select id="is_academic_{{ $subject->subject_id }}" name="is_academic" required>
                                <option value="1" {{ old('is_academic', $subject->is_academic) == 1 ? 'selected' : '' }}>Yes</option>
                                <option value="0" {{ old('is_academic', $subject->is_academic) == 0 ? 'selected' : '' }}>No</option>
                            </select>

                            <label for="includes_in_gwa_{{ $subject->subject_id }}">In GWA</label>
                            <select id="includes_in_gwa_{{ $subject->subject_id }}" name="includes_in_gwa" required>
                                <option value="1" {{ old('includes_in_gwa', $subject->includes_in_gwa) == 1 ? 'selected' : '' }}>Yes</option>
                                <option value="0" {{ old('includes_in_gwa', $subject->includes_in_gwa) == 0 ? 'selected' : '' }}>No</option>
                            </select>

                            <label for="is_active_{{ $subject->subject_id }}">Active</label>
                            <select id="is_active_{{ $subject->subject_id }}" name="is_active" required>
                                <option value="1" {{ old('is_active', $subject->is_active) == 1 ? 'selected' : '' }}>Active</option>
                                <option value="0" {{ old('is_active', $subject->is_active) == 0 ? 'selected' : '' }}>Inactive</option>
                            </select>

                            <button type="submit">Save</button>
                        </form>
                    </td>
                    <td>{{ $subject->units }}</td>
                    <td>{{ $subject->is_academic ? 'Yes' : 'No' }}</td>
                    <td>{{ $subject->includes_in_gwa ? 'Yes' : 'No' }}</td>
                    <td><x-status-badge kind="active" :value="$subject->is_active ? 'ACTIVE' : 'INACTIVE'" /></td>
                </tr>
            @endforeach
        </tbody>
    </table>
@endsection
