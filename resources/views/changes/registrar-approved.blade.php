@extends('layouts.app')

@section('title', 'Approved corrections awaiting application')

@section('content')
    <h1>Approved corrections awaiting application</h1>

    <p class="note">
        Registrar applies a fully approved correction in one transaction. Application requires
        action-bound passkey step-up (Registrar role-action interpretation marked [NEW]/[OPEN] pending
        SEAIT confirmation).
    </p>

    @if ($requests->isEmpty())
        <p>No approved requests are awaiting application.</p>
    @else
        <table>
            <thead>
                <tr>
                    <th scope="col">Student</th>
                    <th scope="col">Subject/Section/Term</th>
                    <th scope="col">Route</th>
                    <th scope="col">Proposed</th>
                    <th scope="col">Requested (UTC)</th>
                    <th scope="col">Action</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($requests as $r)
                    <tr>
                        <td>{{ $r->student_name }} ({{ $r->student_number ?? '—' }})</td>
                        <td>{{ $r->subject_code }} {{ $r->section_code }} — {{ $r->term_code }}</td>
                        <td><x-status-badge kind="route" :value="$r->route_type" /></td>
                        <td><x-status-badge kind="mark_type" :value="$r->proposed_mark_type" /> {{ $r->proposed_grade ?? $r->proposed_percentage_normalized ?? '' }}</td>
                        <td>{{ $r->requested_at_utc }}</td>
                        <td>
                            <p><a href="{{ route('changes.show', $r->change_request_id) }}">View</a></p>

                            <form method="POST" action="{{ route('changes.apply', $r->change_request_id) }}"
                                  data-passkey-protected-form
                                  data-passkey-action="{{ \App\Support\Auth\PasskeyStepUp::ACTION_REGISTRAR_APPLY_CHANGE }}"
                                  data-passkey-target="{{ $r->change_request_id }}"
                                  data-loading-message="Applying the approved correction — please wait.">
                                @csrf

                                <p class="note">Requires passkey step-up</p>

                                <button type="submit" data-loading-label="Applying correction…">Apply approved change</button>
                            </form>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    @include('partials.passkey-stepup')
@endsection
