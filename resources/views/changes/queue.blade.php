@extends('layouts.app')

@section('title', $title)

@section('content')
    <h1>{{ $title }}</h1>

    @if ($decisionRoute === 'changes.vpaa-decision')
        <p class="note">Timely requests accepted within the two-week intake window remain processable after the cutoff; no separate decision deadline is invented.</p>
    @endif

    @if ($requests->isEmpty())
        <p>No requests in this queue.</p>
    @else
        <table>
            <thead>
                <tr>
                    <th scope="col">Student</th>
                    <th scope="col">Subject/Section</th>
                    <th scope="col">Route</th>
                    <th scope="col">Status</th>
                    <th scope="col">Requested (UTC)</th>
                    <th scope="col">Old → Proposed</th>
                    <th scope="col">Decision</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($requests as $r)
                    <tr>
                        <td>{{ $r->student_name }} ({{ $r->student_number ?? '—' }})</td>
                        <td>{{ $r->subject_code }} {{ $r->section_code }} — {{ $r->term_code }}</td>
                        <td><x-status-badge kind="route" :value="$r->route_type" /></td>
                        <td><x-status-badge kind="change_status" :value="$r->request_status" /></td>
                        <td>{{ $r->requested_at_utc }}</td>
                        <td>
                            <x-status-badge kind="mark_type" :value="$r->old_mark_type" /> {{ $r->old_grade ?? $r->old_percentage_normalized ?? '' }} →
                            <x-status-badge kind="mark_type" :value="$r->proposed_mark_type" /> {{ $r->proposed_grade ?? $r->proposed_percentage_normalized ?? '' }}
                        </td>
                        <td>
                            <p><a href="{{ route('changes.show', $r->change_request_id) }}">View</a></p>

                            <form method="POST" action="{{ route($decisionRoute, $r->change_request_id) }}">
                                @csrf

                                <label for="decision_{{ $r->change_request_id }}">Decision</label>
                                <select id="decision_{{ $r->change_request_id }}" name="decision" required>
                                    @foreach ($decisions as $d)
                                        <option value="{{ $d }}">{{ \App\Support\Ui\StatusCatalog::label('decision_option', $d) }}</option>
                                    @endforeach
                                </select>

                                <label for="decision_reason_{{ $r->change_request_id }}">Decision reason</label>
                                <textarea id="decision_reason_{{ $r->change_request_id }}" name="decision_reason" required maxlength="2000"></textarea>

                                <label for="totp_code_{{ $r->change_request_id }}">Fresh TOTP code</label>
                                <input id="totp_code_{{ $r->change_request_id }}" name="totp_code" type="text" required pattern="[0-9]{6}" maxlength="6" inputmode="numeric" autocomplete="one-time-code">

                                <button type="submit">Record decision</button>
                            </form>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
@endsection
