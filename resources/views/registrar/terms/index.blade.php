@extends('layouts.app')

@section('title', 'Terms · BAKAS')

@section('content')
    <h1>Academic terms</h1>

    <form method="POST" action="{{ route('registrar.terms.store') }}">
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

    @include('partials.table-tools')
    <table data-table-enhance>
        <thead>
            <tr>
                <th scope="col">Term code</th>
                <th scope="col">Academic year</th>
                <th scope="col">Semester</th>
                <th scope="col">Starts</th>
                <th scope="col">Ends</th>
                <th scope="col">Status</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($terms as $term)
                <tr>
                    <td>{{ $term->term_code }}</td>
                    <td>{{ $term->academic_year }}</td>
                    <td>{{ $term->semester_name }}</td>
                    <td>{{ date('Y-m-d', strtotime($term->starts_on)) }}</td>
                    <td>{{ date('Y-m-d', strtotime($term->ends_on)) }}</td>
                    <td>
                        <p><x-status-badge kind="term_status" :value="$term->term_status" /></p>

                        <form method="POST" action="{{ route('registrar.terms.update', $term->term_id) }}">
                            @method('PATCH')
                            @csrf

                            <input type="hidden" name="term_code" value="{{ old('term_code', $term->term_code) }}">
                            <input type="hidden" name="academic_year" value="{{ old('academic_year', $term->academic_year) }}">
                            <input type="hidden" name="semester_name" value="{{ old('semester_name', $term->semester_name) }}">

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
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
@endsection
