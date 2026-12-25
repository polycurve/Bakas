@extends('layouts.app')

@section('title', 'Grade slips')

@section('content')
    <h1>Grade slips</h1>

    @if ($slips->isEmpty())
        <p>No grade slips issued yet.</p>
    @else
        <table>
            <thead>
                <tr>
                    <th scope="col">Student</th>
                    <th scope="col">Term</th>
                    <th scope="col">Version</th>
                    <th scope="col">Status</th>
                    <th scope="col">Issued (UTC)</th>
                    <th scope="col">Revoked (UTC)</th>
                    <th scope="col">Actions</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($slips as $slip)
                    <tr>
                        <td>{{ $slip->student_name }} ({{ $slip->student_number ?? '—' }})</td>
                        <td>{{ $slip->term_code }}</td>
                        <td>{{ $slip->version_no }}</td>
                        <td>{{ $slip->slip_status }}</td>
                        <td>{{ $slip->issued_at_utc }}</td>
                        <td>
                            {{ $slip->revoked_at_utc ?? '—' }}
                            @if ($slip->revocation_reason)
                                <br><span class="note">{{ $slip->revocation_reason }}</span>
                            @endif
                        </td>
                        <td>
                            <p><a href="{{ route('registrar.slips.pdf', $slip->grade_slip_id) }}">PDF</a></p>

                            @if ($slip->slip_status === 'VALID')
                                <form method="POST" action="{{ route('registrar.slips.revoke', $slip->grade_slip_id) }}">
                                    @csrf

                                    <label for="reason_{{ $slip->grade_slip_id }}">Revocation reason</label>
                                    <input id="reason_{{ $slip->grade_slip_id }}" name="reason" type="text" required maxlength="1000" placeholder="Revocation reason">

                                    <p class="note">Requires passkey step-up</p>

                                    <button type="submit">Revoke</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    @include('partials.passkey-stepup')
@endsection
