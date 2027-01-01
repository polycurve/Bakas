<?php

namespace Tests\Feature\Security;

use App\Models\User;
use App\Support\Notifications\UserNotifications;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Interactive UAT wrap-up batch: regression coverage for the seven findings
 * observed during the human UAT run on dev bakas (2026-12-30/31) plus the
 * notification bell popover and nav pending-action badges.
 */
class UatWrapupBatchTest extends TestCase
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

    private function makeDepartment(string $code = 'CCS'): int
    {
        return (int) DB::table('academic_departments')->insertGetId([
            'department_code' => $code,
            'department_name' => 'Synthetic '.$code,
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
            'reason_text' => 'Synthetic correction reason for wrap-up tests.',
            'request_status' => $status,
            'requested_at_utc' => now('UTC')->format('Y-m-d H:i:s'),
        ]);
    }

    /**
     * @return array{0: User, 1: int, 2: int}
     */
    private function addRequestToSection(User $instructor, int $sectionId, string $route, string $status): array
    {
        $student = $this->makeUser('STUDENT');
        $enrollmentId = $this->makeEnrollment($sectionId, $student, $instructor);
        $entryId = $this->makeEntry($enrollmentId, $instructor);
        $requestId = $this->makeChangeRequest($instructor, $entryId, $route, $status);

        return [$student, $requestId, $entryId];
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

    /**
     * Extract the accessible badge text ("1 pending") shown on a main-nav link,
     * or null when the link has no [data-nav-badge] element.
     */
    private function navBadgeText(string $html, string $url): ?string
    {
        $dom = new \DOMDocument;
        @$dom->loadHTML('<?xml encoding="utf-8" ?>'.$html);
        $xpath = new \DOMXPath($dom);

        foreach ($xpath->query('//nav[@aria-label="Main"]//a') as $anchor) {
            if ($anchor instanceof \DOMElement && $anchor->getAttribute('href') === $url) {
                $badge = $xpath->query('.//*[@data-nav-badge]', $anchor)->item(0);

                if ($badge === null) {
                    return null;
                }

                return trim((string) preg_replace('/\s+/', ' ', $badge->textContent));
            }
        }

        return null;
    }

    private function assertHasBadge(User $user, string $routeName, int $expected): void
    {
        $html = $this->getAs($user, '/dashboard')->assertOk()->getContent();
        $this->assertSame($expected.' pending', $this->navBadgeText($html, route($routeName)));
    }

    public function test_department_form_marks_parent_optional_and_server_validation_agrees(): void
    {
        $registrar = $this->makeUser('REGISTRAR');

        $page = $this->getAs($registrar, '/registrar/departments')->assertOk();
        $page->assertSeeText('Parent department (optional)');
        $html = $page->getContent();
        $this->assertSame(1, preg_match('/<select[^>]*name="parent_department_id"[^>]*>/', $html, $matches));
        $this->assertStringNotContainsString('required', $matches[0]);

        // Top-level department (no parent) is accepted and stored with NULL parent.
        $this->actingAs($registrar)->withSession($this->activeSession())->post('/registrar/departments', [
            'department_code' => 'TOP',
            'department_name' => 'Top Level Department',
            'college_name' => 'Synthetic College',
            'is_active' => 1,
        ])->assertRedirect(route('registrar.departments.index'));

        $parentId = (int) DB::table('academic_departments')->where('department_code', 'TOP')->value('department_id');
        $this->assertGreaterThan(0, $parentId);
        $this->assertNull(DB::table('academic_departments')->where('department_id', $parentId)->value('parent_department_id'));

        // An existing parent is accepted; a non-existent parent is rejected server-side.
        $this->actingAs($registrar)->withSession($this->activeSession())->post('/registrar/departments', [
            'department_code' => 'CHILD',
            'department_name' => 'Child Department',
            'college_name' => 'Synthetic College',
            'parent_department_id' => $parentId,
            'is_active' => 1,
        ])->assertRedirect(route('registrar.departments.index'));

        $this->assertSame($parentId, (int) DB::table('academic_departments')->where('department_code', 'CHILD')->value('parent_department_id'));

        $this->actingAs($registrar)->withSession($this->activeSession())->post('/registrar/departments', [
            'department_code' => 'BAD',
            'department_name' => 'Bad Parent',
            'college_name' => 'Synthetic College',
            'parent_department_id' => 999999,
            'is_active' => 1,
        ])->assertSessionHasErrors('parent_department_id');
    }

    public function test_submit_review_copy_distinguishes_missing_entries_from_draft_entries(): void
    {
        $instructor = $this->makeUser('INSTRUCTOR');
        $departmentId = $this->makeDepartment();
        $termId = $this->makeTerm($instructor);
        $subjectId = $this->makeSubject($departmentId);

        // Section with one draft entry and one enrolled student with no entry.
        $mixedSectionId = $this->makeSection($departmentId, $termId, $subjectId, $instructor);
        $this->makeActiveFormula($mixedSectionId, $instructor);
        $draftStudent = $this->makeUser('STUDENT');
        $draftEnrollmentId = $this->makeEnrollment($mixedSectionId, $draftStudent, $instructor);
        $this->makeEntry($draftEnrollmentId, $instructor, 'DRAFT');
        $missingStudent = $this->makeUser('STUDENT');
        $this->makeEnrollment($mixedSectionId, $missingStudent, $instructor);

        $mixed = $this->getAs($instructor, '/instructor/sections/'.$mixedSectionId.'/submit')->assertOk();
        $mixed->assertSeeText('Every enrolled student must have a grade entry before submission.');
        $mixed->assertSeeText('Missing entries: 1.');
        $mixed->assertSeeText('Draft entries will be locked and submitted: 1.');
        $mixed->assertDontSeeText('no draft entries left');

        // Section where every enrolled student has a draft entry: no missing copy, no stale copy.
        $completeSectionId = $this->makeSection($departmentId, $termId, $subjectId, $instructor);
        $this->makeActiveFormula($completeSectionId, $instructor);
        $completeStudent = $this->makeUser('STUDENT');
        $completeEnrollmentId = $this->makeEnrollment($completeSectionId, $completeStudent, $instructor);
        $this->makeEntry($completeEnrollmentId, $instructor, 'DRAFT');

        $complete = $this->getAs($instructor, '/instructor/sections/'.$completeSectionId.'/submit')->assertOk();
        $complete->assertSeeText('Draft entries will be locked and submitted: 1.');
        $complete->assertDontSeeText('Every enrolled student must have a grade entry before submission.');
        $complete->assertDontSeeText('no draft entries left');
    }

    public function test_concern_form_offers_only_legal_transitions_and_returns_clear_errors(): void
    {
        $instructor = $this->makeUser('INSTRUCTOR');
        $student = $this->makeUser('STUDENT');
        $departmentId = $this->makeDepartment();
        $termId = $this->makeTerm($instructor);
        $subjectId = $this->makeSubject($departmentId);
        $sectionId = $this->makeSection($departmentId, $termId, $subjectId, $instructor);
        $enrollmentId = $this->makeEnrollment($sectionId, $student, $instructor);

        $ticketId = (int) DB::table('grade_concern_tickets')->insertGetId([
            'enrollment_id' => $enrollmentId,
            'student_user_id' => $student->user_id,
            'category' => 'GRADE_QUERY',
            'message' => 'Synthetic concern for transition UX.',
            'ticket_status' => 'OPEN',
        ]);

        // OPEN: only IN_REVIEW is offered.
        $open = $this->getAs($instructor, '/concerns/'.$ticketId)->assertOk();
        $open->assertSee('name="ticket_status"', false);
        $open->assertSee('value="IN_REVIEW"', false);
        $open->assertDontSee('value="RESOLVED"', false);
        $open->assertDontSee('value="CLOSED"', false);
        $open->assertDontSee('value="OPEN"', false);

        // Direct OPEN -> RESOLVED is rejected with an explanatory message, not the generic failure.
        $jump = $this->actingAs($instructor)->withSession($this->activeSession())
            ->patch('/concerns/'.$ticketId, ['ticket_status' => 'RESOLVED', 'staff_response' => 'Too fast.']);
        $jump->assertInvalid(['ticket_status' => 'Move the concern to In review first; only an in-review concern can be resolved or closed.']);
        $this->assertSame('OPEN', DB::table('grade_concern_tickets')->where('ticket_id', $ticketId)->value('ticket_status'));

        // OPEN -> IN_REVIEW is accepted.
        $this->actingAs($instructor)->withSession($this->activeSession())
            ->patch('/concerns/'.$ticketId, ['ticket_status' => 'IN_REVIEW', 'staff_response' => 'Review started.'])
            ->assertRedirect(route('concerns.show', $ticketId));
        $this->assertSame('IN_REVIEW', DB::table('grade_concern_tickets')->where('ticket_id', $ticketId)->value('ticket_status'));

        // IN_REVIEW: RESOLVED and CLOSED are offered; backwards transitions are not.
        $inReview = $this->getAs($instructor, '/concerns/'.$ticketId)->assertOk();
        $inReview->assertSee('value="RESOLVED"', false);
        $inReview->assertSee('value="CLOSED"', false);
        $inReview->assertDontSee('value="OPEN"', false);
        $inReview->assertDontSee('value="IN_REVIEW"', false);

        $back = $this->actingAs($instructor)->withSession($this->activeSession())
            ->patch('/concerns/'.$ticketId, ['ticket_status' => 'OPEN', 'staff_response' => 'Backwards.']);
        $back->assertInvalid(['ticket_status' => 'An in-review concern can only move to Resolved or Closed.']);

        // IN_REVIEW -> RESOLVED records the response and resolved timestamp.
        $this->actingAs($instructor)->withSession($this->activeSession())
            ->patch('/concerns/'.$ticketId, ['ticket_status' => 'RESOLVED', 'staff_response' => 'Confirmed; no grade change needed.'])
            ->assertRedirect(route('concerns.show', $ticketId));

        $resolved = DB::table('grade_concern_tickets')->where('ticket_id', $ticketId)->first();
        $this->assertSame('RESOLVED', $resolved->ticket_status);
        $this->assertSame('Confirmed; no grade change needed.', $resolved->staff_response);
        $this->assertNotNull($resolved->resolved_at_utc);

        // Terminal ticket: response form is replaced by a final-state note.
        $terminal = $this->getAs($instructor, '/concerns/'.$ticketId)->assertOk();
        $terminal->assertDontSee('name="ticket_status"', false);
        $terminal->assertSeeText('No further status changes are available for a resolved or closed concern.');

        $afterFinal = $this->actingAs($instructor)->withSession($this->activeSession())
            ->patch('/concerns/'.$ticketId, ['ticket_status' => 'CLOSED', 'staff_response' => 'After final.']);
        $afterFinal->assertInvalid(['ticket_status' => 'This concern is already in a final status; no further status changes are allowed.']);
    }

    public function test_pending_action_badges_appear_only_when_positive_and_follow_queue_scope(): void
    {
        $instructor = $this->makeUser('INSTRUCTOR');
        $programHead = $this->makeUser('PROGRAM_HEAD');
        $collegeDean = $this->makeUser('COLLEGE_DEAN');
        $vpaa = $this->makeUser('VPAA');
        $registrar = $this->makeUser('REGISTRAR');
        $otherDepartmentId = $this->makeDepartment('OTH');
        $otherProgramHead = $this->makeUser('PROGRAM_HEAD', ['department_id' => $otherDepartmentId]);

        $departmentId = $this->makeDepartment('CCS');
        $termId = $this->makeTerm($instructor);
        $subjectId = $this->makeSubject($departmentId);
        $sectionId = $this->makeSection($departmentId, $termId, $subjectId, $instructor, $programHead, $collegeDean);

        // Zero pending: no badge is rendered anywhere in the nav.
        foreach ([$programHead, $collegeDean, $vpaa, $registrar, $otherProgramHead] as $user) {
            $this->getAs($user, '/dashboard')->assertOk()->assertDontSee('data-nav-badge', false);
        }

        $this->addRequestToSection($instructor, $sectionId, 'PRE_DEADLINE', 'PENDING');
        $this->addRequestToSection($instructor, $sectionId, 'PRE_DEADLINE', 'RECOMMENDED');
        $this->addRequestToSection($instructor, $sectionId, 'PRE_DEADLINE', 'APPROVED');
        $this->addRequestToSection($instructor, $sectionId, 'POST_DEADLINE', 'PENDING');

        $this->assertHasBadge($programHead, 'changes.queues.program-head', 1);
        $this->assertHasBadge($collegeDean, 'changes.queues.college-dean', 1);
        $this->assertHasBadge($vpaa, 'changes.queues.vpaa', 1);
        $this->assertHasBadge($registrar, 'registrar.changes.approved', 1);

        // An unassigned Program Head in another department sees no badge for this section.
        $this->getAs($otherProgramHead, '/dashboard')->assertOk()->assertDontSee('data-nav-badge', false);

        // Counts track queue growth.
        $this->addRequestToSection($instructor, $sectionId, 'PRE_DEADLINE', 'PENDING');
        $this->assertHasBadge($programHead, 'changes.queues.program-head', 2);
    }

    public function test_registrar_pending_notification_links_to_approved_queue_and_show_has_callout(): void
    {
        $instructor = $this->makeUser('INSTRUCTOR');
        $registrar = $this->makeUser('REGISTRAR');
        $departmentId = $this->makeDepartment();
        $termId = $this->makeTerm($instructor);
        $subjectId = $this->makeSubject($departmentId);
        $sectionId = $this->makeSection($departmentId, $termId, $subjectId, $instructor);

        [, $approvedId] = $this->addRequestToSection($instructor, $sectionId, 'PRE_DEADLINE', 'APPROVED');
        [, $pendingId] = $this->addRequestToSection($instructor, $sectionId, 'PRE_DEADLINE', 'PENDING');

        $items = app(UserNotifications::class)->forUser($registrar)['items'];
        $pendingItems = array_values(array_filter($items, static fn (array $item): bool => $item['key'] === 'pending_decision'));

        $this->assertNotEmpty($pendingItems);
        $this->assertSame(route('registrar.changes.approved'), $pendingItems[0]['url']);

        $approved = $this->getAs($registrar, '/changes/'.$approvedId)->assertOk();
        $approved->assertSee('data-registrar-apply-callout', false);
        $approved->assertSee(route('registrar.changes.approved'), false);
        $approved->assertSeeText('Ready to apply');

        $pending = $this->getAs($registrar, '/changes/'.$pendingId)->assertOk();
        $pending->assertDontSee('data-registrar-apply-callout', false);
    }

    public function test_slip_issue_form_has_combined_searchable_student_combobox_and_no_blank_target(): void
    {
        $registrar = $this->makeUser('REGISTRAR');
        $termId = $this->makeTerm($registrar);
        $this->makeUser('STUDENT', [
            'display_name' => 'Picker Target Student',
            'student_number' => 'SYN-PICK-001',
        ]);

        $page = $this->getAs($registrar, '/registrar/slips')->assertOk();
        $page->assertDontSee('id="issue_student_filter"', false);
        $page->assertDontSeeText('Find student');
        $page->assertSee('id="issue_student_user_id"', false);
        $page->assertSee('name="student_user_id"', false);
        $page->assertSee('data-searchable-select', false);
        $page->assertSeeText('Picker Target Student (SYN-PICK-001)');
        $page->assertDontSee('target="_blank"', false);
        $page->assertSee('data-loading-download', false);

        $js = (string) file_get_contents(resource_path('js/app.js'));
        $this->assertStringContainsString('data-searchable-select', $js);
        $this->assertStringContainsString('initSearchableSelects', $js);
        $this->assertStringContainsString("role', 'combobox'", $js);
        $this->assertStringContainsString('modalReturnFocus', $js);
        $this->assertStringContainsString("openMenu.querySelector('summary')", $js);
    }

    public function test_notification_bell_opens_preview_popover_with_see_all_and_five_latest_items(): void
    {
        $instructor = $this->makeUser('INSTRUCTOR');
        $programHead = $this->makeUser('PROGRAM_HEAD');
        $departmentId = $this->makeDepartment();
        $termId = $this->makeTerm($instructor);
        $subjectId = $this->makeSubject($departmentId);
        $sectionId = $this->makeSection($departmentId, $termId, $subjectId, $instructor, $programHead);

        for ($i = 0; $i < 6; $i++) {
            $this->addRequestToSection($instructor, $sectionId, 'PRE_DEADLINE', 'PENDING');
        }

        $dashboard = $this->getAs($programHead, '/dashboard')->assertOk();
        $html = $dashboard->getContent();

        $this->assertStringNotContainsString('<a class="notification-bell"', $html);
        $this->assertSame(1, preg_match('/<button[^>]*data-notification-bell[^>]*>/', $html, $matches));
        $button = $matches[0];
        $this->assertStringContainsString('aria-haspopup="dialog"', $button);
        $this->assertStringContainsString('aria-expanded="false"', $button);
        $this->assertStringContainsString('aria-controls="notification-popover"', $button);
        $this->assertStringContainsString('data-notification-count', $html);

        $this->assertSame(1, preg_match('/<div[^>]*id="notification-popover"[^>]*\bhidden\b/', $html));
        $this->assertStringContainsString('data-notification-popover', $html);
        $this->assertStringContainsString('data-notification-see-all', $html);
        $dashboard->assertSeeText('See all notifications');
        $dashboard->assertSee(route('notifications.index'), false);
        $this->assertSame(5, substr_count($html, 'data-notification-preview-item'));
        $this->assertStringContainsString('name="notifications_read"', $html);

        // The full notifications module still lists all six items.
        $full = $this->getAs($programHead, '/notifications')->assertOk();
        $this->assertSame(6, substr_count($full->getContent(), 'data-notification-item '));

        // Empty state for a user with no derived notifications.
        $freshInstructor = $this->makeUser('INSTRUCTOR');
        $empty = $this->getAs($freshInstructor, '/dashboard')->assertOk();
        $empty->assertSee('data-notification-bell', false);
        $empty->assertSeeText('No notifications yet.');
        $this->assertSame(0, substr_count($empty->getContent(), 'data-notification-preview-item'));
        $empty->assertDontSee('data-notification-count', false);
    }
}
