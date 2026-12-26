<?php

namespace Tests\Feature\Security;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class RoleDashboardScopeTest extends TestCase
{
    use DatabaseMigrations;

    /**
     * @return array<string, int>
     */
    private function activeSession(): array
    {
        return [
            'auth.started_at' => time() - 60,
            'auth.last_activity_at' => time() - 10,
            'auth.session_epoch' => 0,
        ];
    }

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

    private function makeDepartment(): int
    {
        return (int) DB::table('academic_departments')->insertGetId([
            'department_code' => 'D'.substr(uniqid(), -7),
            'department_name' => 'Synthetic Department',
            'college_name' => 'Synthetic College',
            'is_active' => 1,
        ]);
    }

    private function makeTerm(User $creator, ?string $termCode = null): int
    {
        return (int) DB::table('academic_terms')->insertGetId([
            'term_code' => $termCode ?? 'T'.substr(uniqid(), -7),
            'academic_year' => '2026-2027',
            'semester_name' => 'First Semester',
            'starts_on' => '2026-08-17',
            'ends_on' => '2026-12-18',
            'term_status' => 'ACTIVE',
            'created_by' => $creator->user_id,
        ]);
    }

    private function makeSubject(int $departmentId, ?string $subjectCode = null): int
    {
        return (int) DB::table('subjects')->insertGetId([
            'department_id' => $departmentId,
            'subject_code' => $subjectCode ?? 'S'.substr(uniqid(), -7),
            'subject_title' => 'Synthetic Subject '.substr(uniqid(), -5),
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
        array $overrides = [],
    ): int {
        return (int) DB::table('class_sections')->insertGetId(array_merge([
            'term_id' => $termId,
            'subject_id' => $subjectId,
            'department_id' => $departmentId,
            'section_code' => 'SEC'.substr(uniqid(), -7),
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

    /**
     * @param  array<string, mixed>  $entryOverrides
     * @return array{0: User, 1: int, 2: int}
     */
    private function addStudentEntry(int $sectionId, User $instructor, string $state = 'SUBMITTED', array $entryOverrides = []): array
    {
        $student = $this->makeUser('STUDENT');
        $enrollmentId = $this->makeEnrollment($sectionId, $student, $instructor);
        $entryId = $this->makeEntry($enrollmentId, $instructor, $state, $entryOverrides);

        return [$student, $enrollmentId, $entryId];
    }

    private function makeChangeRequest(
        User $requester,
        int $entryId,
        string $routeType = 'PRE_DEADLINE',
        string $status = 'PENDING',
    ): int {
        return (int) DB::table('grade_change_requests')->insertGetId([
            'grade_entry_id' => $entryId,
            'requested_by' => $requester->user_id,
            'requester_person_key' => $requester->person_key,
            'route_type' => $routeType,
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
            'reason_text' => 'Synthetic correction reason for dashboard tests.',
            'request_status' => $status,
            'requested_at_utc' => now('UTC')->format('Y-m-d H:i:s'),
        ]);
    }

    private function addChangeRequestForSection(int $sectionId, User $instructor, string $routeType, string $status): int
    {
        [, , $entryId] = $this->addStudentEntry($sectionId, $instructor, 'SUBMITTED');

        return $this->makeChangeRequest($instructor, $entryId, $routeType, $status);
    }

    private function makeSlip(User $student, int $termId, User $issuer, string $status = 'VALID', int $version = 1): int
    {
        $rows = DB::select(
            "INSERT INTO dbo.grade_slips
                (student_user_id, term_id, version_no, snapshot_bytes, snapshot_hash, signature, signing_key_version,
                 verification_token_hash, slip_status, issued_by, issued_at_utc)
             OUTPUT INSERTED.grade_slip_id AS grade_slip_id
             VALUES (?, ?, ?, CONVERT(VARBINARY(MAX), ?), CONVERT(BINARY(32), ?, 1), CONVERT(BINARY(32), ?, 1), 'v1',
                     CONVERT(BINARY(32), ?, 1), ?, ?, SYSUTCDATETIME())",
            [
                $student->user_id,
                $termId,
                $version,
                '{}',
                '0x'.hash('sha256', 'snapshot-'.uniqid('', true)),
                '0x'.hash('sha256', 'signature-'.uniqid('', true)),
                '0x'.hash('sha256', 'token-'.uniqid('', true)),
                $status,
                $issuer->user_id,
            ]
        );

        return (int) $rows[0]->grade_slip_id;
    }

    private function dashboard(User $user): TestResponse
    {
        return $this->actingAs($user)
            ->withSession($this->activeSession())
            ->get('/dashboard');
    }

    /**
     * @return array<string, mixed>
     */
    private function dashboardSummary(TestResponse $response): array
    {
        $summary = $response->viewData('summary');
        $this->assertIsArray($summary);

        return $summary;
    }

    public function test_instructor_dashboard_shows_only_own_sections_and_pending_work(): void
    {
        $instructor = $this->makeUser('INSTRUCTOR');
        $otherInstructor = $this->makeUser('INSTRUCTOR');
        $departmentId = $this->makeDepartment();
        $termId = $this->makeTerm($instructor);

        $ownSubjectId = $this->makeSubject($departmentId, 'OWN-SUBJ-101');
        $ownSectionId = $this->makeSection($departmentId, $termId, $ownSubjectId, $instructor, null, null, [
            'section_code' => 'OWN-SEC-A',
        ]);
        $this->addStudentEntry($ownSectionId, $instructor, 'DRAFT');
        $this->addStudentEntry($ownSectionId, $instructor, 'SUBMITTED');

        $otherSubjectId = $this->makeSubject($departmentId, 'OTHER-SUBJ-999');
        $otherSectionId = $this->makeSection($departmentId, $termId, $otherSubjectId, $otherInstructor, null, null, [
            'section_code' => 'OTHER-SEC-B',
        ]);
        $this->addStudentEntry($otherSectionId, $otherInstructor, 'DRAFT');
        $this->addStudentEntry($otherSectionId, $otherInstructor, 'DRAFT');
        $this->addStudentEntry($otherSectionId, $otherInstructor, 'SUBMITTED');

        $response = $this->dashboard($instructor);

        $response->assertOk();
        $response->assertSeeText('Instructor dashboard');
        $response->assertSeeText($instructor->display_name);
        $response->assertSeeText('OWN-SUBJ-101');
        $response->assertSeeText('OWN-SEC-A');
        $response->assertSeeText('Pending drafts');
        $response->assertDontSeeText('OTHER-SUBJ-999');
        $response->assertDontSeeText('OTHER-SEC-B');

        $summary = $this->dashboardSummary($response);
        $this->assertSame('instructor', $summary['widget']);
        $this->assertSame(1, $summary['data']['section_count']);
        $this->assertSame(1, $summary['data']['draft_count']);
        $this->assertSame(1, $summary['data']['submitted_count']);
        $this->assertCount(1, $summary['data']['sections']);
    }

    public function test_instructor_dashboard_empty_state_renders(): void
    {
        $instructor = $this->makeUser('INSTRUCTOR');

        $response = $this->dashboard($instructor);

        $response->assertOk();
        $response->assertSeeText('No sections are assigned to you yet.');

        $summary = $this->dashboardSummary($response);
        $this->assertSame(0, $summary['data']['section_count']);
        $this->assertSame(0, $summary['data']['draft_count']);
        $this->assertSame(0, $summary['data']['submitted_count']);
    }

    public function test_program_head_dashboard_counts_only_in_scope_pending_pre_deadline_requests(): void
    {
        $instructor = $this->makeUser('INSTRUCTOR');
        $departmentA = $this->makeDepartment();
        $departmentB = $this->makeDepartment();
        $phMain = $this->makeUser('PROGRAM_HEAD', ['department_id' => $departmentA]);
        $phOther = $this->makeUser('PROGRAM_HEAD', ['department_id' => $departmentB]);
        $termId = $this->makeTerm($instructor);

        $assignedSection = $this->makeSection(
            $departmentA,
            $termId,
            $this->makeSubject($departmentA, 'PH-OK-ASSIGNED'),
            $instructor,
            $phMain,
        );
        $fallbackSection = $this->makeSection(
            $departmentA,
            $termId,
            $this->makeSubject($departmentA, 'PH-OK-FALLBACK'),
            $instructor,
            null,
        );
        $otherPhSection = $this->makeSection(
            $departmentB,
            $termId,
            $this->makeSubject($departmentB, 'PH-LEAK-OTHER-PH'),
            $instructor,
            $phOther,
        );
        $otherDeptSection = $this->makeSection(
            $departmentB,
            $termId,
            $this->makeSubject($departmentB, 'PH-LEAK-OTHER-DEPT'),
            $instructor,
            null,
        );

        $inScopeAssigned = $this->addChangeRequestForSection($assignedSection, $instructor, 'PRE_DEADLINE', 'PENDING');
        $inScopeFallback = $this->addChangeRequestForSection($fallbackSection, $instructor, 'PRE_DEADLINE', 'PENDING');

        // Out of scope: other Program Head, other department fallback,
        // already recommended, post-deadline route, and already approved.
        $this->addChangeRequestForSection($otherPhSection, $instructor, 'PRE_DEADLINE', 'PENDING');
        $this->addChangeRequestForSection($otherDeptSection, $instructor, 'PRE_DEADLINE', 'PENDING');
        $this->addChangeRequestForSection($assignedSection, $instructor, 'PRE_DEADLINE', 'RECOMMENDED');
        $this->addChangeRequestForSection($assignedSection, $instructor, 'POST_DEADLINE', 'PENDING');
        $this->addChangeRequestForSection($assignedSection, $instructor, 'PRE_DEADLINE', 'APPROVED');

        $response = $this->dashboard($phMain);

        $response->assertOk();
        $response->assertSeeText('Program Head dashboard');
        $response->assertSeeText('Pending recommendations');
        $response->assertSeeText('PH-OK-ASSIGNED');
        $response->assertSeeText('PH-OK-FALLBACK');
        $response->assertSeeText('Open the Program Head recommendation queue');
        $response->assertDontSeeText('PH-LEAK-OTHER-PH');
        $response->assertDontSeeText('PH-LEAK-OTHER-DEPT');

        $summary = $this->dashboardSummary($response);
        $this->assertSame('program_head', $summary['widget']);
        $this->assertSame(2, $summary['data']['pending_count']);
        $ids = array_map(static fn (object $row): int => (int) $row->change_request_id, $summary['data']['requests']->all());
        $this->assertSame([$inScopeAssigned, $inScopeFallback], $ids);
    }

    public function test_college_dean_dashboard_counts_only_in_scope_recommended_pre_deadline_requests(): void
    {
        $instructor = $this->makeUser('INSTRUCTOR');
        $departmentA = $this->makeDepartment();
        $departmentB = $this->makeDepartment();
        $deanMain = $this->makeUser('COLLEGE_DEAN', ['department_id' => $departmentA]);
        $deanOther = $this->makeUser('COLLEGE_DEAN', ['department_id' => $departmentB]);
        $termId = $this->makeTerm($instructor);

        $assignedSection = $this->makeSection(
            $departmentA,
            $termId,
            $this->makeSubject($departmentA, 'DEAN-OK-ASSIGNED'),
            $instructor,
            null,
            $deanMain,
        );
        $fallbackSection = $this->makeSection(
            $departmentA,
            $termId,
            $this->makeSubject($departmentA, 'DEAN-OK-FALLBACK'),
            $instructor,
            null,
            null,
        );
        $otherDeanSection = $this->makeSection(
            $departmentB,
            $termId,
            $this->makeSubject($departmentB, 'DEAN-LEAK-OTHER-DEAN'),
            $instructor,
            null,
            $deanOther,
        );
        $otherDeptSection = $this->makeSection(
            $departmentB,
            $termId,
            $this->makeSubject($departmentB, 'DEAN-LEAK-OTHER-DEPT'),
            $instructor,
            null,
            null,
        );

        $inScopeAssigned = $this->addChangeRequestForSection($assignedSection, $instructor, 'PRE_DEADLINE', 'RECOMMENDED');
        $inScopeFallback = $this->addChangeRequestForSection($fallbackSection, $instructor, 'PRE_DEADLINE', 'RECOMMENDED');

        // Out of scope: other Dean, other department fallback, still pending
        // at Program Head, post-deadline route, and already approved.
        $this->addChangeRequestForSection($otherDeanSection, $instructor, 'PRE_DEADLINE', 'RECOMMENDED');
        $this->addChangeRequestForSection($otherDeptSection, $instructor, 'PRE_DEADLINE', 'RECOMMENDED');
        $this->addChangeRequestForSection($assignedSection, $instructor, 'PRE_DEADLINE', 'PENDING');
        $this->addChangeRequestForSection($assignedSection, $instructor, 'POST_DEADLINE', 'RECOMMENDED');
        $this->addChangeRequestForSection($assignedSection, $instructor, 'PRE_DEADLINE', 'APPROVED');

        $response = $this->dashboard($deanMain);

        $response->assertOk();
        $response->assertSeeText('College Dean dashboard');
        $response->assertSeeText('Pending approvals');
        $response->assertSeeText('DEAN-OK-ASSIGNED');
        $response->assertSeeText('DEAN-OK-FALLBACK');
        $response->assertSeeText('Open the College Dean approval queue');
        $response->assertDontSeeText('DEAN-LEAK-OTHER-DEAN');
        $response->assertDontSeeText('DEAN-LEAK-OTHER-DEPT');

        $summary = $this->dashboardSummary($response);
        $this->assertSame('college_dean', $summary['widget']);
        $this->assertSame(2, $summary['data']['pending_count']);
        $ids = array_map(static fn (object $row): int => (int) $row->change_request_id, $summary['data']['requests']->all());
        $this->assertSame([$inScopeAssigned, $inScopeFallback], $ids);
    }

    public function test_vpaa_dashboard_counts_only_pending_post_deadline_requests(): void
    {
        $instructor = $this->makeUser('INSTRUCTOR');
        $vpaa = $this->makeUser('VPAA');
        $departmentId = $this->makeDepartment();
        $termId = $this->makeTerm($instructor);

        $pendingPostSection = $this->makeSection(
            $departmentId,
            $termId,
            $this->makeSubject($departmentId, 'VPAA-OK-POST'),
            $instructor,
        );
        $pendingPreSection = $this->makeSection(
            $departmentId,
            $termId,
            $this->makeSubject($departmentId, 'VPAA-LEAK-PRE'),
            $instructor,
        );
        $recommendedPostSection = $this->makeSection(
            $departmentId,
            $termId,
            $this->makeSubject($departmentId, 'VPAA-LEAK-RECOMMENDED'),
            $instructor,
        );
        $approvedPostSection = $this->makeSection(
            $departmentId,
            $termId,
            $this->makeSubject($departmentId, 'VPAA-LEAK-APPROVED'),
            $instructor,
        );

        $inScope = $this->addChangeRequestForSection($pendingPostSection, $instructor, 'POST_DEADLINE', 'PENDING');
        $this->addChangeRequestForSection($pendingPreSection, $instructor, 'PRE_DEADLINE', 'PENDING');
        $this->addChangeRequestForSection($recommendedPostSection, $instructor, 'POST_DEADLINE', 'RECOMMENDED');
        $this->addChangeRequestForSection($approvedPostSection, $instructor, 'POST_DEADLINE', 'APPROVED');

        $response = $this->dashboard($vpaa);

        $response->assertOk();
        $response->assertSeeText('Post-deadline decisions');
        $response->assertSeeText('VPAA-OK-POST');
        $response->assertSeeText('Open the VPAA post-deadline queue');
        $response->assertDontSeeText('VPAA-LEAK-PRE');
        $response->assertDontSeeText('VPAA-LEAK-RECOMMENDED');
        $response->assertDontSeeText('VPAA-LEAK-APPROVED');

        $summary = $this->dashboardSummary($response);
        $this->assertSame('vpaa', $summary['widget']);
        $this->assertSame(1, $summary['data']['pending_count']);
        $ids = array_map(static fn (object $row): int => (int) $row->change_request_id, $summary['data']['requests']->all());
        $this->assertSame([$inScope], $ids);
    }

    public function test_approver_dashboards_render_empty_states_when_no_requests_are_in_scope(): void
    {
        $programHead = $this->makeUser('PROGRAM_HEAD');
        $collegeDean = $this->makeUser('COLLEGE_DEAN');
        $vpaa = $this->makeUser('VPAA');

        $phResponse = $this->dashboard($programHead);
        $phResponse->assertOk();
        $phResponse->assertSeeText('No pre-deadline change requests are awaiting your recommendation.');
        $this->assertSame(0, $this->dashboardSummary($phResponse)['data']['pending_count']);

        $deanResponse = $this->dashboard($collegeDean);
        $deanResponse->assertOk();
        $deanResponse->assertSeeText('No pre-deadline change requests are awaiting your approval.');
        $this->assertSame(0, $this->dashboardSummary($deanResponse)['data']['pending_count']);

        $vpaaResponse = $this->dashboard($vpaa);
        $vpaaResponse->assertOk();
        $vpaaResponse->assertSeeText('No post-deadline change requests are awaiting your decision.');
        $this->assertSame(0, $this->dashboardSummary($vpaaResponse)['data']['pending_count']);
    }

    public function test_registrar_dashboard_shows_application_and_slip_queues(): void
    {
        $registrar = $this->makeUser('REGISTRAR');
        $instructor = $this->makeUser('INSTRUCTOR');
        $departmentId = $this->makeDepartment();
        $termId = $this->makeTerm($instructor);
        $sectionId = $this->makeSection(
            $departmentId,
            $termId,
            $this->makeSubject($departmentId, 'REG-SUBJ-101'),
            $instructor,
        );

        $this->addChangeRequestForSection($sectionId, $instructor, 'PRE_DEADLINE', 'APPROVED');
        $this->addChangeRequestForSection($sectionId, $instructor, 'PRE_DEADLINE', 'APPLIED');
        $this->addChangeRequestForSection($sectionId, $instructor, 'PRE_DEADLINE', 'PENDING');

        $this->makeSlip($this->makeUser('STUDENT'), $termId, $registrar, 'VALID');
        $this->makeSlip($this->makeUser('STUDENT'), $termId, $registrar, 'VALID');
        $this->makeSlip($this->makeUser('STUDENT'), $termId, $registrar, 'SUPERSEDED');
        $this->makeSlip($this->makeUser('STUDENT'), $termId, $registrar, 'REVOKED');

        DB::table('ledger_head')->where('head_id', 1)->update(['last_sequence' => 7]);

        $response = $this->dashboard($registrar);

        $response->assertOk();
        $response->assertSeeText('Registrar dashboard');
        $response->assertSeeText('Approved corrections awaiting application');
        $response->assertSeeText('Valid grade slips');
        $response->assertSeeText('Superseded grade slips');
        $response->assertSeeText('Revoked grade slips');
        $response->assertSeeText('Open approved corrections for application');
        $response->assertSeeText('latest recorded ledger sequence: 7');
        $response->assertDontSeeText('No approved corrections are waiting to be applied.');
        $response->assertDontSeeText('No grade slips have been issued yet.');

        $summary = $this->dashboardSummary($response);
        $this->assertSame('registrar', $summary['widget']);
        $this->assertSame(1, $summary['data']['approved_count']);
        $this->assertSame(2, $summary['data']['valid_slip_count']);
        $this->assertSame(1, $summary['data']['superseded_slip_count']);
        $this->assertSame(1, $summary['data']['revoked_slip_count']);
        $this->assertSame(7, $summary['data']['ledger_sequence']);
    }

    public function test_registrar_dashboard_empty_state_renders(): void
    {
        $registrar = $this->makeUser('REGISTRAR');

        $response = $this->dashboard($registrar);

        $response->assertOk();
        $response->assertSeeText('No approved corrections are waiting to be applied.');
        $response->assertSeeText('No grade slips have been issued yet.');
        $response->assertSeeText('latest recorded ledger sequence: 0');
        $response->assertDontSeeText('Open approved corrections for application');

        $summary = $this->dashboardSummary($response);
        $this->assertSame(0, $summary['data']['approved_count']);
        $this->assertSame(0, $summary['data']['valid_slip_count']);
        $this->assertSame(0, $summary['data']['superseded_slip_count']);
        $this->assertSame(0, $summary['data']['revoked_slip_count']);
        $this->assertSame(0, $summary['data']['ledger_sequence']);
    }

    public function test_administrator_dashboard_shows_account_and_security_summary_without_grade_data(): void
    {
        $admin = $this->makeUser('ADMINISTRATOR');
        $this->makeUser('INSTRUCTOR', ['two_factor_confirmed_at' => null]);
        $this->makeUser('REGISTRAR');
        $this->makeUser('COLLEGE_DEAN', ['must_change_password' => 1]);
        $student = $this->makeUser('STUDENT');
        $this->makeUser('INSTRUCTOR', [
            'is_active' => 0,
            'two_factor_confirmed_at' => null,
            'must_change_password' => 1,
        ]);

        // Grade data must never surface on the administrator dashboard.
        $instructor = $this->makeUser('INSTRUCTOR');
        $departmentId = $this->makeDepartment();
        $termId = $this->makeTerm($instructor);
        $sectionId = $this->makeSection(
            $departmentId,
            $termId,
            $this->makeSubject($departmentId, 'ADMIN-SECRET-GRADE'),
            $instructor,
        );
        $enrollmentId = $this->makeEnrollment($sectionId, $student, $instructor);
        $this->makeEntry($enrollmentId, $instructor, 'SUBMITTED');

        $response = $this->dashboard($admin);

        $response->assertOk();
        $response->assertSeeText('Administrator dashboard');
        $response->assertSeeText('Active accounts');
        $response->assertSeeText('Inactive accounts');
        $response->assertSeeText('Awaiting first-login password change');
        $response->assertSeeText('Active staff without confirmed two-factor');
        $response->assertDontSeeText('No active accounts are pending a first-login password change.');
        $response->assertDontSeeText('Every active staff account has confirmed two-factor authentication.');
        $response->assertDontSeeText('ADMIN-SECRET-GRADE');

        $summary = $this->dashboardSummary($response);
        $this->assertSame('administrator', $summary['widget']);
        $this->assertSame(6, $summary['data']['active_account_count']);
        $this->assertSame(1, $summary['data']['inactive_account_count']);
        $this->assertSame(1, $summary['data']['pending_first_login_count']);
        $this->assertSame(1, $summary['data']['staff_without_totp_count']);
    }

    public function test_administrator_dashboard_empty_states_render_when_no_account_needs_attention(): void
    {
        $admin = $this->makeUser('ADMINISTRATOR');

        $response = $this->dashboard($admin);

        $response->assertOk();
        $response->assertSeeText('No active accounts are pending a first-login password change.');
        $response->assertSeeText('Every active staff account has confirmed two-factor authentication.');

        $summary = $this->dashboardSummary($response);
        $this->assertSame(1, $summary['data']['active_account_count']);
        $this->assertSame(0, $summary['data']['inactive_account_count']);
        $this->assertSame(0, $summary['data']['pending_first_login_count']);
        $this->assertSame(0, $summary['data']['staff_without_totp_count']);
    }

    public function test_auditor_dashboard_shows_read_only_audit_and_ledger_summary_and_empty_states(): void
    {
        $auditor = $this->makeUser('AUDITOR');

        $emptyResponse = $this->dashboard($auditor);
        $emptyResponse->assertOk();
        $emptyResponse->assertSeeText('Auditor dashboard');
        $emptyResponse->assertSeeText('No audit events have been recorded yet.');
        $emptyResponse->assertSeeText('No ledger events have been recorded yet.');
        $emptySummary = $this->dashboardSummary($emptyResponse);
        $this->assertSame(0, $emptySummary['data']['audit_event_count']);
        $this->assertSame(0, $emptySummary['data']['ledger_event_count']);
        $this->assertSame(0, $emptySummary['data']['ledger_sequence']);

        foreach ([1, 2] as $index) {
            DB::table('audit_logs')->insert([
                'actor_user_id' => $auditor->user_id,
                'event_category' => 'SECURITY',
                'event_name' => 'DASHBOARD_TEST_EVENT_'.$index,
                'result' => 'SUCCESS',
                'correlation_id' => DB::raw('NEWID()'),
            ]);
        }

        DB::statement(
            "INSERT INTO dbo.grade_ledger
                (sequence_no, event_id, event_type, aggregate_type, aggregate_id, actor_user_id, recorded_at_utc,
                 previous_hash, canonical_event_bytes, entry_hash, key_version)
             VALUES (1, NEWID(), 'GRADE_SUBMITTED', 'grade_entry', 1, ?, SYSUTCDATETIME(), NULL, 0x7B7D,
                     CONVERT(BINARY(32), ?, 1), 'v1')",
            [$auditor->user_id, '0x'.hash('sha256', 'ledger-event-1')]
        );
        DB::table('ledger_head')->where('head_id', 1)->update(['last_sequence' => 1]);

        $filledResponse = $this->dashboard($auditor);
        $filledResponse->assertOk();
        $filledResponse->assertSeeText('Recorded audit events');
        $filledResponse->assertSeeText('Recorded ledger events');
        $filledResponse->assertSeeText('Latest ledger sequence');
        $filledResponse->assertDontSeeText('No audit events have been recorded yet.');
        $filledResponse->assertDontSeeText('No ledger events have been recorded yet.');

        $filledSummary = $this->dashboardSummary($filledResponse);
        $this->assertSame(2, $filledSummary['data']['audit_event_count']);
        $this->assertSame(1, $filledSummary['data']['ledger_event_count']);
        $this->assertSame(1, $filledSummary['data']['ledger_sequence']);
    }

    public function test_student_dashboard_shows_only_own_submitted_grades_and_slips_never_drafts(): void
    {
        $instructor = $this->makeUser('INSTRUCTOR');
        $registrar = $this->makeUser('REGISTRAR');
        $student = $this->makeUser('STUDENT');
        $otherStudent = $this->makeUser('STUDENT');
        $departmentId = $this->makeDepartment();

        $ownTermId = $this->makeTerm($instructor, 'OWN-TERM-101');
        $draftTermId = $this->makeTerm($instructor, 'DRAFT-TERM-SECRET');
        $otherTermId = $this->makeTerm($instructor, 'OTHER-TERM-202');
        $otherSlipTermId = $this->makeTerm($instructor, 'OTHER-SLIP-TERM-303');

        $ownSectionId = $this->makeSection(
            $departmentId,
            $ownTermId,
            $this->makeSubject($departmentId, 'OWN-SUBMITTED-1'),
            $instructor,
            null,
            null,
            ['section_code' => 'OWN-SEC-1'],
        );
        $draftSectionId = $this->makeSection(
            $departmentId,
            $draftTermId,
            $this->makeSubject($departmentId, 'OWN-DRAFT-SECRET'),
            $instructor,
        );
        $otherSectionId = $this->makeSection(
            $departmentId,
            $otherTermId,
            $this->makeSubject($departmentId, 'OTHER-STUDENT-GRADE'),
            $instructor,
        );

        $ownEnrollmentId = $this->makeEnrollment($ownSectionId, $student, $instructor);
        $this->makeEntry($ownEnrollmentId, $instructor, 'SUBMITTED', [
            'percentage_raw' => '92.00000000',
            'percentage_normalized' => '92.0',
            'seait_grade' => '1.4',
        ]);

        $draftEnrollmentId = $this->makeEnrollment($draftSectionId, $student, $instructor);
        $this->makeEntry($draftEnrollmentId, $instructor, 'DRAFT');

        $otherEnrollmentId = $this->makeEnrollment($otherSectionId, $otherStudent, $instructor);
        $this->makeEntry($otherEnrollmentId, $instructor, 'SUBMITTED');

        $this->makeSlip($student, $ownTermId, $registrar, 'VALID');
        $this->makeSlip($otherStudent, $otherSlipTermId, $registrar, 'VALID');

        $response = $this->dashboard($student);

        $response->assertOk();
        $response->assertSeeText('Student dashboard');
        $response->assertSeeText($student->display_name);
        $response->assertSeeText('OWN-SUBMITTED-1');
        $response->assertSeeText('OWN-SEC-1');
        $response->assertSeeText('OWN-TERM-101');
        $response->assertSeeText('1.4');
        $response->assertSeeText('VALID');
        $response->assertDontSeeText('OWN-DRAFT-SECRET');
        $response->assertDontSeeText('DRAFT-TERM-SECRET');
        $response->assertDontSeeText('OTHER-STUDENT-GRADE');
        $response->assertDontSeeText('OTHER-TERM-202');
        $response->assertDontSeeText('OTHER-SLIP-TERM-303');
        $response->assertDontSeeText('DRAFT');

        $summary = $this->dashboardSummary($response);
        $this->assertSame('student', $summary['widget']);
        $this->assertSame(1, $summary['data']['grade_count']);
        $this->assertSame(1, $summary['data']['slip_count']);
    }

    public function test_student_dashboard_empty_state_never_mentions_drafts(): void
    {
        $instructor = $this->makeUser('INSTRUCTOR');
        $student = $this->makeUser('STUDENT');
        $departmentId = $this->makeDepartment();
        $termId = $this->makeTerm($instructor);
        $sectionId = $this->makeSection(
            $departmentId,
            $termId,
            $this->makeSubject($departmentId, 'DRAFT-ONLY-SECRET'),
            $instructor,
        );
        $enrollmentId = $this->makeEnrollment($sectionId, $student, $instructor);
        $this->makeEntry($enrollmentId, $instructor, 'DRAFT');

        $response = $this->dashboard($student);

        $response->assertOk();
        $response->assertSeeText('No submitted grades are available yet.');
        $response->assertSeeText('No grade slips have been issued to you yet.');
        $response->assertDontSeeText('DRAFT-ONLY-SECRET');
        $response->assertDontSeeText('DRAFT');

        $summary = $this->dashboardSummary($response);
        $this->assertSame(0, $summary['data']['grade_count']);
        $this->assertSame(0, $summary['data']['slip_count']);
    }
}
