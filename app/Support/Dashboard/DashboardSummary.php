<?php

namespace App\Support\Dashboard;

use App\Models\User;
use App\Support\Ui\StudentReference;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Builds the per-role dashboard summary.
 *
 * Every query is strictly limited to the records the signed-in role may
 * already act on in its own queue or page: instructors see only sections
 * assigned to them, Program Heads and College Deans mirror their queue scope
 * (including the department fallback when no approver is assigned), VPAA sees
 * the post-deadline queue, and students only ever see their own SUBMITTED or
 * FINAL entries (never DRAFT/VOIDED rows, not even as counts).
 */
class DashboardSummary
{
    /**
     * @var array<string, string>
     */
    private const ROLE_WIDGETS = [
        'INSTRUCTOR' => 'instructor',
        'PROGRAM_HEAD' => 'program_head',
        'COLLEGE_DEAN' => 'college_dean',
        'VPAA' => 'vpaa',
        'REGISTRAR' => 'registrar',
        'ADMINISTRATOR' => 'administrator',
        'AUDITOR' => 'auditor',
        'STUDENT' => 'student',
    ];

    /**
     * @var array<string, string>
     */
    private const ROLE_LABELS = [
        'INSTRUCTOR' => 'Instructor',
        'PROGRAM_HEAD' => 'Program Head',
        'COLLEGE_DEAN' => 'College Dean',
        'VPAA' => 'Vice President for Academic Affairs',
        'REGISTRAR' => 'Registrar',
        'ADMINISTRATOR' => 'Administrator',
        'AUDITOR' => 'Auditor',
        'STUDENT' => 'Student',
    ];

    private const APPROVAL_QUEUE_LIMIT = 5;

    /**
     * @return array{role: string, role_label: string, display_name: string, widget: string|null, data: array<string, mixed>}
     */
    public function forUser(User $user): array
    {
        $role = (string) $user->role_code;

        $data = match ($role) {
            'INSTRUCTOR' => $this->instructorData($user),
            'PROGRAM_HEAD' => $this->programHeadData($user),
            'COLLEGE_DEAN' => $this->collegeDeanData($user),
            'VPAA' => $this->vpaaData(),
            'REGISTRAR' => $this->registrarData(),
            'ADMINISTRATOR' => $this->administratorData(),
            'AUDITOR' => $this->auditorData(),
            'STUDENT' => $this->studentData($user),
            default => [],
        };

        return [
            'role' => $role,
            'role_label' => self::ROLE_LABELS[$role] ?? $role,
            'display_name' => (string) $user->display_name,
            'widget' => self::ROLE_WIDGETS[$role] ?? null,
            'data' => $data,
        ];
    }

    /**
     * @return array{sections: mixed, section_count: int, draft_count: int, submitted_count: int}
     */
    private function instructorData(User $user): array
    {
        $sections = DB::table('class_sections as s')
            ->join('academic_terms as t', 't.term_id', '=', 's.term_id')
            ->join('subjects as sub', 'sub.subject_id', '=', 's.subject_id')
            ->where('s.instructor_user_id', $user->user_id)
            ->orderByDesc('t.starts_on')
            ->orderBy('s.section_code')
            ->get([
                's.section_id',
                's.section_code',
                's.section_status',
                's.grade_submission_deadline_utc',
                't.term_code',
                'sub.subject_code',
                'sub.subject_title',
            ]);

        $counts = $sections->isEmpty()
            ? collect()
            : DB::table('enrollments as e')
                ->leftJoin('grade_entries as ge', 'ge.enrollment_id', '=', 'e.enrollment_id')
                ->whereIn('e.section_id', $sections->pluck('section_id')->all())
                ->selectRaw(
                    'e.section_id AS section_id,'
                    ." SUM(CASE WHEN e.enrollment_status = 'ENROLLED' THEN 1 ELSE 0 END) AS enrolled_count,"
                    ." SUM(CASE WHEN ge.entry_state = 'DRAFT' THEN 1 ELSE 0 END) AS draft_count,"
                    ." SUM(CASE WHEN ge.entry_state IN ('SUBMITTED', 'FINAL') THEN 1 ELSE 0 END) AS submitted_count"
                )
                ->groupBy('e.section_id')
                ->get()
                ->keyBy('section_id');

        $draftCount = 0;
        $submittedCount = 0;

        foreach ($sections as $section) {
            $row = $counts->get($section->section_id);
            $section->enrolled_count = (int) ($row->enrolled_count ?? 0);
            $section->draft_count = (int) ($row->draft_count ?? 0);
            $section->submitted_count = (int) ($row->submitted_count ?? 0);
            $draftCount += $section->draft_count;
            $submittedCount += $section->submitted_count;
        }

        return [
            'sections' => $sections,
            'section_count' => $sections->count(),
            'draft_count' => $draftCount,
            'submitted_count' => $submittedCount,
        ];
    }

