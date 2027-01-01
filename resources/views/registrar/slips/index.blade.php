@extends('layouts.app')

@section('title', 'Grade slips')

@section('content')
    <div class="page-head">
        <div>
            <h1>Grade slips</h1>
            <p class="page-subtitle">Issue signed term slips, download PDFs, and revoke slips that should no longer verify.</p>
        </div>
    </div>

    <section class="panel" aria-labelledby="issue-slip-heading">
        <h2 id="issue-slip-heading">Issue a grade slip</h2>

        <p class="note">
            Issuing downloads a PDF slip with its one-time verification link and QR code —
            that link is shown only in this download. Issuing a new slip supersedes the
            student's previous valid slip for the term.
        </p>

        <form method="POST" action="{{ route('registrar.slips.store') }}" class="form-grid" data-loading-download data-loading-message="Issuing the grade slip and preparing the PDF — please wait.">
            @csrf

            <label for="issue_student_filter">Find student</label>
            <input id="issue_student_filter" type="search" autocomplete="off" placeholder="Type a name or student number to narrow the list" data-student-filter="issue_student_user_id" aria-controls="issue_student_user_id">
            <p class="note" data-student-filter-empty hidden>No matching students.</p>

            <label for="issue_student_user_id">Student</label>
            <select id="issue_student_user_id" name="student_user_id" required @if ($errors->has('student_user_id')) aria-invalid="true" aria-describedby="form-errors" @endif>
                <option value="">Select a student</option>
                @foreach ($students as $student)
                    <option value="{{ $student->user_id }}" @selected((string) old('student_user_id') === (string) $student->user_id)>
                        {{ $student->display_name }} ({{ $student->student_number ?? 'no student number' }})
                    </option>
                @endforeach
            </select>

            <label for="issue_term_id">Term</label>
            <select id="issue_term_id" name="term_id" required @if ($errors->has('term_id')) aria-invalid="true" aria-describedby="form-errors" @endif>
                <option value="">Select a term</option>
                @foreach ($terms as $term)
                    <option value="{{ $term->term_id }}" @selected((string) old('term_id') === (string) $term->term_id)>
                        {{ $term->term_code }} — {{ $term->semester_name }}
                    </option>
                @endforeach
            </select>

            <button type="submit" data-loading-label="Issuing slip…">Issue grade slip</button>
        </form>
    </section>

    @if ($slips->isEmpty())
        <div class="empty-state">
            <span class="empty-icon" aria-hidden="true"><x-icon name="scroll-text" :size="24" /></span>
            <div>
                <p class="empty-title">No grade slips issued yet.</p>
                <p class="note">Issue a signed slip for a student and term above.</p>
            </div>
        </div>
    @else
        @include('partials.table-tools')
        @include('partials.timezone-note')
        <div class="table-wrap">
        <table data-table-enhance>
            <thead>
                <tr>
                    <th scope="col">Student</th>
                    <th scope="col">Term</th>
                    <th scope="col" class="col-num">Version</th>
                    <th scope="col">Status</th>
                    <th scope="col">Issued</th>
                    <th scope="col">Revoked</th>
                    <th scope="col" class="actions-col">Actions</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($slips as $slip)
                    <tr>
                        <td>{{ $slip->student_name }} ({{ $slip->student_number ?? '—' }})</td>
                        <td class="col-nowrap">{{ $slip->term_code }}</td>
                        <td class="col-num">{{ $slip->version_no }}</td>
                        <td><x-status-badge kind="slip_status" :value="$slip->slip_status" /></td>
                        <td class="col-nowrap"><x-human-date :value="$slip->issued_at_utc" :relative="true" /></td>
                        <td class="col-nowrap">
                            <x-human-date :value="$slip->revoked_at_utc" :relative="true" />
                            @if ($slip->revocation_reason)
                                <br><span class="note">{{ $slip->revocation_reason }}</span>
                            @endif
                        </td>
                        <td class="actions-cell">
                            <x-row-actions>
                                <a class="row-menu-item" href="{{ route('registrar.slips.pdf', $slip->grade_slip_id) }}" data-no-loading><x-icon name="download" :size="16" />Download PDF</a>
                                @if ($slip->slip_status === 'VALID')
                                    <button type="button" class="row-menu-item row-menu-item--danger" data-modal-open="revoke-slip-{{ $slip->grade_slip_id }}"><x-icon name="ban" :size="16" />Revoke slip</button>
                                @endif
                            </x-row-actions>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        </div>

        @foreach ($slips as $slip)
            @if ($slip->slip_status === 'VALID')
                <x-app-modal id="revoke-slip-{{ $slip->grade_slip_id }}" :title="'Revoke grade slip #'.$slip->grade_slip_id">
                    <p class="note">
                        {{ $slip->student_name }} ({{ $slip->student_number ?? '—' }}) — {{ $slip->term_code }} v{{ $slip->version_no }}.
                        Its public verification link will no longer show this slip as valid.
                    </p>
                    <form method="POST" action="{{ route('registrar.slips.revoke', $slip->grade_slip_id) }}"
                          data-passkey-protected-form
                          data-passkey-action="{{ \App\Support\Auth\PasskeyStepUp::ACTION_REGISTRAR_REVOKE_SLIP }}"
                          data-passkey-target="{{ $slip->grade_slip_id }}"
                          data-loading-message="Starting the slip revocation — please wait.">
                        @csrf

                        <label for="reason_{{ $slip->grade_slip_id }}">Revocation reason</label>
                        <input id="reason_{{ $slip->grade_slip_id }}" name="reason" type="text" required maxlength="1000" placeholder="Revocation reason" value="{{ old('reason') }}" @if ($errors->has('reason')) aria-invalid="true" aria-describedby="form-errors" @endif>

                        <p class="note">Requires passkey step-up — you will verify your passkey to finish.</p>

                        <button type="submit" class="button-danger" data-loading-label="Revoking slip…">Revoke slip</button>
                    </form>
                </x-app-modal>
            @endif
        @endforeach
    @endif

    @include('partials.passkey-stepup')
@endsection
