@extends('layouts.auth')

@section('title', 'Save your recovery codes · BAKAS')

@section('content')
    <h1>Save your recovery codes</h1>

    <p>Each code works once. Store them securely. They will not be shown again.</p>

    <ul class="codes">
        @foreach ($codes as $code)
            <li><code>{{ $code }}</code></li>
        @endforeach
    </ul>

    <form method="POST" action="{{ route('security.first-factor-enrollment.acknowledge') }}">
        @csrf

        <button type="submit">I have saved my recovery codes</button>
    </form>
@endsection
