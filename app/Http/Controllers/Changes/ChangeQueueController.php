<?php

namespace App\Http\Controllers\Changes;

use App\Http\Controllers\Controller;
use App\Support\Auth\TotpService;
use App\Support\Evidence\EvidenceScanState;
use App\Support\Grades\GradeChangeActionHash;
use App\Support\Grades\GradeDiff;
use App\Support\Ledger\CanonicalJson;
use App\Support\Ledger\LedgerCrypto;
use App\Support\Ui\StudentReference;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ChangeQueueController extends Controller
{
    /**
     * @var array<int, string>
     */
    private const COLUMNS = [
        'r.change_request_id',
        'r.grade_entry_id',
        'r.route_type',
        'r.request_status',
        'r.requested_at_utc',
        'r.old_mark_type',
        'r.old_grade',
        'r.old_percentage_normalized',
        'r.proposed_mark_type',
        'r.proposed_grade',
        'r.proposed_percentage_normalized',
        'r.reason_code',
        'r.reason_text',
        'r.evidence_reference',
        'st.display_name as student_name',
        'st.student_number',
        'sub.subject_code',
        's.section_code',
        't.term_code',
        'ins.display_name as instructor_name',
        'req.display_name as requester_name',
        's.section_id',
        's.program_head_user_id',
        's.college_dean_user_id',
    ];

    public function __construct(
        private readonly TotpService $totp,
        private readonly LedgerCrypto $crypto,
        private readonly EvidenceScanState $evidenceStates,
    ) {}

    public function programHead(Request $request): View
    {
        $user = $request->user();

        $requests = $this->baseQuery()
            ->where('r.route_type', 'PRE_DEADLINE')
            ->where('r.request_status', 'PENDING')
            ->where(function ($query) use ($user): void {
                $query->where('s.program_head_user_id', $user->user_id)
                    ->orWhere(function ($fallback) use ($user): void {
                        $fallback->whereNull('s.program_head_user_id')
                            ->where('s.department_id', $user->department_id);
                    });
            })
            ->orderBy('r.requested_at_utc')
            ->get(self::COLUMNS);

        foreach ($requests as $row) {
            $row->student_name = StudentReference::maskName($row->student_name);
            $row->student_number = StudentReference::maskNumber($row->student_number);
            $row->unassigned_approver = $row->program_head_user_id === null;
            $row->approver_role_label = 'Program Head';
        }

        return view('changes.queue', [
            'title' => 'Program Head: pre-deadline recommendations',
            'requests' => $requests,
        ]);
    }

    public function collegeDean(Request $request): View
    {
        $user = $request->user();

        $requests = $this->baseQuery()
            ->where('r.route_type', 'PRE_DEADLINE')
            ->where('r.request_status', 'RECOMMENDED')
            ->where(function ($query) use ($user): void {
                $query->where('s.college_dean_user_id', $user->user_id)
                    ->orWhere(function ($fallback) use ($user): void {
                        $fallback->whereNull('s.college_dean_user_id')
                            ->where('s.department_id', $user->department_id);
                    });
            })
            ->orderBy('r.requested_at_utc')
            ->get(self::COLUMNS);

        foreach ($requests as $row) {
            $row->unassigned_approver = $row->college_dean_user_id === null;
            $row->approver_role_label = 'College Dean';
        }

        return view('changes.queue', [
            'title' => 'College Dean: pre-deadline approvals',
            'requests' => $requests,
        ]);
    }

    public function vpaa(Request $request): View
    {
        $requests = $this->baseQuery()
            ->where('r.route_type', 'POST_DEADLINE')
            ->where('r.request_status', 'PENDING')
            ->orderBy('r.requested_at_utc')
            ->get(self::COLUMNS);

        foreach ($requests as $row) {
            $row->unassigned_approver = false;
            $row->approver_role_label = null;
        }

        return view('changes.queue', [
            'title' => 'VPAA: post-deadline decisions',
            'requests' => $requests,
        ]);
    }

    public function show(Request $request, int $changeRequest): View
    {
        $user = $request->user();

        $row = $this->baseQuery()
            ->where('r.change_request_id', $changeRequest)
            ->first(array_merge(self::COLUMNS, [
                'r.applied_at_utc',
                'r.requester_person_key',
                'r.requested_by',
                'ge.entry_state',
                'ge.submitted_by',
                'ge.formula_version_id',
                'ge.component_scores_json',
                'r.proposed_component_scores_json',
            ]));

        abort_if($row === null, 404);

        $isRequester = (int) $row->requested_by === (int) $user->user_id;
        $isSectionInstructor = $user->role_code === 'INSTRUCTOR'
            && DB::table('class_sections')->where('section_id', $row->section_id)->where('instructor_user_id', $user->user_id)->exists();
        $isRegistrar = $user->role_code === 'REGISTRAR';
        $isAssignedProgramHead = $user->role_code === 'PROGRAM_HEAD'
            && $row->program_head_user_id !== null
            && (int) $row->program_head_user_id === (int) $user->user_id;
        $isAssignedCollegeDean = $user->role_code === 'COLLEGE_DEAN'
            && $row->college_dean_user_id !== null
            && (int) $row->college_dean_user_id === (int) $user->user_id;
        $isPostDeadlineVpaa = $user->role_code === 'VPAA' && $row->route_type === 'POST_DEADLINE';

        abort_unless(
            $isRequester || $isSectionInstructor || $isRegistrar || $isAssignedProgramHead
            || $isAssignedCollegeDean || $isPostDeadlineVpaa,
            403
        );

        $approvals = DB::table('grade_change_approvals as a')
            ->join('users as u', 'u.user_id', '=', 'a.decided_by')
            ->where('a.change_request_id', $changeRequest)
            ->orderBy('a.step_no')
            ->get([
                'a.step_no',
                'a.required_role_code',
                'a.decision',
                'a.approver_person_key',
                'u.display_name as decided_by_name',
                'a.decision_reason',
                'a.decided_at_utc',
            ]);

        // Decision controls live only on this review screen (never inline in
        // a queue row) and only for the role/step currently authorized.
        $decisionRoute = null;
        $decisions = [];
        $decisionBlockedReason = null;

        if ($user->role_code === 'PROGRAM_HEAD' && $isAssignedProgramHead
            && $row->route_type === 'PRE_DEADLINE' && $row->request_status === 'PENDING') {
            $decisionRoute = 'changes.program-head-decision';
            $decisions = ['RECOMMEND', 'REJECT'];
        } elseif ($user->role_code === 'COLLEGE_DEAN' && $isAssignedCollegeDean
            && $row->route_type === 'PRE_DEADLINE' && $row->request_status === 'RECOMMENDED') {
            $decisionRoute = 'changes.college-dean-decision';
            $decisions = ['APPROVE', 'REJECT'];
        } elseif ($user->role_code === 'VPAA' && $row->route_type === 'POST_DEADLINE' && $row->request_status === 'PENDING') {
            $decisionRoute = 'changes.vpaa-decision';
            $decisions = ['APPROVE', 'REJECT'];
        }

        if ($decisionRoute !== null) {
            $samePerson = (int) $row->requested_by === (int) $user->user_id
                || (string) $row->requester_person_key === (string) $user->person_key;
            $alreadyDecided = false;

            foreach ($approvals as $approval) {
                if ((string) $approval->approver_person_key === (string) $user->person_key) {
                    $alreadyDecided = true;
                    break;
                }
            }

            if ($samePerson) {
                $decisionRoute = null;
                $decisionBlockedReason = 'Maker-checker rule: you cannot decide a request you requested or share a person key with the requester.';
            } elseif ($alreadyDecided) {
                $decisionRoute = null;
                $decisionBlockedReason = 'You have already recorded a decision on this request.';
            }
        }

        // Program Head views use a masked student reference (blueprint Screen 17).
        $studentName = $row->student_name;
        $studentNumber = $row->student_number;

        if ($user->role_code === 'PROGRAM_HEAD') {
            $studentName = StudentReference::maskName($studentName);
            $studentNumber = StudentReference::maskNumber($studentNumber);
        }

        $formulaDefinition = null;
        if ($row->formula_version_id !== null) {
            $formulaJson = DB::table('grade_formula_versions')
                ->where('formula_version_id', $row->formula_version_id)
                ->value('definition_json');
            if (is_string($formulaJson) && $formulaJson !== '') {
                $decodedDef = json_decode($formulaJson, true);
                $formulaDefinition = is_array($decodedDef) ? $decodedDef : null;
            }
        }

        $scoreDiff = app(GradeDiff::class)->diff(
            $formulaDefinition,
            is_string($row->component_scores_json) ? $row->component_scores_json : null,
            is_string($row->proposed_component_scores_json) ? $row->proposed_component_scores_json : null,
        );

        return view('changes.show', [
            'changeRequest' => $row,
            'approvals' => $approvals,
            'studentName' => $studentName,
            'studentNumber' => $studentNumber,
            'subjectCode' => $row->subject_code,
            'sectionCode' => $row->section_code,
            'termCode' => $row->term_code,
            'requesterName' => $row->requester_name,
            'decisionRoute' => $decisionRoute,
            'decisions' => $decisions,
            'decisionBlockedReason' => $decisionBlockedReason,
            'evidenceState' => $this->evidenceStates->forRequest($changeRequest, $row->evidence_reference ?? null),
            'scoreDiff' => $scoreDiff,
        ]);
    }

    public function programHeadDecision(Request $request, int $changeRequest): RedirectResponse
    {
        return $this->decide($request, $changeRequest);
    }

    public function collegeDeanDecision(Request $request, int $changeRequest): RedirectResponse
    {
        return $this->decide($request, $changeRequest);
    }

    public function vpaaDecision(Request $request, int $changeRequest): RedirectResponse
    {
        return $this->decide($request, $changeRequest);
    }

    private function decide(Request $request, int $changeRequest): RedirectResponse
    {
        $request->merge([
            'totp_code' => TotpService::normalizeCode(is_string($request->input('totp_code')) ? $request->input('totp_code') : ''),
        ]);

        $validated = $request->validate([
            'decision' => ['required', Rule::in(['RECOMMEND', 'APPROVE', 'REJECT'])],
            'decision_reason' => ['required', 'string', 'max:2000'],
            'totp_code' => ['required', 'string', 'digits:6'],
        ]);

        $user = $request->user();
        $encrypted = $user->getRawOriginal('two_factor_secret');

        if (! is_string($encrypted) || $encrypted === '' || $user->two_factor_confirmed_at === null) {
            throw ValidationException::withMessages(['totp_code' => 'Two-factor authentication must be enabled before recording a decision.']);
        }

        $secret = Crypt::decryptString($encrypted);
        $step = $this->totp->verifyAndGetStep($secret, $validated['totp_code']);

        if ($step === null) {
            throw ValidationException::withMessages(['totp_code' => 'The authentication code is invalid.']);
        }

        $verifiedAtDb = Carbon::now('UTC')->format('Y-m-d H:i:s.u');

        // Final approval (College Dean / VPAA APPROVE) seals a
        // GRADE_CHANGE_APPROVED ledger event inside the same transaction;
        // usp_RecordGradeChangeDecision appends it via the ownership chain,
        // mirroring usp_ApplyApprovedGradeChange. RECOMMEND/REJECT append
        // nothing (decisions still recorded in grade_change_approvals).
        $approvalRow = null;

        if ($validated['decision'] === 'APPROVE') {
            $approvalRow = DB::table('grade_change_requests as r')
                ->join('grade_entries as ge', 'ge.grade_entry_id', '=', 'r.grade_entry_id')
                ->join('enrollments as e', 'e.enrollment_id', '=', 'ge.enrollment_id')
                ->where('r.change_request_id', $changeRequest)
                ->first([
                    'r.grade_entry_id',
                    'r.route_type',
                    'r.request_status',
                    'r.proposed_mark_type',
                    'r.proposed_percentage_raw',
                    'r.proposed_percentage_normalized',
                    'r.proposed_grade',
                    'ge.mark_type as old_mark_type',
                    'ge.percentage_raw as old_percentage_raw',
                    'ge.percentage_normalized as old_percentage_normalized',
                    'ge.seait_grade as old_grade',
                    'ge.entry_state',
                    'e.enrollment_id',
                ]);

            abort_if($approvalRow === null, 404);
        }

        try {
            DB::transaction(function () use ($user, $changeRequest, $validated, $step, $verifiedAtDb, $approvalRow): void {
                DB::statement('EXEC dbo.usp_ConsumeTotpStep @user_id = ?, @totp_step = ?', [$user->user_id, $step]);

                $ledgerEvent = null;
                $totpActionHashHex = null;

                if ($approvalRow !== null) {
                    // Lock ledger_head BEFORE building the signed envelope, so
                    // sequence_no and previous-hash are read under the same
                    // lock that serializes appends.
                    $head = DB::selectOne('SELECT last_sequence, last_hash FROM dbo.ledger_head WITH (UPDLOCK, HOLDLOCK) WHERE head_id = 1');
                    $sequence = ((int) ($head->last_sequence ?? 0)) + 1;
                    $previousHash = is_string($head->last_hash ?? null) && strlen((string) $head->last_hash) === 32
                        ? (string) $head->last_hash
                        : LedgerCrypto::ZERO_HASH;

                    $keyVersion = $this->crypto->activeKeyVersion();
                    $now = Carbon::now('UTC');

                    // Mirror the decision procedure's BAKAS-TOTP-ACTION-V1
                    // formula so the ledger payload binds the same action hash
                    // the procedure stores on the approval row (and rejects a
                    // mismatch authoritatively).
                    $expectedRole = match (true) {
                        (string) $approvalRow->route_type === 'PRE_DEADLINE' && (string) $approvalRow->request_status === 'RECOMMENDED' => 'COLLEGE_DEAN',
                        (string) $approvalRow->route_type === 'POST_DEADLINE' && (string) $approvalRow->request_status === 'PENDING' => 'VPAA',
                        default => (string) $user->role_code,
                    };
                    $expectedStep = match ($expectedRole) {
                        'COLLEGE_DEAN' => 2,
                        default => 1,
                    };

                    $totpActionHash = GradeChangeActionHash::compute(
                        (int) $user->user_id,
                        $changeRequest,
                        (int) $approvalRow->grade_entry_id,
                        $expectedRole,
                        $expectedStep,
                        'APPROVE',
                        (string) $approvalRow->old_mark_type,
                        $approvalRow->old_percentage_raw !== null ? (string) $approvalRow->old_percentage_raw : null,
                        $approvalRow->old_percentage_normalized !== null ? (string) $approvalRow->old_percentage_normalized : null,
                        $approvalRow->old_grade !== null ? (string) $approvalRow->old_grade : null,
                        (string) $approvalRow->proposed_mark_type,
                        $approvalRow->proposed_percentage_raw !== null ? (string) $approvalRow->proposed_percentage_raw : null,
                        $approvalRow->proposed_percentage_normalized !== null ? (string) $approvalRow->proposed_percentage_normalized : null,
                        $approvalRow->proposed_grade !== null ? (string) $approvalRow->proposed_grade : null,
                        $verifiedAtDb
                    );
                    $totpActionHashHex = '0x'.bin2hex($totpActionHash);

                    $payload = [
                        'change_request_id' => $changeRequest,
                        'grade_entry_id' => (int) $approvalRow->grade_entry_id,
                        'enrollment_id' => (int) $approvalRow->enrollment_id,
                        'decision' => 'APPROVE',
                        'approver_role_code' => (string) $user->role_code,
                        'mark_type' => (string) $approvalRow->proposed_mark_type,
                        'percentage_raw' => $approvalRow->proposed_percentage_raw !== null ? (string) $approvalRow->proposed_percentage_raw : null,
                        'percentage_normalized' => $approvalRow->proposed_percentage_normalized !== null ? (string) $approvalRow->proposed_percentage_normalized : null,
                        'seait_grade' => $approvalRow->proposed_grade !== null ? (string) $approvalRow->proposed_grade : null,
                        'entry_state' => (string) $approvalRow->entry_state,
                        'totp_action_hash' => $totpActionHashHex,
                    ];

                    $envelope = [
                        'schema_version' => LedgerCrypto::SCHEMA_VERSION,
                        'sequence_no' => $sequence,
                        'event_id' => (string) Str::uuid(),
                        'event_type' => 'GRADE_CHANGE_APPROVED',
                        'aggregate_type' => 'grade_entry',
                        'aggregate_id' => (int) $approvalRow->grade_entry_id,
                        'actor_user_id' => (int) $user->user_id,
                        'recorded_at_utc' => $now->format('Y-m-d\TH:i:s.u\Z'),
                        'key_version' => $keyVersion,
                        'payload' => $payload,
                    ];

                    $canonicalBytes = CanonicalJson::encode($envelope);

                    $ledgerEvent = [
                        'event_id' => $envelope['event_id'],
                        'recorded_at_db' => $now->format('Y-m-d H:i:s.u'),
                        'canonical_hex' => '0x'.bin2hex($canonicalBytes),
                        'entry_hash_hex' => '0x'.bin2hex($this->crypto->entryHash($keyVersion, $previousHash, $canonicalBytes)),
                        'key_version' => $keyVersion,
                        'expected_previous_sequence' => $sequence - 1,
                    ];
                }

                DB::select(
                    'DECLARE @id BIGINT;
                     DECLARE @action_hash BINARY(32) = CONVERT(BINARY(32), ?, 1);
                     EXEC dbo.usp_RecordGradeChangeDecision
                        @actor_user_id = ?, @change_request_id = ?, @decision = ?, @decision_reason = ?, @totp_verified_at_utc = ?,
                        @totp_action_hash = @action_hash, @event_id = ?, @recorded_at_utc = ?, @canonical_event_bytes_hex = ?,
                        @entry_hash_hex = ?, @key_version = ?, @expected_previous_sequence = ?, @approval_id = @id OUTPUT;
                     SELECT @id AS approval_id;',
                    [
                        $totpActionHashHex,
                        $user->user_id,
                        $changeRequest,
                        $validated['decision'],
                        $validated['decision_reason'],
                        $verifiedAtDb,
                        $ledgerEvent['event_id'] ?? null,
                        $ledgerEvent['recorded_at_db'] ?? null,
                        $ledgerEvent['canonical_hex'] ?? null,
                        $ledgerEvent['entry_hash_hex'] ?? null,
                        $ledgerEvent['key_version'] ?? null,
                        $ledgerEvent['expected_previous_sequence'] ?? null,
                    ]
                );
            });
        } catch (QueryException $e) {
            $message = $e->getMessage();

            if (str_contains($message, 'TOTP step already consumed')) {
                throw ValidationException::withMessages(['totp_code' => 'This authentication code has already been used.']);
            }

            if (str_contains($message, 'Maker-checker')) {
                throw ValidationException::withMessages(['decision' => 'Maker-checker violation: the requester cannot decide their own request.']);
            }

            if (str_contains($message, 'Ledger head changed concurrently')) {
                throw ValidationException::withMessages(['decision' => 'The ledger was updated concurrently. Please try again.']);
            }

            if (str_contains($message, 'already recorded a decision')) {
                throw ValidationException::withMessages(['decision' => 'This person has already recorded a decision on this request.']);
            }

            throw ValidationException::withMessages(['decision' => 'The decision could not be recorded; it may not be allowed at this workflow step.']);
        }

        return redirect()->route('changes.show', $changeRequest)->with('status', 'Decision recorded.');
    }

    private function baseQuery(): Builder
    {
        return DB::table('grade_change_requests as r')
            ->join('grade_entries as ge', 'ge.grade_entry_id', '=', 'r.grade_entry_id')
            ->join('enrollments as e', 'e.enrollment_id', '=', 'ge.enrollment_id')
            ->join('users as st', 'st.user_id', '=', 'e.student_user_id')
            ->join('class_sections as s', 's.section_id', '=', 'e.section_id')
            ->join('subjects as sub', 'sub.subject_id', '=', 's.subject_id')
            ->join('academic_terms as t', 't.term_id', '=', 's.term_id')
            ->join('users as ins', 'ins.user_id', '=', 's.instructor_user_id')
            ->join('users as req', 'req.user_id', '=', 'r.requested_by');
    }
}
