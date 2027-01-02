<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', config('app.name', 'BAKAS'))</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="page-app">
@php
    $currentUser = auth()->user();
    $currentRoute = request()->route()?->getName();
    $navGroups = \App\Support\Ui\NavigationCatalog::groupsFor($currentUser, $currentRoute);
    $paletteCommands = \App\Support\Ui\NavigationCatalog::paletteCommands($currentUser, $navGroups);
    $pageMeta = \App\Support\Ui\NavigationCatalog::pageMeta(request());
    $initials = \App\Support\Ui\NavigationCatalog::initials((string) $currentUser->display_name);
@endphp
    <a class="skip-link" href="#main-content">Skip to main content</a>

    @include('partials.loading-assurance')

    <div class="shell">
        <button type="button" class="sidebar-overlay" data-sidebar-overlay aria-label="Close navigation" tabindex="-1"></button>

        <aside id="app-sidebar" class="sidebar" data-sidebar aria-label="Sidebar">
            <div class="sidebar-head">
                <a class="brand" href="{{ route('dashboard') }}">
                    <span class="brand-mark" aria-hidden="true"><x-icon name="shield-check" :size="20" /></span>
                    <span class="nav-label brand-word">BAKAS</span>
                </a>
                <button type="button" class="sidebar-collapse" data-sidebar-collapse aria-controls="app-sidebar" aria-expanded="true" aria-label="Collapse sidebar">
                    <x-icon name="chevrons-left" :size="16" />
                </button>
            </div>
            <p class="shell-subtitle nav-label">Grade management &amp; verification</p>

            <nav aria-label="Main">
                @foreach ($navGroups as $group)
                    <div class="nav-section">
                        <p class="nav-section-label nav-label">{{ $group['label'] }}</p>
                        <div class="nav-items">
                            @foreach ($group['items'] as $item)
                                <a href="{{ route($item['route']) }}" class="nav-link"@if ($item['active_now']) aria-current="page"@endif title="{{ $item['label'] }}"><x-icon :name="$item['icon']" :size="16" /><span class="nav-label">{{ $item['label'] }}</span>@if (($item['pending_count'] ?? 0) > 0)<span class="nav-badge" data-nav-badge>{{ $item['pending_count'] > 99 ? '99+' : $item['pending_count'] }}<span class="sr-only"> pending</span></span>@endif</a>
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </nav>

            <div class="sidebar-footer">
                <div class="user-card">
                    <span class="avatar" aria-hidden="true">{{ $initials }}</span>
                    <div class="user-card-meta">
                        <span class="user-name">{{ $currentUser->display_name }}</span>
                        <x-status-badge kind="role" :value="$currentUser->role_code" />
                    </div>
                </div>
                <form method="POST" action="{{ route('logout') }}" data-loading-message="Signing you out safely, please wait.">
                    @csrf
                    <button type="submit" data-loading-label="Signing out…"><x-icon name="log-out" :size="16" /><span class="nav-label">Sign out</span></button>
                </form>
            </div>
        </aside>

        <div class="workspace">
            <header class="topbar">
                <div class="topbar-heading">
                    <button type="button" class="topbar-menu" data-sidebar-open aria-controls="app-sidebar" aria-expanded="false" aria-label="Open navigation">
                        <x-icon name="menu" :size="24" />
                    </button>
                    <div class="page-heading">
                        <nav aria-label="Breadcrumb" class="breadcrumbs">
                            <ol>
                                @foreach ($pageMeta['breadcrumbs'] as $crumb)
                                    <li>
                                        @if ($crumb['url'] !== null)
                                            <a href="{{ $crumb['url'] }}">{{ $crumb['label'] }}</a>
                                        @else
                                            <span aria-current="location">{{ $crumb['label'] }}</span>
                                        @endif
                                    </li>
                                @endforeach
                            </ol>
                        </nav>
                        <span class="topbar-title">{{ $pageMeta['title'] }}</span>
                    </div>
                </div>

                <form class="topbar-search" role="search" method="GET" action="{{ route('dashboard') }}" data-search-form data-loading-message="Searching the records you can access, please wait.">
                    <label class="sr-only" for="global-search">Search sections, subjects, and students in your scope</label>
                    <span class="search-field">
                        <x-icon name="search" :size="16" />
                        <input id="global-search" type="search" name="q" value="{{ request('q') }}" placeholder="Search sections, subjects, students…" maxlength="100" autocomplete="off">
                    </span>
                    <button type="submit" class="search-button" data-loading-label="Searching…">Search</button>
                </form>

                @php($notificationPreview = app(\App\Support\Notifications\UserNotifications::class)->previewFor($currentUser, 5))
                @php($notificationUnread = (int) ($notificationPreview['unread_count'] ?? 0))
                <div class="notification-menu" data-notification-menu>
                    <button type="button" class="notification-bell" data-notification-bell data-notification-toggle aria-haspopup="dialog" aria-expanded="false" aria-controls="notification-popover" aria-label="Notifications{{ $notificationUnread > 0 ? ', '.$notificationUnread.' unread' : '' }}">
                        <x-icon name="bell" :size="20" />
                        @if ($notificationUnread > 0)
                            <span class="notification-count" data-notification-count>{{ $notificationUnread > 99 ? '99+' : $notificationUnread }}</span>
                        @endif
                        <span class="sr-only">Notifications</span>
                    </button>

                    <div id="notification-popover" class="notification-popover" role="dialog" aria-label="Recent notifications" data-notification-popover hidden>
                        <div class="notification-popover-head">
                            <p class="notification-popover-title">Notifications</p>
                            <a href="{{ route('notifications.index') }}" class="notification-popover-more" data-notification-see-all>See all notifications</a>
                        </div>

                        @if (($notificationPreview['items'] ?? []) === [])
                            <p class="note notification-popover-empty">No notifications yet.</p>
                        @else
                            <ul class="notification-popover-list">
                                @foreach ($notificationPreview['items'] as $item)
                                    <li class="notification-popover-item{{ $item['is_unread'] ? ' notification-popover-item--unread' : '' }}" data-notification-preview-item data-unread="{{ $item['is_unread'] ? 'true' : 'false' }}">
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
                                            <p class="notification-action"><a href="{{ $item['url'] }}">Open</a></p>
                                        </div>
                                    </li>
                                @endforeach
                            </ul>
                        @endif

                        @if ($notificationUnread > 0)
                            <form method="POST" action="{{ route('notifications.read') }}" class="notification-popover-foot" data-notification-popover-read-form>
                                @csrf
                                <input type="hidden" name="notifications_read" value="1">
                                <button type="submit" class="btn-secondary" data-loading-label="Marking as read…"><x-icon name="check-check" :size="16" />Mark all as read</button>
                            </form>
                        @endif
                    </div>
                </div>

                <button type="button" class="palette-trigger" data-command-palette-open aria-haspopup="dialog" aria-expanded="false" aria-label="Open Jump to page launcher">
                    <x-icon name="command" :size="16" />
                    <span class="palette-trigger-label">Jump to</span>
                    <kbd>Ctrl K</kbd>
                </button>
            </header>

            <main id="main-content" class="wrap" tabindex="-1">
                @if (isset($search) && is_array($search) && ($search['active'] ?? false))
                    @include('partials.global-search-results', ['search' => $search])
                @endif

                <div class="toast-region" data-toast-region aria-live="polite" aria-atomic="true">
                    @if (session('status'))
                        <div class="toast toast--success" role="status" data-toast><x-icon name="circle-check" :size="20" /><span>{{ session('status') }}</span></div>
                    @endif
                </div>

                @if ($errors->any())
                    <div id="form-errors" role="alert" tabindex="-1">
                        <x-icon name="circle-alert" :size="20" />
                        <div>
                            <ul>
                                @foreach ($errors->all() as $error)
                                    <li>{{ $error }}</li>
                                @endforeach
                            </ul>
                        </div>
                    </div>
                @endif

                @if ($pageMeta['back'] !== null)
                    <p class="page-back-bar">
                        <a class="page-back-link" href="{{ $pageMeta['back']['url'] }}" data-back-link>
                            <x-icon name="arrow-left" :size="16" />
                            <span>Back to {{ $pageMeta['back']['label'] }}</span>
                        </a>
                    </p>
                @endif

                @yield('content')
            </main>
        </div>
    </div>

    @include('partials.command-palette', ['paletteCommands' => $paletteCommands])
    @include('partials.confirm-dialog')

    @stack('scripts')
</body>
</html>
