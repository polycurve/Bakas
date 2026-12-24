@extends('layouts.auth')

@section('title', 'Sign in · BAKAS')

@section('content')
    <h1>Sign in to BAKAS</h1>

    @if (session('status'))
        <p role="status">{{ session('status') }}</p>
    @endif

    @if ($errors->any())
        <div role="alert">
            <ul>
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="POST" action="{{ route('login.store') }}">
        @csrf

        <label for="email">Email address</label>
        <input id="email" name="email" type="email" required autofocus autocomplete="username" value="{{ old('email') }}">

        <label for="password">Password</label>
        <input id="password" name="password" type="password" required autocomplete="current-password">

        <button type="submit">Sign in</button>
    </form>
@endsection
