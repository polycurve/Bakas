<?php

namespace App\Http\Controllers\Registrar;

use App\Http\Controllers\Controller;
use App\Support\Auth\PasskeyStepUp;
use App\Support\Slips\SlipService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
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

        return view('registrar.slips.index', ['slips' => $slips]);
    }

    /**
     * Issue a versioned term slip. The PDF response embeds the one-time
     * verification link + QR code; the raw token is never stored.
     */
    public function issue(Request $request, int $student, int $term): Response
    {
        $result = $this->slips->issue($request->user(), $student, $term);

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
            if (! $stepUp->hasPending($request)) {
                $stepUp->begin($request, $action, $slip);
            }

            return back()->withErrors([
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

        $snapshot = json_decode((string) $row->snapshot_bytes, true);
        $pdf = $this->slips->renderPdf(is_array($snapshot) ? $snapshot : [], null);

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="bakas-slip-'.$slip.'.pdf"',
        ]);
    }
}