    /**
     * @return array{pending_count: int, requests: mixed}
     */
    private function programHeadData(User $user): array
    {
        $query = $this->changeRequestBaseQuery()
            ->where('r.route_type', 'PRE_DEADLINE')
            ->where('r.request_status', 'PENDING')
            ->where(function ($scope) use ($user): void {
                $scope->where('s.program_head_user_id', $user->user_id);

                if ($user->department_id !== null) {
                    $scope->orWhere(function ($fallback) use ($user): void {
                        $fallback->whereNull('s.program_head_user_id')
                            ->where('s.department_id', $user->department_id);
                    });
                }
            });

        $summary = $this->pendingChangeRequests($query);

        // Program Head views use a masked student reference (blueprint Screen 17).
        foreach ($summary['requests'] as $changeRequest) {
            $changeRequest->student_name = StudentReference::maskName($changeRequest->student_name);
            $changeRequest->student_number = StudentReference::maskNumber($changeRequest->student_number);
            $changeRequest->unassigned_approver = $changeRequest->program_head_user_id === null;
            $changeRequest->approver_role_label = 'Program Head';
        }

        return $summary;
    }

    /**
     * @return array{pending_count: int, requests: mixed}
     */
    private function collegeDeanData(User $user): array
    {
        $query = $this->changeRequestBaseQuery()
            ->where('r.route_type', 'PRE_DEADLINE')
            ->where('r.request_status', 'RECOMMENDED')
            ->where(function ($scope) use ($user): void {
                $scope->where('s.college_dean_user_id', $user->user_id);

                if ($user->department_id !== null) {
                    $scope->orWhere(function ($fallback) use ($user): void {
                        $fallback->whereNull('s.college_dean_user_id')
                            ->where('s.department_id', $user->department_id);
                    });
                }
            });

        $summary = $this->pendingChangeRequests($query);

        foreach ($summary['requests'] as $changeRequest) {
            $changeRequest->unassigned_approver = $changeRequest->college_dean_user_id === null;
            $changeRequest->approver_role_label = 'College Dean';
        }

        return $summary;
    }

    /**
     * @return array{pending_count: int, requests: mixed}
     */
    private function vpaaData(): array
    {
        $query = $this->changeRequestBaseQuery()
            ->where('r.route_type', 'POST_DEADLINE')
            ->where('r.request_status', 'PENDING');

        return $this->pendingChangeRequests($query);
    }

    /**
     * @return array{pending_count: int, requests: mixed}
     */
    private function pendingChangeRequests(Builder $query): array
    {
        $count = (int) (clone $query)->count();

        $requests = (clone $query)
            ->orderBy('r.requested_at_utc')
            ->orderBy('r.change_request_id')
            ->limit(self::APPROVAL_QUEUE_LIMIT)
            ->get([
                'r.change_request_id',
                'r.requested_at_utc',
                'st.display_name as student_name',
                'st.student_number',
                'sub.subject_code',
                's.section_code',
                's.program_head_user_id',
                's.college_dean_user_id',
                't.term_code',
            ]);

        return [
            'pending_count' => $count,
            'requests' => $requests,
        ];
    }

    private function changeRequestBaseQuery(): Builder
    {
        return DB::table('grade_change_requests as r')
            ->join('grade_entries as ge', 'ge.grade_entry_id', '=', 'r.grade_entry_id')
            ->join('enrollments as e', 'e.enrollment_id', '=', 'ge.enrollment_id')
            ->join('users as st', 'st.user_id', '=', 'e.student_user_id')
            ->join('class_sections as s', 's.section_id', '=', 'e.section_id')
            ->join('subjects as sub', 'sub.subject_id', '=', 's.subject_id')
            ->join('academic_terms as t', 't.term_id', '=', 's.term_id');
    }

