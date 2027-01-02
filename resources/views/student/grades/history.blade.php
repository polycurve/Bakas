@extends('layouts.app')

@section('title', 'Grade history')

@section('content')
    <div class="page-head">
        <div>
            <h1>Grade history: {{ $subjectCode }}</h1>
            <p class="page-subtitle">Ledger events for this grade entry, in sequence order.</p>
        </div>
    </div>

    @if ($events->isEmpty())
        <div class="empty-state">
            <span class="empty-icon" aria-hidden="true"><x-icon name="scroll-text" :size="24" /></span>
            <div>
                <p class="empty-title">No recorded history events for this grade entry.</p>
                <p class="note">Ledger events for this grade will appear here in sequence order.</p>
            </div>
        </div>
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

    @if (! empty($itemBreakdown))
        <section class="panel" aria-labelledby="item-breakdown-heading" data-student-item-breakdown>
            <h2 id="item-breakdown-heading">Item score breakdown</h2>
            <p class="note">Read-only breakdown for your submitted or final grade. Internal faculty notes are never shown.</p>
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th scope="col">Category</th>
                            <th scope="col">Item</th>
                            <th scope="col">Status</th>
                            <th scope="col" class="col-num">Score</th>
                            <th scope="col" class="col-num">Max</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($itemBreakdown as $category)
                            @foreach ($category['items'] as $item)
                                <tr>
                                    <td>{{ $category['category_label'] }} ({{ \App\Support\Ui\NumberFormat::weight($category['weight_percent']) }})</td>
                                    <td>{{ $item['item_label'] }}</td>
                                    <td>
                                        @if ($item['status'] === 'EXCUSED')
                                            <span class="badge badge--neutral">Excused</span>
                                        @elseif ($item['status'] === 'MISSING')
                                            <span class="badge badge--warning">Missing</span>
                                        @elseif ($item['status'] === 'SCORED')
                                            <span class="badge badge--success">Scored</span>
                                        @else
                                            <span class="muted">Unscored</span>
                                        @endif
                                    </td>
                                    <td class="col-num">{{ $item['score'] !== null ? \App\Support\Ui\NumberFormat::decimal($item['score'], 2) : '—' }}</td>
                                    <td class="col-num">{{ $item['maximum_score'] !== '' ? \App\Support\Ui\NumberFormat::decimal($item['maximum_score'], 2) : '—' }}</td>
                                </tr>
                            @endforeach
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    @endif

    <p><a href="{{ route('student.grades.index') }}">Back to my grades</a></p>
@endsection
