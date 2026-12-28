@extends('layouts.app')

@section('title', 'My grade slips')

@section('content')
    <h1>My grade slips</h1>

    @if (session('slip_verification_url'))
        <p role="status">Verification link (shown once): <code>{{ session('slip_verification_url') }}</code></p>
    @endif

    @if ($slips->isEmpty())
        <p>No grade slips issued yet.</p>
    @else
        <table>
            <thead>
                <tr>
                    <th scope="col">Term</th>
                    <th scope="col">Version</th>
                    <th scope="col">Status</th>
                    <th scope="col">Issued (UTC)</th>
                    <th scope="col">Actions</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($slips as $slip)
                    <tr>
                        <td>{{ $slip->term_code }}</td>
                        <td>{{ $slip->version_no }}</td>
                        <td><x-status-badge kind="slip_status" :value="$slip->slip_status" /></td>
                        <td>{{ $slip->issued_at_utc }}</td>
                        <td><a href="{{ route('student.slips.pdf', $slip->grade_slip_id) }}" data-no-loading>Download PDF</a></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
@endsection
