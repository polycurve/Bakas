@extends('layouts.app')

@section('title', 'My grade concerns')

@section('content')
    <div class="page-head">
        <div>
            <h1>My grade concerns</h1>
            <p class="page-subtitle">Ask about a grade in one of your sections. Responses never change grades directly.</p>
        </div>
    </div>

    <section class="panel" aria-labelledby="open-concern-heading">
        <h2 id="open-concern-heading">Open a concern</h2>

        @if ($enrollments->isEmpty())
            <div class="empty-state">
                <span class="empty-icon" aria-hidden="true"><x-icon name="graduation-cap" :size="24" /></span>
                <div>
                    <p class="empty-title">You have no enrollments.</p>
                    <p class="note">Concerns can be opened for your enrolled sections once you enroll.</p>
                </div>
            </div>
        @else
            <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th scope="col">Subject/Section/Term</th>
                        <th scope="col" class="actions-col">Action</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($enrollments as $enrollment)
                        <tr>
                            <td>{{ $enrollment->subject_code }} {{ $enrollment->section_code }} · {{ $enrollment->term_code }}</td>
                            <td class="actions-cell">
                                <x-row-actions>
                                    <button type="button" class="row-menu-item" data-modal-open="open-concern-{{ $enrollment->enrollment_id }}"><x-icon name="message-square" :size="16" />Open concern</button>
                                </x-row-actions>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            </div>

            @foreach ($enrollments as $enrollment)
                <x-app-modal id="open-concern-{{ $enrollment->enrollment_id }}" :title="'Open a concern: '.$enrollment->subject_code.' '.$enrollment->section_code">
                    <p class="note">{{ $enrollment->term_code }}. Responses cannot change grades; corrections use the grade-change workflow.</p>
                    <form method="POST" action="{{ route('student.concerns.store', $enrollment->enrollment_id) }}" data-loading-message="Opening the concern, please wait.">
                        @csrf

                        <label for="category_{{ $enrollment->enrollment_id }}">Category</label>
                        <select id="category_{{ $enrollment->enrollment_id }}" name="category" required @if ($errors->has('category')) aria-invalid="true" aria-describedby="form-errors" @endif>
                            <option value="GRADE_QUERY" {{ old('category') === 'GRADE_QUERY' ? 'selected' : '' }}>{{ \App\Support\Ui\StatusCatalog::label('concern_category', 'GRADE_QUERY') }}</option>
                            <option value="COMPUTATION_QUERY" {{ old('category') === 'COMPUTATION_QUERY' ? 'selected' : '' }}>{{ \App\Support\Ui\StatusCatalog::label('concern_category', 'COMPUTATION_QUERY') }}</option>
                            <option value="MISSING_GRADE" {{ old('category') === 'MISSING_GRADE' ? 'selected' : '' }}>{{ \App\Support\Ui\StatusCatalog::label('concern_category', 'MISSING_GRADE') }}</option>
                            <option value="OTHER" {{ old('category') === 'OTHER' ? 'selected' : '' }}>{{ \App\Support\Ui\StatusCatalog::label('concern_category', 'OTHER') }}</option>
                        </select>

                        <label for="message_{{ $enrollment->enrollment_id }}">Message</label>
                        <textarea id="message_{{ $enrollment->enrollment_id }}" name="message" required maxlength="3000" @if ($errors->has('message')) aria-invalid="true" aria-describedby="form-errors" @endif>{{ old('message') }}</textarea>

                        <button type="submit" data-loading-label="Opening concern…">Open concern</button>
                    </form>
                </x-app-modal>
            @endforeach
        @endif
    </section>

    <section class="panel" aria-labelledby="my-concerns-heading">
        <h2 id="my-concerns-heading">My concerns</h2>

        @if ($tickets->isEmpty())
            <div class="empty-state">
            <span class="empty-icon" aria-hidden="true"><x-icon name="message-square" :size="24" /></span>
            <div>
                <p class="empty-title">No concerns opened.</p>
                <p class="note">Open a concern above when a grade needs clarification.</p>
            </div>
        </div>
        @else
            @include('partials.timezone-note')
            <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th scope="col">Subject/Section</th>
                        <th scope="col">Category</th>
                        <th scope="col">Status</th>
                        <th scope="col">Opened</th>
                        <th scope="col">Response</th>
                        <th scope="col" class="actions-col">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($tickets as $ticket)
                        <tr>
                            <td class="col-nowrap"><a class="table-row-link" href="{{ route('concerns.show', $ticket->ticket_id) }}">{{ $ticket->subject_code }} {{ $ticket->section_code }}</a></td>
                            <td><x-status-badge kind="concern_category" :value="$ticket->category" /></td>
                            <td><x-status-badge kind="ticket_status" :value="$ticket->ticket_status" /></td>
                            <td class="col-nowrap"><x-human-date :value="$ticket->opened_at_utc" :relative="true" /></td>
                            <td>{{ $ticket->staff_response ?? '—' }}</td>
                            <td class="actions-cell"><a href="{{ route('concerns.show', $ticket->ticket_id) }}">View</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            </div>
        @endif
    </section>
@endsection
