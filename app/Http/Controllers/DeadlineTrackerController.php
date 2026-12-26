<?php

namespace App\Http\Controllers;

use Illuminate\Database\Query\JoinClause;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * FR-18 deadline and incomplete-mark tracker (alert-only).
 *
 * Shows official section deadlines, late/at-risk submission flags derived
 * from recorded timestamps, and the INC register. It never converts marks,
 * never invents an INC completion deadline (no approved institutional rule
 * has been supplied — see blueprint s10.5), and never mutates grades.
 */
class DeadlineTrackerController extends Controller
{
    public function registrar(): View
    {
        return view('tracker.index', [
            'title' => 'Deadlines and INC register (all sections)',
            'scopeNote' => 'Registrar view: every section in scope.',
            'sections' => $this->sections(null),
            'incEntries' => $this->incRegister(null),
        ]);
    }

    public function instructor(Request $request): View
    {
        $instructorId = (int) $request->user()->user_id;

        return view('tracker.index', [
            'title' => 'Deadlines and INC register (my sections)',
            'scopeNote' => 'Instructor view: only sections assigned to you.',
            'sections' => $this->sections($instructorId),
            'incEntries' => $this->incRegister($instructorId),
        ]);
    }

    public function student(Request $request): View
    {
        $userId = (int) $request->user()->user_id;

        $ownSections = DB::table('enrollments as e')
            ->join('class_sections as s', 's.section_id', '=', 'e.section_id')
            ->join('subjects as sub', 'sub.subject_id', '=', 's.subject_id')
            ->join('academic_terms as t', 't.term_id', '=', 's.term_id')
            ->leftJoin('grade_entries as ge', function (JoinClause $join): void {
                // Students never see draft/voided marks; only submitted/final
                // entries join, sections without one still list their deadline.
                $join->on('ge.enrollment_id', '=', 'e.enrollment_id')
                    ->whereIn('ge.entry_state', ['SUBMITTED', 'FINAL']);
            })
            ->where('e.student_user_id', $userId)
            ->orderBy('s.grade_submission_deadline_utc')
            ->get([
                's.section_code',
                's.grade_submission_deadline_utc',
                's.late_change_cutoff_utc',
                's.section_status',
                'sub.subject_code',
                't.term_code',
                'ge.entry_state',
                'ge.mark_type',
                'ge.seait_grade',
            ]);

        $now = Carbon::now('UTC');

        foreach ($ownSections as $row) {
            $row->deadline_status = $this->deadlineStatus((string) $row->grade_submission_deadline_utc, $now);
        }

        $ownIncomplete = DB::table('grade_entries as ge')
            ->join('enrollments as e', 'e.enrollment_id', '=', 'ge.enrollment_id')
            ->join('class_sections as s', 's.section_id', '=', 'e.section_id')
            ->join('subjects as sub', 'sub.subject_id', '=', 's.subject_id')
            ->where('e.student_user_id', $userId)
            ->whereIn('ge.entry_state', ['SUBMITTED', 'FINAL'])
            ->whereIn('ge.mark_type', ['INC', 'DR'])
            ->orderBy('s.grade_submission_deadline_utc')
            ->get([
                'ge.mark_type',
                'ge.entry_state',
                'ge.submitted_at_utc',
                's.section_code',
                's.grade_submission_deadline_utc',
                'sub.subject_code',
            ]);

        return view('tracker.student', [
            'ownSections' => $ownSections,
            'ownIncomplete' => $ownIncomplete,
        ]);
    }

