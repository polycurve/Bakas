@extends('layouts.app')

@section('title', 'Attendance exemptions · BAKAS')

@section('content')
    <div class="page-head">
        <div>
            <h1>College Dean: attendance exemptions</h1>
            <p class="page-subtitle">Review instructor exemption requests under SEAIT Student Handbook 2026 §7.1.3. Decisions require fresh TOTP and never alter sealed grades (§7.3).</p>
        </div>
    </div>

    @if ($requests->isEmpty())
        <div class="empty-state">
            <span class="empty-icon" aria-hidden="true"><x-icon name="inbox" :size="24" /></span>
            <div>
                <p class="empty-title">No pending attendance exemption requests.</p>
                <p class="note">Requests in your scope will appear here when instructors submit them for review.</p>
            </div>
        </div>
    @else
        <p class="note queue-context">
            <x-icon name="list-checks" :size="16" />Only requests in your scope are listed. Approving or rejecting an exemption updates attendance status and writes an audit record only; it never mutates academic grades (§7.3).
        </p>

        <div class="table-wrap" tabindex="0" role="region" aria-label="Attendance exemption requests table">
            <table>
                <thead>
                    <tr>
                        <th scope="col">Student</th>
                        <th scope="col">Subject / Section</th>
                        <th scope="col">Instructor</th>
                        <th scope="col" class="col-num">Abs. / Total</th>
                        <th scope="col" class="col-num">Abs. %</th>
                        <th scope="col">Request justification</th>
                        <th scope="col" class="actions-col">Decision</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($requests as $row)
                        @php
                            $att = $row->attendance;
                            $rowSubject = (string) $row->subject_code;
                            $rowSection = (string) $row->section_code;
                            $rowLabel = preg_match('/^'.preg_quote($rowSubject, '/').'(?:[\s\-_\/]|$)/i', $rowSection) === 1
                                ? $rowSection
                                : trim($rowSubject.' '.$rowSection);
                        @endphp
                        <tr>
                            <td class="student-cell">
                                <span class="student-name">{{ $row->student_name }}</span>
                                <span class="student-number">{{ $row->student_number ?? '—' }}</span>
                            </td>
                            <td class="col-nowrap">{{ $rowLabel }} ({{ $row->term_code }})</td>
                            <td>{{ $row->instructor_name }}</td>
                            <td class="col-num">{{ $att['effective_absent_hours'] }} / {{ $att['total_class_hours'] ?? '—' }}</td>
                            <td class="col-num">
                                @if ($att['absence_percent'] !== null)
                                    <span class="badge badge--{{ $att['status_tone'] }}">{{ $att['absence_percent'] }}%</span>
                                @else
                                    —
                                @endif
                            </td>
                            <td>{{ $row->attendance_exemption_reason ?? '—' }}</td>
                            <td class="actions-cell">
                                @if ($row->unassigned_approver)
                                    <x-status-badge kind="approver_assignment" value="UNASSIGNED" />
                                    <p class="note">The Registrar (Sections) or an Administrator must assign a College Dean before this request can be decided.</p>
                                @elseif ($row->same_person_blocked)
                                    <span class="badge badge--warning">Maker-checker blocked</span>
                                    <p class="note">You cannot decide an exemption for a section sharing your person key.</p>
                                @else
                                    <button type="button" class="btn-sm" data-modal-open="decide-exemption-{{ $row->enrollment_id }}">Review &amp; decide</button>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        @foreach ($requests as $row)
            @if (! $row->unassigned_approver && ! $row->same_person_blocked)
                @php
                    $mSubject = (string) $row->subject_code;
                    $mSection = (string) $row->section_code;
                    $mLabel = preg_match('/^'.preg_quote($mSubject, '/').'(?:[\s\-_\/]|$)/i', $mSection) === 1
                        ? $mSection
                        : trim($mSubject.' '.$mSection);
                @endphp
                <x-app-modal id="decide-exemption-{{ $row->enrollment_id }}" title="Decide attendance exemption (§7.1.3)">
                    <p class="note">
                        Student: <strong>{{ $row->student_name }}</strong> · {{ $mLabel }} ({{ $row->term_code }}).
                        This decision is audited and never modifies grade entries or sealed ledger hashes (§7.3).
                    </p>
                    <p class="note"><strong>Instructor justification:</strong> {{ $row->attendance_exemption_reason }}</p>
                    <form method="POST" action="{{ route('changes.attendance-exemptions.decision', $row->enrollment_id) }}" data-loading-message="Recording attendance exemption decision, please wait.">
                        @csrf
                        <label for="decision_action_{{ $row->enrollment_id }}">Decision</label>
                        <select id="decision_action_{{ $row->enrollment_id }}" name="action" required>
                            <option value="APPROVE">Approve exemption</option>
                            <option value="REJECT">Reject exemption</option>
                        </select>

                        <label for="decision_reason_{{ $row->enrollment_id }}">Decision note (recorded on enrollment)</label>
                        <textarea id="decision_reason_{{ $row->enrollment_id }}" name="reason" rows="3" maxlength="500" required placeholder="Summarize verification of supporting documents"></textarea>

                        <label for="decision_totp_{{ $row->enrollment_id }}">Authentication code (fresh 6-digit TOTP)</label>
                        <input id="decision_totp_{{ $row->enrollment_id }}" name="totp_code" type="text" inputmode="numeric" pattern="\s*([0-9]\s*){6}" maxlength="16" autocomplete="one-time-code" required>

                        <div class="modal-actions">
                            <button type="submit" data-loading-label="Recording decision…">Record decision</button>
                            <button type="button" class="btn-secondary" data-modal-close>Cancel</button>
                        </div>
                    </form>
                </x-app-modal>
            @endif
        @endforeach
    @endif
@endsection
