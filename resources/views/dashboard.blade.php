@extends('layouts.app')

@section('title', 'Dashboard · BAKAS')

@section('content')
    <h1>{{ $summary['role_label'] }} dashboard</h1>

    <p>Welcome back, <strong>{{ $summary['display_name'] }}</strong>.</p>

    @if ($summary['widget'] !== null)
        @include('dashboard.'.$summary['widget'], ['data' => $summary['data']])
    @else
        <section class="panel">
            <div class="empty-state">
            <span class="empty-icon" aria-hidden="true"><x-icon name="inbox" :size="24" /></span>
            <div>
                <p class="empty-title">No dashboard summary is configured for this role.</p>
            </div>
        </div>
        </section>
    @endif
@endsection
