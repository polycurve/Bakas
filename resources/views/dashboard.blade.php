@extends('layouts.auth')

@section('title', 'Dashboard · BAKAS')

@section('content')
    <h1>BAKAS Dashboard</h1>

    <p>Welcome back, <strong>{{ auth()->user()->display_name }}</strong> — role: <strong>{{ auth()->user()->role_code }}</strong>.</p>

    <form method="POST" action="{{ route('logout') }}">
        @csrf

        <button type="submit">Sign out</button>
    </form>
@endsection
