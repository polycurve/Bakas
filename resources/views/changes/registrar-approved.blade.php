@extends('layouts.app')

@section('title', 'Approved corrections awaiting application')

@section('content')
    <h1>Approved corrections awaiting application</h1>

    <p class="note">
        Registrar applies a fully approved correction in one transaction. Application requires
        action-bound passkey step-up (Registrar role-action interpretation marked [NEW]/[OPEN] pending
        SEAIT confirmation).
    </p>

    @if ($requests->isEmpty())
        <div class="empty-state">
            <span class="empty-icon" aria-hidden="true"><x-icon name="file-check-2" :size="24" /></span>
            <div>
                <p class="empty-title">No approved requests are awaiting application.</p>
                <p class="note">Fully approved corrections will appear here for Registrar application.</p>
            </div>
        </div>
    @else
        @include('partials.timezone-note')
        <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th scope="col">Student</th>
                    <th scope="col">Subject/Section/Term</th>
                    <th scope="col">Route</th>
                    <th scope="col" class="col-num">Proposed</th>
                    <th scope="col">Requested</th>
                    <th scope="col" class="actions-col">Action</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($requests as $r)
                    <tr>
                        <td><a class="table-row-link" href="{{ route('changes.show', $r->change_request_id) }}">{{ $r->student_name }} ({{ $r->student_number ?? '—' }})</a></td>
                        <td class="col-nowrap">{{ $r->subject_code }} {{ $r->section_code }}: {{ $r->term_code }}</td>
                        <td><x-status-badge kind="route" :value="$r->route_type" /></td>
                        <td class="col-num"><x-status-badge kind="mark_type" :value="$r->proposed_mark_type" /> {{ $r->proposed_grade !== null ? \App\Support\Ui\NumberFormat::grade($r->proposed_grade) : \App\Support\Ui\NumberFormat::normalizedPercent($r->proposed_percentage_normalized) }}</td>
                        <td class="col-nowrap"><x-human-date :value="$r->requested_at_utc" :relative="true" /></td>
                        <td class="actions-cell">
                            <x-row-actions>
                                <a class="row-menu-item" href="{{ route('changes.show', $r->change_request_id) }}"><x-icon name="file-text" :size="16" />View request</a>
                                <form method="POST" action="{{ route('changes.apply', $r->change_request_id) }}"
                                      data-passkey-protected-form
                                      data-passkey-action="{{ \App\Support\Auth\PasskeyStepUp::ACTION_REGISTRAR_APPLY_CHANGE }}"
                                      data-passkey-target="{{ $r->change_request_id }}"
                                      data-loading-message="Applying the approved correction, please wait.">
                                    @csrf
                                    <button type="submit" class="row-menu-item" data-loading-label="Applying correction…"><x-icon name="check-check" :size="16" />Apply approved change</button>
                                </form>
                                <p class="row-menu-note">Requires passkey step-up</p>
                            </x-row-actions>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        </div>
    @endif

    @include('partials.passkey-stepup')
@endsection
