@extends('layouts.app')

@section('title', 'Dashboard · BAKAS')

@section('content')
    <h1>{{ $summary['role_label'] }} dashboard</h1>

    <p>Welcome back, <strong>{{ $summary['display_name'] }}</strong>.</p>

    @if ($summary['widget'] !== null)
        @include('dashboard.'.$summary['widget'], ['data' => $summary['data']])
    @else
        <section class="panel">
            <p>No dashboard summary is configured for this role.</p>
        </section>
    @endif
@endsection
