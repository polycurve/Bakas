@extends('layouts.app')

@section('title', 'Security events (redacted) · BAKAS')

@section('content')
    <h1>Security events (redacted)</h1>

    <p class="note">
        Read-only redacted view. IP addresses are masked; user agents and event details are not exposed.
    </p>

    @if ($events->isEmpty())
        <p>No security events recorded.</p>
    @else
        <table>
            <thead>
                <tr>
                    <th scope="col">Occurred (UTC)</th>
                    <th scope="col">Category</th>
                    <th scope="col">Event</th>
                    <th scope="col">Target</th>
                    <th scope="col">Result</th>
                    <th scope="col">Actor user id</th>
                    <th scope="col">IP (masked)</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($events as $event)
                    <tr>
                        <td>{{ $event->occurred_at_utc }}</td>
                        <td>{{ $event->event_category }}</td>
                        <td>{{ $event->event_name }}</td>
                        <td>{{ $event->target_type ?? '—' }}{{ $event->target_id ? ' #'.$event->target_id : '' }}</td>
                        <td>{{ $event->result }}</td>
                        <td>{{ $event->actor_user_id ?? '—' }}</td>
                        <td>{{ $event->ip_address ?? '—' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        {{ $events->links() }}
    @endif
@endsection
