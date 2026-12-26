<?php

namespace Tests\Feature\Security;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class StatusPresentationTest extends TestCase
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
        array $overrides = [],
    ): int {
        return (int) DB::table('class_sections')->insertGetId(array_merge([
            'term_id' => $termId,
            'subject_id' => $subjectId,
            'department_id' => $departmentId,
            'section_code' => 'SEC'.substr(uniqid(), -7),
            'instructor_user_id' => $instructor->user_id,
            'program_head_user_id' => $programHead?->user_id,
            'college_dean_user_id' => null,
            'grade_submission_deadline_utc' => now('UTC')->addDays(30)->format('Y-m-d H:i:s'),
            'late_change_cutoff_utc' => now('UTC')->addDays(44)->format('Y-m-d H:i:s'),
            'section_status' => 'OPEN',
            'created_by' => $instructor->user_id,
        ], $overrides));
    }

    private function makeEnrollment(int $sectionId, User $student, User $actor, string $status = 'ENROLLED'): int
    {
        return (int) DB::table('enrollments')->insertGetId([
            'section_id' => $sectionId,
            'student_user_id' => $student->user_id,
            'enrollment_status' => $status,
            'created_by' => $actor->user_id,
        ]);
    }

    private function makeSubmittedEntry(int $enrollmentId, User $instructor): int
    {
        return (int) DB::table('grade_entries')->insertGetId([
            'enrollment_id' => $enrollmentId,
            'entry_state' => 'SUBMITTED',
            'mark_type' => 'NUMERIC',
            'percentage_raw' => '89.00000000',
            'percentage_normalized' => '89.0',
            'seait_grade' => '1.9',
            'submitted_by' => $instructor->user_id,
            'submitted_at_utc' => now('UTC')->format('Y-m-d H:i:s'),
        ]);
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
            'reason_text' => 'Synthetic correction reason for presentation tests.',
            'request_status' => $status,
            'requested_at_utc' => now('UTC')->format('Y-m-d H:i:s'),
        ]);
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function addRequestToSection(User $instructor, int $sectionId, string $route, string $status): array
    {
        $student = $this->makeUser('STUDENT');
        $enrollmentId = $this->makeEnrollment($sectionId, $student, $instructor);
        $entryId = $this->makeSubmittedEntry($enrollmentId, $instructor);
        $requestId = $this->makeChangeRequest($instructor, $entryId, $route, $status);

        return [$requestId, $entryId];
    }

    private function makeSlip(User $student, int $termId, User $issuer, string $status): int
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

    private function getAs(User $user, string $uri): TestResponse
    {
        return $this->actingAs($user)->withSession($this->activeSession())->get($uri);
    }

    public function test_admin_views_render_human_labels_and_danger_confirmation_for_mfa_reset(): void
    {
        $admin = $this->makeUser('ADMINISTRATOR');
        $instructor = $this->makeUser('INSTRUCTOR', ['must_change_password' => 1]);
        $this->makeUser('STUDENT', ['is_active' => 0]);

        $index = $this->getAs($admin, '/admin/users');
        $index->assertOk();
        $index->assertSee('class="badge', false);
        $index->assertSee('>Instructor</span>', false);
        $index->assertSee('>Administrator</span>', false);
        $index->assertSee('>Student</span>', false);
        $index->assertSeeText('Active');
        $index->assertSeeText('Inactive');
        $index->assertSeeText('Password change required');
        $index->assertSeeText('No password change required');
        $index->assertDontSeeText('INSTRUCTOR');
        $index->assertDontSeeText('ADMINISTRATOR');
        $index->assertDontSeeText('STUDENT');

        $show = $this->getAs($admin, '/admin/users/'.$instructor->user_id);
        $show->assertOk();
        $show->assertSee('class="badge', false);
        $show->assertSeeText('Instructor');
        $show->assertSeeText('Active');
        $show->assertSeeText('Password change required');
        $show->assertDontSeeText('INSTRUCTOR');
        $show->assertSee('data-confirm="Reset MFA for this user?', false);
        $show->assertSee('class="button-danger"', false);
        $show->assertSeeText('Reset user MFA');

        $create = $this->getAs($admin, '/admin/users/create');
        $create->assertOk();
        $create->assertSeeText('Program Head');
        $create->assertSeeText('Vice President for Academic Affairs');
        $create->assertDontSeeText('PROGRAM_HEAD');
        $create->assertDontSeeText('COLLEGE_DEAN');
        $create->assertDontSeeText('VPAA');
    }

    public function test_change_queue_and_request_detail_render_human_labels_without_raw_enums(): void
    {
        $instructor = $this->makeUser('INSTRUCTOR');
        $programHead = $this->makeUser('PROGRAM_HEAD');
        $departmentId = $this->makeDepartment();
        $termId = $this->makeTerm($instructor);
        $subjectId = $this->makeSubject($departmentId);
        $sectionId = $this->makeSection($departmentId, $termId, $subjectId, $instructor, $programHead);

        [$pendingId] = $this->addRequestToSection($instructor, $sectionId, 'PRE_DEADLINE', 'PENDING');
        [$recommendedId] = $this->addRequestToSection($instructor, $sectionId, 'PRE_DEADLINE', 'RECOMMENDED');

        DB::table('grade_change_approvals')->insert([
            'change_request_id' => $recommendedId,
            'step_no' => 1,
            'required_role_code' => 'PROGRAM_HEAD',
            'decision' => 'RECOMMEND',
            'decided_by' => $programHead->user_id,
            'approver_person_key' => $programHead->person_key,
            'decision_reason' => 'Synthetic recommendation.',
            'decided_at_utc' => now('UTC')->format('Y-m-d H:i:s'),
        ]);

        $queue = $this->getAs($programHead, '/changes/queues/program-head');
        $queue->assertOk();
        $queue->assertSee('class="badge', false);
        $queue->assertSeeText('Pre-deadline');
        $queue->assertSeeText('Pending');
        $queue->assertSeeText('Numeric');
        $queue->assertSeeText('Review request');
        $queue->assertSeeText('#'.$pendingId);
        $queue->assertDontSeeText('PRE_DEADLINE');
        $queue->assertDontSeeText('PENDING');
        $queue->assertDontSeeText('NUMERIC');
        $queue->assertDontSeeText('RECOMMEND');
        $queue->assertDontSeeText('REJECT');

        $pendingReview = $this->getAs($programHead, '/changes/'.$pendingId);
        $pendingReview->assertOk();
        $pendingReview->assertSeeText('Record your decision');
        $pendingReview->assertSeeText('Recommend');
        $pendingReview->assertSeeText('Reject');
        $pendingReview->assertDontSeeText('RECOMMEND');
        $pendingReview->assertDontSeeText('REJECT');

        $detail = $this->getAs($programHead, '/changes/'.$recommendedId);
        $detail->assertOk();
        $detail->assertSee('class="badge', false);
        $detail->assertSeeText('Pre-deadline');
        $detail->assertSeeText('Recommended');
        $detail->assertSeeText('Numeric');
        $detail->assertSeeText('Program Head');
        $detail->assertSeeText('Computation error');
        $detail->assertDontSeeText('PRE_DEADLINE');
        $detail->assertDontSeeText('RECOMMENDED');
        $detail->assertDontSeeText('NUMERIC');
        $detail->assertDontSeeText('PROGRAM_HEAD');
        $detail->assertDontSeeText('RECOMMEND');
        $detail->assertDontSeeText('COMPUTATION_ERROR');
    }

    public function test_registrar_views_render_badges_and_danger_confirmation_for_revoke(): void
    {
        $registrar = $this->makeUser('REGISTRAR');
        $instructor = $this->makeUser('INSTRUCTOR');
        $student = $this->makeUser('STUDENT');
        $departmentId = $this->makeDepartment();
        $termId = $this->makeTerm($instructor);
        $subjectId = $this->makeSubject($departmentId);
        $sectionId = $this->makeSection($departmentId, $termId, $subjectId, $instructor, null, [
            'section_code' => 'SEC-BADGE-1',
            'section_status' => 'OPEN',
        ]);
        $this->makeEnrollment($sectionId, $student, $instructor, 'ENROLLED');
        $incStudent = $this->makeUser('STUDENT');
        $incEnrollmentId = $this->makeEnrollment($sectionId, $incStudent, $instructor, 'ENROLLED');
        DB::table('grade_entries')->insert([
            'enrollment_id' => $incEnrollmentId,
            'entry_state' => 'SUBMITTED',
            'mark_type' => 'INC',
            'percentage_raw' => null,
            'percentage_normalized' => null,
            'seait_grade' => null,
            'submitted_by' => $instructor->user_id,
            'submitted_at_utc' => now('UTC')->format('Y-m-d H:i:s'),
        ]);
        $this->makeSlip($this->makeUser('STUDENT'), $termId, $registrar, 'VALID');
        $this->makeSlip($this->makeUser('STUDENT'), $termId, $registrar, 'REVOKED');

        // Registrar approved-corrections queue with a pending-to-apply request.
        $approvedStudent = $this->makeUser('STUDENT');
        $approvedEnrollment = $this->makeEnrollment($sectionId, $approvedStudent, $instructor);
        $approvedEntry = $this->makeSubmittedEntry($approvedEnrollment, $instructor);
        $this->makeChangeRequest($instructor, $approvedEntry, 'PRE_DEADLINE', 'APPROVED');

        $slips = $this->getAs($registrar, '/registrar/slips');
        $slips->assertOk();
        $slips->assertSee('class="badge badge--success"', false);
        $slips->assertSee('>Valid</span>', false);
        $slips->assertSee('>Revoked</span>', false);
        $slips->assertDontSeeText('VALID');
        $slips->assertDontSeeText('REVOKED');
        $slips->assertSee('data-confirm="Revoke this grade slip?', false);
        $slips->assertSee('class="button-danger"', false);
        $slips->assertSeeText('Revoke');

        $approved = $this->getAs($registrar, '/registrar/changes/approved-for-application');
        $approved->assertOk();
        $approved->assertSee('class="badge', false);
        $approved->assertSeeText('Pre-deadline');
        $approved->assertSeeText('Numeric');
        $approved->assertDontSeeText('PRE_DEADLINE');
        $approved->assertDontSeeText('NUMERIC');

        $sections = $this->getAs($registrar, '/registrar/sections');
        $sections->assertOk();
        $sections->assertSee('class="badge badge--success"', false);
        $sections->assertSeeText('SEC-BADGE-1');
        $sections->assertDontSeeText('OPEN');

        $terms = $this->getAs($registrar, '/registrar/terms');
        $terms->assertOk();
        $terms->assertSee('class="badge badge--success"', false);
        $terms->assertSee('>Active</span>', false);
        $terms->assertDontSeeText('ACTIVE');

        $roster = $this->getAs($registrar, '/registrar/sections/'.$sectionId.'/enrollments');
        $roster->assertOk();
        $roster->assertSee('class="badge badge--success"', false);
        $roster->assertSee('>Enrolled</span>', false);
        $roster->assertDontSeeText('ENROLLED');

        $departments = $this->getAs($registrar, '/registrar/departments');
        $departments->assertOk();
        $departments->assertSee('class="badge badge--success"', false);
        $departments->assertSee('>Active</span>', false);

        $tracker = $this->getAs($registrar, '/registrar/deadlines');
        $tracker->assertOk();
        $tracker->assertSee('class="badge', false);
        $tracker->assertSee('>Open</span>', false);
        $tracker->assertSee('>Submitted</span>', false);
        $tracker->assertDontSeeText('OPEN');
        $tracker->assertDontSeeText('SUBMITTED');
    }

    public function test_security_events_and_account_security_render_human_labels_and_confirmations(): void
    {
        $auditor = $this->makeUser('AUDITOR');
        $registrar = $this->makeUser('REGISTRAR');

        DB::table('audit_logs')->insert([
            'actor_user_id' => $auditor->user_id,
            'event_category' => 'SECURITY',
            'event_name' => 'SYNTHETIC_PROBE_EVENT',
            'target_type' => 'users',
            'target_id' => '1',
            'result' => 'SUCCESS',
            'ip_address' => '192.168.10.55',
            'correlation_id' => DB::raw('NEWID()'),
            'occurred_at_utc' => now('UTC')->format('Y-m-d H:i:s'),
        ]);

        $events = $this->getAs($auditor, '/auditor/security-events');
        $events->assertOk();
        $events->assertSee('class="badge', false);
        $events->assertSee('>Security</span>', false);
        $events->assertSeeText('Synthetic probe event');
        $events->assertSee('>User</span>', false);
        $events->assertSee('>Success</span>', false);
        $events->assertDontSeeText('SYNTHETIC_PROBE_EVENT');
        $events->assertDontSeeText('SECURITY');
        $events->assertDontSeeText('SUCCESS');
        $events->assertDontSeeText('192.168.10.55');

        $profile = $this->getAs($auditor, '/profile/security');
        $profile->assertOk();
        $profile->assertSee('>Auditor</span>', false);
        $profile->assertDontSeeText('AUDITOR');
        $profile->assertSee('data-confirm="Rotate recovery codes?', false);
        $profile->assertSee('class="button-danger"', false);

        DB::table('passkeys')->insert([
            'user_id' => $registrar->user_id,
            'name' => 'Synthetic key',
            'credential_id' => 'cred-'.substr(uniqid(), -8),
            'credential' => json_encode(['id' => 'synthetic']),
            'created_at' => now('UTC'),
            'updated_at' => now('UTC'),
        ]);

        $registrarProfile = $this->getAs($registrar, '/profile/security');
        $registrarProfile->assertOk();
        $registrarProfile->assertSeeText('Registrar');
        $registrarProfile->assertDontSeeText('REGISTRAR');
        $registrarProfile->assertSee('data-confirm="Remove this passkey?', false);
        $registrarProfile->assertSeeText('Remove');
    }

    public function test_navigation_marks_the_current_page_and_provides_a_skip_link(): void
    {
        $registrar = $this->makeUser('REGISTRAR');
        $admin = $this->makeUser('ADMINISTRATOR');

        $slips = $this->getAs($registrar, '/registrar/slips');
        $slips->assertOk();
        $slips->assertSee('class="skip-link" href="#main-content"', false);
        $slips->assertSeeText('Skip to main content');
        $slips->assertSee('id="main-content"', false);
        $slips->assertSee('aria-current="page"', false);
        $this->assertSame(1, substr_count($slips->getContent(), 'aria-current="page"'));
        $this->assertMatchesRegularExpression(
            '#<a href="'.preg_quote(route('registrar.slips.index'), '#').'"\s+aria-current="page">Grade slips</a>#',
            $slips->getContent()
        );
        $this->assertDoesNotMatchRegularExpression(
            '#<a href="'.preg_quote(route('dashboard'), '#').'"\s+aria-current="page"#',
            $slips->getContent()
        );

        $users = $this->getAs($admin, '/admin/users');
        $users->assertOk();
        $this->assertSame(1, substr_count($users->getContent(), 'aria-current="page"'));
        $this->assertMatchesRegularExpression(
            '#<a href="'.preg_quote(route('admin.users.index'), '#').'"\s+aria-current="page">Users</a>#',
            $users->getContent()
        );
    }
}
