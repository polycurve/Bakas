<?php

namespace App\Http\Controllers;

use App\Support\Grades\AttendanceEvaluator;
use App\Support\Grades\GradeDiff;
use App\Support\Slips\SlipService;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class StudentPortalController extends Controller
{
    public function grades(Request $request): View
    {
        $entries = DB::table('grade_entries as ge')
            ->join('enrollments as e', 'e.enrollment_id', '=', 'ge.enrollment_id')
            ->join('class_sections as s', 's.section_id', '=', 'e.section_id')
            ->join('subjects as sub', 'sub.subject_id', '=', 's.subject_id')
            ->join('academic_terms as t', 't.term_id', '=', 's.term_id')
            ->where('e.student_user_id', $request->user()->user_id)
            ->whereIn('ge.entry_state', ['SUBMITTED', 'FINAL'])
            ->orderByDesc('t.starts_on')
            ->orderBy('sub.subject_code')
            ->get([
                'ge.grade_entry_id',
                'sub.subject_code',
                'sub.subject_title',
                't.term_code',
                's.section_code',
                's.total_class_hours',
                'e.absent_hours',
                'e.tardy_absent_hours',
                'e.attendance_exemption_status',
                'ge.mark_type',
                'ge.entry_state',
                'ge.percentage_normalized',
                'ge.seait_grade',
            ]);

        $showAttendance = (bool) config('bakas.gradebook.student_attendance_visible', false);
        $evaluator = $showAttendance ? app(AttendanceEvaluator::class) : null;

        if ($evaluator !== null) {
            foreach ($entries as $entry) {
                $entry->attendance = $evaluator->evaluate(
                    $entry->absent_hours,
                    $entry->tardy_absent_hours,
                    $entry->total_class_hours,
                    $entry->attendance_exemption_status,
                );
            }
        }

        return view('student.grades.index', [
            'entries' => $entries,
            'showAttendance' => $showAttendance,
        ]);
    }

    public function history(Request $request, int $entry): View
    {
        $row = DB::table('grade_entries as ge')
            ->join('enrollments as e', 'e.enrollment_id', '=', 'ge.enrollment_id')
            ->join('class_sections as s', 's.section_id', '=', 'e.section_id')
            ->join('subjects as sub', 'sub.subject_id', '=', 's.subject_id')
            ->where('ge.grade_entry_id', $entry)
            ->whereIn('ge.entry_state', ['SUBMITTED', 'FINAL'])
            ->first([
                'e.student_user_id',
                'sub.subject_code',
                'ge.formula_version_id',
                'ge.component_scores_json',
                'ge.mark_type',
            ]);

        abort_if($row === null, 404);
        abort_unless((int) $row->student_user_id === (int) $request->user()->user_id, 403);

        $events = DB::table('grade_ledger')
            ->where('aggregate_type', 'grade_entry')
            ->where('aggregate_id', $entry)
            ->orderBy('sequence_no')
            ->get(['sequence_no', 'event_type', 'recorded_at_utc']);

        $itemBreakdown = null;
        if ((bool) config('bakas.gradebook.student_item_breakdown_visible', false)
            && (string) $row->mark_type === 'NUMERIC'
            && $row->formula_version_id !== null
        ) {
            $formulaJson = DB::table('grade_formula_versions')
                ->where('formula_version_id', $row->formula_version_id)
                ->value('definition_json');

            if (is_string($formulaJson) && $formulaJson !== '') {
                $definition = json_decode($formulaJson, true);
                if (is_array($definition)) {
                    $itemBreakdown = app(GradeDiff::class)->studentBreakdown(
                        $definition,
                        is_string($row->component_scores_json) ? $row->component_scores_json : null,
                    );
                }
            }
        }

        return view('student.grades.history', [
            'events' => $events,
            'subjectCode' => $row->subject_code,
            'itemBreakdown' => $itemBreakdown,
        ]);
    }

    public function concerns(Request $request): View
    {
        $userId = $request->user()->user_id;

        $enrollments = DB::table('enrollments as e')
            ->join('class_sections as s', 's.section_id', '=', 'e.section_id')
            ->join('subjects as sub', 'sub.subject_id', '=', 's.subject_id')
            ->join('academic_terms as t', 't.term_id', '=', 's.term_id')
            ->where('e.student_user_id', $userId)
            ->orderByDesc('t.starts_on')
            ->get(['e.enrollment_id', 'sub.subject_code', 's.section_code', 't.term_code']);

        $tickets = DB::table('grade_concern_tickets as g')
            ->join('enrollments as e', 'e.enrollment_id', '=', 'g.enrollment_id')
            ->join('class_sections as s', 's.section_id', '=', 'e.section_id')
            ->join('subjects as sub', 'sub.subject_id', '=', 's.subject_id')
            ->where('g.student_user_id', $userId)
            ->orderByDesc('g.opened_at_utc')
            ->get([
                'g.ticket_id',
                'sub.subject_code',
                's.section_code',
                'g.category',
                'g.ticket_status',
                'g.opened_at_utc',
                'g.staff_response',
            ]);

        return view('student.concerns.index', [
            'enrollments' => $enrollments,
            'tickets' => $tickets,
        ]);
    }

    public function storeConcern(Request $request, int $enrollment): RedirectResponse
    {
        $owner = DB::table('enrollments')->where('enrollment_id', $enrollment)->value('student_user_id');

        abort_if($owner === null, 404);
        abort_unless((int) $owner === (int) $request->user()->user_id, 403);

        $validated = $request->validate([
            'category' => ['required', 'string', 'max:30'],
            'message' => ['required', 'string', 'max:3000'],
        ]);

        try {
            DB::transaction(function () use ($request, $enrollment, $validated): void {
                DB::select(
                    'DECLARE @id BIGINT;
                     EXEC dbo.usp_CreateGradeConcernTicket
                        @actor_user_id = ?, @enrollment_id = ?, @category = ?, @message = ?, @ticket_id = @id OUTPUT;
                     SELECT @id AS ticket_id;',
                    [$request->user()->user_id, $enrollment, $validated['category'], $validated['message']]
                );
            });
        } catch (QueryException) {
            throw ValidationException::withMessages(['message' => 'The concern could not be created.']);
        }

        return redirect()->route('student.concerns.index')->with('status', 'Concern opened.');
    }

    public function slips(Request $request): View
    {
        $slips = DB::table('grade_slips as gs')
            ->join('academic_terms as t', 't.term_id', '=', 'gs.term_id')
            ->where('gs.student_user_id', $request->user()->user_id)
            ->orderByDesc('gs.issued_at_utc')
            ->get(['gs.grade_slip_id', 't.term_code', 'gs.version_no', 'gs.slip_status', 'gs.issued_at_utc']);

        return view('student.slips.index', ['slips' => $slips]);
    }

    public function slipPdf(Request $request, int $slip, SlipService $slips): Response
    {
        $row = DB::table('grade_slips')->where('grade_slip_id', $slip)->first();

        abort_if($row === null, 404);
        abort_unless((int) $row->student_user_id === (int) $request->user()->user_id, 403);

        // Verify snapshot hash/signature (and ledger status) before rendering;
        // a tampered snapshot is never rendered as a PDF. Re-downloads include
        // the verify URL + QR recovered from the encrypted token (E-2.2).
        $snapshot = $slips->verifiedSnapshot($row);

        abort_if($snapshot === null, 403);

        $pdf = $slips->renderDownloadPdf($row, $snapshot);

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="bakas-slip-'.$slip.'.pdf"',
        ]);
    }
}
