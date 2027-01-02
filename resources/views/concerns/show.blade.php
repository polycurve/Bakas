@extends('layouts.app')

@section('title', 'Grade concern #'.$ticket->ticket_id)

@section('content')
    <h1>Grade concern #{{ $ticket->ticket_id }}</h1>

    @if ($isMasked ?? false)
        <p class="note queue-context" data-privacy-mask-note><x-icon name="shield-check" :size="16" />Student names and numbers are masked in Program Head views for privacy.</p>
    @endif

    <dl class="meta">
        <dt>Student</dt>
        <dd>{{ $ticket->student_name }}</dd>

        <dt>Subject/Section/Term</dt>
        <dd>{{ $ticket->subject_code }} {{ $ticket->section_code }} · {{ $ticket->term_code }}</dd>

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

    @if ($canRespond && $nextStatuses !== [])
        <section class="panel" aria-labelledby="respond-heading">
            <h2 id="respond-heading">Respond</h2>

            <form method="POST" action="{{ route('concerns.update', $ticket->ticket_id) }}">
                @csrf
                @method('PATCH')

                <label for="ticket_status">Status</label>
                <select id="ticket_status" name="ticket_status" required @if ($errors->has('ticket_status')) aria-invalid="true" aria-describedby="form-errors" @endif>
                    @foreach ($nextStatuses as $status)
                        <option value="{{ $status }}" {{ old('ticket_status') === $status ? 'selected' : '' }}>{{ \App\Support\Ui\StatusCatalog::label('ticket_status', $status) }}</option>
                    @endforeach
                </select>

                <label for="staff_response">Staff response</label>
                <textarea id="staff_response" name="staff_response" maxlength="3000" @if ($errors->has('staff_response')) aria-invalid="true" aria-describedby="form-errors" @endif>{{ old('staff_response', $ticket->staff_response) }}</textarea>

                <p class="note">Tickets move Open → In review → Resolved or Closed. Responses cannot change grades; corrections use the grade-change workflow.</p>

                <button type="submit" data-loading-label="Saving response…">Save response</button>
            </form>
        </section>
    @elseif ($canRespond)
        <p class="note" data-concern-final-note>No further status changes are available for a resolved or closed concern.</p>
    @endif

    @if (auth()->user()->role_code === 'STUDENT')
        <p><a href="{{ route('student.concerns.index') }}">My concerns</a></p>
    @elseif (in_array(auth()->user()->role_code, \App\Http\Controllers\ConcernController::STAFF_LIST_ROLES, true))
        <p><a href="{{ route('concerns.index') }}">Back to concerns</a></p>
    @else
        <p><a href="{{ route('dashboard') }}">Back to dashboard</a></p>
    @endif
@endsection
