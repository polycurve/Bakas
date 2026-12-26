<?php

namespace Tests\Feature\Security;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Batch U-2: read-only global search (GET /dashboard?q=...) must mirror the
 * role's existing data scope, mask Program Head student references exactly
 * like the queues, never expose grade values and never write audit rows.
 */
class GlobalSearchScopeTest extends TestCase
{
    use DatabaseMigrations;

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function makeUser(string $role, array $attributes = []): User
    {
        $defaults = ['role_code' => $role];

        if ($role !== 'STUDENT' && ! array_key_exists('two_factor_confirmed_at', $attributes)) {
            $defaults['two_factor_confirmed_at'] = now('UTC');
        }

        return User::factory()->create(array_merge($defaults, $attributes));
    }

    private function makeDepartment(string $code = 'DEPT-SRCH'): int
    {
        return (int) DB::table('academic_departments')->insertGetId([
            'department_code' => $code.'-'.substr(uniqid(), -4),
            'department_name' => 'Synthetic Search Department',
            'college_name' => 'Synthetic College',
            'is_active' => 1,
        ]);
    }

    private function makeTerm(User $creator): int
    {
        return (int) DB::table('academic_terms')->insertGetId([
            'term_code' => 'TERM-SRCH-'.substr(uniqid(), -5),
            'academic_year' => '2026-2027',
            'semester_name' => 'First Semester',
            'starts_on' => '2026-08-17',
            'ends_on' => '2026-12-18',
            'term_status' => 'ACTIVE',
            'created_by' => $creator->user_id,
        ]);
    }

