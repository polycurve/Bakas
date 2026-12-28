@extends('layouts.app')

@section('title', 'Terms — BAKAS')

@section('content')
    <div class="page-head">
        <div>
            <h1>Academic terms</h1>
            <p class="page-subtitle">Terms define the academic calendar that sections run in.</p>
        </div>
    </div>

    <form method="POST" action="{{ route('registrar.terms.store') }}" class="form-narrow" data-loading-message="Adding the term — please wait.">
        @csrf

        <label for="term_code">Term code</label>
        <input id="term_code" name="term_code" type="text" required maxlength="30" @if ($errors->has('term_code')) aria-invalid="true" aria-describedby="form-errors" @endif>

        <label for="academic_year">Academic year</label>
        <input id="academic_year" name="academic_year" type="text" required maxlength="20" @if ($errors->has('academic_year')) aria-invalid="true" aria-describedby="form-errors" @endif>

        <label for="semester_name">Semester name</label>
        <input id="semester_name" name="semester_name" type="text" required maxlength="30" @if ($errors->has('semester_name')) aria-invalid="true" aria-describedby="form-errors" @endif>

        <label for="starts_on">Starts</label>
        <input id="starts_on" name="starts_on" type="date" required @if ($errors->has('starts_on')) aria-invalid="true" aria-describedby="form-errors" @endif>

        <label for="ends_on">Ends</label>
        <input id="ends_on" name="ends_on" type="date" required @if ($errors->has('ends_on')) aria-invalid="true" aria-describedby="form-errors" @endif>

        <label for="term_status">Status</label>
        <select id="term_status" name="term_status" required @if ($errors->has('term_status')) aria-invalid="true" aria-describedby="form-errors" @endif>
            <option value="DRAFT" @selected(old('term_status') === 'DRAFT')>{{ \App\Support\Ui\StatusCatalog::label('term_status', 'DRAFT') }}</option>
            <option value="ACTIVE" @selected(old('term_status') === 'ACTIVE')>{{ \App\Support\Ui\StatusCatalog::label('term_status', 'ACTIVE') }}</option>
            <option value="CLOSED" @selected(old('term_status') === 'CLOSED')>{{ \App\Support\Ui\StatusCatalog::label('term_status', 'CLOSED') }}</option>
        </select>

        <button type="submit" data-loading-label="Adding term…">Add term</button>
    </form>

    @if ($terms->isEmpty())
        <div class="empty-state">
            <span class="empty-icon" aria-hidden="true"><x-icon name="calendar-days" :size="24" /></span>
            <div>
                <p class="empty-title">No academic terms yet.</p>
                <p class="note">Add the first term using the form above.</p>
            </div>
        </div>
    @else
    @include('partials.table-tools')
    @include('partials.timezone-note')
    <div class="table-wrap">
    <table data-table-enhance>
        <thead>
            <tr>
                <th scope="col">Term code</th>
                <th scope="col">Academic year</th>
                <th scope="col">Semester</th>
                <th scope="col">Starts</th>
                <th scope="col">Ends</th>
                <th scope="col">Status</th>
                <th scope="col" class="actions-col">Actions</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($terms as $term)
                <tr>
                    <td class="col-nowrap">{{ $term->term_code }}</td>
                    <td class="col-nowrap">{{ $term->academic_year }}</td>
                    <td>{{ $term->semester_name }}</td>
                    <td class="col-nowrap"><x-human-date :value="$term->starts_on" :date-only="true" /></td>
                    <td class="col-nowrap"><x-human-date :value="$term->ends_on" :date-only="true" /></td>
                    <td><x-status-badge kind="term_status" :value="$term->term_status" /></td>
                    <td class="actions-cell">
                        <x-row-actions>
                            <button type="button" class="row-menu-item" data-modal-open="edit-term-{{ $term->term_id }}"><x-icon name="pencil" :size="16" />Edit term</button>
                        </x-row-actions>
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
    </div>

    @endif

    @foreach ($terms as $term)
        <x-app-modal id="edit-term-{{ $term->term_id }}" :title="'Edit term — '.$term->term_code">
            <form method="POST" action="{{ route('registrar.terms.update', $term->term_id) }}" data-loading-message="Saving the term — please wait.">
                @method('PATCH')
                @csrf

                <input type="hidden" name="term_code" value="{{ old('term_code', $term->term_code) }}">
                <input type="hidden" name="academic_year" value="{{ old('academic_year', $term->academic_year) }}">
                <input type="hidden" name="semester_name" value="{{ old('semester_name', $term->semester_name) }}">
                <p class="note">{{ $term->academic_year }} — {{ $term->semester_name }}</p>

                <label for="starts_on_{{ $term->term_id }}">Starts</label>
                <input type="date" id="starts_on_{{ $term->term_id }}" name="starts_on"
                       value="{{ old('starts_on', date('Y-m-d', strtotime($term->starts_on))) }}" @if ($errors->has('starts_on')) aria-invalid="true" aria-describedby="form-errors" @endif>

                <label for="ends_on_{{ $term->term_id }}">Ends</label>
                <input type="date" id="ends_on_{{ $term->term_id }}" name="ends_on"
                       value="{{ old('ends_on', date('Y-m-d', strtotime($term->ends_on))) }}" @if ($errors->has('ends_on')) aria-invalid="true" aria-describedby="form-errors" @endif>

                <label for="term_status_{{ $term->term_id }}">Status</label>
                <select id="term_status_{{ $term->term_id }}" name="term_status" required @if ($errors->has('term_status')) aria-invalid="true" aria-describedby="form-errors" @endif>
                    <option value="DRAFT" @selected(old('term_status', $term->term_status) === 'DRAFT')>{{ \App\Support\Ui\StatusCatalog::label('term_status', 'DRAFT') }}</option>
                    <option value="ACTIVE" @selected(old('term_status', $term->term_status) === 'ACTIVE')>{{ \App\Support\Ui\StatusCatalog::label('term_status', 'ACTIVE') }}</option>
                    <option value="CLOSED" @selected(old('term_status', $term->term_status) === 'CLOSED')>{{ \App\Support\Ui\StatusCatalog::label('term_status', 'CLOSED') }}</option>
                </select>

                <button type="submit" data-loading-label="Saving term…">Save</button>
            </form>
        </x-app-modal>
    @endforeach
@endsection
