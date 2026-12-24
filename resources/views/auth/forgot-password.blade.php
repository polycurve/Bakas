@extends('layouts.auth')

@section('title', 'Reset your password · BAKAS')

@section('content')
    <h1>Reset your password</h1>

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

    <form method="POST" action="{{ route('password.email') }}">
        @csrf

        <label for="email">Email address</label>
        <input id="email" name="email" type="email" required autocomplete="username" value="{{ old('email') }}">

        <button type="submit">Send password reset link</button>
    </form>

    <p><a href="{{ route('login') }}">Back to sign in</a></p>
@endsection
