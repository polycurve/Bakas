@extends('layouts.app')

@section('title', 'My grade concerns')

@section('content')
    <h1>My grade concerns</h1>

    <section class="panel" aria-labelledby="open-concern-heading">
        <h2 id="open-concern-heading">Open a concern</h2>

        @if ($enrollments->isEmpty())
            <p>You have no enrollments.</p>
        @else
            <table>
                <thead>
                    <tr>
                        <th scope="col">Subject/Section/Term</th>
                        <th scope="col">Open concern</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($enrollments as $enrollment)
                        <tr>
                            <td>{{ $enrollment->subject_code }} {{ $enrollment->section_code }} — {{ $enrollment->term_code }}</td>
                            <td>
                                <form method="POST" action="{{ route('student.concerns.store', $enrollment->enrollment_id) }}">
                                    @csrf

                                    <label for="category_{{ $enrollment->enrollment_id }}">Category</label>
                                    <select id="category_{{ $enrollment->enrollment_id }}" name="category" required @if ($errors->has('category')) aria-invalid="true" aria-describedby="form-errors" @endif>
                                        <option value="GRADE_QUERY" {{ old('category') === 'GRADE_QUERY' ? 'selected' : '' }}>{{ \App\Support\Ui\StatusCatalog::label('concern_category', 'GRADE_QUERY') }}</option>
                                        <option value="COMPUTATION_QUERY" {{ old('category') === 'COMPUTATION_QUERY' ? 'selected' : '' }}>{{ \App\Support\Ui\StatusCatalog::label('concern_category', 'COMPUTATION_QUERY') }}</option>
                                        <option value="MISSING_GRADE" {{ old('category') === 'MISSING_GRADE' ? 'selected' : '' }}>{{ \App\Support\Ui\StatusCatalog::label('concern_category', 'MISSING_GRADE') }}</option>
                                        <option value="OTHER" {{ old('category') === 'OTHER' ? 'selected' : '' }}>{{ \App\Support\Ui\StatusCatalog::label('concern_category', 'OTHER') }}</option>
                                    </select>

                                    <label for="message_{{ $enrollment->enrollment_id }}">Message</label>
                                    <textarea id="message_{{ $enrollment->enrollment_id }}" name="message" required maxlength="3000" @if ($errors->has('message')) aria-invalid="true" aria-describedby="form-errors" @endif>{{ old('message') }}</textarea>

                                    <button type="submit" data-loading-label="Opening concern…">Open concern</button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </section>

    <section class="panel" aria-labelledby="my-concerns-heading">
        <h2 id="my-concerns-heading">My concerns</h2>

        @if ($tickets->isEmpty())
            <p>No concerns opened.</p>
        @else
            <table>
                <thead>
                    <tr>
                        <th scope="col">Subject/Section</th>
                        <th scope="col">Category</th>
                        <th scope="col">Status</th>
                        <th scope="col">Opened (UTC)</th>
                        <th scope="col">Response</th>
                        <th scope="col">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($tickets as $ticket)
                        <tr>
                            <td>{{ $ticket->subject_code }} {{ $ticket->section_code }}</td>
                            <td><x-status-badge kind="concern_category" :value="$ticket->category" /></td>
                            <td><x-status-badge kind="ticket_status" :value="$ticket->ticket_status" /></td>
                            <td>{{ $ticket->opened_at_utc }}</td>
                            <td>{{ $ticket->staff_response ?? '—' }}</td>
                            <td><a href="{{ route('concerns.show', $ticket->ticket_id) }}">View</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </section>
@endsection
