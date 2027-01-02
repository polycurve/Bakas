<?php

namespace App\Http\Controllers\Instructor;

use App\Http\Controllers\Controller;
use App\Support\Grades\AttendanceEvaluator;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Non-graded attendance summary recording (Excel Gradebook Batch C-3, D5/D6).
 *
 * Updates class_sections.total_class_hours and enrollments.absent_hours /
 * tardy_absent_hours strictly through dbo.usp_SaveAttendanceSummary, and
 * submits Dean exemption requests via dbo.usp_DecideAttendanceExemption.
 * Never touches grade_entries, FormulaEngine, or grade_content_hash
 * (SEAIT Student Handbook 2026 §7.1.3 & §7.3).
 */
class AttendanceController extends Controller
{
    public function __construct(
        private readonly AttendanceEvaluator $evaluator,
    ) {}

    public function index(Request $request, int $section): View
    {
        $sectionRow = $this->instructorSection($request, $section);

        $enrollments = DB::table('enrollments as e')
            ->join('users as u', 'u.user_id', '=', 'e.student_user_id')
            ->leftJoin('users as decider', 'decider.user_id', '=', 'e.attendance_exemption_decided_by')
            ->where('e.section_id', $section)
            ->orderBy('u.display_name')
            ->get([
                'e.enrollment_id',
                'e.enrollment_status',
                'e.absent_hours',
                'e.tardy_absent_hours',
                'e.attendance_exemption_status',
                'e.attendance_exemption_reason',
                'e.attendance_exemption_decided_at_utc',
                'decider.display_name as decided_by_name',
                'u.display_name',
                'u.student_number',
            ]);

        $flaggedCount = 0;
        $exemptedCount = 0;
        $requestedCount = 0;

        foreach ($enrollments as $row) {
            $eval = $this->evaluator->evaluate(
                $row->absent_hours,
                $row->tardy_absent_hours,
                $sectionRow->total_class_hours,
                $row->attendance_exemption_status,
            );
            $row->attendance = $eval;

            if ($eval['is_flagged']) {
                $flaggedCount++;
            }
            if ($eval['is_exempted']) {
                $exemptedCount++;
            }
            if ($row->attendance_exemption_status === 'REQUESTED') {
                $requestedCount++;
            }
        }

        return view('instructor.sections.attendance', [
            'section' => $sectionRow,
            'enrollments' => $enrollments,
            'flaggedCount' => $flaggedCount,
            'exemptedCount' => $exemptedCount,
            'requestedCount' => $requestedCount,
        ]);
    }

    public function updateTotalHours(Request $request, int $section): RedirectResponse
    {
        $user = $request->user();
        $sectionRow = DB::table('class_sections')->where('section_id', $section)->first([
            'section_id',
            'instructor_user_id',
        ]);

        abort_if($sectionRow === null, 404);

        if ($user->role_code === 'INSTRUCTOR') {
            abort_unless((int) $sectionRow->instructor_user_id === (int) $user->user_id, 403);
        } else {
            abort_unless($user->role_code === 'REGISTRAR', 403);
        }

        $validated = $request->validate([
            'total_class_hours' => ['nullable', 'numeric', 'gt:0', 'max:9999.99', 'regex:/^\d{1,4}(?:\.\d{1,2})?$/'],
        ], [
            'total_class_hours.gt' => 'Total class hours must be greater than 0.',
            'total_class_hours.regex' => 'Total class hours may have at most 2 decimal places.',
        ]);

        $totalHours = isset($validated['total_class_hours']) && $validated['total_class_hours'] !== ''
            ? $this->evaluator->normalizeDecimal((string) $validated['total_class_hours'])
            : null;

        try {
            DB::transaction(function () use ($user, $section, $totalHours): void {
                DB::statement(
                    'EXEC dbo.usp_SaveAttendanceSummary
                        @actor_user_id = ?,
                        @section_id = ?,
                        @update_total_hours = 1,
                        @total_class_hours = ?,
                        @enrollment_id = NULL,
                        @absent_hours = NULL,
                        @tardy_absent_hours = NULL',
                    [$user->user_id, $section, $totalHours]
                );
            });
        } catch (QueryException) {
            throw ValidationException::withMessages([
                'total_class_hours' => 'Total class hours could not be saved.',
            ]);
        }

        if ($user->role_code === 'REGISTRAR') {
            return back()->with('status', 'Section total class hours updated.');
        }

        return redirect()->route('instructor.sections.attendance.index', $section)
            ->with('status', 'Section total class hours updated.');
    }

