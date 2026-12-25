<?php

namespace App\Http\Controllers\Changes;

use App\Http\Controllers\Controller;
use App\Support\Audit\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class EvidenceController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * Authorized evidence download. Files live outside the webroot; the
     * reference embeds the randomized filename and its sha256 digest, which is
     * re-verified before streaming.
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

        if (preg_match('/^ev1:([0-9a-f\-]{36}\.(?:pdf|jpe?g|png)):([0-9a-f]{64})$/', $reference, $m) !== 1) {
            abort(404);
        }

        $fileName = $m[1];
        $expectedHash = $m[2];
        $path = storage_path('app/private/evidence/'.$fileName);

        abort_unless(is_file($path), 404);
        abort_unless(hash_equals($expectedHash, (string) hash_file('sha256', $path)), 409);

        $this->audit->log($user->user_id, 'SECURITY', 'EVIDENCE_DOWNLOADED', 'grade_change_requests', (string) $changeRequest);

        $extension = pathinfo($fileName, PATHINFO_EXTENSION);
        $mime = match ($extension) {
            'pdf' => 'application/pdf',
            'png' => 'image/png',
            default => 'image/jpeg',
        };

        return response()->download($path, 'evidence-'.$changeRequest.'.'.$extension, ['Content-Type' => $mime]);
    }
}
