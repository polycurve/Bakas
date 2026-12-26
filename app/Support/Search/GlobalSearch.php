<?php

namespace App\Support\Search;

use App\Models\User;
use App\Support\Ui\StudentReference;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Read-only global search for the shell topbar (Batch U-2).
 *
 * Never introduces a new route: DashboardController feeds it from
 * GET /dashboard?q=... and the layout renders the results panel.
 *
 * Scope rules mirror existing role views:
 * - REGISTRAR: all sections/subjects and student account records by number.
 * - INSTRUCTOR: assigned sections, their subjects, students enrolled in them.
 * - PROGRAM_HEAD: assigned sections or department fallback (same as queue);
 *   student names/numbers are masked with StudentReference exactly like queues.
 * - COLLEGE_DEAN: assigned sections or department fallback; full references.
 * - VPAA: only sections/subjects/students tied to post-deadline requests.
 * - STUDENT: only own submitted/final subjects and sections (never drafts/others).
 * - ADMINISTRATOR: student account metadata only (no sections/subjects/grades).
 * - AUDITOR: no section/subject/student directory scope.
 * Results never include grade values and never write audit rows.
 */
class GlobalSearch
{
    private const LIMIT_PER_GROUP = 6;

    /**
     * @return array{active: bool, query: string, total: int, groups: array{sections: array<int, array{label: string, context: string, url: string}>, subjects: array<int, array{label: string, context: string, url: string}>, students: array<int, array{label: string, context: string, url: string}>}}
     */
    public function forUser(User $user, string $query): array
    {
        $term = trim($query);

        $groups = [
            'sections' => [],
            'subjects' => [],
            'students' => [],
        ];

        if ($term === '') {
            return [
                'active' => false,
                'query' => '',
                'total' => 0,
                'groups' => $groups,
            ];
        }

        if (mb_strlen($term) > 100) {
            $term = mb_substr($term, 0, 100);
        }

        $pattern = self::likePattern($term);

        $groups['sections'] = $this->sections($user, $pattern);
        $groups['subjects'] = $this->subjects($user, $pattern);
        $groups['students'] = $this->students($user, $pattern);

        return [
            'active' => true,
            'query' => $term,
            'total' => count($groups['sections']) + count($groups['subjects']) + count($groups['students']),
            'groups' => $groups,
        ];
    }

    /**
     * Escape SQL Server LIKE wildcards so %, _ and [ are treated literally.
     */
    private static function likePattern(string $term): string
    {
        $escaped = str_replace(['\\', '%', '_', '['], ['\\\\', '\\%', '\\_', '\\['], $term);

        return '%'.$escaped.'%';
    }

    /**
     * @return array<int, array{label: string, context: string, url: string}>
     */
    private function sections(User $user, string $pattern): array
    {
        $query = DB::table('class_sections as s')
            ->join('subjects as sub', 'sub.subject_id', '=', 's.subject_id')
            ->join('academic_terms as t', 't.term_id', '=', 's.term_id')
            ->select([
                's.section_id',
                's.section_code',
                'sub.subject_code',
                'sub.subject_title',
                't.term_code',
            ])
            ->where(function (Builder $where) use ($pattern): void {
                $where->whereRaw("s.section_code LIKE ? ESCAPE '\\'", [$pattern])
                    ->orWhereRaw("sub.subject_code LIKE ? ESCAPE '\\'", [$pattern])
                    ->orWhereRaw("sub.subject_title LIKE ? ESCAPE '\\'", [$pattern])
                    ->orWhereRaw("t.term_code LIKE ? ESCAPE '\\'", [$pattern]);
            })
            ->orderBy('s.section_code')
            ->limit(self::LIMIT_PER_GROUP);

        $this->applySectionScope($query, $user);

        return $query->get()->map(function (object $row) use ($user): array {
            return [
                'label' => (string) $row->section_code,
                'context' => trim($row->subject_code.' — '.$row->subject_title.' · '.$row->term_code),
                'url' => $this->sectionUrl($user, (int) $row->section_id),
            ];
        })->all();
    }

    /**
     * @return array<int, array{label: string, context: string, url: string}>
     */
    private function subjects(User $user, string $pattern): array
    {
        $query = DB::table('subjects as sub')
            ->select(['sub.subject_id', 'sub.subject_code', 'sub.subject_title'])
            ->where(function (Builder $where) use ($pattern): void {
                $where->whereRaw("sub.subject_code LIKE ? ESCAPE '\\'", [$pattern])
                    ->orWhereRaw("sub.subject_title LIKE ? ESCAPE '\\'", [$pattern]);
            })
            ->orderBy('sub.subject_code')
            ->limit(self::LIMIT_PER_GROUP);

        $this->applySubjectScope($query, $user);

        return $query->get()->map(function (object $row) use ($user): array {
            return [
                'label' => (string) $row->subject_code,
                'context' => (string) $row->subject_title,
                'url' => $this->subjectUrl($user),
            ];
        })->all();
    }

