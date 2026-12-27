<?php

namespace App\Http\Controllers\Changes;

use App\Http\Controllers\Controller;
use App\Support\Auth\PasskeyStepUp;
use App\Support\Ledger\CanonicalJson;
use App\Support\Ledger\LedgerCrypto;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ChangeApplicationController extends Controller
{
    public function __construct(
        private readonly LedgerCrypto $crypto,
        private readonly PasskeyStepUp $stepUp,
    ) {}

    public function approved(Request $request): View
    {
        $requests = DB::table('grade_change_requests as r')
            ->join('grade_entries as ge', 'ge.grade_entry_id', '=', 'r.grade_entry_id')
            ->join('enrollments as e', 'e.enrollment_id', '=', 'ge.enrollment_id')
            ->join('users as st', 'st.user_id', '=', 'e.student_user_id')
            ->join('class_sections as s', 's.section_id', '=', 'e.section_id')
            ->join('subjects as sub', 'sub.subject_id', '=', 's.subject_id')
            ->join('academic_terms as t', 't.term_id', '=', 's.term_id')
            ->join('users as req', 'req.user_id', '=', 'r.requested_by')
            ->where('r.request_status', 'APPROVED')
            ->orderBy('r.requested_at_utc')
            ->get([
                'r.change_request_id',
                'r.route_type',
                'r.request_status',
                'r.requested_at_utc',
                'r.proposed_mark_type',
                'r.proposed_grade',
                'r.proposed_percentage_normalized',
                'st.display_name as student_name',
                'st.student_number',
                'sub.subject_code',
                's.section_code',
                't.term_code',
                'req.display_name as requester_name',
            ]);

        return view('changes.registrar-approved', ['requests' => $requests]);
    }

    public function apply(Request $request, int $changeRequest): RedirectResponse
    {
        $row = DB::table('grade_change_requests as r')
            ->join('grade_entries as ge', 'ge.grade_entry_id', '=', 'r.grade_entry_id')
            ->join('enrollments as e', 'e.enrollment_id', '=', 'ge.enrollment_id')
            ->join('class_sections as s', 's.section_id', '=', 'e.section_id')
            ->where('r.change_request_id', $changeRequest)
            ->first([
                'r.change_request_id',
                'r.request_status',
                'r.route_type',
                'r.grade_entry_id',
                'r.proposed_mark_type',
                'r.proposed_percentage_raw',
                'r.proposed_percentage_normalized',
                'r.proposed_grade',
                'r.proposed_component_scores_json',
                'ge.formula_version_id',
                'ge.entry_state',
                'e.enrollment_id',
                'e.student_user_id',
                's.term_id',
            ]);

        abort_if($row === null, 404);

        // Action-bound, one-use passkey step-up for the Registrar application.
        // The Registrar-vs-academic-final-approval interpretation remains
        // [OPEN] pending SEAIT confirmation.
        $action = PasskeyStepUp::ACTION_REGISTRAR_APPLY_CHANGE;

        if (! $this->stepUp->isVerified($request, $action, $changeRequest)) {
            if (! $this->stepUp->hasPendingFor($request, $action, $changeRequest)) {
                $this->stepUp->begin($request, $action, $changeRequest);
            }

            return back()->withInput()->withErrors([
                'passkey' => 'Passkey verification is required before applying this approved correction.',
            ]);
        }

        $this->stepUp->consume($request, $action, $changeRequest);

        $keyVersion = $this->crypto->activeKeyVersion();
        $now = Carbon::now('UTC');
        $envelopeTimestamp = $now->format('Y-m-d\TH:i:s.u\Z');
        $dbTimestamp = $now->format('Y-m-d H:i:s.u');
        $eventId = (string) Str::uuid();

        $proposedScores = null;

        if (is_string($row->proposed_component_scores_json) && $row->proposed_component_scores_json !== '') {
            $decodedScores = json_decode($row->proposed_component_scores_json, true);
            $proposedScores = is_array($decodedScores) ? $decodedScores : null;
        }

        $payload = [
            'change_request_id' => $changeRequest,
            'grade_entry_id' => (int) $row->grade_entry_id,
            'enrollment_id' => (int) $row->enrollment_id,
            'formula_version_id' => $row->formula_version_id !== null ? (int) $row->formula_version_id : null,
            'entry_state' => (string) $row->entry_state,
            'mark_type' => (string) $row->proposed_mark_type,
            'component_scores' => $proposedScores,
            'percentage_raw' => $row->proposed_percentage_raw !== null ? (string) $row->proposed_percentage_raw : null,
            'percentage_normalized' => $row->proposed_percentage_normalized !== null ? (string) $row->proposed_percentage_normalized : null,
            'seait_grade' => $row->proposed_grade !== null ? (string) $row->proposed_grade : null,
        ];

        try {
            DB::transaction(function () use ($request, $changeRequest, $row, $payload, $keyVersion, $envelopeTimestamp, $dbTimestamp, $eventId): void {
                // Lock ledger_head BEFORE building signed envelopes, so
                // sequence_no and previous-hash are read under the append lock.
                $head = DB::selectOne('SELECT last_sequence, last_hash FROM dbo.ledger_head WITH (UPDLOCK, HOLDLOCK) WHERE head_id = 1');
                $sequence = ((int) ($head->last_sequence ?? 0)) + 1;
                $previousHash = is_string($head->last_hash ?? null) && strlen((string) $head->last_hash) === 32
                    ? (string) $head->last_hash
                    : LedgerCrypto::ZERO_HASH;

                $envelope = [
                    'schema_version' => LedgerCrypto::SCHEMA_VERSION,
                    'sequence_no' => $sequence,
                    'event_id' => $eventId,
                    'event_type' => 'GRADE_CHANGE_APPLIED',
                    'aggregate_type' => 'grade_entry',
                    'aggregate_id' => (int) $row->grade_entry_id,
                    'actor_user_id' => (int) $request->user()->user_id,
                    'recorded_at_utc' => $envelopeTimestamp,
                    'key_version' => $keyVersion,
                    'payload' => $payload,
                ];

                $canonicalBytes = CanonicalJson::encode($envelope);
                $entryHash = $this->crypto->entryHash($keyVersion, $previousHash, $canonicalBytes);
                $contentHashHex = '0x'.bin2hex($this->crypto->contentHash(CanonicalJson::encode($payload)));

                // If a currently VALID slip exists for this student+term, applying
                // supersedes it: pre-build its SLIP_SUPERSEDED envelope chained
                // directly after the GRADE_CHANGE_APPLIED event (same transaction).
                $validSlip = DB::table('grade_slips')
                    ->where('student_user_id', $row->student_user_id)
                    ->where('term_id', $row->term_id)
                    ->where('slip_status', 'VALID')
                    ->first(['grade_slip_id']);

                $supersedeEventId = null;
                $supersedeCanonicalBytesHex = null;
                $supersedeEntryHashHex = null;
                $supersedeKeyVersion = null;
                $supersedeExpectedPreviousSequence = null;

                if ($validSlip !== null) {
                    $supersedeEnvelope = [
                        'schema_version' => LedgerCrypto::SCHEMA_VERSION,
                        'sequence_no' => $sequence + 1,
                        'event_id' => (string) Str::uuid(),
                        'event_type' => 'SLIP_SUPERSEDED',
                        'aggregate_type' => 'grade_slip',
                        'aggregate_id' => (int) $validSlip->grade_slip_id,
                        'actor_user_id' => (int) $request->user()->user_id,
                        'recorded_at_utc' => $envelopeTimestamp,
                        'key_version' => $keyVersion,
                        'payload' => [
                            'grade_slip_id' => (int) $validSlip->grade_slip_id,
                            'reason' => 'GRADE_CHANGE_APPLIED',
                            'change_request_id' => $changeRequest,
                            'grade_entry_id' => (int) $row->grade_entry_id,
                        ],
                    ];

                    $supersedeBytes = CanonicalJson::encode($supersedeEnvelope);
                    $supersedeEventId = $supersedeEnvelope['event_id'];
                    $supersedeCanonicalBytesHex = '0x'.bin2hex($supersedeBytes);
                    $supersedeEntryHashHex = '0x'.bin2hex($this->crypto->entryHash($keyVersion, $entryHash, $supersedeBytes));
                    $supersedeKeyVersion = $keyVersion;
                    $supersedeExpectedPreviousSequence = $sequence;
                }

                DB::select(
                    'DECLARE @seq BIGINT, @sseq BIGINT;
                     EXEC dbo.usp_ApplyApprovedGradeChange
                        @actor_user_id = ?, @change_request_id = ?, @event_id = ?, @recorded_at_utc = ?,
                        @canonical_event_bytes_hex = ?, @entry_hash_hex = ?, @key_version = ?,
                        @expected_previous_sequence = ?,
                        @grade_content_hash_hex = ?,
                        @supersede_event_id = ?, @supersede_recorded_at_utc = ?, @supersede_canonical_event_bytes_hex = ?,
                        @supersede_entry_hash_hex = ?, @supersede_key_version = ?, @supersede_expected_previous_sequence = ?,
                        @sequence_no = @seq OUTPUT, @supersede_sequence_no = @sseq OUTPUT;
                     SELECT @seq AS sequence_no;',
                    [
                        $request->user()->user_id,
                        $changeRequest,
                        $eventId,
                        $dbTimestamp,
                        '0x'.bin2hex($canonicalBytes),
                        '0x'.bin2hex($entryHash),
                        $keyVersion,
                        $sequence - 1,
                        $contentHashHex,
                        $supersedeEventId,
                        $supersedeEventId === null ? null : $dbTimestamp,
                        $supersedeCanonicalBytesHex,
                        $supersedeEntryHashHex,
                        $supersedeKeyVersion,
                        $supersedeExpectedPreviousSequence,
                    ]
                );
            });
        } catch (QueryException $e) {
            $message = $e->getMessage();

            if (str_contains($message, 'Ledger head changed concurrently')) {
                throw ValidationException::withMessages(['apply' => 'The ledger was updated concurrently. Please try again.']);
            }

            if (str_contains($message, 'Grade changed since the request was captured')) {
                throw ValidationException::withMessages(['apply' => 'The grade changed since the request was captured; the request cannot be applied.']);
            }

            if (str_contains($message, 'Proposed component scores are required')) {
                throw ValidationException::withMessages(['apply' => 'The approved correction cannot be applied because its proposed component scores are missing; a new request is required.']);
            }

            throw ValidationException::withMessages(['apply' => 'The approved correction could not be applied; the request may not be fully approved.']);
        }

        return redirect()->route('registrar.changes.approved')->with('status', 'Approved correction applied.');
    }
}
