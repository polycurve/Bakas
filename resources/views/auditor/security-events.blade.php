@extends('layouts.app')

@section('title', 'Security events (redacted) · BAKAS')

@section('content')
    <h1>Security events (redacted)</h1>

    <p class="note">
        Read-only redacted view. IP addresses are masked; user agents and event details are not exposed.
    </p>

    @if ($events->isEmpty())
        <div class="empty-state">
            <span class="empty-icon" aria-hidden="true"><x-icon name="activity" :size="24" /></span>
            <div>
                <p class="empty-title">No security events recorded.</p>
                <p class="note">Authentication and account activity will appear here once recorded.</p>
            </div>
        </div>
    @else
        @include('partials.timezone-note')
        <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th scope="col">Occurred</th>
                    <th scope="col">Category</th>
                    <th scope="col">Event</th>
                    <th scope="col">Target</th>
                    <th scope="col">Result</th>
                    <th scope="col" class="col-num">Actor user id</th>
                    <th scope="col">IP (masked)</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($events as $event)
                    <tr>
                        <td class="col-nowrap"><x-human-date :value="$event->occurred_at_utc" :relative="true" /></td>
                        <td><x-status-badge kind="audit_category" :value="$event->event_category" /></td>
                        <td>{{ \App\Support\Ui\StatusCatalog::label('audit_event', $event->event_name) }}</td>
                        <td>
                            @if ($event->target_type !== null)
                                <x-status-badge kind="target_type" :value="$event->target_type" />
                            @else
                                —
                            @endif
                            @if ($event->target_id)
                                <span>#{{ $event->target_id }}</span>
                            @endif
                        </td>
                        <td><x-status-badge kind="audit_result" :value="$event->result" /></td>
                        <td class="col-num">{{ $event->actor_user_id ?? '—' }}</td>
                        <td>{{ $event->ip_address ?? '—' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        </div>

        {{ $events->links() }}
    @endif
@endsection
