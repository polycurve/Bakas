@extends('layouts.app')

@section('title', 'Departments · BAKAS')

@section('content')
    <h1>Academic departments</h1>

    <form method="POST" action="{{ route('registrar.departments.store') }}">
        @csrf

        <label for="department_code">Department code</label>
        <input id="department_code" name="department_code" type="text" required maxlength="30" @if ($errors->has('department_code')) aria-invalid="true" aria-describedby="form-errors" @endif>

        <label for="department_name">Department name</label>
        <input id="department_name" name="department_name" type="text" required maxlength="160" @if ($errors->has('department_name')) aria-invalid="true" aria-describedby="form-errors" @endif>

        <label for="college_name">College name</label>
        <input id="college_name" name="college_name" type="text" required maxlength="160" @if ($errors->has('college_name')) aria-invalid="true" aria-describedby="form-errors" @endif>

        <label for="parent_department_id">Parent department</label>
        <select id="parent_department_id" name="parent_department_id" required @if ($errors->has('parent_department_id')) aria-invalid="true" aria-describedby="form-errors" @endif>
            <option value="" disabled {{ old('parent_department_id') === null ? 'selected' : '' }}>— Select parent —</option>
            @foreach ($departments as $d)
                <option value="{{ $d->department_id }}" @selected(old('parent_department_id') === $d->department_id)>{{ $d->department_code }} — {{ $d->department_name }}</option>
            @endforeach
        </select>

        <label for="is_active">Active</label>
        <select id="is_active" name="is_active" required @if ($errors->has('is_active')) aria-invalid="true" aria-describedby="form-errors" @endif>
            <option value="1" {{ old('is_active') === null || old('is_active') === '1' ? 'selected' : '' }}>Active</option>
            <option value="0" {{ old('is_active') === '0' ? 'selected' : '' }}>Inactive</option>
        </select>

        <button type="submit" data-loading-label="Adding department…">Add department</button>
    </form>

    @include('partials.table-tools')
    <table data-table-enhance>
        <thead>
            <tr>
                <th scope="col">Code</th>
                <th scope="col">Name</th>
                <th scope="col">College</th>
                <th scope="col">Active</th>
                <th scope="col">Actions</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($departments as $department)
                <tr>
                    <td>{{ $department->department_code }}</td>
                    <td>{{ $department->department_name }}</td>
                    <td>{{ $department->college_name }}</td>
                    <td><x-status-badge kind="active" :value="$department->is_active ? 'ACTIVE' : 'INACTIVE'" /></td>
                    <td>
                        <form method="POST" action="{{ route('registrar.departments.update', $department->department_id) }}">
                            @method('PATCH')
                            @csrf

                            <input type="hidden" name="department_code" value="{{ old('department_code', $department->department_code) }}">
                            <input type="hidden" name="department_name" value="{{ old('department_name', $department->department_name) }}">
                            <input type="hidden" name="college_name" value="{{ old('college_name', $department->college_name) }}">

                            <label for="is_active_{{ $department->department_id }}">Active</label>
                            <select name="is_active" id="is_active_{{ $department->department_id }}" required @if ($errors->has('is_active')) aria-invalid="true" aria-describedby="form-errors" @endif>
                                <option value="1" {{ old('is_active') === '1' || (old('is_active') === null && $department->is_active == 1) ? 'selected' : '' }}>Active</option>
                                <option value="0" {{ old('is_active') === '0' || (old('is_active') === null && $department->is_active == 0) ? 'selected' : '' }}>Inactive</option>
                            </select>

                            <button type="submit" data-loading-label="Saving department…">Save</button>
                        </form>
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
@endsection
