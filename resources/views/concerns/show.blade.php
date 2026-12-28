@extends('layouts.app')

@section('title', 'Grade concern #'.$ticket->ticket_id)

@section('content')
    <h1>Grade concern #{{ $ticket->ticket_id }}</h1>

    <dl class="meta">
        <dt>Student</dt>
        <dd>{{ $ticket->student_name }}</dd>

        <dt>Subject/Section/Term</dt>
        <dd>{{ $ticket->subject_code }} {{ $ticket->section_code }} — {{ $ticket->term_code }}</dd>

        <dt>Category</dt>
        <dd><x-status-badge kind="concern_category" :value="$ticket->category" /></dd>

        <dt>Message</dt>
        <dd>{{ $ticket->message }}</dd>

        <dt>Status</dt>
        <dd><x-status-badge kind="ticket_status" :value="$ticket->ticket_status" /></dd>

        <dt>Staff response</dt>
        <dd>{{ $ticket->staff_response ?? '—' }}</dd>

        <dt>Opened</dt>
        <dd><x-human-date :value="$ticket->opened_at_utc" :relative="true" /></dd>

        <dt>Resolved</dt>
        <dd><x-human-date :value="$ticket->resolved_at_utc" :relative="true" /></dd>
    </dl>

    @include('partials.timezone-note')

    @if ($canRespond)
        <section class="panel" aria-labelledby="respond-heading">
            <h2 id="respond-heading">Respond</h2>

            <form method="POST" action="{{ route('concerns.update', $ticket->ticket_id) }}">
                @csrf
                @method('PATCH')

                <label for="ticket_status">Status</label>
                <select id="ticket_status" name="ticket_status" required @if ($errors->has('ticket_status')) aria-invalid="true" aria-describedby="form-errors" @endif>
                    <option value="OPEN" {{ old('ticket_status', $ticket->ticket_status) === 'OPEN' ? 'selected' : '' }}>{{ \App\Support\Ui\StatusCatalog::label('ticket_status', 'OPEN') }}</option>
                    <option value="IN_REVIEW" {{ old('ticket_status', $ticket->ticket_status) === 'IN_REVIEW' ? 'selected' : '' }}>{{ \App\Support\Ui\StatusCatalog::label('ticket_status', 'IN_REVIEW') }}</option>
                    <option value="RESOLVED" {{ old('ticket_status', $ticket->ticket_status) === 'RESOLVED' ? 'selected' : '' }}>{{ \App\Support\Ui\StatusCatalog::label('ticket_status', 'RESOLVED') }}</option>
                    <option value="CLOSED" {{ old('ticket_status', $ticket->ticket_status) === 'CLOSED' ? 'selected' : '' }}>{{ \App\Support\Ui\StatusCatalog::label('ticket_status', 'CLOSED') }}</option>
                </select>

                <label for="staff_response">Staff response</label>
                <textarea id="staff_response" name="staff_response" maxlength="3000" @if ($errors->has('staff_response')) aria-invalid="true" aria-describedby="form-errors" @endif>{{ old('staff_response', $ticket->staff_response) }}</textarea>

                <p class="note">Responses cannot change grades; corrections use the grade-change workflow.</p>

                <button type="submit" data-loading-label="Saving response…">Save response</button>
            </form>
        </section>
    @endif

    @if (auth()->user()->role_code === 'STUDENT')
        <p><a href="{{ route('student.concerns.index') }}">My concerns</a></p>
    @else
        <p><a href="{{ route('dashboard') }}">Back to dashboard</a></p>
    @endif
@endsection