    private function makeSubject(int $departmentId, string $code, string $title): int
    {
        return (int) DB::table('subjects')->insertGetId([
            'department_id' => $departmentId,
            'subject_code' => $code,
            'subject_title' => $title,
            'units' => 3.00,
            'is_academic' => 1,
            'includes_in_gwa' => 1,
            'is_active' => 1,
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function makeSection(
        int $departmentId,
        int $termId,
        int $subjectId,
        User $instructor,
        ?User $programHead = null,
        ?User $collegeDean = null,
        string $code = 'SEC-SRCH',
        array $overrides = [],
    ): int {
        return (int) DB::table('class_sections')->insertGetId(array_merge([
            'term_id' => $termId,
            'subject_id' => $subjectId,
            'department_id' => $departmentId,
            'section_code' => $code,
            'instructor_user_id' => $instructor->user_id,
            'program_head_user_id' => $programHead?->user_id,
            'college_dean_user_id' => $collegeDean?->user_id,
            'grade_submission_deadline_utc' => now('UTC')->addDays(30)->format('Y-m-d H:i:s'),
            'late_change_cutoff_utc' => now('UTC')->addDays(44)->format('Y-m-d H:i:s'),
            'section_status' => 'OPEN',
            'created_by' => $instructor->user_id,
        ], $overrides));
    }

    private function makeEnrollment(int $sectionId, User $student, User $actor): int
    {
        return (int) DB::table('enrollments')->insertGetId([
            'section_id' => $sectionId,
            'student_user_id' => $student->user_id,
            'enrollment_status' => 'ENROLLED',
            'created_by' => $actor->user_id,
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function makeEntry(int $enrollmentId, User $instructor, string $state = 'SUBMITTED', array $overrides = []): int
    {
        $attributes = $state === 'DRAFT'
            ? [
                'enrollment_id' => $enrollmentId,
                'entry_state' => 'DRAFT',
                'mark_type' => 'NUMERIC',
                'percentage_raw' => null,
                'percentage_normalized' => null,
                'seait_grade' => null,
            ]
            : [
                'enrollment_id' => $enrollmentId,
                'entry_state' => $state,
                'mark_type' => 'NUMERIC',
                'percentage_raw' => '89.00000000',
                'percentage_normalized' => '89.0',
                'seait_grade' => '1.9',
                'submitted_by' => $instructor->user_id,
                'submitted_at_utc' => now('UTC')->format('Y-m-d H:i:s'),
            ];

        return (int) DB::table('grade_entries')->insertGetId(array_merge($attributes, $overrides));
    }

    private function makeChangeRequest(User $requester, int $entryId, string $route, string $status): int
    {
        return (int) DB::table('grade_change_requests')->insertGetId([
            'grade_entry_id' => $entryId,
            'requested_by' => $requester->user_id,
            'requester_person_key' => $requester->person_key,
            'route_type' => $route,
            'old_mark_type' => 'NUMERIC',
            'old_percentage_raw' => '89.00000000',
            'old_percentage_normalized' => '89.0',
            'old_grade' => '1.9',
            'proposed_mark_type' => 'NUMERIC',
            'proposed_percentage_raw' => '95.00000000',
            'proposed_percentage_normalized' => '95.0',
            'proposed_grade' => '1.4',
            'old_row_version' => DB::raw('CONVERT(BINARY(8), 0x0000000000000001)'),
            'reason_code' => 'COMPUTATION_ERROR',
            'reason_text' => 'Synthetic correction reason for search tests.',
            'request_status' => $status,
            'requested_at_utc' => now('UTC')->format('Y-m-d H:i:s'),
        ]);
    }

    private function searchAs(User $user, string $query): TestResponse
    {
        return $this->actingAs($user)
            ->withSession($this->activeSession())
            ->get('/dashboard?q='.rawurlencode($query));
    }

    public function test_instructor_search_is_scoped_to_assigned_sections_and_enrolled_students_without_grade_values(): void
    {
        $instructor = $this->makeUser('INSTRUCTOR');
        $otherInstructor = $this->makeUser('INSTRUCTOR');
        $departmentId = $this->makeDepartment();
        $termId = $this->makeTerm($instructor);

        $ownSubject = $this->makeSubject($departmentId, 'OWN-SRCH-101', 'Own Search Subject');
        $otherSubject = $this->makeSubject($departmentId, 'OTHER-SRCH-202', 'Other Search Subject');
        $ownSection = $this->makeSection($departmentId, $termId, $ownSubject, $instructor, null, null, 'OWN-SRCH-SEC');
        $otherSection = $this->makeSection($departmentId, $termId, $otherSubject, $otherInstructor, null, null, 'OTHER-SRCH-SEC');

        $ownStudent = $this->makeUser('STUDENT', ['display_name' => 'Own Search Student', 'student_number' => 'OWN-SRCH-0001']);
        $otherStudent = $this->makeUser('STUDENT', ['display_name' => 'Other Search Student', 'student_number' => 'OTHER-SRCH-0002']);
        $ownEnrollment = $this->makeEnrollment($ownSection, $ownStudent, $instructor);
        $otherEnrollment = $this->makeEnrollment($otherSection, $otherStudent, $otherInstructor);
        $this->makeEntry($ownEnrollment, $instructor, 'SUBMITTED', ['seait_grade' => '1.9', 'percentage_normalized' => '89.0']);
        $this->makeEntry($otherEnrollment, $otherInstructor, 'SUBMITTED', ['seait_grade' => '2.4', 'percentage_normalized' => '82.0']);

        $ownResponse = $this->searchAs($instructor, 'SRCH');
        $ownResponse->assertOk();
        $ownResponse->assertSee('data-search-results', false);
        $ownResponse->assertSeeText('OWN-SRCH-SEC');
        $ownResponse->assertSeeText('OWN-SRCH-101');
        $ownResponse->assertSeeText('Own Search Student');
        $ownResponse->assertSeeText('OWN-SRCH-0001');
        $ownResponse->assertDontSeeText('OTHER-SRCH-SEC');
        $ownResponse->assertDontSeeText('OTHER-SRCH-101');
        $ownResponse->assertDontSeeText('Other Search Student');
        $ownResponse->assertDontSeeText('OTHER-SRCH-0002');
        $ownResponse->assertDontSeeText('1.9');
        $ownResponse->assertDontSeeText('89.0');

        $this->searchAs($instructor, 'OWN-SRCH-0001')
            ->assertOk()
            ->assertSeeText('Own Search Student')
            ->assertDontSeeText('Other Search Student');

        $this->searchAs($instructor, 'OTHER-SRCH-0002')
            ->assertOk()
            ->assertSeeText('No matching sections, subjects, or students in your scope.')
            ->assertDontSeeText('Other Search Student');
    }

    public function test_program_head_search_masks_students_like_queues_and_blocks_cross_scope_records(): void
    {
        $instructor = $this->makeUser('INSTRUCTOR');
        $departmentA = $this->makeDepartment('DEPT-A');
        $departmentB = $this->makeDepartment('DEPT-B');
        $programHeadA = $this->makeUser('PROGRAM_HEAD', ['department_id' => $departmentA]);
        $programHeadB = $this->makeUser('PROGRAM_HEAD', ['department_id' => $departmentB]);
        $termId = $this->makeTerm($instructor);

        $ownSubject = $this->makeSubject($departmentA, 'PH-SRCH-SUBJ', 'Program Head Search Subject');
        $fallbackSubject = $this->makeSubject($departmentA, 'PH-FALLBACK-SUBJ', 'Fallback Search Subject');
        $leakSubject = $this->makeSubject($departmentB, 'PH-LEAK-SUBJ', 'Leak Search Subject');
        $leakFallbackSubject = $this->makeSubject($departmentB, 'PH-LEAK2-SUBJ', 'Leak Fallback Search Subject');

        $ownSection = $this->makeSection($departmentA, $termId, $ownSubject, $instructor, $programHeadA, null, 'PH-SRCH-SEC');
        $fallbackSection = $this->makeSection($departmentA, $termId, $fallbackSubject, $instructor, null, null, 'PH-FALLBACK-SEC');
        $leakSection = $this->makeSection($departmentB, $termId, $leakSubject, $instructor, $programHeadB, null, 'PH-LEAK-SEC');
        $leakFallbackSection = $this->makeSection($departmentB, $termId, $leakFallbackSubject, $instructor, null, null, 'PH-LEAK2-SEC');

        $maskedStudent = $this->makeUser('STUDENT', ['display_name' => 'Synthetic Masked Student', 'student_number' => '2026-55555']);
        $fallbackStudent = $this->makeUser('STUDENT', ['display_name' => 'Fallback Student', 'student_number' => '2026-55556']);
        $leakStudent = $this->makeUser('STUDENT', ['display_name' => 'Leak Student', 'student_number' => '2026-66666']);
        $leakFallbackStudent = $this->makeUser('STUDENT', ['display_name' => 'Leak Fallback Student', 'student_number' => '2026-66667']);

        $ownEnrollment = $this->makeEnrollment($ownSection, $maskedStudent, $instructor);
        $this->makeEntry($ownEnrollment, $instructor, 'SUBMITTED', ['seait_grade' => '1.3', 'percentage_normalized' => '93.5']);
        $this->makeEnrollment($fallbackSection, $fallbackStudent, $instructor);
        $this->makeEnrollment($leakSection, $leakStudent, $instructor);
        $this->makeEnrollment($leakFallbackSection, $leakFallbackStudent, $instructor);

        $own = $this->searchAs($programHeadA, 'PH-SRCH');
        $own->assertOk();
        $own->assertSeeText('PH-SRCH-SEC');
        $own->assertSeeText('PH-SRCH-SUBJ');
        $own->assertDontSeeText('PH-LEAK-SEC');
        $own->assertDontSeeText('PH-LEAK-SUBJ');
        $own->assertDontSeeText('1.3');
        $own->assertDontSeeText('93.5');

        $this->searchAs($programHeadA, 'PH-FALLBACK')
            ->assertOk()
            ->assertSeeText('PH-FALLBACK-SEC')
            ->assertSeeText('PH-FALLBACK-SUBJ');

        $masked = $this->searchAs($programHeadA, '2026-55555');
        $masked->assertOk();
        $masked->assertSeeText('S*** M*** S***');
        $masked->assertSeeText('********55');
        $masked->assertDontSeeText('Synthetic Masked Student');
        $masked->assertDontSeeText('2026-55555');
        $masked->assertDontSeeText('1.3');

        $this->searchAs($programHeadA, '2026-66666')
            ->assertOk()
            ->assertSeeText('No matching sections, subjects, or students in your scope.')
            ->assertDontSeeText('Leak Student');

        $this->searchAs($programHeadA, 'PH-LEAK')
            ->assertOk()
            ->assertSeeText('No matching sections, subjects, or students in your scope.')
            ->assertDontSeeText('PH-LEAK-SEC')
            ->assertDontSeeText('PH-LEAK2-SEC');
    }

    public function test_registrar_search_finds_sections_subjects_and_students_by_number_without_grades_and_escapes_wildcards(): void
    {
        $registrar = $this->makeUser('REGISTRAR');
        $instructor = $this->makeUser('INSTRUCTOR');
        $departmentId = $this->makeDepartment();
        $termId = $this->makeTerm($instructor);
        $subjectId = $this->makeSubject($departmentId, 'REG-SRCH-301', 'Registrar Search Subject');
        $sectionId = $this->makeSection($departmentId, $termId, $subjectId, $instructor, null, null, 'REG-SRCH-SEC');
        $student = $this->makeUser('STUDENT', ['display_name' => 'Registrar Search Student', 'student_number' => 'REG-SRCH-9001']);
        $enrollmentId = $this->makeEnrollment($sectionId, $student, $instructor);
        $this->makeEntry($enrollmentId, $instructor, 'SUBMITTED', ['seait_grade' => '2.7', 'percentage_normalized' => '82.345']);

        $byNumber = $this->searchAs($registrar, 'REG-SRCH-9001');
        $byNumber->assertOk();
        $byNumber->assertSeeText('Registrar Search Student');
        $byNumber->assertSeeText('REG-SRCH-9001');
        $byNumber->assertDontSeeText('2.7');
        $byNumber->assertDontSeeText('82.345');

        $this->searchAs($registrar, 'REG-SRCH-301')
            ->assertOk()
            ->assertSeeText('REG-SRCH-301')
            ->assertSeeText('Registrar Search Subject');

        $this->searchAs($registrar, 'REG-SRCH-SEC')
            ->assertOk()
            ->assertSeeText('REG-SRCH-SEC');

        $this->searchAs($registrar, '%')
            ->assertOk()
            ->assertSeeText('No matching sections, subjects, or students in your scope.')
            ->assertDontSeeText('Registrar Search Student');
    }

    public function test_college_dean_search_keeps_full_references_in_scope_and_hides_other_deans(): void
    {
        $instructor = $this->makeUser('INSTRUCTOR');
        $departmentA = $this->makeDepartment('DEAN-DEPT-A');
        $departmentB = $this->makeDepartment('DEAN-DEPT-B');
        $deanA = $this->makeUser('COLLEGE_DEAN', ['department_id' => $departmentA]);
        $deanB = $this->makeUser('COLLEGE_DEAN', ['department_id' => $departmentB]);
        $termId = $this->makeTerm($instructor);

        $subjectA = $this->makeSubject($departmentA, 'DEAN-SRCH-SUBJ', 'Dean Search Subject');
        $subjectB = $this->makeSubject($departmentB, 'DEAN-LEAK-SUBJ', 'Dean Leak Subject');
        $sectionA = $this->makeSection($departmentA, $termId, $subjectA, $instructor, null, $deanA, 'DEAN-SRCH-SEC');
        $sectionB = $this->makeSection($departmentB, $termId, $subjectB, $instructor, null, $deanB, 'DEAN-LEAK-SEC');

        $studentA = $this->makeUser('STUDENT', ['display_name' => 'Dean Full Student', 'student_number' => '2026-77777']);
        $studentB = $this->makeUser('STUDENT', ['display_name' => 'Dean Leak Student', 'student_number' => '2026-88888']);
        $this->makeEnrollment($sectionA, $studentA, $instructor);
        $this->makeEnrollment($sectionB, $studentB, $instructor);

        $own = $this->searchAs($deanA, '2026-77777');
        $own->assertOk();
        $own->assertSeeText('Dean Full Student');
        $own->assertSeeText('2026-77777');
        $own->assertDontSeeText('2026-88888');

        $this->searchAs($deanA, 'DEAN-LEAK')
            ->assertOk()
            ->assertSeeText('No matching sections, subjects, or students in your scope.')
            ->assertDontSeeText('DEAN-LEAK-SEC')
            ->assertDontSeeText('Dean Leak Student');
    }

    public function test_student_search_returns_only_own_submitted_records_and_never_drafts_or_other_students(): void
    {
        $instructor = $this->makeUser('INSTRUCTOR');
        $student = $this->makeUser('STUDENT');
        $otherStudent = $this->makeUser('STUDENT');
        $departmentId = $this->makeDepartment();
        $termId = $this->makeTerm($instructor);

        $ownSubject = $this->makeSubject($departmentId, 'STU-SRCH-401', 'Student Own Search Subject');
        $draftSubject = $this->makeSubject($departmentId, 'STU-DRAFT-SECRET', 'Draft Secret Subject');
        $otherSubject = $this->makeSubject($departmentId, 'STU-OTHER-SECRET', 'Other Secret Subject');
        $ownSection = $this->makeSection($departmentId, $termId, $ownSubject, $instructor, null, null, 'STU-SRCH-SEC');
        $draftSection = $this->makeSection($departmentId, $termId, $draftSubject, $instructor, null, null, 'STU-DRAFT-SEC');
        $otherSection = $this->makeSection($departmentId, $termId, $otherSubject, $instructor, null, null, 'STU-OTHER-SEC');

        $ownEnrollment = $this->makeEnrollment($ownSection, $student, $instructor);
        $this->makeEntry($ownEnrollment, $instructor, 'SUBMITTED', ['seait_grade' => '1.5', 'percentage_normalized' => '91.0']);
        $draftEnrollment = $this->makeEnrollment($draftSection, $student, $instructor);
        $this->makeEntry($draftEnrollment, $instructor, 'DRAFT');
        $otherEnrollment = $this->makeEnrollment($otherSection, $otherStudent, $instructor);
        $this->makeEntry($otherEnrollment, $instructor, 'SUBMITTED', ['seait_grade' => '2.2', 'percentage_normalized' => '85.0']);

        $own = $this->searchAs($student, 'STU-SRCH');
        $own->assertOk();
        $own->assertSeeText('STU-SRCH-SEC');
        $own->assertSeeText('STU-SRCH-401');
        $own->assertDontSeeText('STU-DRAFT-SEC');
        $own->assertDontSeeText('STU-DRAFT-SECRET');
        $own->assertDontSeeText('STU-OTHER-SEC');
        $own->assertDontSeeText('STU-OTHER-SECRET');
        $own->assertDontSeeText('DRAFT');

        $this->searchAs($student, 'STU-DRAFT')
            ->assertOk()
            ->assertSeeText('No matching sections, subjects, or students in your scope.')
            ->assertDontSeeText('STU-DRAFT-SECRET');

        $this->searchAs($student, 'STU-OTHER')
            ->assertOk()
            ->assertSeeText('No matching sections, subjects, or students in your scope.')
            ->assertDontSeeText('STU-OTHER-SECRET');
    }

    public function test_admin_auditor_and_vpaa_scopes_and_search_is_read_only_without_new_audit_rows(): void
    {
        $admin = $this->makeUser('ADMINISTRATOR');
        $auditor = $this->makeUser('AUDITOR');
        $vpaa = $this->makeUser('VPAA');
        $instructor = $this->makeUser('INSTRUCTOR');
        $departmentId = $this->makeDepartment();
        $termId = $this->makeTerm($instructor);
        $subjectId = $this->makeSubject($departmentId, 'SCOPE-SRCH-501', 'Scope Search Subject');
        $sectionId = $this->makeSection($departmentId, $termId, $subjectId, $instructor, null, null, 'SCOPE-SRCH-SEC');
        $student = $this->makeUser('STUDENT', ['display_name' => 'Scope Search Student', 'student_number' => 'ADM-SRCH-0001']);
        $enrollmentId = $this->makeEnrollment($sectionId, $student, $instructor);
        $entryId = $this->makeEntry($enrollmentId, $instructor, 'SUBMITTED', ['seait_grade' => '1.9', 'percentage_normalized' => '89.0']);

        // Admin may find student account metadata (no sections/subjects, no grades).
        $adminResponse = $this->searchAs($admin, 'ADM-SRCH-0001');
        $adminResponse->assertOk();
        $adminResponse->assertSeeText('Scope Search Student');
        $adminResponse->assertSeeText('ADM-SRCH-0001');
        $adminResponse->assertDontSeeText('1.9');
        $adminResponse->assertDontSeeText('89.0');

        $this->searchAs($admin, 'SCOPE-SRCH')
            ->assertOk()
            ->assertSeeText('No matching sections, subjects, or students in your scope.')
            ->assertDontSeeText('SCOPE-SRCH-SEC')
            ->assertDontSeeText('SCOPE-SRCH-501');

        // Auditor has no section/subject/student directory scope.
        $this->searchAs($auditor, 'SCOPE-SRCH')
            ->assertOk()
            ->assertSeeText('No matching sections, subjects, or students in your scope.')
            ->assertDontSeeText('SCOPE-SRCH-SEC')
            ->assertDontSeeText('Scope Search Student');

        // Wildcard characters are literal (no accidental match-everything query).
        $this->searchAs($auditor, '%')->assertOk()->assertSeeText('No matching sections, subjects, or students in your scope.');

        // VPAA only sees records tied to post-deadline requests.
        $this->searchAs($vpaa, 'SCOPE-SRCH')
            ->assertOk()
            ->assertSeeText('No matching sections, subjects, or students in your scope.')
            ->assertDontSeeText('SCOPE-SRCH-SEC');

        $this->makeChangeRequest($instructor, $entryId, 'POST_DEADLINE', 'PENDING');
        $this->searchAs($vpaa, 'SCOPE-SRCH')
            ->assertOk()
            ->assertSeeText('SCOPE-SRCH-SEC')
            ->assertSeeText('SCOPE-SRCH-501');

        // Search is read-only and writes no audit rows.
        $auditBefore = DB::table('audit_logs')->count();
        $this->searchAs($admin, 'Scope');
        $this->searchAs($auditor, 'Scope');
        $this->searchAs($vpaa, 'Scope');
        $this->assertSame($auditBefore, DB::table('audit_logs')->count());
    }
}