    /**
     * @return mixed Sections with per-section entry counts and computed deadline status.
     */
    private function sections(?int $instructorId): mixed
    {
        $query = DB::table('class_sections as s')
            ->join('academic_terms as t', 't.term_id', '=', 's.term_id')
            ->join('subjects as sub', 'sub.subject_id', '=', 's.subject_id')
            ->join('users as u', 'u.user_id', '=', 's.instructor_user_id')
            ->orderBy('s.grade_submission_deadline_utc')
            ->orderBy('s.section_code');

        if ($instructorId !== null) {
            $query->where('s.instructor_user_id', $instructorId);
        }

        $sections = $query->get([
            's.section_id',
            's.section_code',
            's.section_status',
            's.grade_submission_deadline_utc',
            's.late_change_cutoff_utc',
            't.term_code',
            'sub.subject_code',
            'u.display_name as instructor_name',
        ]);

        $counts = DB::table('enrollments as e')
            ->join('class_sections as s', 's.section_id', '=', 'e.section_id')
            ->leftJoin('grade_entries as ge', 'ge.enrollment_id', '=', 'e.enrollment_id')
            ->selectRaw(
                'e.section_id AS section_id,'
                .' COUNT(DISTINCT e.enrollment_id) AS enrolled_count,'
                ." SUM(CASE WHEN ge.entry_state = 'DRAFT' THEN 1 ELSE 0 END) AS draft_count,"
                ." SUM(CASE WHEN ge.entry_state IN ('SUBMITTED', 'FINAL') THEN 1 ELSE 0 END) AS submitted_count,"
                ." SUM(CASE WHEN ge.mark_type = 'INC' THEN 1 ELSE 0 END) AS inc_count,"
                ." SUM(CASE WHEN ge.mark_type = 'DR' THEN 1 ELSE 0 END) AS dr_count,"
                ." SUM(CASE WHEN ge.entry_state IN ('SUBMITTED', 'FINAL') AND ge.submitted_at_utc > s.grade_submission_deadline_utc THEN 1 ELSE 0 END) AS late_submitted_count"
            )
            ->groupBy('e.section_id')
            ->get()
            ->keyBy('section_id');

        $now = Carbon::now('UTC');

        foreach ($sections as $section) {
            $row = $counts->get($section->section_id);

            $section->enrolled_count = $row ? (int) $row->enrolled_count : 0;
            $section->draft_count = $row ? (int) $row->draft_count : 0;
            $section->submitted_count = $row ? (int) $row->submitted_count : 0;
            $section->inc_count = $row ? (int) $row->inc_count : 0;
            $section->dr_count = $row ? (int) $row->dr_count : 0;
            $section->late_submitted_count = $row ? (int) $row->late_submitted_count : 0;

            $section->deadline_status = $this->deadlineStatus((string) $section->grade_submission_deadline_utc, $now);
            $section->at_risk = $section->late_submitted_count > 0
                || ($section->draft_count > 0 && $section->deadline_status === 'Past deadline');
        }

        return $sections;
    }

    private function incRegister(mixed $instructorId): mixed
    {
        $query = DB::table('grade_entries as ge')
            ->join('enrollments as e', 'e.enrollment_id', '=', 'ge.enrollment_id')
            ->join('users as st', 'st.user_id', '=', 'e.student_user_id')
            ->join('class_sections as s', 's.section_id', '=', 'e.section_id')
            ->join('subjects as sub', 'sub.subject_id', '=', 's.subject_id')
            ->join('academic_terms as t', 't.term_id', '=', 's.term_id')
            ->where('ge.mark_type', 'INC')
            ->orderBy('s.grade_submission_deadline_utc')
            ->orderBy('st.display_name');

        if ($instructorId !== null) {
            $query->where('s.instructor_user_id', $instructorId);
        }

        return $query->paginate(50, [
            'ge.grade_entry_id',
            'ge.entry_state',
            'ge.submitted_at_utc',
            'st.display_name as student_name',
            'st.student_number',
            's.section_code',
            's.grade_submission_deadline_utc',
            'sub.subject_code',
            't.term_code',
        ]);
    }

    private function deadlineStatus(string $deadlineUtc, Carbon $now): string
    {
        $deadline = Carbon::parse($deadlineUtc, 'UTC');

        if ($deadline->lt($now)) {
            return 'Past deadline';
        }

        return $deadline->diffInDays($now) <= 7 ? 'Due within 7 days' : 'Open';
    }
}