    /**
     * @return array<int, array{label: string, context: string, url: string}>
     */
    private function students(User $user, string $pattern): array
    {
        $query = DB::table('users as u')
            ->select(['u.user_id', 'u.display_name', 'u.student_number'])
            ->where('u.role_code', 'STUDENT')
            ->where(function (Builder $where) use ($pattern): void {
                $where->whereRaw("u.display_name LIKE ? ESCAPE '\\'", [$pattern])
                    ->orWhereRaw("u.student_number LIKE ? ESCAPE '\\'", [$pattern]);
            })
            ->orderBy('u.display_name')
            ->limit(self::LIMIT_PER_GROUP);

        $this->applyStudentScope($query, $user);

        $mask = $user->role_code === 'PROGRAM_HEAD';

        return $query->get()->map(function (object $row) use ($user, $mask): array {
            $number = (string) ($row->student_number ?? '');

            return [
                'label' => $mask
                    ? StudentReference::maskName((string) $row->display_name)
                    : (string) $row->display_name,
                'context' => $mask
                    ? StudentReference::maskNumber($number)
                    : ($number !== '' ? $number : 'No student number on file'),
                'url' => $this->studentUrl($user, (int) $row->user_id),
            ];
        })->all();
    }

    private function applySectionScope(Builder $query, User $user): void
    {
        switch ($user->role_code) {
            case 'REGISTRAR':
                return;
            case 'INSTRUCTOR':
                $query->where('s.instructor_user_id', $user->user_id);

                return;
            case 'PROGRAM_HEAD':
                $this->applyApproverSectionScope($query, 's.program_head_user_id', $user);

                return;
            case 'COLLEGE_DEAN':
                $this->applyApproverSectionScope($query, 's.college_dean_user_id', $user);

                return;
            case 'STUDENT':
                $query->whereExists(function (Builder $sub) use ($user): void {
                    $sub->select(DB::raw('1'))
                        ->from('enrollments as e')
                        ->join('grade_entries as ge', 'ge.enrollment_id', '=', 'e.enrollment_id')
                        ->whereColumn('e.section_id', 's.section_id')
                        ->where('e.student_user_id', $user->user_id)
                        ->whereIn('ge.entry_state', ['SUBMITTED', 'FINAL']);
                });

                return;
            case 'VPAA':
                $query->whereExists(function (Builder $sub): void {
                    $sub->select(DB::raw('1'))
                        ->from('grade_change_requests as r')
                        ->join('grade_entries as ge', 'ge.grade_entry_id', '=', 'r.grade_entry_id')
                        ->join('enrollments as e', 'e.enrollment_id', '=', 'ge.enrollment_id')
                        ->whereColumn('e.section_id', 's.section_id')
                        ->where('r.route_type', 'POST_DEADLINE');
                });

                return;
            default:
                $query->whereRaw('1 = 0');
        }
    }

    private function applySubjectScope(Builder $query, User $user): void
    {
        switch ($user->role_code) {
            case 'REGISTRAR':
                return;
            case 'INSTRUCTOR':
                $query->whereExists(function (Builder $sub) use ($user): void {
                    $sub->select(DB::raw('1'))
                        ->from('class_sections as s')
                        ->whereColumn('s.subject_id', 'sub.subject_id')
                        ->where('s.instructor_user_id', $user->user_id);
                });

                return;
            case 'PROGRAM_HEAD':
                $query->whereExists(function (Builder $sub) use ($user): void {
                    $sub->select(DB::raw('1'))
                        ->from('class_sections as s')
                        ->whereColumn('s.subject_id', 'sub.subject_id');
                    $this->applyApproverSectionScope($sub, 's.program_head_user_id', $user);
                });

                return;
            case 'COLLEGE_DEAN':
                $query->whereExists(function (Builder $sub) use ($user): void {
                    $sub->select(DB::raw('1'))
                        ->from('class_sections as s')
                        ->whereColumn('s.subject_id', 'sub.subject_id');
                    $this->applyApproverSectionScope($sub, 's.college_dean_user_id', $user);
                });

                return;
            case 'STUDENT':
                $query->whereExists(function (Builder $sub) use ($user): void {
                    $sub->select(DB::raw('1'))
                        ->from('class_sections as s')
                        ->join('enrollments as e', 'e.section_id', '=', 's.section_id')
                        ->join('grade_entries as ge', 'ge.enrollment_id', '=', 'e.enrollment_id')
                        ->whereColumn('s.subject_id', 'sub.subject_id')
                        ->where('e.student_user_id', $user->user_id)
                        ->whereIn('ge.entry_state', ['SUBMITTED', 'FINAL']);
                });

                return;
            case 'VPAA':
                $query->whereExists(function (Builder $sub): void {
                    $sub->select(DB::raw('1'))
                        ->from('class_sections as s')
                        ->join('enrollments as e', 'e.section_id', '=', 's.section_id')
                        ->join('grade_entries as ge', 'ge.enrollment_id', '=', 'e.enrollment_id')
                        ->join('grade_change_requests as r', 'r.grade_entry_id', '=', 'ge.grade_entry_id')
                        ->whereColumn('s.subject_id', 'sub.subject_id')
                        ->where('r.route_type', 'POST_DEADLINE');
                });

                return;
            default:
                $query->whereRaw('1 = 0');
        }
    }