    public function updateSummary(Request $request, int $section, int $enrollment): RedirectResponse
    {
        $this->instructorSection($request, $section);

        abort_if(
            DB::table('enrollments')
                ->where('enrollment_id', $enrollment)
                ->where('section_id', $section)
                ->doesntExist(),
            404
        );

        $validated = $request->validate([
            'absent_hours' => ['required', 'numeric', 'min:0', 'max:9999.99', 'regex:/^\d{1,4}(?:\.\d{1,2})?$/'],
            'tardy_absent_hours' => ['required', 'numeric', 'min:0', 'max:9999.99', 'regex:/^\d{1,4}(?:\.\d{1,2})?$/'],
        ], [
            'absent_hours.regex' => 'Absent hours may have at most 2 decimal places.',
            'tardy_absent_hours.regex' => 'Tardy-equivalent absent hours may have at most 2 decimal places.',
        ]);

        $absent = $this->evaluator->normalizeDecimal((string) $validated['absent_hours']) ?? '0.00';
        $tardy = $this->evaluator->normalizeDecimal((string) $validated['tardy_absent_hours']) ?? '0.00';

        try {
            DB::transaction(function () use ($request, $section, $enrollment, $absent, $tardy): void {
                DB::statement(
                    'EXEC dbo.usp_SaveAttendanceSummary
                        @actor_user_id = ?,
                        @section_id = ?,
                        @update_total_hours = 0,
                        @total_class_hours = NULL,
                        @enrollment_id = ?,
                        @absent_hours = ?,
                        @tardy_absent_hours = ?',
                    [$request->user()->user_id, $section, $enrollment, $absent, $tardy]
                );
            });
        } catch (QueryException) {
            throw ValidationException::withMessages([
                'absent_hours' => 'Attendance hours could not be saved.',
            ]);
        }

        return redirect()->route('instructor.sections.attendance.index', $section)
            ->with('status', 'Attendance summary saved (non-graded, §7.3).');
    }

    public function requestExemption(Request $request, int $section, int $enrollment): RedirectResponse
    {
        $this->instructorSection($request, $section);

        abort_if(
            DB::table('enrollments')
                ->where('enrollment_id', $enrollment)
                ->where('section_id', $section)
                ->doesntExist(),
            404
        );

        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
        ]);

        try {
            DB::transaction(function () use ($request, $enrollment, $validated): void {
                DB::statement(
                    'EXEC dbo.usp_DecideAttendanceExemption
                        @actor_user_id = ?,
                        @enrollment_id = ?,
                        @action = ?,
                        @reason = ?,
                        @totp_verified_at_utc = NULL',
                    [$request->user()->user_id, $enrollment, 'REQUEST', trim($validated['reason'])]
                );
            });
        } catch (QueryException $e) {
            if (str_contains($e->getMessage(), 'already been approved')) {
                throw ValidationException::withMessages([
                    'reason' => 'This attendance exemption has already been approved by the College Dean.',
                ]);
            }

            throw ValidationException::withMessages([
                'reason' => 'The exemption request could not be submitted.',
            ]);
        }

        return redirect()->route('instructor.sections.attendance.index', $section)
            ->with('status', 'Attendance exemption request sent to the College Dean.');
    }

    private function instructorSection(Request $request, int $sectionId): object
    {
        $section = DB::table('class_sections as s')
            ->join('academic_terms as t', 't.term_id', '=', 's.term_id')
            ->join('subjects as sub', 'sub.subject_id', '=', 's.subject_id')
            ->where('s.section_id', $sectionId)
            ->first([
                's.section_id',
                's.section_code',
                's.section_status',
                's.instructor_user_id',
                's.college_dean_user_id',
                's.total_class_hours',
                't.term_code',
                'sub.subject_code',
                'sub.subject_title',
            ]);

        abort_if($section === null, 404);
        abort_unless((int) $section->instructor_user_id === (int) $request->user()->user_id, 403);

        return $section;
    }
}
