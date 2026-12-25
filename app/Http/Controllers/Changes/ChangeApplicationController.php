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
                'ge.formula_version_id',
                'ge.entry_state',
                'e.enrollment_id',
            ]);

        abort_if($row === null, 404);

        // Action-bound, one-use passkey step-up for the Registrar application.
        // The Registrar-vs-academic-final-approval interpretation remains
        // [OPEN] pending SEAIT confirmation.
        $action = PasskeyStepUp::ACTION_REGISTRAR_APPLY_CHANGE;

        if (! $this->stepUp->isVerified($request, $action, $changeRequest)) {
            if (! $this->stepUp->hasPending($request)) {
                $this->stepUp->begin($request, $action, $changeRequest);
            }

            return back()->withErrors([
                'passkey' => 'Passkey verification is required before applying this approved correction.',
            ]);
        }

        $this->stepUp->consume($request, $action, $changeRequest);

        $head = DB::selectOne('SELECT last_sequence, last_hash FROM dbo.ledger_head WHERE head_id = 1');
        $sequence = ((int) ($head->last_sequence ?? 0)) + 1;
        $previousHash = is_string($head->last_hash ?? null) && strlen((string) $head->last_hash) === 32
            ? (string) $head->last_hash
            : LedgerCrypto::ZERO_HASH;

        $keyVersion = $this->crypto->activeKeyVersion();
        $now = Carbon::now('UTC');
        $envelopeTimestamp = $now->format('Y-m-d\TH:i:s.u\Z');
        $dbTimestamp = $now->format('Y-m-d H:i:s.u');
        $eventId = (string) Str::uuid();

        $payload = [
            'change_request_id' => $changeRequest,
            'grade_entry_id' => (int) $row->grade_entry_id,
            'enrollment_id' => (int) $row->enrollment_id,
            'mark_type' => (string) $row->proposed_mark_type,
            'percentage_raw' => $row->proposed_percentage_raw !== null ? (string) $row->proposed_percentage_raw : null,
            'percentage_normalized' => $row->proposed_percentage_normalized !== null ? (string) $row->proposed_percentage_normalized : null,
            'seait_grade' => $row->proposed_grade !== null ? (string) $row->proposed_grade : null,
            'entry_state' => (string) $row->entry_state,
        ];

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

        try {
            DB::transaction(function () use ($request, $changeRequest, $eventId, $dbTimestamp, $canonicalBytes, $entryHash, $keyVersion, $sequence): void {
                DB::select(
                    'DECLARE @seq BIGINT;
                     EXEC dbo.usp_ApplyApprovedGradeChange
                        @actor_user_id = ?, @change_request_id = ?, @event_id = ?, @recorded_at_utc = ?,
                        @canonical_event_bytes_hex = ?, @entry_hash_hex = ?, @key_version = ?,
                        @expected_previous_sequence = ?, @sequence_no = @seq OUTPUT;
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

            throw ValidationException::withMessages(['apply' => 'The approved correction could not be applied; the request may not be fully approved.']);
        }

        return redirect()->route('registrar.changes.approved')->with('status', 'Approved correction applied.');
    }
}
