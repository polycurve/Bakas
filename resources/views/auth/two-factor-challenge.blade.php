@extends('layouts.auth')

@section('title', 'Two-factor verification · BAKAS')

@section('content')
    <h1>Two-factor verification</h1>

    @if ($errors->any())
        <div role="alert">
            <ul>
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="POST" action="{{ route('two-factor-challenge.store') }}">
        @csrf

        <label for="code">Authentication code</label>
        <input id="code" name="code" type="text" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code">

        <label for="recovery_code">or recovery code</label>
        <input id="recovery_code" name="recovery_code" type="text" autocomplete="off">

        <button type="submit">Verify</button>
    </form>
@endsection