    private function applyStudentScope(Builder $query, User $user): void
    {
        switch ($user->role_code) {
            case 'REGISTRAR':
            case 'ADMINISTRATOR':
                return;
            case 'INSTRUCTOR':
                $query->whereExists(function (Builder $sub) use ($user): void {
                    $sub->select(DB::raw('1'))
                        ->from('enrollments as e')
                        ->join('class_sections as s', 's.section_id', '=', 'e.section_id')
                        ->whereColumn('e.student_user_id', 'u.user_id')
                        ->where('e.enrollment_status', 'ENROLLED')
                        ->where('s.instructor_user_id', $user->user_id);
                });

                return;
            case 'PROGRAM_HEAD':
                $query->whereExists(function (Builder $sub) use ($user): void {
                    $sub->select(DB::raw('1'))
                        ->from('enrollments as e')
                        ->join('class_sections as s', 's.section_id', '=', 'e.section_id')
                        ->whereColumn('e.student_user_id', 'u.user_id')
                        ->where('e.enrollment_status', 'ENROLLED');
                    $this->applyApproverSectionScope($sub, 's.program_head_user_id', $user);
                });

                return;
            case 'COLLEGE_DEAN':
                $query->whereExists(function (Builder $sub) use ($user): void {
                    $sub->select(DB::raw('1'))
                        ->from('enrollments as e')
                        ->join('class_sections as s', 's.section_id', '=', 'e.section_id')
                        ->whereColumn('e.student_user_id', 'u.user_id')
                        ->where('e.enrollment_status', 'ENROLLED');
                    $this->applyApproverSectionScope($sub, 's.college_dean_user_id', $user);
                });

                return;
            case 'VPAA':
                $query->whereExists(function (Builder $sub): void {
                    $sub->select(DB::raw('1'))
                        ->from('enrollments as e')
                        ->join('grade_entries as ge', 'ge.enrollment_id', '=', 'e.enrollment_id')
                        ->join('grade_change_requests as r', 'r.grade_entry_id', '=', 'ge.grade_entry_id')
                        ->whereColumn('e.student_user_id', 'u.user_id')
                        ->where('r.route_type', 'POST_DEADLINE');
                });

                return;
            default:
                $query->whereRaw('1 = 0');
        }
    }

    private function applyApproverSectionScope(Builder $query, string $column, User $user): void
    {
        $query->where(function (Builder $where) use ($column, $user): void {
            $where->where($column, $user->user_id);

            if ($user->department_id !== null) {
                $where->orWhere(function (Builder $fallback) use ($column, $user): void {
                    $fallback->whereNull($column)
                        ->where('s.department_id', $user->department_id);
                });
            }
        });
    }

    private function sectionUrl(User $user, int $sectionId): string
    {
        return match ($user->role_code) {
            'INSTRUCTOR' => route('instructor.sections.gradebook', $sectionId),
            'REGISTRAR' => route('registrar.sections.index'),
            'PROGRAM_HEAD' => route('changes.queues.program-head'),
            'COLLEGE_DEAN' => route('changes.queues.college-dean'),
            'VPAA' => route('changes.queues.vpaa'),
            'STUDENT' => route('student.grades.index'),
            default => route('dashboard'),
        };
    }

    private function subjectUrl(User $user): string
    {
        return match ($user->role_code) {
            'INSTRUCTOR' => route('instructor.sections.index'),
            'REGISTRAR' => route('registrar.subjects.index'),
            'PROGRAM_HEAD' => route('changes.queues.program-head'),
            'COLLEGE_DEAN' => route('changes.queues.college-dean'),
            'VPAA' => route('changes.queues.vpaa'),
            'STUDENT' => route('student.grades.index'),
            default => route('dashboard'),
        };
    }

    private function studentUrl(User $user, int $userId): string
    {
        return match ($user->role_code) {
            'ADMINISTRATOR' => route('admin.users.show', $userId),
            'REGISTRAR' => route('registrar.sections.index'),
            'INSTRUCTOR' => route('instructor.sections.index'),
            'PROGRAM_HEAD' => route('changes.queues.program-head'),
            'COLLEGE_DEAN' => route('changes.queues.college-dean'),
            'VPAA' => route('changes.queues.vpaa'),
            default => route('dashboard'),
        };
    }
}
