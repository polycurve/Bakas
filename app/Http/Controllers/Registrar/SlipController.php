<?php

namespace App\Http\Controllers\Registrar;

use App\Http\Controllers\Controller;
use App\Support\Auth\PasskeyStepUp;
use App\Support\Slips\SlipService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class SlipController extends Controller
{
    public function __construct(private readonly SlipService $slips) {}

    public function index(Request $request): View
    {
        $slips = DB::table('grade_slips as gs')
            ->join('users as st', 'st.user_id', '=', 'gs.student_user_id')
            ->join('academic_terms as t', 't.term_id', '=', 'gs.term_id')
            ->orderByDesc('gs.issued_at_utc')
            ->get([
                'gs.grade_slip_id',
                'st.display_name as student_name',
                'st.student_number',
                't.term_code',
                'gs.version_no',
                'gs.slip_status',
                'gs.issued_at_utc',
                'gs.revoked_at_utc',
                'gs.revocation_reason',
            ]);

        return view('registrar.slips.index', [
            'slips' => $slips,
            'students' => DB::table('users')
                ->where('role_code', 'STUDENT')
                ->where('is_active', 1)
                ->orderBy('display_name')
                ->get(['user_id', 'display_name', 'student_number']),
            'terms' => DB::table('academic_terms')
                ->orderByDesc('starts_on')
                ->get(['term_id', 'term_code', 'semester_name']),
        ]);
    }

    /**
     * Issue a versioned term slip. The PDF response embeds the one-time
     * verification link + QR code; the raw token is never stored.
     */
    public function issue(Request $request, int $student, int $term): Response
    {
        return $this->issueResponse($request, $student, $term);
    }

    /**
     * Form convenience endpoint for the slips page (same issuance as
     * issue(), selected by student/term dropdowns instead of URL params).
     */
    public function store(Request $request): Response
    {
        $validated = $request->validate([
            'student_user_id' => ['required', 'integer', Rule::exists('users', 'user_id')->where('role_code', 'STUDENT')],
            'term_id' => ['required', 'integer', 'exists:academic_terms,term_id'],
        ]);

        return $this->issueResponse($request, (int) $validated['student_user_id'], (int) $validated['term_id']);
    }

    private function issueResponse(Request $request, int $student, int $term): Response
    {
        try {
            $result = $this->slips->issue($request->user(), $student, $term);
        } catch (ValidationException $e) {
            $messages = $e->errors();
            if (isset($messages['student'])) {
                throw ValidationException::withMessages(['student_user_id' => $messages['student']]);
            }
            throw $e;
        }

        return response($result['pdf'], 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="bakas-grade-slip-'.$result['slip_id'].'.pdf"',
        ]);
    }

    public function revoke(Request $request, int $slip, PasskeyStepUp $stepUp): RedirectResponse
    {
        $validated = $request->validate(['reason' => ['required', 'string', 'max:1000']]);

        $action = PasskeyStepUp::ACTION_REGISTRAR_REVOKE_SLIP;

        if (! $stepUp->isVerified($request, $action, $slip)) {
            if (! $stepUp->hasPendingFor($request, $action, $slip)) {
                $stepUp->begin($request, $action, $slip);
            }

            return back()->withInput()->withErrors([
                'passkey' => 'Passkey verification is required before revoking a grade slip.',
            ]);
        }

        $stepUp->consume($request, $action, $slip);

        $this->slips->revoke($request->user(), $slip, $validated['reason']);

        return redirect()->route('registrar.slips.index')->with('status', 'Grade slip revoked.');
    }

    public function pdf(Request $request, int $slip): Response
    {
        $row = DB::table('grade_slips')->where('grade_slip_id', $slip)->first();

        abort_if($row === null, 404);

        // Verify snapshot hash/signature (and ledger status) before rendering;
        // a tampered snapshot is never rendered, even for the Registrar.
        // Re-downloads include verify URL + QR from the encrypted token (E-2.2).
        $snapshot = $this->slips->verifiedSnapshot($row);

        abort_if($snapshot === null, 403);

        $pdf = $this->slips->renderDownloadPdf($row, $snapshot);

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="bakas-slip-'.$slip.'.pdf"',
        ]);
    }
}
