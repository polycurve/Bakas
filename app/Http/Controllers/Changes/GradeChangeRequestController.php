<?php

namespace App\Http\Controllers\Changes;

use App\Http\Controllers\Controller;
use App\Support\Audit\AuditLogger;
use App\Support\Evidence\EvidenceScanner;
use App\Support\Evidence\EvidenceScanState;
use App\Support\Grades\FormulaEngine;
use App\Support\Grades\GradeConverter;
use App\Support\Ledger\CanonicalJson;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Throwable;

class GradeChangeRequestController extends Controller
{
    public function __construct(
        private readonly FormulaEngine $engine,
        private readonly GradeConverter $converter,
        private readonly EvidenceScanner $scanner,
        private readonly AuditLogger $audit,
    ) {}

    public function store(Request $request, int $entry): RedirectResponse
    {
        $entryRow = DB::table('grade_entries as ge')
            ->join('enrollments as e', 'e.enrollment_id', '=', 'ge.enrollment_id')
            ->join('class_sections as s', 's.section_id', '=', 'e.section_id')
            ->where('ge.grade_entry_id', $entry)
            ->first([
                'ge.grade_entry_id',
                'ge.entry_state',
                'ge.formula_version_id',
                'e.section_id',
                's.instructor_user_id',
            ]);

        abort_if($entryRow === null, 404);
        abort_unless((int) $entryRow->instructor_user_id === (int) $request->user()->user_id, 403);

        $validated = $request->validate([
            'reason_code' => ['required', 'string', 'max:30'],
            'reason_text' => ['required', 'string', 'max:2000'],
            'evidence_reference' => ['nullable', 'string', 'max:500'],
            'evidence_file' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
            'mark_type' => ['required', Rule::in(['NUMERIC', 'INC', 'DR'])],
            'scores' => ['array'],
            'items' => ['array'],
        ]);

        // Private evidence upload: allowlisted types, 5 MB limit, randomized
        // file name stored outside the webroot, sha256 embedded in the
        // reference (ev1:<uuid>.<ext>:<sha256>).
        $evidenceReference = $validated['evidence_reference'] ?? null;
        $evidenceUpload = $request->file('evidence_file');
        $evidenceFileName = null;
        $evidenceScanEvent = null;

        // Evidence rule (P1-06, safe default — no institutional policy supplied):
        // a correction request must carry either an uploaded evidence file or a
        // non-empty recorded evidence reference as justification. A plain
        // reference is a recorded justification only, never proof of a stored
        // file: server-formatted ev1 references are issued exclusively for
        // uploads in this request, so a crafted ev1 reference is rejected.
        if ($evidenceUpload === null && trim((string) $evidenceReference) === '') {
            throw ValidationException::withMessages([
                'evidence_reference' => 'Evidence is required: upload an evidence file or record an evidence reference.',
            ]);
        }

        if ($evidenceUpload === null && preg_match('/^ev1:/i', trim((string) $evidenceReference)) === 1) {
            throw ValidationException::withMessages([
                'evidence_reference' => 'Server-formatted ev1 evidence references are issued only for uploaded files.',
            ]);
        }

        if ($evidenceUpload !== null) {
            $extension = strtolower($evidenceUpload->getClientOriginalExtension());

            if (! in_array($extension, ['pdf', 'jpg', 'jpeg', 'png'], true)) {
                throw ValidationException::withMessages(['evidence_file' => 'Evidence file type is not allowed.']);
            }

            // Malware scan (fail-closed when a scanner is configured): scan
            // the uploaded temp file before any row or stored file exists.
            $scanResult = $this->scanner->scan((string) $evidenceUpload->getRealPath());

            if ($scanResult === EvidenceScanner::INFECTED || $scanResult === EvidenceScanner::UNAVAILABLE) {
                $this->audit->log(
                    (int) $request->user()->user_id,
                    'SECURITY',
                    'EVIDENCE_SCAN_REJECTED',
                    'grade_change_requests',
                    null,
                    'FAILURE',
                    [
                        'reason' => $scanResult === EvidenceScanner::INFECTED ? 'infected' : 'scanner_unavailable',
                        'extension' => $extension,
                    ],
                );

                throw ValidationException::withMessages([
                    'evidence_file' => $scanResult === EvidenceScanner::INFECTED
                        ? 'The evidence file was detected as malicious and was rejected.'
                        : 'Evidence malware scanning is unavailable; the upload was rejected.',
                ]);
            }

            $evidenceFileName = ((string) Str::uuid()).'.'.$extension;
            $sha256 = hash_file('sha256', $evidenceUpload->getRealPath());
            $evidenceReference = 'ev1:'.$evidenceFileName.':'.$sha256;

            // Never claim scanned when no scanner ran: disabled uploads are
            // quarantined as UNSCANNED (visible on the review screen, download
            // blocked until a clean scan or a reasoned Registrar override).
            $evidenceScanEvent = $scanResult === EvidenceScanner::CLEAN
                ? [
                    'event_name' => 'EVIDENCE_SCAN_CLEAN',
                    'result' => 'SUCCESS',
                    'details' => ['scan_status' => EvidenceScanState::CLEAN],
                ]
                : [
                    'event_name' => 'EVIDENCE_QUARANTINED',
                    'result' => 'SUCCESS',
                    'details' => ['scan_status' => EvidenceScanState::UNSCANNED, 'reason' => 'scanner_not_configured'],
                ];
        }

        $markType = (string) $validated['mark_type'];
        $raw = null;
        $normalized = null;
        $grade = null;
        $scores = [];

        if ($markType === 'NUMERIC') {
            // Corrections compute from the ENTRY's own formula version (the
            // version the submitted grade was calculated under), falling back
            // to the section's active formula only when the entry has none.
            $formulaRow = ($entryRow->formula_version_id !== null
                    ? DB::table('grade_formula_versions')->where('formula_version_id', $entryRow->formula_version_id)->first()
                    : null)
                ?? DB::table('grade_formula_versions')
                    ->where('section_id', $entryRow->section_id)
                    ->where('is_active', 1)
                    ->orderByDesc('version_no')
                    ->first();

            if ($formulaRow === null) {
                throw ValidationException::withMessages(['scores' => 'No formula is available to compute the proposed grade.']);
            }

            $definition = json_decode((string) $formulaRow->definition_json, true);
            $definition = is_array($definition) ? $definition : [];

            if ($this->engine->isV2($definition)) {
                $inputItems = $request->input('items', []);

                if (! is_array($inputItems)) {
                    throw ValidationException::withMessages(['scores' => 'Proposed item scores are required.']);
                }

                try {
                    $normalizedPayload = $this->engine->normalizeItemsPayload($definition, $inputItems);
                    $raw = $this->engine->rawPercentageV2($definition, $normalizedPayload);
                } catch (InvalidArgumentException $e) {
                    throw ValidationException::withMessages(['scores' => $e->getMessage()]);
                }

                $converted = $this->converter->convert($raw);
                $normalized = $converted['percentage_normalized'];
                $grade = $converted['seait_grade'];
                $scores = $normalizedPayload;
            } else {
                $inputScores = $request->input('scores', []);

                if (! is_array($inputScores)) {
                    throw ValidationException::withMessages(['scores' => 'Proposed component scores are required.']);
                }

                $scores = [];

                foreach (($definition['components'] ?? []) as $component) {
                    $code = (string) ($component['code'] ?? '');
                    $value = $inputScores[$code] ?? null;

                    if ($value === null || $value === '') {
                        throw ValidationException::withMessages(['scores' => "A proposed score for {$component['label']} is required."]);
                    }

                    $scores[$code] = (string) $value;
                }

                try {
                    $raw = $this->engine->rawPercentage($definition, $scores);
                } catch (InvalidArgumentException $e) {
                    throw ValidationException::withMessages(['scores' => $e->getMessage()]);
                }

                $converted = $this->converter->convert($raw);
                $normalized = $converted['percentage_normalized'];
                $grade = $converted['seait_grade'];
            }
        }

        // Capture the proposed component snapshot with the request so the
        // application can write full grade content atomically (P0-09).
        $proposedComponentScoresJson = $markType === 'NUMERIC' ? CanonicalJson::encode($scores) : null;

        // Store the evidence file BEFORE the DB transaction: a storage
        // failure leaves no orphan row, and a DB failure below deletes the
        // just-stored file so no orphan file remains either.
        $storedEvidencePath = null;

        if ($evidenceUpload !== null) {
            try {
                $evidenceUpload->storeAs('evidence', $evidenceFileName, 'local');
                $storedEvidencePath = 'evidence/'.$evidenceFileName;
            } catch (Throwable) {
                throw ValidationException::withMessages([
                    'evidence_file' => 'The evidence file could not be stored. Please try again.',
                ]);
            }
        }

        try {
            DB::transaction(function () use ($request, $entry, $markType, $validated, $raw, $normalized, $grade, $evidenceReference, $proposedComponentScoresJson, $evidenceScanEvent): void {
                $rows = DB::select(
                    'DECLARE @id BIGINT;
                     EXEC dbo.usp_CreateGradeChangeRequest
                        @actor_user_id = ?, @grade_entry_id = ?, @proposed_mark_type = ?, @reason_code = ?, @reason_text = ?,
                        @proposed_percentage_raw = ?, @proposed_percentage_normalized = ?, @proposed_grade = ?, @evidence_reference = ?,
                        @proposed_component_scores_json = ?,
                        @change_request_id = @id OUTPUT;
                     SELECT @id AS change_request_id;',
                    [
                        $request->user()->user_id,
                        $entry,
                        $markType,
                        $validated['reason_code'],
                        $validated['reason_text'],
                        $raw,
                        $normalized,
                        $grade,
                        $evidenceReference,
                        $proposedComponentScoresJson,
                    ]
                );

                $changeRequestId = (int) ($rows[0]->change_request_id ?? 0);

                if ($evidenceScanEvent !== null && $changeRequestId > 0) {
                    $this->audit->log(
                        (int) $request->user()->user_id,
                        'EVIDENCE',
                        $evidenceScanEvent['event_name'],
                        'grade_change_requests',
                        (string) $changeRequestId,
                        $evidenceScanEvent['result'],
                        $evidenceScanEvent['details'],
                    );
                }
            });
        } catch (QueryException $e) {
            if ($storedEvidencePath !== null) {
                try {
                    Storage::disk('local')->delete($storedEvidencePath);
                } catch (Throwable) {
                    // Best-effort cleanup; the DB rollback already dropped the row.
                }
            }

            $message = $e->getMessage();

            if (str_contains($message, 'intake window has closed')) {
                throw ValidationException::withMessages(['reason_text' => 'The correction intake window has closed; no new request can be accepted.']);
            }

            if (str_contains($message, 'INC/DR')) {
                throw ValidationException::withMessages(['mark_type' => 'INC/DR mark transitions are held pending Registrar policy confirmation.']);
            }

            if (str_contains($message, 'worse change to a passing grade')) {
                throw ValidationException::withMessages(['mark_type' => 'Passing grades cannot be downgraded or changed to a failing grade (SEAIT Student Handbook 2026 §7.3.5(1)); a numerically worse change to a passing grade is not permitted.']);
            }

            if (str_contains($message, 'open request') || str_contains($message, 'UQ_')) {
                throw ValidationException::withMessages(['reason_text' => 'An open request already exists for this grade entry.']);
            }

            throw ValidationException::withMessages(['reason_text' => 'The correction request could not be created; it may violate the correction policy.']);
        }

        return redirect()->route('instructor.sections.gradebook', $entryRow->section_id)
            ->with('status', 'Correction request submitted.');
    }
}
