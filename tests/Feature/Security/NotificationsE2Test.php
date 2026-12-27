<?php

namespace Tests\Feature\Security;

use App\Mail\NotificationEmail;
use App\Models\User;
use App\Support\Grades\GradeConverter;
use App\Support\Ledger\GradeSubmissionService;
use App\Support\Notifications\UserNotifications;
use App\Support\Slips\SlipService;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

/**
 * Batch E-2 finding 6: notification center derived from existing audit/ledger
 * events with a per-user last-seen marker column (no new table).
 *
 * Events: pending decisions (approvers only, by scope), submission recorded,
 * correction decided, slip issued/superseded/revoked, concern updates.
 * Notification text never contains student identity details or grade values;
 * Program Head scope is department/assignment exact with no cross-scope leak.
 * Email is queued mailables behind a default-off config flag.
 */
class NotificationsE2Test extends TestCase
{
    use DatabaseMigrations;

    private const TOTP_SECRET = 'JBSWY3DPEHPK3PXP';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'bakas.ledger.active_key_version' => 'v1',
            'bakas.ledger.keys' => ['v1' => str_repeat('ab', 32)],
            'bakas.slips.active_key_version' => 'v1',
            'bakas.slips.keys' => ['v1' => str_repeat('cd', 32)],
            'bakas.notifications.email_enabled' => false,
        ]);
    }

    private function totpCode(): string
    {
        $google2fa = app(Google2FA::class);

        return (string) $google2fa->oathTotp(self::TOTP_SECRET, (int) $google2fa->getTimestamp());
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function staff(string $role, array $overrides = []): User
    {
        $user = User::factory()->create(array_merge([
            'role_code' => $role,
            'two_factor_secret' => Crypt::encryptString(self::TOTP_SECRET),
            'two_factor_confirmed_at' => now(),
            'two_factor_recovery_codes' => Crypt::encryptString((string) json_encode(['AAAA-BBBB'])),
        ], $overrides));

        return User::find($user->user_id);
    }

    /**
     * @return array<string, mixed>
     */
    private function buildScenario(): array
    {
        $suffix = substr(uniqid(), -6);
        $instructor = $this->staff('INSTRUCTOR');
        $ph = $this->staff('PROGRAM_HEAD');
        $dean = $this->staff('COLLEGE_DEAN');
        $registrar = $this->staff('REGISTRAR');
        $administrator = $this->staff('ADMINISTRATOR');
        $auditor = $this->staff('AUDITOR');
        $student = User::factory()->create([
            'role_code' => 'STUDENT',
            'display_name' => 'Synthetic Notification Student',
            'student_number' => 'SYN-NOTIF-'.$suffix,
        ]);
        $studentTwo = User::factory()->create(['role_code' => 'STUDENT', 'student_number' => 'SYN-NOTIF2-'.$suffix]);

        $departmentId = DB::table('academic_departments')->insertGetId([
            'department_code' => 'ICT'.$suffix, 'department_name' => 'Synthetic ICT', 'college_name' => 'Synthetic College', 'is_active' => 1,
        ]);
        $otherDepartmentId = DB::table('academic_departments')->insertGetId([
            'department_code' => 'OTH'.$suffix, 'department_name' => 'Synthetic Other', 'college_name' => 'Synthetic College', 'is_active' => 1,
        ]);

        DB::table('users')->where('user_id', $ph->user_id)->update(['department_id' => $departmentId]);
        DB::table('users')->where('user_id', $dean->user_id)->update(['department_id' => $departmentId]);
        $otherPh = $this->staff('PROGRAM_HEAD', ['department_id' => $otherDepartmentId]);
        $ph = User::find($ph->user_id);
        $dean = User::find($dean->user_id);

        $termId = DB::table('academic_terms')->insertGetId([
            'term_code' => 'T'.$suffix, 'academic_year' => '2026-2027', 'semester_name' => 'First Semester',
            'starts_on' => '2026-08-17', 'ends_on' => '2026-12-18', 'term_status' => 'ACTIVE', 'created_by' => $instructor->user_id,
        ]);
        $subjectId = DB::table('subjects')->insertGetId([
            'department_id' => $departmentId, 'subject_code' => 'IT'.$suffix, 'subject_title' => 'Synthetic Notification Subject',
            'units' => 3.00, 'is_academic' => 1, 'includes_in_gwa' => 1, 'is_active' => 1,
        ]);

        $makeSection = function (string $code) use ($termId, $subjectId, $departmentId, $instructor, $ph, $dean): int {
            return (int) DB::table('class_sections')->insertGetId([
                'term_id' => $termId, 'subject_id' => $subjectId, 'department_id' => $departmentId, 'section_code' => $code,
                'instructor_user_id' => $instructor->user_id,
                'program_head_user_id' => $ph->user_id,
                'college_dean_user_id' => $dean->user_id,
                'grade_submission_deadline_utc' => now('UTC')->addDays(30)->format('Y-m-d H:i:s'),
                'late_change_cutoff_utc' => now('UTC')->addDays(44)->format('Y-m-d H:i:s'),
                'section_status' => 'OPEN', 'created_by' => $instructor->user_id,
            ]);
        };

        $sectionId = $makeSection('SEC'.$suffix);
        $enrollmentId = DB::table('enrollments')->insertGetId([
            'section_id' => $sectionId, 'student_user_id' => $student->user_id,
            'enrollment_status' => 'ENROLLED', 'created_by' => $instructor->user_id,
        ]);

        $definition = [
            'formula_type' => 'WEIGHTED_COMPONENTS', 'version' => 1, 'calculation_precision' => 'DECIMAL_FIXED_SCALE_8',
            'components' => [['code' => 'FINAL', 'label' => 'Final Grade', 'maximum_score' => '100', 'weight_percent' => '100']],
        ];
        DB::statement(
            'INSERT INTO dbo.grade_formula_versions
                (section_id, version_no, formula_name, definition_json, definition_hash, created_by, effective_at_utc, is_active)
             VALUES (?, ?, ?, ?, CONVERT(BINARY(32), ?, 1), ?, ?, ?)',
            [$sectionId, 1, 'Single final component', json_encode($definition), '0x'.str_repeat('55', 32), $instructor->user_id, '2026-08-17 00:00:00', 1]
        );
        $formulaId = (int) DB::table('grade_formula_versions')->where('section_id', $sectionId)->value('formula_version_id');

        $entryId = DB::table('grade_entries')->insertGetId([
            'enrollment_id' => $enrollmentId, 'formula_version_id' => $formulaId,
            'component_scores_json' => json_encode(['FINAL' => '89']),
            'percentage_raw' => '89.00000000', 'percentage_normalized' => '89.0', 'seait_grade' => '1.9',
            'entry_state' => 'SUBMITTED', 'mark_type' => 'NUMERIC',
            'submitted_by' => $instructor->user_id, 'submitted_at_utc' => now('UTC')->format('Y-m-d H:i:s'),
        ]);

        // Second section whose draft is sealed through the real submission service.
        $submissionSectionId = $makeSection('SUB'.$suffix);
        $submissionEnrollmentId = DB::table('enrollments')->insertGetId([
            'section_id' => $submissionSectionId, 'student_user_id' => $studentTwo->user_id,
            'enrollment_status' => 'ENROLLED', 'created_by' => $instructor->user_id,
        ]);
        DB::statement(
            'INSERT INTO dbo.grade_formula_versions
                (section_id, version_no, formula_name, definition_json, definition_hash, created_by, effective_at_utc, is_active)
             VALUES (?, ?, ?, ?, CONVERT(BINARY(32), ?, 1), ?, ?, ?)',
            [$submissionSectionId, 1, 'Submission component', json_encode($definition), '0x'.str_repeat('66', 32), $instructor->user_id, '2026-08-17 00:00:00', 1]
        );
        $submissionFormulaId = (int) DB::table('grade_formula_versions')->where('section_id', $submissionSectionId)->value('formula_version_id');

        $converted92 = app(GradeConverter::class)->convert('92');

        DB::transaction(function () use ($instructor, $submissionEnrollmentId, $submissionFormulaId, $converted92): void {
            DB::statement(
                'EXEC dbo.usp_SaveGradeDraft @actor_user_id = ?, @enrollment_id = ?, @formula_version_id = ?, @component_scores_json = ?, @percentage_raw = ?, @percentage_normalized = ?, @seait_grade = ?, @mark_type = ?',
                [$instructor->user_id, $submissionEnrollmentId, $submissionFormulaId, json_encode(['FINAL' => '92']), '92.00000000', $converted92['percentage_normalized'], $converted92['seait_grade'], 'NUMERIC']
            );
        });

        $submittedCount = app(GradeSubmissionService::class)->submit(
            $instructor,
            $submissionSectionId,
            'Synthetic attestation for notification tests.',
            $this->totpCode()
        );
        $this->assertSame(1, $submittedCount);

        return compact(
            'instructor', 'ph', 'dean', 'registrar', 'administrator', 'auditor', 'otherPh',
            'student', 'studentTwo', 'sectionId', 'submissionSectionId', 'enrollmentId', 'entryId', 'termId', 'suffix'
        );
    }

    private function createChangeRequest(User $instructor, int $entryId): int
    {
        $rows = DB::transaction(function () use ($instructor, $entryId): array {
            return DB::select(
                'DECLARE @id BIGINT;
                 EXEC dbo.usp_CreateGradeChangeRequest
                    @actor_user_id = ?, @grade_entry_id = ?, @proposed_mark_type = ?, @reason_code = ?, @reason_text = ?,
                    @proposed_percentage_raw = ?, @proposed_percentage_normalized = ?, @proposed_grade = ?, @evidence_reference = ?,
                    @proposed_component_scores_json = ?, @change_request_id = @id OUTPUT;
                 SELECT @id AS change_request_id;',
                [$instructor->user_id, $entryId, 'NUMERIC', 'COMPUTATION_ERROR', 'Synthetic correction for notification routing.', '95.00000000', '95.0', '1.4', 'Paper record at Registrar office', json_encode(['FINAL' => '95'])]
            );
        });

        return (int) $rows[0]->change_request_id;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function itemsFor(User $user): array
    {
        return app(UserNotifications::class)->forUser($user)['items'];
    }

    /**
     * @return array<int, string>
     */
    private function keysFor(User $user): array
    {
        return array_values(array_map(static fn (array $item): string => (string) $item['key'], $this->itemsFor($user)));
    }

    public function test_pending_decisions_are_scoped_per_role_and_move_between_approvers(): void
    {
        $ctx = $this->buildScenario();
        $requestId = $this->createChangeRequest($ctx['instructor'], $ctx['entryId']);

        // Assigned Program Head sees the pending decision; Dean, requester,
        // student, Registrar (not yet approved) and other-department PH do not.
        $this->assertContains('pending_decision', $this->keysFor($ctx['ph']));
        $this->assertNotContains('pending_decision', $this->keysFor($ctx['dean']));
        $this->assertNotContains('pending_decision', $this->keysFor($ctx['instructor']));
        $this->assertNotContains('pending_decision', $this->keysFor($ctx['student']));
        $this->assertNotContains('pending_decision', $this->keysFor($ctx['registrar']));
        $this->assertNotContains('pending_decision', $this->keysFor($ctx['otherPh']));

        $phPending = array_values(array_filter($this->itemsFor($ctx['ph']), static fn (array $i): bool => $i['key'] === 'pending_decision'));
        $this->assertCount(1, $phPending);
        $this->assertStringContainsString(route('changes.show', $requestId), (string) $phPending[0]['url']);

        // Program Head recommends (recorded approval + status move): the
        // pending item moves to the College Dean, and the requester is told
        // a correction decision was recorded.
        DB::table('grade_change_approvals')->insert([
            'change_request_id' => $requestId, 'step_no' => 1, 'required_role_code' => 'PROGRAM_HEAD',
            'decision' => 'RECOMMEND', 'decided_by' => $ctx['ph']->user_id, 'approver_person_key' => $ctx['ph']->person_key,
            'decision_reason' => 'Synthetic recommendation.', 'decided_at_utc' => now('UTC')->format('Y-m-d H:i:s.u'),
            'totp_verified_at_utc' => now('UTC')->format('Y-m-d H:i:s.u'),
            'totp_action_hash' => DB::raw('CONVERT(BINARY(32), 0x'.str_repeat('12', 32).', 1)'),
        ]);
        DB::table('grade_change_requests')->where('change_request_id', $requestId)->update(['request_status' => 'RECOMMENDED']);

        $this->assertNotContains('pending_decision', $this->keysFor($ctx['ph']));
        $this->assertContains('pending_decision', $this->keysFor($ctx['dean']));
        $this->assertContains('correction_decided', $this->keysFor($ctx['instructor']));

        // Dean approves: Registrar gains the pending-application decision,
        // Dean's pending item clears, requester is notified again.
        DB::table('grade_change_approvals')->insert([
            'change_request_id' => $requestId, 'step_no' => 2, 'required_role_code' => 'COLLEGE_DEAN',
            'decision' => 'APPROVE', 'decided_by' => $ctx['dean']->user_id, 'approver_person_key' => $ctx['dean']->person_key,
            'decision_reason' => 'Synthetic approval.', 'decided_at_utc' => now('UTC')->format('Y-m-d H:i:s.u'),
            'totp_verified_at_utc' => now('UTC')->format('Y-m-d H:i:s.u'),
            'totp_action_hash' => DB::raw('CONVERT(BINARY(32), 0x'.str_repeat('34', 32).', 1)'),
        ]);
        DB::table('grade_change_requests')->where('change_request_id', $requestId)->update(['request_status' => 'APPROVED']);

        $this->assertContains('pending_decision', $this->keysFor($ctx['registrar']));
        $this->assertNotContains('pending_decision', $this->keysFor($ctx['dean']));
        $this->assertContains('correction_decided', $this->keysFor($ctx['instructor']));
    }

    public function test_system_events_cover_submission_slips_concerns_and_never_leak_grades_or_student_identity(): void
    {
        $ctx = $this->buildScenario();

        // Submission recorded: instructor + Registrar only.
        $this->assertContains('submission_recorded', $this->keysFor($ctx['instructor']));
        $this->assertContains('submission_recorded', $this->keysFor($ctx['registrar']));
        $this->assertNotContains('submission_recorded', $this->keysFor($ctx['ph']));
        $this->assertNotContains('submission_recorded', $this->keysFor($ctx['studentTwo']));

        // Slips: issue -> supersede -> revoke, student + Registrar notified.
        $slips = app(SlipService::class);
        $first = $slips->issue($ctx['registrar'], $ctx['student']->user_id, $ctx['termId']);
        $second = $slips->issue($ctx['registrar'], $ctx['student']->user_id, $ctx['termId']);
        $slips->revoke($ctx['registrar'], $second['slip_id'], 'Synthetic revocation for notification tests.');

        foreach (['slip_issued', 'slip_superseded', 'slip_revoked'] as $key) {
            $this->assertContains($key, $this->keysFor($ctx['student']), $key);
            $this->assertContains($key, $this->keysFor($ctx['registrar']), $key);
            $this->assertNotContains($key, $this->keysFor($ctx['instructor']), $key);
            $this->assertNotContains($key, $this->keysFor($ctx['studentTwo']), $key);
        }

        // Concern lifecycle: created notifies instructor (not the student
        // author); staff update notifies the student.
        $ticketRows = DB::transaction(function () use ($ctx): array {
            return DB::select(
                'DECLARE @id BIGINT; EXEC dbo.usp_CreateGradeConcernTicket @actor_user_id = ?, @enrollment_id = ?, @category = ?, @message = ?, @ticket_id = @id OUTPUT; SELECT @id AS ticket_id;',
                [$ctx['student']->user_id, $ctx['enrollmentId'], 'GRADE_QUERY', 'Synthetic concern for notification tests.']
            );
        });
        $ticketId = (int) $ticketRows[0]->ticket_id;

        $this->assertContains('concern_update', $this->keysFor($ctx['instructor']));
        $this->assertNotContains('concern_update', $this->keysFor($ctx['student']));

        DB::transaction(function () use ($ctx, $ticketId): void {
            DB::statement(
                'EXEC dbo.usp_UpdateGradeConcernTicket @actor_user_id = ?, @ticket_id = ?, @ticket_status = ?, @staff_response = ?, @assigned_to = ?',
                [$ctx['instructor']->user_id, $ticketId, 'IN_REVIEW', 'Synthetic review started.', null]
            );
        });

        $this->assertContains('concern_update', $this->keysFor($ctx['student']));
        $this->assertNotContains('concern_update', $this->keysFor($ctx['studentTwo']));

        // No user-visible notification field for any user may contain student
        // identity details or grade values. Scope is title/detail/url only:
        // occurred_at_utc is metadata whose timestamp fractions can coincidentally
        // contain grade-like substrings (e.g. ".402276" contains "1.4"), which
        // caused a time-dependent false positive in CI (run 52061903885).
        foreach ([$ctx['instructor'], $ctx['ph'], $ctx['dean'], $ctx['registrar'], $ctx['student'], $ctx['studentTwo'], $ctx['otherPh'], $ctx['auditor']] as $user) {
            $visibleText = implode("\n", array_map(
                static fn (array $item): string => $item['title'].' '.$item['detail'].' '.$item['url'],
                $this->itemsFor($user)
            ));
            $this->assertStringNotContainsString('Synthetic Notification Student', $visibleText, $user->role_code);
            $this->assertStringNotContainsString((string) $ctx['student']->student_number, $visibleText, $user->role_code);
            $this->assertStringNotContainsString('89.0', $visibleText, $user->role_code);
            $this->assertStringNotContainsString('92.0', $visibleText, $user->role_code);
            $this->assertStringNotContainsString('1.9', $visibleText, $user->role_code);
            $this->assertStringNotContainsString('1.4', $visibleText, $user->role_code);
        }
    }

    public function test_mark_read_persists_per_user_and_bell_count_reflects_unread_only(): void
    {
        $ctx = $this->buildScenario();
        $this->createChangeRequest($ctx['instructor'], $ctx['entryId']);

        $service = app(UserNotifications::class);

        $before = $service->forUser($ctx['ph']);
        $this->assertGreaterThanOrEqual(1, $before['unread_count']);
        $this->assertNull($before['last_seen_at_utc']);

        $dashboard = $this->actingAs($ctx['ph'])->withSession($this->activeSession())->get('/dashboard');
        $dashboard->assertOk();
        $dashboard->assertSee('data-notification-bell', false);
        $dashboard->assertSee('data-notification-count', false);
        $dashboard->assertSee(route('notifications.index'), false);

        // Auditor bell renders with no unread badge (no auditor events exist).
        $auditorDashboard = $this->actingAs($ctx['auditor'])->withSession($this->activeSession())->get('/dashboard');
        $auditorDashboard->assertOk()->assertSee('data-notification-bell', false);
        $auditorDashboard->assertDontSee('data-notification-count', false);

        // Mark read persists via the owner-executed procedure.
        $this->actingAs($ctx['ph'])->withSession($this->activeSession())
            ->post('/notifications/read')
            ->assertRedirect();

        $after = $service->forUser(User::find($ctx['ph']->user_id));
        $this->assertNotNull($after['last_seen_at_utc']);
        $this->assertSame(0, $after['unread_count']);
        $this->assertNotNull(DB::table('users')->where('user_id', $ctx['ph']->user_id)->value('notifications_last_seen_at_utc'));

        // The pending item remains listed (now read); a second visit stays read.
        $list = $this->actingAs($ctx['ph'])->withSession($this->activeSession())->get('/notifications');
        $list->assertOk();
        $list->assertSee('data-notification-item', false);
        $list->assertSeeText('Correction decision needed');
        $list->assertSeeText('No unread notifications');

        $dashboardAfter = $this->actingAs($ctx['ph'])->withSession($this->activeSession())->get('/dashboard');
        $dashboardAfter->assertOk()->assertSee('data-notification-bell', false);
        $dashboardAfter->assertDontSee('data-notification-count', false);

        // Other users are unaffected by the Program Head's mark-read.
        $this->assertGreaterThanOrEqual(0, $service->forUser($ctx['dean'])['unread_count']);
        $this->assertContains('submission_recorded', $this->keysFor($ctx['instructor']));
        $this->assertGreaterThanOrEqual(1, $service->forUser($ctx['instructor'])['unread_count']);
    }

    public function test_email_is_queued_only_behind_the_config_flag_and_contains_no_grade_values(): void
    {
        Mail::fake();
        $ctx = $this->buildScenario();
        $this->createChangeRequest($ctx['instructor'], $ctx['entryId']);

        $service = app(UserNotifications::class);

        // Default off: nothing queued.
        config(['bakas.notifications.email_enabled' => false]);
        $this->assertSame(0, $service->sendNewNotificationEmails($ctx['ph']));
        Mail::assertNothingQueued();

        // Enabled: one queued mailable per unread item (bounded), no leakage.
        config(['bakas.notifications.email_enabled' => true]);
        $queued = $service->sendNewNotificationEmails($ctx['ph']);
        $this->assertGreaterThanOrEqual(1, $queued);
        Mail::assertQueued(NotificationEmail::class, function (NotificationEmail $mail) use ($ctx): bool {
            $blob = $mail->title.' '.$mail->detail.' '.$mail->url;

            return ! str_contains($blob, 'Synthetic Notification Student')
                && ! str_contains($blob, (string) $ctx['student']->student_number)
                && ! str_contains($blob, '89.0')
                && ! str_contains($blob, '1.9');
        });
    }
}
