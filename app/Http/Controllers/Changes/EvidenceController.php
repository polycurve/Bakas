<?php

namespace App\Http\Controllers\Changes;

use App\Http\Controllers\Controller;
use App\Support\Audit\AuditLogger;
use App\Support\Evidence\EvidenceScanner;
use App\Support\Evidence\EvidenceScanState;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class EvidenceController extends Controller
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly EvidenceScanner $scanner,
        private readonly EvidenceScanState $states,
    ) {}

    /**
     * Authorized evidence download. Files live outside the webroot; the
     * reference embeds the randomized filename and its sha256 digest, which is
     * re-verified before streaming. Unscanned uploads stay quarantined unless
     * a clean scan is recorded or the Registrar has recorded a reasoned
     * override.
     */
    public function download(Request $request, int $changeRequest): BinaryFileResponse
    {
        $row = DB::table('grade_change_requests as r')
            ->join('grade_entries as ge', 'ge.grade_entry_id', '=', 'r.grade_entry_id')
            ->join('enrollments as e', 'e.enrollment_id', '=', 'ge.enrollment_id')
            ->join('class_sections as s', 's.section_id', '=', 'e.section_id')
            ->where('r.change_request_id', $changeRequest)
            ->first([
                'r.requested_by',
                'r.evidence_reference',
                'r.route_type',
                's.instructor_user_id',
                's.program_head_user_id',
                's.college_dean_user_id',
            ]);

        abort_if($row === null, 404);

        $user = $request->user();
        $allowed = (int) $row->requested_by === (int) $user->user_id
            || $user->role_code === 'REGISTRAR'
            || ($user->role_code === 'INSTRUCTOR' && (int) $row->instructor_user_id === (int) $user->user_id)
            || ($user->role_code === 'PROGRAM_HEAD'
                && $row->program_head_user_id !== null
                && (int) $row->program_head_user_id === (int) $user->user_id)
            || ($user->role_code === 'COLLEGE_DEAN'
                && $row->college_dean_user_id !== null
                && (int) $row->college_dean_user_id === (int) $user->user_id)
            || ($user->role_code === 'VPAA' && $row->route_type === 'POST_DEADLINE');

        abort_unless($allowed, 403);

        $reference = (string) ($row->evidence_reference ?? '');
        $file = $this->parseReference($reference);

        abort_if($file === null, 404);

        $path = storage_path('app/private/evidence/'.$file['fileName']);

        abort_unless(is_file($path), 404);

        $state = $this->states->forRequest($changeRequest, $reference);

        abort_unless(
            $state['download_allowed'],
            423,
            'Evidence is quarantined as unscanned. A clean malware scan or a reasoned Registrar override is required before download.'
        );

        abort_unless(hash_equals($file['expectedHash'], (string) hash_file('sha256', $path)), 409);

        $overrideUsed = $state['scan_status'] !== EvidenceScanState::CLEAN && $state['override'] !== null;

        $this->audit->log(
            $user->user_id,
            'SECURITY',
            'EVIDENCE_DOWNLOADED',
            'grade_change_requests',
            (string) $changeRequest,
            'SUCCESS',
            ['scan_status' => $state['scan_status'], 'override_used' => $overrideUsed],
        );

        $extension = pathinfo($file['fileName'], PATHINFO_EXTENSION);
        $mime = match ($extension) {
            'pdf' => 'application/pdf',
            'png' => 'image/png',
            default => 'image/jpeg',
        };

        return response()->download($path, 'evidence-'.$changeRequest.'.'.$extension, ['Content-Type' => $mime]);
    }

    /**
     * Registrar rescan of a quarantined stored file. Records CLEAN only on a
     * clean scanner result; infected/unavailable/disabled outcomes never claim
     * scanned and leave the file quarantined.
     */
    public function scan(Request $request, int $changeRequest): RedirectResponse
    {
        $row = DB::table('grade_change_requests')
            ->where('change_request_id', $changeRequest)
            ->first(['change_request_id', 'evidence_reference']);

        abort_if($row === null, 404);

        $file = $this->resolveStoredFile($row);

        if (! $this->scanner->isConfigured()) {
            throw ValidationException::withMessages([
                'evidence' => 'No malware scanner is configured; the evidence remains quarantined.',
            ]);
        }

        $result = $this->scanner->scan($file['path']);

        if ($result === EvidenceScanner::CLEAN) {
            $this->audit->log(
                $request->user()->user_id,
                'EVIDENCE',
                'EVIDENCE_SCAN_CLEAN',
                'grade_change_requests',
                (string) $changeRequest,
                'SUCCESS',
                ['scan_status' => EvidenceScanState::CLEAN, 'trigger' => 'registrar_rescan'],
            );

            return back()->with('status', 'Evidence scanned: clean.');
        }

        $reason = $result === EvidenceScanner::INFECTED ? 'infected' : 'scanner_unavailable';

        $this->audit->log(
            $request->user()->user_id,
            'SECURITY',
            'EVIDENCE_SCAN_REJECTED',
            'grade_change_requests',
            (string) $changeRequest,
            'FAILURE',
            ['reason' => $reason, 'trigger' => 'registrar_rescan'],
        );

        throw ValidationException::withMessages([
            'evidence' => $result === EvidenceScanner::INFECTED
                ? 'The evidence file was detected as malicious; it remains quarantined.'
                : 'Evidence malware scanning is unavailable; the evidence remains quarantined.',
        ]);
    }

    /**
     * Registrar override for an unscanned upload: requires a recorded reason
     * and appends an audited override event that unlocks downloads.
     */
    public function override(Request $request, int $changeRequest): RedirectResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:1000'],
        ]);

        $row = DB::table('grade_change_requests')
            ->where('change_request_id', $changeRequest)
            ->first(['change_request_id', 'evidence_reference']);

        abort_if($row === null, 404);

        $this->resolveStoredFile($row);

        $state = $this->states->forRequest($changeRequest, $row->evidence_reference);

        $this->audit->log(
            $request->user()->user_id,
            'EVIDENCE',
            'EVIDENCE_OVERRIDE_RECORDED',
            'grade_change_requests',
            (string) $changeRequest,
            'SUCCESS',
            [
                'reason' => trim((string) $validated['reason']),
                'scan_status' => $state['scan_status'] ?? EvidenceScanState::UNSCANNED,
            ],
        );

        return back()->with('status', 'Registrar evidence override recorded.');
    }

    /**
     * @return array{fileName: string, expectedHash: string}|null
     */
    private function parseReference(string $reference): ?array
    {
        if (preg_match('/^ev1:([0-9a-f\-]{36}\.(?:pdf|jpe?g|png)):([0-9a-f]{64})$/', $reference, $m) !== 1) {
            return null;
        }

        return ['fileName' => $m[1], 'expectedHash' => $m[2]];
    }

    /**
     * @return array{path: string, fileName: string, expectedHash: string}
     */
    private function resolveStoredFile(object $row): array
    {
        $file = $this->parseReference((string) ($row->evidence_reference ?? ''));

        if ($file === null) {
            throw ValidationException::withMessages(['evidence' => 'This request has no uploaded evidence file.']);
        }

        $path = storage_path('app/private/evidence/'.$file['fileName']);

        if (! is_file($path)) {
            throw ValidationException::withMessages(['evidence' => 'The stored evidence file could not be found.']);
        }

        if (! hash_equals($file['expectedHash'], (string) hash_file('sha256', $path))) {
            throw ValidationException::withMessages(['evidence' => 'The stored evidence file failed its integrity check.']);
        }

        return ['path' => $path, 'fileName' => $file['fileName'], 'expectedHash' => $file['expectedHash']];
    }
}
