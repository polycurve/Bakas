@extends('layouts.app')

@section('title', 'Grade history')

@section('content')
    <h1>Grade history — {{ $subjectCode }}</h1>

    @if ($events->isEmpty())
        <p>No recorded history events for this grade entry.</p>
    @else
        <table>
            <thead>
                <tr>
                    <th scope="col">Sequence</th>
                    <th scope="col">Event</th>
                    <th scope="col">Recorded (UTC)</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($events as $event)
                    <tr>
                        <td>{{ $event->sequence_no }}</td>
                        <td><x-status-badge kind="event_type" :value="$event->event_type" /></td>
                        <td>{{ $event->recorded_at_utc }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <p><a href="{{ route('student.grades.index') }}">Back to my grades</a></p>
@endsection
