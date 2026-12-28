@extends('layouts.app')

@section('title', 'Notifications')

@section('content')
    <div class="page-head">
        <div>
            <h1>Notifications</h1>
            <p class="page-subtitle">Decisions, submissions, slip changes and concern updates for your role.</p>
        </div>
    </div>

    @include('partials.timezone-note')

    <p class="note" data-notifications-summary>
        @if ($unreadCount > 0)
            {{ $unreadCount }} unread notification{{ $unreadCount === 1 ? '' : 's' }}.
        @else
            No unread notifications.
        @endif
        @if ($lastSeenAtUtc)
            Last marked read: <x-human-date :value="$lastSeenAtUtc" :relative="true" />
        @endif
    </p>

    @if ($unreadCount > 0)
        <form method="POST" action="{{ route('notifications.read') }}" data-notifications-read-form>
            @csrf
            <input type="hidden" name="notifications_read" value="1">
            <button type="submit" class="btn-secondary" data-loading-label="Marking as read…"><x-icon name="check-check" :size="16" />Mark all as read</button>
        </form>
    @endif

    @if ($items === [])
        <div class="empty-state">
            <span class="empty-icon" aria-hidden="true"><x-icon name="bell" :size="24" /></span>
            <div>
                <p class="empty-title">No notifications yet.</p>
                <p class="note">Decisions, submissions, slip changes and concern updates for your role will appear here.</p>
            </div>
        </div>
    @else
        <ul class="notifications-list">
            @foreach ($items as $item)
                <li class="notification-item{{ $item['is_unread'] ? ' notification-item--unread' : '' }}" data-notification-item data-unread="{{ $item['is_unread'] ? 'true' : 'false' }}">
                    <span class="notification-icon" aria-hidden="true"><x-icon :name="$item['icon']" :size="20" /></span>
                    <div class="notification-body">
                        <p class="notification-title">
                            {{ $item['title'] }}
                            @if ($item['is_unread'])
                                <span class="badge badge--warning">Unread</span>
                            @endif
                        </p>
                        <p class="note">{{ $item['detail'] }}</p>
                        <p class="note"><x-human-date :value="$item['occurred_at_utc']" :relative="true" /></p>
                    </div>
                    <p class="notification-action"><a href="{{ $item['url'] }}">Open</a></p>
                </li>
            @endforeach
        </ul>
    @endif
@endsection
