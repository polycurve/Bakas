<?php

namespace App\Http\Controllers\Changes;

use App\Http\Controllers\Controller;
use App\Support\Auth\TotpService;
use App\Support\Grades\AttendanceEvaluator;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * College Dean attendance exemption queue (Excel Gradebook Batch C-3, D5/D6).
 *
 * Scoped identically to ChangeQueueController::collegeDean() for visibility
 * (assigned dean or unassigned department fallback). Decisions strictly
 * require the explicitly assigned College Dean, maker-checker separation, and
 * a fresh consumed TOTP code. Never modifies grade_entries (§7.3).
 */
class AttendanceExemptionController extends Controller
{
    public function __construct(
        private readonly TotpService $totp,
        private readonly AttendanceEvaluator $evaluator,
    ) {}

    public function queue(Request $request): View
    {
        $user = $request->user();

        $requests = DB::table('enrollments as e')
            ->join('class_sections as s', 's.section_id', '=', 'e.section_id')
            ->join('academic_terms as t', 't.term_id', '=', 's.term_id')
            ->join('subjects as sub', 'sub.subject_id', '=', 's.subject_id')
            ->join('users as st', 'st.user_id', '=', 'e.student_user_id')
            ->join('users as ins', 'ins.user_id', '=', 's.instructor_user_id')
            ->where('e.attendance_exemption_status', 'REQUESTED')
            ->where(function ($query) use ($user): void {
                $query->where('s.college_dean_user_id', $user->user_id)
                    ->orWhere(function ($fallback) use ($user): void {
                        $fallback->whereNull('s.college_dean_user_id')
                            ->where('s.department_id', $user->department_id);
                    });
            })
            ->orderBy('sub.subject_code')
            ->orderBy('st.display_name')
            ->get([
                'e.enrollment_id',
                'e.absent_hours',
                'e.tardy_absent_hours',
                'e.attendance_exemption_status',
                'e.attendance_exemption_reason',
                's.section_id',
                's.section_code',
                's.total_class_hours',
                's.college_dean_user_id',
                't.term_code',
                'sub.subject_code',
                'st.display_name as student_name',
                'st.student_number',
                'ins.display_name as instructor_name',
                'ins.person_key as instructor_person_key',
            ]);

        foreach ($requests as $row) {
            $row->attendance = $this->evaluator->evaluate(
                $row->absent_hours,
                $row->tardy_absent_hours,
                $row->total_class_hours,
                $row->attendance_exemption_status,
            );
            $row->unassigned_approver = $row->college_dean_user_id === null;
            $row->same_person_blocked = (string) $row->instructor_person_key === (string) $user->person_key;
        }

        return view('changes.attendance-exemptions', [
            'requests' => $requests,
        ]);
    }

    public function decide(Request $request, int $enrollment): RedirectResponse
    {
        $user = $request->user();

        $row = DB::table('enrollments as e')
            ->join('class_sections as s', 's.section_id', '=', 'e.section_id')
            ->where('e.enrollment_id', $enrollment)
            ->first([
                'e.enrollment_id',
                'e.attendance_exemption_status',
                's.college_dean_user_id',
            ]);

        abort_if($row === null, 404);
        abort_unless(
            $row->college_dean_user_id !== null && (int) $row->college_dean_user_id === (int) $user->user_id,
            403
        );

        $request->merge([
            'totp_code' => TotpService::normalizeCode(is_string($request->input('totp_code')) ? $request->input('totp_code') : ''),
        ]);

        $validated = $request->validate([
            'action' => ['required', Rule::in(['APPROVE', 'REJECT'])],
            'reason' => ['required', 'string', 'max:500'],
            'totp_code' => ['required', 'string', 'digits:6'],
        ]);

        $encrypted = $user->getRawOriginal('two_factor_secret');

        if (! is_string($encrypted) || $encrypted === '' || $user->two_factor_confirmed_at === null) {
            throw ValidationException::withMessages([
                'totp_code' => 'Two-factor authentication must be enabled before recording a decision.',
            ]);
        }

        $secret = Crypt::decryptString($encrypted);
        $step = $this->totp->verifyAndGetStep($secret, $validated['totp_code']);

        if ($step === null) {
            throw ValidationException::withMessages([
                'totp_code' => 'The authentication code is invalid.',
            ]);
        }

        $verifiedAtDb = Carbon::now('UTC')->format('Y-m-d H:i:s.u');

        try {
            DB::transaction(function () use ($user, $enrollment, $validated, $step, $verifiedAtDb): void {
                DB::statement('EXEC dbo.usp_ConsumeTotpStep @user_id = ?, @totp_step = ?', [$user->user_id, $step]);
                DB::statement(
                    'EXEC dbo.usp_DecideAttendanceExemption
                        @actor_user_id = ?,
                        @enrollment_id = ?,
                        @action = ?,
                        @reason = ?,
                        @totp_verified_at_utc = ?',
                    [$user->user_id, $enrollment, $validated['action'], trim($validated['reason']), $verifiedAtDb]
                );
            });
        } catch (QueryException $e) {
            $message = $e->getMessage();

            if (str_contains($message, 'TOTP step already consumed')) {
                throw ValidationException::withMessages([
                    'totp_code' => 'This authentication code has already been used.',
                ]);
            }

            if (str_contains($message, 'Maker-checker')) {
                throw ValidationException::withMessages([
                    'action' => 'Maker-checker violation: you cannot decide an exemption for your own section.',
                ]);
            }

            throw ValidationException::withMessages([
                'action' => 'The exemption decision could not be recorded; it may no longer be pending.',
            ]);
        }

        return redirect()->route('changes.queues.attendance-exemptions')
            ->with('status', 'Attendance exemption decision recorded (grades unchanged, §7.3).');
    }
}
