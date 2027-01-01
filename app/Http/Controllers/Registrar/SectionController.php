<?php

namespace App\Http\Controllers\Registrar;

use App\Http\Controllers\Controller;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

class SectionController extends Controller
{
    private const SECTION_STATUSES = ['DRAFT', 'OPEN', 'LOCKED', 'CLOSED'];

    private const ENROLLMENT_STATUSES = ['ENROLLED', 'DROPPED', 'WITHDRAWN', 'COMPLETED'];

    public function index(): View
    {
        $sections = DB::table('class_sections as s')
            ->join('academic_terms as t', 't.term_id', '=', 's.term_id')
            ->join('subjects as sub', 'sub.subject_id', '=', 's.subject_id')
            ->join('users as u', 'u.user_id', '=', 's.instructor_user_id')
            ->orderByDesc('t.starts_on')
            ->orderBy('s.section_code')
            ->get([
                's.section_id',
                's.term_id',
                's.subject_id',
                's.department_id',
                's.section_code',
                's.instructor_user_id',
                's.program_head_user_id',
                's.college_dean_user_id',
                's.grade_submission_deadline_utc',
                's.late_change_cutoff_utc',
                's.section_status',
                't.term_code',
                'sub.subject_code',
                'u.display_name as instructor_name',
            ]);

        return view('registrar.sections.index', [
            'sections' => $sections,
            'terms' => DB::table('academic_terms')->orderByDesc('starts_on')->get(['term_id', 'term_code', 'semester_name']),
            'subjects' => DB::table('subjects')->orderBy('subject_code')->get(['subject_id', 'subject_code', 'subject_title']),
            'departments' => DB::table('academic_departments')->orderBy('department_code')->get(['department_id', 'department_code', 'department_name']),
            'instructors' => DB::table('users')->where('role_code', 'INSTRUCTOR')->where('is_active', 1)->orderBy('display_name')->get(['user_id', 'display_name', 'email']),
            'programHeads' => DB::table('users')->where('role_code', 'PROGRAM_HEAD')->where('is_active', 1)->orderBy('display_name')->get(['user_id', 'display_name', 'email']),
            'deans' => DB::table('users')->where('role_code', 'COLLEGE_DEAN')->where('is_active', 1)->orderBy('display_name')->get(['user_id', 'display_name', 'email']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validatePayload($request);

        $this->save($request->user()->user_id, null, $validated);

        return redirect()->route('registrar.sections.index')->with('status', 'Section created.');
    }

    public function update(Request $request, int $section): RedirectResponse
    {
        abort_if(DB::table('class_sections')->where('section_id', $section)->doesntExist(), 404);

        $validated = $this->validatePayload($request);

        $this->save($request->user()->user_id, $section, $validated);

        return redirect()->route('registrar.sections.index')->with('status', 'Section updated.');
    }

    public function enrollments(int $section): View
    {
        $sectionRow = DB::table('class_sections as s')
            ->join('academic_terms as t', 't.term_id', '=', 's.term_id')
            ->join('subjects as sub', 'sub.subject_id', '=', 's.subject_id')
            ->join('users as u', 'u.user_id', '=', 's.instructor_user_id')
            ->where('s.section_id', $section)
            ->first([
                's.section_id',
                's.section_code',
                's.section_status',
                't.term_code',
                'sub.subject_code',
                'u.display_name as instructor_name',
            ]);

        abort_if($sectionRow === null, 404);

        $enrollments = DB::table('enrollments as e')
            ->join('users as u', 'u.user_id', '=', 'e.student_user_id')
            ->where('e.section_id', $section)
            ->orderBy('u.display_name')
            ->get([
                'e.enrollment_id',
                'e.enrollment_status',
                'e.enrolled_at_utc',
                'u.display_name',
                'u.student_number',
            ]);

        $students = DB::table('users')
            ->where('role_code', 'STUDENT')
            ->where('is_active', 1)
            ->orderBy('display_name')
            ->get(['user_id', 'display_name', 'student_number']);

        return view('registrar.sections.enrollments', [
            'section' => $sectionRow,
            'enrollments' => $enrollments,
            'students' => $students,
        ]);
    }

    public function storeEnrollment(Request $request, int $section): RedirectResponse
    {
        abort_if(DB::table('class_sections')->where('section_id', $section)->doesntExist(), 404);

        $validated = $request->validate([
            'student_user_id' => ['required', 'integer', 'exists:users,user_id'],
            'enrollment_status' => ['required', Rule::in(self::ENROLLMENT_STATUSES)],
        ]);

        try {
            DB::transaction(function () use ($request, $section, $validated): void {
                DB::select(
                    'DECLARE @id BIGINT;
                     EXEC dbo.usp_SaveEnrollment
                        @actor_user_id = ?, @section_id = ?, @student_user_id = ?, @enrollment_status = ?, @enrollment_id = @id OUTPUT;
                     SELECT @id AS enrollment_id;',
                    [
                        $request->user()->user_id,
                        $section,
                        $validated['student_user_id'],
                        $validated['enrollment_status'],
                    ]
                );
            });
        } catch (QueryException) {
            throw ValidationException::withMessages([
                'student_user_id' => 'The student could not be enrolled. They may already be on this roster or are not an active student.',
            ]);
        }

        return redirect()->route('registrar.sections.enrollments', $section)->with('status', 'Student added to the roster.');
    }

    public function updateEnrollment(Request $request, int $section, int $enrollment): RedirectResponse
    {
        $existing = DB::table('enrollments')
            ->where('enrollment_id', $enrollment)
            ->where('section_id', $section)
            ->first();

        abort_if($existing === null, 404);

        $validated = $request->validate([
            'enrollment_status' => ['required', Rule::in(self::ENROLLMENT_STATUSES)],
        ]);

        try {
            DB::transaction(function () use ($request, $section, $existing, $validated): void {
                DB::statement(
                    'DECLARE @id BIGINT = ?;
                     EXEC dbo.usp_SaveEnrollment
                        @actor_user_id = ?, @section_id = ?, @student_user_id = ?, @enrollment_status = ?, @enrollment_id = @id OUTPUT;',
                    [
                        $existing->enrollment_id,
                        $request->user()->user_id,
                        $section,
                        $existing->student_user_id,
                        $validated['enrollment_status'],
                    ]
                );
            });
        } catch (QueryException) {
            throw ValidationException::withMessages([
                'enrollment_status' => 'The enrollment status could not be saved.',
            ]);
        }

        return redirect()->route('registrar.sections.enrollments', $section)->with('status', 'Enrollment updated.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validatePayload(Request $request): array
    {
        return $request->validate([
            'term_id' => ['required', 'integer', 'exists:academic_terms,term_id'],
            'subject_id' => ['required', 'integer', 'exists:subjects,subject_id'],
            'department_id' => ['required', 'integer', 'exists:academic_departments,department_id'],
            'section_code' => ['required', 'string', 'max:40'],
            'instructor_user_id' => ['required', 'integer', 'exists:users,user_id'],
            'program_head_user_id' => ['nullable', 'integer', 'exists:users,user_id'],
            'college_dean_user_id' => ['nullable', 'integer', 'exists:users,user_id'],
            'grade_submission_deadline_utc' => ['required', 'date'],
            'late_change_cutoff_utc' => [
                'required',
                'date',
                'after_or_equal:grade_submission_deadline_utc',
                function (string $attribute, mixed $value, Closure $fail) use ($request): void {
                    try {
                        $deadline = Carbon::parse((string) $request->input('grade_submission_deadline_utc'), 'UTC');
                        $cutoff = Carbon::parse((string) $value, 'UTC');
                    } catch (Throwable) {
                        return;
                    }

                    if ($cutoff->gt($deadline->copy()->addDays(14))) {
                        $fail('Late change cutoff may not exceed 14 days after the grade submission deadline (SEAIT Student Handbook 2026 §7.3.5).');
                    }
                },
            ],
            'section_status' => ['required', Rule::in(self::SECTION_STATUSES)],
        ]);
    }

    private function normalizeDateTime(string $value): string
    {
        return Carbon::parse($value, 'UTC')->utc()->format('Y-m-d H:i:s');
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private function save(int $actorId, ?int $sectionId, array $validated): void
    {
        try {
            DB::transaction(function () use ($actorId, $sectionId, $validated): void {
                DB::select(
                    'DECLARE @id BIGINT = ?;
                     EXEC dbo.usp_SaveClassSection
                        @actor_user_id = ?, @term_id = ?, @subject_id = ?, @department_id = ?, @section_code = ?, @instructor_user_id = ?,
                        @grade_submission_deadline_utc = ?, @late_change_cutoff_utc = ?, @section_status = ?,
                        @program_head_user_id = ?, @college_dean_user_id = ?, @section_id = @id OUTPUT;
                     SELECT @id AS section_id;',
                    [
                        $sectionId,
                        $actorId,
                        $validated['term_id'],
                        $validated['subject_id'],
                        $validated['department_id'],
                        $validated['section_code'],
                        $validated['instructor_user_id'],
                        $this->normalizeDateTime((string) $validated['grade_submission_deadline_utc']),
                        $this->normalizeDateTime((string) $validated['late_change_cutoff_utc']),
                        $validated['section_status'],
                        $validated['program_head_user_id'] ?? null,
                        $validated['college_dean_user_id'] ?? null,
                    ]
                );
            });
        } catch (QueryException $e) {
            if (str_contains($e->getMessage(), '14 days after the grade submission deadline')) {
                throw ValidationException::withMessages([
                    'late_change_cutoff_utc' => 'Late change cutoff may not exceed 14 days after the grade submission deadline (SEAIT Student Handbook 2026 §7.3.5).',
                ]);
            }

            throw ValidationException::withMessages([
                'section_code' => 'The section could not be saved. Check the unique term+section code and deadline ordering.',
            ]);
        }
    }
}
