@extends('layouts.app')

@section('title', 'Grade slips')

@section('content')
    <h1>Grade slips</h1>

    <section class="panel" aria-labelledby="issue-slip-heading">
        <h2 id="issue-slip-heading">Issue a grade slip</h2>

        <p class="note">
            Issuing downloads a PDF slip with its one-time verification link and QR code —
            that link is shown only in this download. Issuing a new slip supersedes the
            student's previous valid slip for the term.
        </p>

        <form method="POST" action="{{ route('registrar.slips.store') }}" target="_blank" data-loading-download data-loading-message="Issuing the grade slip and preparing the PDF — please wait.">
            @csrf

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
        <p>No grade slips issued yet.</p>
    @else
        @include('partials.table-tools')
        <table data-table-enhance>
            <thead>
                <tr>
                    <th scope="col">Student</th>
                    <th scope="col">Term</th>
                    <th scope="col">Version</th>
                    <th scope="col">Status</th>
                    <th scope="col">Issued (UTC)</th>
                    <th scope="col">Revoked (UTC)</th>
                    <th scope="col">Actions</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($slips as $slip)
                    <tr>
                        <td>{{ $slip->student_name }} ({{ $slip->student_number ?? '—' }})</td>
                        <td>{{ $slip->term_code }}</td>
                        <td>{{ $slip->version_no }}</td>
                        <td><x-status-badge kind="slip_status" :value="$slip->slip_status" /></td>
                        <td>{{ $slip->issued_at_utc }}</td>
                        <td>
                            {{ $slip->revoked_at_utc ?? '—' }}
                            @if ($slip->revocation_reason)
                                <br><span class="note">{{ $slip->revocation_reason }}</span>
                            @endif
                        </td>
                        <td>
                            <p><a href="{{ route('registrar.slips.pdf', $slip->grade_slip_id) }}" data-no-loading>PDF</a></p>

                            @if ($slip->slip_status === 'VALID')
                                <form method="POST" action="{{ route('registrar.slips.revoke', $slip->grade_slip_id) }}"
                                      data-confirm="Revoke this grade slip? Its public verification link will no longer show it as valid."
                                      data-confirm-record="Grade slip #{{ $slip->grade_slip_id }} for {{ $slip->student_name }} ({{ $slip->term_code }} v{{ $slip->version_no }})"
                                      data-passkey-protected-form
                                      data-passkey-action="{{ \App\Support\Auth\PasskeyStepUp::ACTION_REGISTRAR_REVOKE_SLIP }}"
                                      data-passkey-target="{{ $slip->grade_slip_id }}">
                                    @csrf

                                    <label for="reason_{{ $slip->grade_slip_id }}">Revocation reason</label>
                                    <input id="reason_{{ $slip->grade_slip_id }}" name="reason" type="text" required maxlength="1000" placeholder="Revocation reason" value="{{ old('reason') }}" @if ($errors->has('reason')) aria-invalid="true" aria-describedby="form-errors" @endif>

                                    <p class="note">Requires passkey step-up</p>

                                    <button type="submit" class="button-danger" data-loading-label="Revoking slip…">Revoke</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    @include('partials.passkey-stepup')
@endsection
