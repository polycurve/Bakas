@extends('layouts.auth')

@section('title', 'Set up two-factor authentication · BAKAS')

@section('content')
    <h1>Set up two-factor authentication</h1>

    <p>Scan the secret below with your authenticator app, or enter it manually, then confirm with the six-digit code the app shows.</p>

    <div class="secret-box">
        <label for="secret">Your setup secret</label>
        <code id="secret">{{ $secret }}</code>
    </div>

    <p><a href="{{ $otpauthUri }}">Open in authenticator app</a></p>

    @if ($errors->any())
        <div role="alert">
            <ul>
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="POST" action="{{ route('security.first-factor-enrollment.confirm') }}">
        @csrf

        <label for="code">Authentication code</label>
        <input id="code" name="code" type="text" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" required autocomplete="one-time-code">

        <button type="submit">Confirm and continue</button>
    </form>
@endsection
