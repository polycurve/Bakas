@extends('layouts.app')

@section('title', 'Grade history')

@section('content')
    <h1>Grade history — {{ $subjectCode }}</h1>

    @if ($events->isEmpty())
        <p>No recorded history events for this grade entry.</p>
    @else
        @include('partials.timezone-note')
        <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th scope="col" class="col-num">Sequence</th>
                    <th scope="col">Event</th>
                    <th scope="col">Recorded</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($events as $event)
                    <tr>
                        <td class="col-num">{{ $event->sequence_no }}</td>
                        <td><x-status-badge kind="event_type" :value="$event->event_type" /></td>
                        <td class="col-nowrap"><x-human-date :value="$event->recorded_at_utc" :relative="true" /></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        </div>
    @endif

    <p><a href="{{ route('student.grades.index') }}">Back to my grades</a></p>
@endsection
