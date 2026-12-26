<?php

namespace Tests\Feature\Security;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class WorkflowUxTest extends TestCase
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

    private function makeTerm(User $creator): int
    {
        return (int) DB::table('academic_terms')->insertGetId([
            'term_code' => 'T'.substr(uniqid(), -7),
            'academic_year' => '2026-2027',
            'semester_name' => 'First Semester',
            'starts_on' => '2026-08-17',
            'ends_on' => '2026-12-18',
            'term_status' => 'ACTIVE',
            'created_by' => $creator->user_id,
        ]);
    }

    private function makeSubject(int $departmentId): int
    {
        return (int) DB::table('subjects')->insertGetId([
            'department_id' => $departmentId,
            'subject_code' => 'S'.substr(uniqid(), -7),
            'subject_title' => 'Synthetic Subject',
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
            'reason_text' => 'Synthetic correction reason for workflow UX tests.',
            'request_status' => $status,
            'requested_at_utc' => now('UTC')->format('Y-m-d H:i:s'),
        ]);
    }

    /**
     * @return array{0: User, 1: int, 2: int}
     */
    private function addRequestToSection(User $instructor, int $sectionId, string $route, string $status, array $studentAttributes = []): array
    {
        $student = $this->makeUser('STUDENT', $studentAttributes);
        $enrollmentId = $this->makeEnrollment($sectionId, $student, $instructor);
        $entryId = $this->makeEntry($enrollmentId, $instructor);
        $requestId = $this->makeChangeRequest($instructor, $entryId, $route, $status);

        return [$student, $requestId, $entryId];
    }

    private function makeSlip(User $student, int $termId, User $issuer, string $status = 'VALID'): int
    {
        $rows = DB::select(
            "INSERT INTO dbo.grade_slips
                (student_user_id, term_id, version_no, snapshot_bytes, snapshot_hash, signature, signing_key_version,
                 verification_token_hash, slip_status, issued_by, issued_at_utc)
             OUTPUT INSERTED.grade_slip_id AS grade_slip_id
             VALUES (?, ?, 1, CONVERT(VARBINARY(MAX), ?), CONVERT(BINARY(32), ?, 1), CONVERT(BINARY(32), ?, 1), 'v1',
                     CONVERT(BINARY(32), ?, 1), ?, ?, SYSUTCDATETIME())",
            [
                $student->user_id,
                $termId,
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

    private function makeActiveFormula(int $sectionId, User $instructor): void
    {
        $definition = [
            'formula_type' => 'WEIGHTED_COMPONENTS',
            'version' => 1,
            'calculation_precision' => 'DECIMAL_FIXED_SCALE_8',
            'components' => [
                ['code' => 'FINAL', 'label' => 'Final Grade', 'maximum_score' => '100', 'weight_percent' => '100'],
            ],
        ];

        DB::statement(
            'INSERT INTO dbo.grade_formula_versions
                (section_id, version_no, formula_name, definition_json, definition_hash, created_by, effective_at_utc, is_active)
             VALUES (?, ?, ?, ?, CONVERT(BINARY(32), ?, 1), ?, ?, ?)',
            [$sectionId, 1, 'Single final component', json_encode($definition), '0x'.str_repeat('11', 32), $instructor->user_id, '2026-08-17 00:00:00', 1]
        );
    }

    private function getAs(User $user, string $uri): TestResponse
    {
        return $this->actingAs($user)->withSession($this->activeSession())->get($uri);
    }

    public function test_queue_has_no_inline_decision_forms_and_review_screen_hosts_the_decision_form(): void
    {
        $instructor = $this->makeUser('INSTRUCTOR');
        $programHead = $this->makeUser('PROGRAM_HEAD');
        $departmentId = $this->makeDepartment();
        $termId = $this->makeTerm($instructor);
        $subjectId = $this->makeSubject($departmentId);
        $sectionId = $this->makeSection($departmentId, $termId, $subjectId, $instructor, $programHead);

        [$student, $pendingId] = $this->addRequestToSection($instructor, $sectionId, 'PRE_DEADLINE', 'PENDING');
        [, $recommendedId] = $this->addRequestToSection($instructor, $sectionId, 'PRE_DEADLINE', 'RECOMMENDED');

        $queue = $this->getAs($programHead, '/changes/queues/program-head');
        $queue->assertOk();
        $queue->assertSeeText('Review request');
        $queue->assertSee(route('changes.show', $pendingId), false);
        $queue->assertDontSee('name="decision"', false);
        $queue->assertDontSee('name="decision_reason"', false);
        $queue->assertDontSee('name="totp_code"', false);
        $queue->assertDontSeeText('Record decision');

        $review = $this->getAs($programHead, '/changes/'.$pendingId);
        $review->assertOk();
        $review->assertSeeText('Record your decision');
        $review->assertSee('name="decision"', false);
        $review->assertSee('name="decision_reason"', false);
        $review->assertSee('name="totp_code"', false);
        $review->assertSee(route('changes.program-head-decision', $pendingId), false);
        $review->assertSeeText('Recommend');
        $review->assertSeeText('Reject');
        $review->assertDontSeeText('RECOMMEND');
        $review->assertDontSeeText('REJECT');

        // A request already at the next stage does not offer this role a decision form.
        $pastStage = $this->getAs($programHead, '/changes/'.$recommendedId);
        $pastStage->assertOk();
        $pastStage->assertDontSee('name="decision"', false);
        $pastStage->assertDontSeeText('Record your decision');
    }

    public function test_program_head_views_mask_student_references_while_other_approvers_see_the_full_reference(): void
    {
        $instructor = $this->makeUser('INSTRUCTOR');
        $programHead = $this->makeUser('PROGRAM_HEAD');
        $collegeDean = $this->makeUser('COLLEGE_DEAN');
        $departmentId = $this->makeDepartment();
        $termId = $this->makeTerm($instructor);
        $subjectId = $this->makeSubject($departmentId);
        $sectionId = $this->makeSection($departmentId, $termId, $subjectId, $instructor, $programHead, $collegeDean);

        $studentAttributes = [
            'display_name' => 'Synthetic Masked Student',
            'student_number' => '2026-55555',
        ];

        [, $pendingId] = $this->addRequestToSection($instructor, $sectionId, 'PRE_DEADLINE', 'PENDING', $studentAttributes);
        [, $recommendedId] = $this->addRequestToSection($instructor, $sectionId, 'PRE_DEADLINE', 'RECOMMENDED', [
            'display_name' => 'Synthetic Masked Student',
            'student_number' => '2026-55556',
        ]);

        $maskedName = 'S*** M*** S***';
        $maskedNumber = '********55';

        foreach ([
            '/changes/queues/program-head',
            '/changes/'.$pendingId,
            '/dashboard',
        ] as $uri) {
            $response = $this->getAs($programHead, $uri);
            $response->assertOk();
            $response->assertSeeText($maskedName);
            $response->assertSeeText($maskedNumber);
            $response->assertDontSeeText('Synthetic Masked Student');
            $response->assertDontSeeText('2026-55555');
        }

        // College Dean view keeps the full reference for the review step.
        $deanQueue = $this->getAs($collegeDean, '/changes/queues/college-dean');
        $deanQueue->assertOk();
        $deanQueue->assertSeeText('Synthetic Masked Student');
        $deanQueue->assertSeeText('2026-55556');

        $deanDetail = $this->getAs($collegeDean, '/changes/'.$recommendedId);
        $deanDetail->assertOk();
        $deanDetail->assertSeeText('Synthetic Masked Student');
        $deanDetail->assertSeeText('2026-55556');
        $deanDetail->assertSeeText('Record your decision');
    }

    public function test_gradebook_attestation_is_separated_into_its_own_review_screen(): void
    {
        $instructor = $this->makeUser('INSTRUCTOR');
        $otherInstructor = $this->makeUser('INSTRUCTOR');
        $departmentId = $this->makeDepartment();
        $termId = $this->makeTerm($instructor);
        $subjectId = $this->makeSubject($departmentId);
        $sectionId = $this->makeSection($departmentId, $termId, $subjectId, $instructor, null, null, [
            'section_code' => 'SEC-ATTEST-1',
        ]);
        $this->makeActiveFormula($sectionId, $instructor);

        $draftStudent = $this->makeUser('STUDENT');
        $draftEnrollment = $this->makeEnrollment($sectionId, $draftStudent, $instructor);
        $this->makeEntry($draftEnrollment, $instructor, 'DRAFT');

        $missingStudent = $this->makeUser('STUDENT');
        $this->makeEnrollment($sectionId, $missingStudent, $instructor);

        $gradebook = $this->getAs($instructor, '/instructor/sections/'.$sectionId.'/gradebook');
        $gradebook->assertOk();
        $gradebook->assertSeeText('Review and submit grade sheet');
        $gradebook->assertSee(route('instructor.sections.submit.review', $sectionId), false);
        $gradebook->assertDontSee('name="attestation"', false);
        $gradebook->assertDontSee('name="totp_code"', false);
        $gradebook->assertDontSeeText('Submit and lock grades');

        $review = $this->getAs($instructor, '/instructor/sections/'.$sectionId.'/submit');
        $review->assertOk();
        $review->assertSeeText('Review and attest grade sheet');
        $review->assertSeeText('Missing entries');
        $review->assertSeeText('Draft entries');
        $review->assertSeeText('SEC-ATTEST-1');
        $review->assertSeeText($draftStudent->display_name);
        $review->assertSeeText($missingStudent->display_name);
        $review->assertSeeText('Not started');
        $review->assertSee('name="attestation"', false);
        $review->assertSee('name="totp_code"', false);
        $review->assertSee(route('instructor.sections.submit', $sectionId), false);
        $review->assertSeeText('Submit and lock grades');

        $forbidden = $this->getAs($otherInstructor, '/instructor/sections/'.$sectionId.'/submit');
        $forbidden->assertForbidden();
    }

    public function test_passkey_forms_carry_action_markers_and_pending_state_is_a_single_guided_flow(): void
    {
        $registrar = $this->makeUser('REGISTRAR');
        $instructor = $this->makeUser('INSTRUCTOR');
        $student = $this->makeUser('STUDENT');
        $departmentId = $this->makeDepartment();
        $termId = $this->makeTerm($instructor);
        $subjectId = $this->makeSubject($departmentId);
        $sectionId = $this->makeSection($departmentId, $termId, $subjectId, $instructor);
        $enrollmentId = $this->makeEnrollment($sectionId, $student, $instructor);
        $entryId = $this->makeEntry($enrollmentId, $instructor);
        $approvedId = $this->makeChangeRequest($instructor, $entryId, 'PRE_DEADLINE', 'APPROVED');
        $slipId = $this->makeSlip($student, $termId, $registrar);

        $approvedPage = $this->getAs($registrar, '/registrar/changes/approved-for-application');
        $approvedPage->assertOk();
        $approvedPage->assertSeeText('Passkey step-up verification');
        $approvedPage->assertSeeText('Verify passkey');
        $approvedPage->assertSee('data-passkey-protected-form', false);
        $approvedPage->assertSee('data-passkey-action="registrar.apply_grade_change"', false);
        $approvedPage->assertSee('data-passkey-target="'.$approvedId.'"', false);
        $approvedPage->assertSee('data-confirm-options-url', false);

        $slipsPage = $this->getAs($registrar, '/registrar/slips');
        $slipsPage->assertOk();
        $slipsPage->assertSeeText('Passkey step-up verification');
        $slipsPage->assertSeeText('Verify passkey');
        $slipsPage->assertSee('data-passkey-protected-form', false);
        $slipsPage->assertSee('data-passkey-action="registrar.revoke_slip"', false);
        $slipsPage->assertSee('data-passkey-target="'.$slipId.'"', false);

        // Starting the protected action establishes the pending step-up and
        // preserves the reason, so the page can guide a single clear flow.
        $started = $this->actingAs($registrar)->withSession($this->activeSession())
            ->from('/registrar/slips')
            ->post('/registrar/slips/'.$slipId.'/revoke', ['reason' => 'Synthetic lost slip']);

        $started->assertRedirect('/registrar/slips');
        $started->assertSessionHasErrors('passkey');
        $started->assertSessionHas('passkey.step_up');

        $pendingPage = $this->getAs($registrar, '/registrar/slips');
        $pendingPage->assertOk();
        $pendingPage->assertSeeText('Step 2 of 3');
        $pendingPage->assertSee('data-pending-action="registrar.revoke_slip"', false);
        $pendingPage->assertSee('data-pending-target="'.$slipId.'"', false);
        $pendingPage->assertSee('value="Synthetic lost slip"', false);
        $pendingPage->assertSeeText('automatically');

        $script = (string) file_get_contents(public_path('js/passkey-ceremony.js'));
        $this->assertStringContainsString('data-passkey-protected-form', $script);
        $this->assertStringContainsString('data-passkey-resume', $script);
        $this->assertStringContainsString('data-pending-action', $script);
    }

    public function test_unassigned_approver_queue_rows_are_labelled_and_have_no_blocked_review_action(): void
    {
        $departmentId = $this->makeDepartment();
        $instructor = $this->makeUser('INSTRUCTOR');
        $programHead = $this->makeUser('PROGRAM_HEAD', ['department_id' => $departmentId]);
        $collegeDean = $this->makeUser('COLLEGE_DEAN', ['department_id' => $departmentId]);
        $termId = $this->makeTerm($instructor);
        $subjectId = $this->makeSubject($departmentId);

        $assignedSection = $this->makeSection($departmentId, $termId, $subjectId, $instructor, $programHead, $collegeDean);
        $unassignedPhSection = $this->makeSection($departmentId, $termId, $subjectId, $instructor, null, $collegeDean);
        $unassignedDeanSection = $this->makeSection($departmentId, $termId, $subjectId, $instructor, $programHead, null);

        [, $assignedPhRequestId] = $this->addRequestToSection($instructor, $assignedSection, 'PRE_DEADLINE', 'PENDING');
        [, $unassignedPhRequestId] = $this->addRequestToSection($instructor, $unassignedPhSection, 'PRE_DEADLINE', 'PENDING');
        [, $assignedDeanRequestId] = $this->addRequestToSection($instructor, $assignedSection, 'PRE_DEADLINE', 'RECOMMENDED');
        [, $unassignedDeanRequestId] = $this->addRequestToSection($instructor, $unassignedDeanSection, 'PRE_DEADLINE', 'RECOMMENDED');

        $phQueue = $this->getAs($programHead, '/changes/queues/program-head');
        $phQueue->assertOk();
        $phQueue->assertSeeText('Unassigned approver');
        $phQueue->assertSeeText('Registrar');
        $phQueue->assertSeeText('Administrator');
        $phQueue->assertSee('#'.$unassignedPhRequestId);
        $phQueue->assertSee(route('changes.show', $assignedPhRequestId), false);
        $phQueue->assertDontSee(route('changes.show', $unassignedPhRequestId), false);

        // Fail-closed access is unchanged: the unassigned review screen still 403s.
        $this->getAs($programHead, '/changes/'.$unassignedPhRequestId)->assertForbidden();

        $phDashboard = $this->getAs($programHead, '/dashboard');
        $phDashboard->assertOk();
        $phDashboard->assertSeeText('Unassigned approver');
        $phDashboard->assertSeeText('Registrar');
        $phDashboard->assertSeeText('Administrator');
        $phDashboard->assertSee(route('changes.show', $assignedPhRequestId), false);
        $phDashboard->assertDontSee(route('changes.show', $unassignedPhRequestId), false);

        $deanQueue = $this->getAs($collegeDean, '/changes/queues/college-dean');
        $deanQueue->assertOk();
        $deanQueue->assertSeeText('Unassigned approver');
        $deanQueue->assertSeeText('Registrar');
        $deanQueue->assertSeeText('Administrator');
        $deanQueue->assertSee(route('changes.show', $assignedDeanRequestId), false);
        $deanQueue->assertDontSee(route('changes.show', $unassignedDeanRequestId), false);

        $this->getAs($collegeDean, '/changes/'.$unassignedDeanRequestId)->assertForbidden();
    }

    public function test_admin_mfa_reset_form_carries_passkey_action_marker(): void
    {
        $admin = $this->makeUser('ADMINISTRATOR');
        $target = $this->makeUser('STUDENT');

        $page = $this->getAs($admin, '/admin/users/'.$target->user_id);
        $page->assertOk();
        $page->assertSeeText('Passkey step-up verification');
        $page->assertSee('data-passkey-protected-form', false);
        $page->assertSee('data-passkey-action="admin.mfa_reset"', false);
        $page->assertSee('data-passkey-target="'.$target->user_id.'"', false);
    }
}
