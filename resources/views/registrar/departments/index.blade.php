@extends('layouts.app')

@section('title', 'Departments — BAKAS')

@section('content')
    <div class="page-head">
        <div>
            <h1>Academic departments</h1>
            <p class="page-subtitle">Departments group subjects and sections for one college.</p>
        </div>
    </div>

    <form method="POST" action="{{ route('registrar.departments.store') }}" class="form-narrow" data-loading-message="Adding the department — please wait.">
        @csrf

        <label for="department_code">Department code</label>
        <input id="department_code" name="department_code" type="text" required maxlength="30" @if ($errors->has('department_code')) aria-invalid="true" aria-describedby="form-errors" @endif>

        <label for="department_name">Department name</label>
        <input id="department_name" name="department_name" type="text" required maxlength="160" @if ($errors->has('department_name')) aria-invalid="true" aria-describedby="form-errors" @endif>

        <label for="college_name">College name</label>
        <input id="college_name" name="college_name" type="text" required maxlength="160" @if ($errors->has('college_name')) aria-invalid="true" aria-describedby="form-errors" @endif>

        <label for="parent_department_id">Parent department (optional)</label>
        <select id="parent_department_id" name="parent_department_id" @if ($errors->has('parent_department_id')) aria-invalid="true" aria-describedby="form-errors" @endif>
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

    @if ($departments->isEmpty())
        <div class="empty-state">
            <span class="empty-icon" aria-hidden="true"><x-icon name="building-2" :size="24" /></span>
            <div>
                <p class="empty-title">No departments yet.</p>
                <p class="note">Add the first department using the form above.</p>
            </div>
        </div>
    @else
    @include('partials.table-tools')
    <div class="table-wrap">
    <table data-table-enhance>
        <thead>
            <tr>
                <th scope="col">Code</th>
                <th scope="col">Name</th>
                <th scope="col">College</th>
                <th scope="col">Active</th>
                <th scope="col" class="actions-col">Actions</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($departments as $department)
                <tr>
                    <td class="col-nowrap">{{ $department->department_code }}</td>
                    <td class="col-title" title="{{ $department->department_name }}">{{ $department->department_name }}</td>
                    <td class="col-title" title="{{ $department->college_name }}">{{ $department->college_name }}</td>
                    <td><x-status-badge kind="active" :value="$department->is_active ? 'ACTIVE' : 'INACTIVE'" /></td>
                    <td class="actions-cell">
                        <x-row-actions>
                            <button type="button" class="row-menu-item" data-modal-open="edit-department-{{ $department->department_id }}"><x-icon name="pencil" :size="16" />Edit department</button>
                        </x-row-actions>
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
    </div>

    @endif

    @foreach ($departments as $department)
        <x-app-modal id="edit-department-{{ $department->department_id }}" :title="'Edit department — '.$department->department_code">
            <form method="POST" action="{{ route('registrar.departments.update', $department->department_id) }}" data-loading-message="Saving the department — please wait.">
                @method('PATCH')
                @csrf

                <input type="hidden" name="department_code" value="{{ old('department_code', $department->department_code) }}">
                <input type="hidden" name="department_name" value="{{ old('department_name', $department->department_name) }}">
                <input type="hidden" name="college_name" value="{{ old('college_name', $department->college_name) }}">

                <p class="note">{{ $department->department_name }} — {{ $department->college_name }}</p>

                <label for="is_active_{{ $department->department_id }}">Active</label>
                <select name="is_active" id="is_active_{{ $department->department_id }}" required @if ($errors->has('is_active')) aria-invalid="true" aria-describedby="form-errors" @endif>
                    <option value="1" {{ old('is_active') === '1' || (old('is_active') === null && $department->is_active == 1) ? 'selected' : '' }}>Active</option>
                    <option value="0" {{ old('is_active') === '0' || (old('is_active') === null && $department->is_active == 0) ? 'selected' : '' }}>Inactive</option>
                </select>

                <button type="submit" data-loading-label="Saving department…">Save</button>
            </form>
        </x-app-modal>
    @endforeach
@endsection
