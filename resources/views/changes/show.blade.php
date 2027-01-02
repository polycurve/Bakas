@extends('layouts.app')

@section('title', 'Grade change request #'.$changeRequest->change_request_id)

@section('content')
    <h1>Grade change request #{{ $changeRequest->change_request_id }}</h1>

    @if (auth()->user()->role_code === 'PROGRAM_HEAD')
        <p class="note queue-context" data-privacy-mask-note><x-icon name="shield-check" :size="16" />Student names and numbers are masked in Program Head views for privacy.</p>
    @endif

    <dl class="meta">
        <dt>Student</dt>
        <dd>{{ $studentName }} ({{ $studentNumber ?? '—' }})</dd>

        <dt>Subject/Section/Term</dt>
        <dd>{{ $subjectCode }} {{ $sectionCode }}: {{ $termCode }}</dd>

        <dt>Requested by</dt>
        <dd>{{ $requesterName }}</dd>

        <dt>Route</dt>
        <dd><x-status-badge kind="route" :value="$changeRequest->route_type" /></dd>

        <dt>Status</dt>
        <dd><x-status-badge kind="change_status" :value="$changeRequest->request_status" /></dd>

        <dt>Requested</dt>
        <dd><x-human-date :value="$changeRequest->requested_at_utc" :relative="true" /></dd>

        <dt>Reason code</dt>
        <dd><x-status-badge kind="reason_code" :value="$changeRequest->reason_code" /></dd>

        <dt>Reason</dt>
        <dd>{{ $changeRequest->reason_text }}</dd>

        <dt>Evidence reference</dt>
        <dd>{{ $changeRequest->evidence_reference ?? '—' }}</dd>

        <dt>Old mark</dt>
        <dd><x-status-badge kind="mark_type" :value="$changeRequest->old_mark_type" /> {{ \App\Support\Ui\NumberFormat::normalizedPercent($changeRequest->old_percentage_normalized) }} / grade {{ \App\Support\Ui\NumberFormat::grade($changeRequest->old_grade) }}</dd>

        <dt>Proposed mark</dt>
        <dd><x-status-badge kind="mark_type" :value="$changeRequest->proposed_mark_type" /> {{ \App\Support\Ui\NumberFormat::normalizedPercent($changeRequest->proposed_percentage_normalized) }} / grade {{ \App\Support\Ui\NumberFormat::grade($changeRequest->proposed_grade) }}</dd>

        <dt>Applied</dt>
        <dd><x-human-date :value="$changeRequest->applied_at_utc" :relative="true" /></dd>
    </dl>

    @include('partials.timezone-note')

    @if (! empty($scoreDiff))
        <section class="panel" aria-labelledby="score-diff-heading" data-score-diff>
            <h2 id="score-diff-heading">Proposed score changes</h2>
            <p class="note">Item-level comparison between the recorded entry and the proposed correction. Changed rows are highlighted.</p>
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th scope="col">Category</th>
                            <th scope="col">Item</th>
                            <th scope="col" class="col-num">Max</th>
                            <th scope="col">Previous</th>
                            <th scope="col">Proposed</th>
                            <th scope="col">Change</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($scoreDiff as $diffRow)
                            @php
                                $formatCell = static function (?string $status, ?string $score): string {
                                    if ($status === 'EXCUSED') {
                                        return 'Excused';
                                    }
                                    if ($status === 'MISSING') {
                                        return 'Missing';
                                    }
                                    if ($status === 'SCORED' && $score !== null) {
                                        return \App\Support\Ui\NumberFormat::decimal($score, 2);
                                    }
                                    return '—';
                                };
                            @endphp
                            <tr @if ($diffRow['changed']) class="diff-row-changed" data-diff-changed="1" @endif>
                                <td>{{ $diffRow['category_label'] }}</td>
                                <td>{{ $diffRow['item_label'] }} <span class="muted">({{ $diffRow['item_code'] }})</span></td>
                                <td class="col-num">{{ $diffRow['maximum_score'] !== null ? \App\Support\Ui\NumberFormat::decimal($diffRow['maximum_score'], 2) : '—' }}</td>
                                <td class="col-num">{{ $formatCell($diffRow['old_status'], $diffRow['old_score']) }}</td>
                                <td class="col-num">{{ $formatCell($diffRow['new_status'], $diffRow['new_score']) }}</td>
                                <td>
                                    @if ($diffRow['changed'])
                                        <span class="badge badge--warning">Changed</span>
                                    @else
                                        <span class="muted">Unchanged</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    @endif

    @if (auth()->user()->role_code === 'REGISTRAR' && $changeRequest->request_status === 'APPROVED')
        <section class="panel" aria-labelledby="registrar-apply-heading" data-registrar-apply-callout>
            <h2 id="registrar-apply-heading">Ready to apply</h2>
            <p class="note">This correction is approved. Applying it requires passkey step-up and is done from Approved corrections.</p>
            <p><a class="btn-secondary" href="{{ route('registrar.changes.approved') }}" data-registrar-apply-link><x-icon name="check-check" :size="16" />Go to Approved corrections</a></p>
        </section>
    @endif

    @php($evidenceReference = $changeRequest->evidence_reference ?? null)

    <h2>Approval history</h2>

    @if ($approvals->isEmpty())
        <p>No decisions recorded yet.</p>
    @else
        <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th scope="col">Step</th>
                    <th scope="col">Required role</th>
                    <th scope="col">Decision</th>
                    <th scope="col">Decided by</th>
                    <th scope="col">Reason</th>
                    <th scope="col">Decided</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($approvals as $approval)
                    <tr>
                        <td>{{ $approval->step_no }}</td>
                        <td><x-status-badge kind="role" :value="$approval->required_role_code" /></td>
                        <td><x-status-badge kind="decision" :value="$approval->decision" /></td>
                        <td>{{ $approval->decided_by_name }}</td>
                        <td>{{ $approval->decision_reason }}</td>
                        <td class="col-nowrap"><x-human-date :value="$approval->decided_at_utc" :relative="true" /></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        </div>
    @endif

    <section class="panel evidence-panel" data-evidence-panel aria-labelledby="evidence-heading">
        <h2 id="evidence-heading"><x-icon name="file-text" :size="20" />Evidence</h2>
        @if ($evidenceReference)
            <p class="evidence-reference"><x-icon name="clipboard-check" :size="16" /><span>{{ $evidenceReference }}</span></p>
            @if (str_starts_with($evidenceReference, 'ev1:'))
                @php($scanState = $evidenceState['scan_status'] ?? 'UNSCANNED')
                @php($evidenceOverride = $evidenceState['override'] ?? null)
                @php($downloadAllowed = (bool) ($evidenceState['download_allowed'] ?? false))
                <p class="evidence-status" data-evidence-scan-state="{{ $scanState === 'CLEAN' ? 'clean' : 'unscanned' }}">
                    @if ($scanState === 'CLEAN')
                        <span class="badge badge--success"><x-icon name="shield-check" :size="16" />Scanned: clean</span>
                    @else
                        <span class="badge badge--warning"><x-icon name="shield-alert" :size="16" />Unscanned: quarantined</span>
                    @endif
                </p>

                @if ($evidenceOverride !== null)
                    <p class="note evidence-override" data-evidence-override>
                        <x-icon name="key-round" :size="16" />
                        Registrar override on record: {{ $evidenceOverride['reason'] }} (<x-human-date :value="$evidenceOverride['occurred_at_utc']" :relative="true" />)
                    </p>
                @endif

                @if ($downloadAllowed)
                    <p><a class="btn-secondary" href="{{ route('changes.evidence.download', $changeRequest->change_request_id) }}" data-no-loading><x-icon name="download" :size="16" />Download uploaded evidence</a></p>
                    <p class="note">Downloads are private and restricted to the requester, assigned approvers, and the Registrar.</p>
                @else
                    <div class="locked-banner" data-evidence-download-blocked>
                        <x-icon name="lock-keyhole" :size="20" />
                        <div>
                            <p class="empty-title">Download blocked until scanned or overridden</p>
                            <p class="note">The uploaded evidence is quarantined as unscanned. A clean malware scan or a reasoned Registrar override is required before any download.</p>
                        </div>
                    </div>
                    <p class="note">Downloads are private and restricted to the requester, assigned approvers, and the Registrar.</p>
                @endif

                @if (auth()->user()->role_code === 'REGISTRAR' && $scanState !== 'CLEAN')
                    <div class="evidence-actions">
                        <form method="POST" action="{{ route('changes.evidence.scan', $changeRequest->change_request_id) }}" data-evidence-scan-form data-loading-message="Scanning the uploaded evidence, please wait.">
                            @csrf
                            <button type="submit" class="btn-secondary" data-loading-label="Scanning evidence…"><x-icon name="shield-check" :size="16" />Scan evidence now</button>
                        </form>

                        @if (! is_string(config('bakas.evidence.scan_command')) || trim((string) config('bakas.evidence.scan_command')) === '')
                            <p class="note" data-scanner-unconfigured>No malware scanner is configured on this host; uploads remain quarantined until a scanner is configured and a clean scan is recorded, or you record an override with a reason.</p>
                        @endif

                        <form method="POST" action="{{ route('changes.evidence.override', $changeRequest->change_request_id) }}" data-evidence-override-form data-confirm="Record a Registrar override for this unscanned evidence? The reason is audited." data-loading-message="Recording the Registrar override, please wait.">
                            @csrf
                            <label for="evidence_override_reason_{{ $changeRequest->change_request_id }}">Registrar override reason</label>
                            <textarea id="evidence_override_reason_{{ $changeRequest->change_request_id }}" name="reason" rows="2" required minlength="5" maxlength="1000" placeholder="Why is download allowed without a clean scan?">{{ old('reason') }}</textarea>
                            <button type="submit" class="button-danger" data-loading-label="Recording override…"><x-icon name="key-round" :size="16" />Record Registrar override</button>
                        </form>
                    </div>
                @endif
            @endif
        @else
            <p class="note">No evidence reference was recorded for this request.</p>
        @endif
    </section>

    @if ($decisionRoute !== null)
        <section class="panel" aria-labelledby="decision-heading">
            <h2 id="decision-heading">Record your decision</h2>

            <p class="note" data-decision-guidance>
                Review the request details, approval history and evidence before deciding.
                Recording a decision requires a fresh TOTP code; maker-checker rules apply,
                so you cannot decide a request you requested or one already decided by you.
                The form below appears only when this stage is yours to decide.
            </p>

            <form method="POST" action="{{ route($decisionRoute, $changeRequest->change_request_id) }}" data-loading-message="Recording your decision securely, please wait.">
                @csrf

                <label for="decision">Decision</label>
                <select id="decision" name="decision" required @if ($errors->has('decision')) aria-invalid="true" aria-describedby="form-errors" @endif>
                    @foreach ($decisions as $d)
                        <option value="{{ $d }}" @selected(old('decision') === $d)>{{ \App\Support\Ui\StatusCatalog::label('decision_option', $d) }}</option>
                    @endforeach
                </select>

                <label for="decision_reason">Decision reason</label>
                <textarea id="decision_reason" name="decision_reason" required maxlength="2000" @if ($errors->has('decision_reason')) aria-invalid="true" aria-describedby="form-errors" @endif>{{ old('decision_reason') }}</textarea>

                <label for="totp_code">Fresh TOTP code</label>
                <input id="totp_code" name="totp_code" type="text" required pattern="\s*([0-9]\s*){6}" maxlength="16" inputmode="numeric" autocomplete="one-time-code" @if ($errors->has('totp_code')) aria-invalid="true" aria-describedby="form-errors" @endif>

                <button type="submit" data-loading-label="Recording decision…">Record decision</button>
            </form>
        </section>
    @elseif ($decisionBlockedReason !== null)
        <section class="panel">
            <p class="note">{{ $decisionBlockedReason }}</p>
        </section>
    @endif

    <p><a href="{{ route('dashboard') }}">Back to dashboard</a></p>
@endsection