    /**
     * @return array{approved_count: int, valid_slip_count: int, superseded_slip_count: int, revoked_slip_count: int, ledger_sequence: int, recent_slips: mixed}
     */
    private function registrarData(): array
    {
        $approvedCount = (int) DB::table('grade_change_requests')
            ->where('request_status', 'APPROVED')
            ->count();

        $slipCounts = DB::table('grade_slips')
            ->selectRaw('slip_status, COUNT(*) AS aggregate')
            ->groupBy('slip_status')
            ->pluck('aggregate', 'slip_status');

        $recentSlips = DB::table('grade_slips as gs')
            ->join('users as u', 'u.user_id', '=', 'gs.student_user_id')
            ->join('academic_terms as t', 't.term_id', '=', 'gs.term_id')
            ->orderByDesc('gs.issued_at_utc')
            ->orderByDesc('gs.grade_slip_id')
            ->limit(5)
            ->get([
                'gs.grade_slip_id',
                'u.display_name as student_name',
                't.term_code',
                'gs.version_no',
                'gs.slip_status',
                'gs.issued_at_utc',
            ]);

        return [
            'approved_count' => $approvedCount,
            'valid_slip_count' => (int) ($slipCounts['VALID'] ?? 0),
            'superseded_slip_count' => (int) ($slipCounts['SUPERSEDED'] ?? 0),
            'revoked_slip_count' => (int) ($slipCounts['REVOKED'] ?? 0),
            'ledger_sequence' => (int) (DB::table('ledger_head')->where('head_id', 1)->value('last_sequence') ?? 0),
            'recent_slips' => $recentSlips,
        ];
    }

    /**
     * @return array{active_account_count: int, inactive_account_count: int, pending_first_login_count: int, staff_without_totp_count: int, attention_accounts: mixed}
     */
    private function administratorData(): array
    {
        $attentionAccounts = DB::table('users')
            ->where('is_active', 1)
            ->where(function ($query): void {
                $query->where('must_change_password', 1)
                    ->orWhere(function ($staff): void {
                        $staff->where('role_code', '<>', 'STUDENT')
                            ->whereNull('two_factor_confirmed_at');
                    });
            })
            ->orderBy('display_name')
            ->limit(5)
            ->get([
                'user_id',
                'display_name',
                'email',
                'role_code',
                'must_change_password',
                'two_factor_confirmed_at',
            ]);

        return [
            'active_account_count' => (int) DB::table('users')->where('is_active', 1)->count(),
            'inactive_account_count' => (int) DB::table('users')->where('is_active', 0)->count(),
            'pending_first_login_count' => (int) DB::table('users')
                ->where('is_active', 1)
                ->where('must_change_password', 1)
                ->count(),
            'staff_without_totp_count' => (int) DB::table('users')
                ->where('is_active', 1)
                ->where('role_code', '<>', 'STUDENT')
                ->whereNull('two_factor_confirmed_at')
                ->count(),
            'attention_accounts' => $attentionAccounts,
        ];
    }

    /**
     * @return array{audit_event_count: int, ledger_event_count: int, ledger_sequence: int, recent_events: mixed}
     */
    private function auditorData(): array
    {
        $recentEvents = DB::table('audit_logs')
            ->orderByDesc('occurred_at_utc')
            ->orderByDesc('audit_log_id')
            ->limit(5)
            ->get([
                'event_category',
                'event_name',
                'result',
                'occurred_at_utc',
            ]);

        return [
            'audit_event_count' => (int) DB::table('audit_logs')->count(),
            'ledger_event_count' => (int) DB::table('grade_ledger')->count(),
            'ledger_sequence' => (int) (DB::table('ledger_head')->where('head_id', 1)->value('last_sequence') ?? 0),
            'recent_events' => $recentEvents,
        ];
    }

    /**
     * @return array{grades: mixed, grade_count: int, slips: mixed, slip_count: int}
     */
    private function studentData(User $user): array
    {
        $grades = DB::table('grade_entries as ge')
            ->join('enrollments as e', 'e.enrollment_id', '=', 'ge.enrollment_id')
            ->join('class_sections as s', 's.section_id', '=', 'e.section_id')
            ->join('subjects as sub', 'sub.subject_id', '=', 's.subject_id')
            ->join('academic_terms as t', 't.term_id', '=', 's.term_id')
            ->where('e.student_user_id', $user->user_id)
            ->whereIn('ge.entry_state', ['SUBMITTED', 'FINAL'])
            ->orderByDesc('t.starts_on')
            ->orderBy('sub.subject_code')
            ->get([
                'ge.grade_entry_id',
                'sub.subject_code',
                'sub.subject_title',
                't.term_code',
                's.section_code',
                'ge.mark_type',
                'ge.entry_state',
                'ge.percentage_normalized',
                'ge.seait_grade',
            ]);

        $slips = DB::table('grade_slips as gs')
            ->join('academic_terms as t', 't.term_id', '=', 'gs.term_id')
            ->where('gs.student_user_id', $user->user_id)
            ->orderByDesc('gs.issued_at_utc')
            ->orderByDesc('gs.grade_slip_id')
            ->get([
                'gs.grade_slip_id',
                't.term_code',
                'gs.version_no',
                'gs.slip_status',
                'gs.issued_at_utc',
            ]);

        return [
            'grades' => $grades,
            'grade_count' => $grades->count(),
            'slips' => $slips,
            'slip_count' => $slips->count(),
        ];
    }
}
