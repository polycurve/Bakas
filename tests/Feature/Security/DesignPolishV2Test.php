<?php

namespace Tests\Feature\Security;

use App\Models\User;
use App\Support\Ui\HumanDate;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Design Polish V — Batch V-2: password strength checklist (required vs
 * guidance), human dates (Asia/Manila), number formatting, table column
 * priorities with sticky row actions + row menus/modals, contextual passkey
 * sheet, recovery codes (nowrap + copy/download/print), sortable headers and
 * compact table tools.
 *
 * Presentation/interaction only: routes, schema, procedures, auth, scope,
 * masking and audit behaviour are untouched.
 */
class DesignPolishV2Test extends TestCase
{
    use DatabaseMigrations;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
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

    private function makeDepartment(string $code = 'DEPT-V2'): int
    {
        return (int) DB::table('academic_departments')->insertGetId([
            'department_code' => $code,
            'department_name' => 'Synthetic Department '.$code,
            'college_name' => 'Synthetic College',
            'is_active' => 1,
        ]);
    }

    private function makeTerm(User $creator, string $code = 'T-V2'): int
    {
        return (int) DB::table('academic_terms')->insertGetId([
            'term_code' => $code,
            'academic_year' => '2026-2027',
            'semester_name' => 'First Semester',
            'starts_on' => '2026-08-17',
            'ends_on' => '2026-12-18',
            'term_status' => 'ACTIVE',
            'created_by' => $creator->user_id,
        ]);
    }

    /**
     * @return array{instructor: User, student: User, sectionId: int, enrollmentId: int, entryId: int}
     */
    private function gradebookFixture(string $state = 'DRAFT'): array
    {
        $instructor = $this->makeUser('INSTRUCTOR');
        $student = $this->makeUser('STUDENT', ['display_name' => 'Format Student', 'student_number' => 'FMT-001']);
        $departmentId = $this->makeDepartment();
        $termId = $this->makeTerm($instructor);
        $subjectId = (int) DB::table('subjects')->insertGetId([
            'department_id' => $departmentId,
            'subject_code' => 'FMT101',
            'subject_title' => 'Formatting Subject With A Deliberately Long Title For Truncation Checks',
            'units' => 3.00,
            'is_academic' => 1,
            'includes_in_gwa' => 1,
            'is_active' => 1,
        ]);
        $sectionId = (int) DB::table('class_sections')->insertGetId([
            'term_id' => $termId,
            'subject_id' => $subjectId,
            'department_id' => $departmentId,
            'section_code' => 'FMT-A',
            'instructor_user_id' => $instructor->user_id,
            'grade_submission_deadline_utc' => now('UTC')->addDays(30)->format('Y-m-d H:i:s'),
            'late_change_cutoff_utc' => now('UTC')->addDays(44)->format('Y-m-d H:i:s'),
            'section_status' => 'OPEN',
            'created_by' => $instructor->user_id,
        ]);
        $enrollmentId = (int) DB::table('enrollments')->insertGetId([
            'section_id' => $sectionId,
            'student_user_id' => $student->user_id,
            'enrollment_status' => 'ENROLLED',
            'created_by' => $instructor->user_id,
        ]);
        $definition = [
            'formula_type' => 'WEIGHTED_COMPONENTS',
            'version' => 1,
            'calculation_precision' => 'DECIMAL_FIXED_SCALE_8',
            'components' => [
                ['code' => 'QUIZZES', 'label' => 'Quizzes', 'maximum_score' => '100.00', 'weight_percent' => '30.00'],
                ['code' => 'OUTPUTS', 'label' => 'Outputs', 'maximum_score' => '100.00', 'weight_percent' => '30.00'],
                ['code' => 'EXAMS', 'label' => 'Exams', 'maximum_score' => '100.00', 'weight_percent' => '40.00'],
            ],
        ];
        $formulaId = (int) DB::table('grade_formula_versions')->insertGetId([
            'section_id' => $sectionId,
            'version_no' => 1,
            'formula_name' => 'Synthetic 30/30/40',
            'definition_json' => json_encode($definition),
            'definition_hash' => DB::raw('CONVERT(BINARY(32), 0x'.str_repeat('33', 32).', 1)'),
            'created_by' => $instructor->user_id,
            'effective_at_utc' => '2026-08-17 00:00:00',
            'is_active' => 1,
        ]);
        $entryId = (int) DB::table('grade_entries')->insertGetId([
            'enrollment_id' => $enrollmentId,
            'formula_version_id' => $formulaId,
            'component_scores_json' => json_encode(['QUIZZES' => '80', 'OUTPUTS' => '90', 'EXAMS' => '100']),
            'percentage_raw' => '91.00000000',
            'percentage_normalized' => '91.0',
            'seait_grade' => '1.7',
            'entry_state' => $state,
            'mark_type' => 'NUMERIC',
        ]);

        return compact('instructor', 'student', 'sectionId', 'enrollmentId', 'entryId');
    }

    public function test_human_date_formats_asia_manila_with_exact_title_and_relative_hints(): void
    {
        $this->assertSame('Jan 11, 2027, 10:58 AM', HumanDate::format('2027-01-11 02:58:00'));
        $this->assertSame('Jan 12, 2027, 12:05 AM', HumanDate::format('2027-01-11 16:05:00'));
        $this->assertSame('—', HumanDate::format(null));

        Carbon::setTestNow(Carbon::parse('2027-01-08 02:58:00', 'UTC'));
        $this->assertSame('in 3 days', HumanDate::relative('2027-01-11 02:58:00'));
        $this->assertSame('2 hours ago', HumanDate::relative('2027-01-08 00:58:00'));

        $html = Blade::render('<x-human-date value="2027-01-11 02:58:00" :relative="true" />');
        $this->assertStringContainsString('<time class="human-date"', $html);
        $this->assertStringContainsString('datetime="2027-01-11T02:58:00Z"', $html);
        $this->assertStringContainsString('Jan 11, 2027, 10:58 AM', $html);
        $this->assertStringContainsString('Philippine Time (UTC+8)', $html);
        $this->assertStringContainsString('UTC', $html);
        $this->assertStringContainsString('in 3 days', $html);
        $this->assertStringContainsString('title="', $html);
        $this->assertStringContainsString('class="date-relative"', $html);

        $dateOnly = Blade::render('<x-human-date value="2026-08-17" :date-only="true" />');
        $this->assertStringContainsString('Aug 17, 2026', $dateOnly);

        $empty = Blade::render('<x-human-date :value="null" />');
        $this->assertStringContainsString('—', $empty);
    }

    public function test_changed_views_use_human_dates_and_include_the_timezone_note(): void
    {
        $viewsWithDates = [
            'dashboard/instructor.blade.php',
            'dashboard/student.blade.php',
            'dashboard/registrar.blade.php',
            'dashboard/auditor.blade.php',
            'dashboard/approval-queue.blade.php',
            'changes/queue.blade.php',
            'changes/registrar-approved.blade.php',
            'changes/show.blade.php',
            'concerns/show.blade.php',
            'registrar/slips/index.blade.php',
            'registrar/sections/index.blade.php',
            'registrar/sections/enrollments.blade.php',
            'tracker/index.blade.php',
            'tracker/student.blade.php',
            'student/concerns/index.blade.php',
            'student/grades/history.blade.php',
            'student/slips/index.blade.php',
            'instructor/sections/index.blade.php',
            'instructor/sections/submit.blade.php',
            'admin/users/show.blade.php',
            'notifications/index.blade.php',
            'profile/security.blade.php',
            'auditor/security-events.blade.php',
        ];

        foreach ($viewsWithDates as $view) {
            $source = (string) file_get_contents(resource_path('views/'.$view));
            $this->assertStringContainsString('<x-human-date', $source, $view.' must render dates through x-human-date');
            $this->assertStringContainsString('partials.timezone-note', $source, $view.' must include the one-per-page timezone note');
        }

        $note = (string) file_get_contents(resource_path('views/partials/timezone-note.blade.php'));
        $this->assertStringContainsString('data-timezone-note', $note);
        $this->assertStringContainsString('Philippine Time (UTC+8)', $note);
        $this->assertStringContainsString('UTC', $note);

        // Raw microsecond/ISO timestamp echoes must be gone from changed views.
        foreach ([
            'registrar/slips/index.blade.php' => ['{{ $slip->issued_at_utc }}', '{{ $slip->revoked_at_utc'],
            'changes/queue.blade.php' => ['$r->requested_at_utc }}'],
            'auditor/security-events.blade.php' => ['$event->occurred_at_utc }}'],
            'admin/users/show.blade.php' => ['$user->last_login_at_utc ??'],
            'student/concerns/index.blade.php' => ['$ticket->opened_at_utc }}'],
            'dashboard/instructor.blade.php' => ["str_replace(' ', 'T', substr((string) \$section->grade_submission_deadline_utc"],
            'dashboard/registrar.blade.php' => ['$slip->issued_at_utc }}'],
            'dashboard/auditor.blade.php' => ['$event->occurred_at_utc }}'],
            'dashboard/student.blade.php' => ['$slip->issued_at_utc }}'],
        ] as $view => $needles) {
            $source = (string) file_get_contents(resource_path('views/'.$view));
            foreach ($needles as $needle) {
                $this->assertStringNotContainsString($needle, $source, $view.' must not echo raw timestamps: '.$needle);
            }
        }
    }

    public function test_human_dates_render_on_admin_pages_without_raw_microseconds(): void
    {
        $admin = $this->makeUser('ADMINISTRATOR');
        $target = $this->makeUser('STUDENT', ['display_name' => 'Dated Student']);
        DB::table('users')->where('user_id', $target->user_id)->update(['last_login_at_utc' => '2026-12-27 05:22:11.402276']);

        $page = $this->actingAs($admin)->withSession($this->activeSession())->get('/admin/users/'.$target->user_id);
        $page->assertOk();
        $page->assertSeeText('Dec 27, 2026, 1:22 PM');
        $page->assertSee('class="human-date"', false);
        $page->assertSee('data-timezone-note', false);
        $page->assertSeeText('Philippine Time (UTC+8)');
        $page->assertDontSeeText('2026-12-27 05:22:11.402276');
        $page->assertDontSeeText('05:22:11');
    }

    public function test_human_dates_render_for_term_dates_and_slip_timestamps(): void
    {
        $registrar = $this->makeUser('REGISTRAR');
        $termId = $this->makeTerm($registrar, 'HUMAN-TERM');

        $terms = $this->actingAs($registrar)->withSession($this->activeSession())->get('/registrar/terms');
        $terms->assertOk();
        $terms->assertSeeText('Aug 17, 2026');
        $terms->assertSeeText('Dec 18, 2026');
        $terms->assertSee('class="human-date"', false);
        $terms->assertSee('data-timezone-note', false);

        // Out-of-band slip row (issued 2027-01-11 02:58 UTC) renders in Manila time.
        $student = $this->makeUser('STUDENT', ['student_number' => 'HUM-001']);
        DB::statement(
            "INSERT INTO dbo.grade_slips
                (student_user_id, term_id, version_no, snapshot_bytes, snapshot_hash, signature, signing_key_version,
                 verification_token_hash, slip_status, issued_by, issued_at_utc)
             VALUES (?, ?, 1, CONVERT(VARBINARY(MAX), ?), CONVERT(BINARY(32), ?, 1), CONVERT(BINARY(32), ?, 1), 'v1',
                     CONVERT(BINARY(32), ?, 1), 'VALID', ?, '2027-01-11 02:58:00')",
            [
                $student->user_id,
                $termId,
                '{}',
                '0x'.hash('sha256', 'snapshot-'.uniqid('', true)),
                '0x'.hash('sha256', 'signature-'.uniqid('', true)),
                '0x'.hash('sha256', 'token-'.uniqid('', true)),
                $registrar->user_id,
            ]
        );

        $slips = $this->actingAs($registrar)->withSession($this->activeSession())->get('/registrar/slips');
        $slips->assertOk();
        $slips->assertSeeText('Jan 11, 2027, 10:58 AM');
        $slips->assertDontSeeText('2027-01-11 02:58:00');
        $slips->assertSee('class="row-menu"', false);
        $slips->assertSee('data-modal-open="revoke-slip-', false);
    }

    public function test_password_checklist_renders_required_and_guidance_tips_on_all_new_password_screens(): void
    {
        $expectChecklist = function ($response, string $label) {
            $response->assertOk();
            $content = $response->getContent();
            foreach ([
                'data-password-strength',
                'data-password-strength-bar',
                'data-password-strength-text',
                'data-password-strength-summary',
                '0 of 5 password tips met',
                'At least 15 characters (required)',
                'Recommendations for a stronger password',
                'Has an uppercase letter',
                'Has a lowercase letter',
                'Has a number',
                'Has a symbol',
            ] as $needle) {
                $this->assertStringContainsString($needle, $content, $label.' -> '.$needle);
            }
            foreach (['length', 'uppercase', 'lowercase', 'number', 'symbol'] as $tip) {
                $this->assertStringContainsString('data-password-tip="'.$tip.'"', $content, $label.' tip '.$tip);
            }
            // Only the 15-character rule may be labelled as required.
            $this->assertSame(1, substr_count($content, '(required)'), $label.' must mark only the length tip as required');
            $this->assertSame(5, substr_count($content, 'data-password-tip='), $label.' checklist count');
            $this->assertStringContainsString('aria-live="polite"', $content, $label.' live summary');
        };

        $expectChecklist($this->get('/password/reset?token=t&email=student@example.test'), 'reset');

        $student = $this->makeUser('STUDENT', ['two_factor_confirmed_at' => now('UTC')]);
        $expectChecklist($this->actingAs($student)->withSession($this->activeSession())->get('/profile/security'), 'profile security');
        $this->post('/logout');

        $firstLogin = $this->makeUser('INSTRUCTOR', [
            'email' => 'tips.first@example.test',
            'password' => Hash::make('Temp-Pass-2026!'),
            'must_change_password' => true,
            'two_factor_confirmed_at' => null,
        ]);
        $this->post('/login', ['email' => $firstLogin->email, 'password' => 'Temp-Pass-2026!'])
            ->assertRedirect(route('security.first-login-password'));
        $expectChecklist($this->get('/security/first-login-password'), 'first login');
    }

    public function test_password_checklist_js_updates_tips_and_summary_without_blocking_guidance(): void
    {
        $js = (string) file_get_contents(resource_path('js/app.js'));
        foreach ([
            'data-password-tip',
            'data-password-strength-summary',
            'of 5 password tips met',
            'length',
            'uppercase',
            'lowercase',
            'number',
            'symbol',
            "setAttribute('data-met'",
        ] as $hook) {
            $this->assertStringContainsString($hook, $js, $hook);
        }

        $css = (string) file_get_contents(resource_path('css/app.css'));
        foreach ([
            '.password-rules',
            '.password-rule-mark',
            '.password-rules li[data-met="true"] .password-rule-mark',
            '.password-strength-summary',
        ] as $rule) {
            $this->assertStringContainsString($rule, $css, $rule);
        }
    }

    public function test_gradebook_formats_numbers_and_moves_correction_form_out_of_the_row(): void
    {
        $ctx = $this->gradebookFixture('DRAFT');
        $page = $this->actingAs($ctx['instructor'])->withSession($this->activeSession())
            ->get('/instructor/sections/'.$ctx['sectionId'].'/gradebook');
        $page->assertOk();
        $content = $page->getContent();

        $this->assertStringContainsString('91.00', $content);
        $this->assertStringContainsString('91.0', $content);
        $this->assertStringContainsString('1.7', $content);
        $this->assertStringContainsString('30.00%', $content);
        $this->assertStringNotContainsString('91.00000000', $content);

        // Table wrapper + sticky actions + truncated title + numeric alignment hooks.
        foreach (['class="gradebook-wrap"', 'class="actions-cell"', 'data-preview-raw', 'data-preview-normalized', 'data-preview-grade'] as $hook) {
            $this->assertStringContainsString($hook, $content, $hook);
        }

        $view = (string) file_get_contents(resource_path('views/instructor/sections/gradebook.blade.php'));
        $modalPartial = (string) file_get_contents(resource_path('views/instructor/sections/partials/correction-modal.blade.php'));
        $this->assertStringContainsString('<x-app-modal', $modalPartial);
        $this->assertStringContainsString('data-modal-open="correction-dialog-', $view);
        $this->assertStringNotContainsString('<details>', $view);

        $js = (string) file_get_contents(resource_path('js/gradebook.js'));
        $this->assertStringContainsString('toFixed(2)', $js);
        $this->assertStringContainsString('toFixed(1)', $js);
        $this->assertStringNotContainsString('toFixed(4)', $js);
    }

    public function test_table_layout_hooks_sticky_actions_row_menus_modals_and_sort_headers(): void
    {
        $css = (string) file_get_contents(resource_path('css/app.css'));
        foreach ([
            '.page-app .table-wrap',
            'position: sticky; right: 0',
            '.page-app .col-nowrap',
            '.page-app .col-title',
            '.page-app .col-num',
            '.page-app .row-menu',
            '.page-app .row-menu-list',
            '.app-modal',
            '.app-modal::backdrop',
            '.page-app table th .sort-button',
            '.sort-arrow',
            '@media print',
        ] as $rule) {
            $this->assertStringContainsString($rule, $css, $rule);
        }

        $js = (string) file_get_contents(resource_path('js/app.js'));
        foreach ([
            'data-modal-open',
            'data-modal-close',
            'data-app-modal',
            'showModal',
            'data-passkey-auto-open',
            'data-row-menu',
            'sort-arrow',
            'aria-sort',
        ] as $hook) {
            $this->assertStringContainsString($hook, $js, $hook);
        }

        $admin = $this->makeUser('ADMINISTRATOR');
        $page = $this->actingAs($admin)->withSession($this->activeSession())->get('/admin/users');
        $page->assertOk();
        $content = $page->getContent();
        foreach (['class="table-wrap"', 'actions-col', 'class="sort-button"', 'class="sort-arrow"', 'aria-hidden="true"'] as $hook) {
            $this->assertStringContainsString($hook, $content, $hook);
        }
        $page->assertSee('data-table-tools', false);
        $page->assertSee('data-table-count', false);
    }

    public function test_registrar_row_forms_move_into_row_action_menus_and_modals(): void
    {
        $registrar = $this->makeUser('REGISTRAR');
        $this->makeDepartment('MOVE-DEPT');

        $departments = $this->actingAs($registrar)->withSession($this->activeSession())->get('/registrar/departments');
        $departments->assertOk();
        $content = $departments->getContent();
        $departments->assertSee('class="row-menu"', false);
        $departments->assertSee('data-modal-open="edit-department-', false);
        $departments->assertSee('<dialog class="app-modal"', false);
        $departments->assertSee('id="edit-department-', false);
        $departments->assertSeeText('Edit department');

        $tbody = substr($content, (int) strpos($content, '<tbody>'), (int) strpos($content, '</tbody>') - (int) strpos($content, '<tbody>'));
        $this->assertStringNotContainsString('<form', $tbody, 'department rows must not contain inline edit forms');

        foreach ([
            'registrar/terms/index.blade.php' => ['x-app-modal', 'data-modal-open="edit-term-', 'Edit term'],
            'registrar/subjects/index.blade.php' => ['x-app-modal', 'data-modal-open="edit-subject-', 'Edit subject'],
            'registrar/sections/index.blade.php' => ['x-app-modal', 'data-modal-open="edit-section-', 'Edit section'],
            'registrar/sections/enrollments.blade.php' => ['x-app-modal', 'data-modal-open="edit-enrollment-', 'Change status'],
            'registrar/slips/index.blade.php' => ['x-app-modal', 'data-modal-open="revoke-slip-', 'Revoke slip'],
            'student/concerns/index.blade.php' => ['x-app-modal', 'data-modal-open="open-concern-'],
            'changes/registrar-approved.blade.php' => ['x-row-actions'],
        ] as $view => $needles) {
            $source = (string) file_get_contents(resource_path('views/'.$view));
            foreach ($needles as $needle) {
                $this->assertStringContainsString($needle, $source, $view.' -> '.$needle);
            }
        }
    }

    public function test_slip_revoke_and_student_concerns_no_longer_render_inline_row_forms(): void
    {
        $ctx = $this->gradebookFixture('DRAFT');
        $registrar = $this->makeUser('REGISTRAR');

        // Student concerns: enrollment row is a compact action that opens a dialog.
        $concerns = $this->actingAs($ctx['student'])->withSession($this->activeSession())->get('/student/concerns');
        $concerns->assertOk();
        $concernsContent = $concerns->getContent();
        $concerns->assertSee('data-modal-open="open-concern-'.$ctx['enrollmentId'].'"', false);
        $concerns->assertSee('id="open-concern-'.$ctx['enrollmentId'].'"', false);
        $concerns->assertSee('action="'.route('student.concerns.store', $ctx['enrollmentId']).'"', false);
        $concernsTbody = substr($concernsContent, (int) strpos($concernsContent, '<tbody>'), (int) strpos($concernsContent, '</tbody>') - (int) strpos($concernsContent, '<tbody>'));
        $this->assertStringNotContainsString('<form', $concernsTbody, 'student concerns rows must not repeat inline forms');
        $this->post('/logout');

        // Registrar slips: revoke form lives in a dialog, not inside the row.
        $termId = $this->makeTerm($registrar, 'SLIP-V2');
        $student = $this->makeUser('STUDENT', ['student_number' => 'SLIP-001']);
        DB::statement(
            "INSERT INTO dbo.grade_slips
                (student_user_id, term_id, version_no, snapshot_bytes, snapshot_hash, signature, signing_key_version,
                 verification_token_hash, slip_status, issued_by, issued_at_utc)
             VALUES (?, ?, 1, CONVERT(VARBINARY(MAX), ?), CONVERT(BINARY(32), ?, 1), CONVERT(BINARY(32), ?, 1), 'v1',
                     CONVERT(BINARY(32), ?, 1), 'VALID', ?, SYSUTCDATETIME())",
            [
                $student->user_id,
                $termId,
                '{}',
                '0x'.hash('sha256', 'snapshot-'.uniqid('', true)),
                '0x'.hash('sha256', 'signature-'.uniqid('', true)),
                '0x'.hash('sha256', 'token-'.uniqid('', true)),
                $registrar->user_id,
            ]
        );
        $slips = $this->actingAs($registrar)->withSession($this->activeSession())->get('/registrar/slips');
        $slips->assertOk();
        $slipsContent = $slips->getContent();
        $slipsTbody = substr($slipsContent, (int) strpos($slipsContent, '<tbody>'), (int) strpos($slipsContent, '</tbody>') - (int) strpos($slipsContent, '<tbody>'));
        $this->assertStringNotContainsString('<form', $slipsTbody, 'slip rows must not contain inline revoke forms');
        $slips->assertSee('data-modal-open="revoke-slip-', false);
        $slips->assertSee('action="'.route('registrar.slips.revoke', DB::table('grade_slips')->value('grade_slip_id')).'"', false);
    }

    public function test_passkey_step_up_is_a_contextual_dialog_without_an_empty_progress_bar(): void
    {
        $registrar = $this->makeUser('REGISTRAR');

        $idle = $this->actingAs($registrar)->withSession($this->activeSession())->get('/registrar/slips');
        $idle->assertOk();
        $idle->assertSee('app-modal passkey-modal', false);
        $idle->assertSee('data-passkey-step-up-container', false);
        $idle->assertSee('data-passkey-sheet', false);
        $idle->assertSee('data-passkey-steps', false);
        $idle->assertSee('data-passkey-skeleton', false);
        $idle->assertSee('data-passkey-status hidden', false);
        $idle->assertDontSee('data-passkey-auto-open', false);
        $this->assertStringNotContainsString('data-passkey-auto-open', $idle->getContent());

        $pending = $this->actingAs($registrar)
            ->withSession($this->activeSession())
            ->withSession(['passkey.step_up' => [
                'action' => 'registrar.revoke_slip',
                'target_id' => '1',
                'nonce' => 'synthetic-nonce',
                'user_id' => $registrar->user_id,
                'expires_at' => time() + 300,
                'verified' => false,
            ]])
            ->get('/registrar/slips');
        $pending->assertOk();
        $pending->assertSee('data-passkey-auto-open', false);
        $pending->assertSee('data-passkey-progress-state="pending"', false);
        $pending->assertSeeText('Step 2 of 3');
        $pending->assertSeeText('Verify passkey');

        $css = (string) file_get_contents(resource_path('css/app.css'));
        $this->assertStringContainsString('[data-passkey-status]:empty', $css);
        $this->assertStringContainsString('.app-modal', $css);
    }

    public function test_recovery_codes_never_wrap_and_offer_copy_download_print(): void
    {
        $student = $this->makeUser('STUDENT', ['two_factor_confirmed_at' => now('UTC')]);
        $codes = ['AAAA-BBBB', 'CCCC-DDDD', 'EEEE-FFFF'];

        $page = $this->actingAs($student)
            ->withSession($this->activeSession())
            ->withSession(['recovery_codes' => $codes])
            ->get('/profile/security');
        $page->assertOk();
        $content = $page->getContent();

        foreach ([
            'data-recovery-codes',
            'data-copy-codes',
            'data-download-codes',
            'data-print-codes',
            'Copy codes',
            'Download .txt',
            'Print codes',
            'AAAA-BBBB',
            'CCCC-DDDD',
            'EEEE-FFFF',
        ] as $needle) {
            $this->assertStringContainsString($needle, $content, $needle);
        }

        $css = (string) file_get_contents(resource_path('css/app.css'));
        $this->assertStringContainsString('white-space: nowrap', $css);
        $this->assertMatchesRegularExpression('/\.codes[^{]*\{[^}]*white-space:\s*nowrap/s', $css);
        $this->assertStringContainsString('@media print', $css);

        $js = (string) file_get_contents(resource_path('js/app.js'));
        foreach (['data-copy-codes', 'data-download-codes', 'data-print-codes', 'navigator.clipboard', 'Blob', 'bakas-recovery-codes.txt', 'window.print'] as $hook) {
            $this->assertStringContainsString($hook, $js, $hook);
        }

        $acknowledge = (string) file_get_contents(resource_path('views/auth/first-factor-enrollment-acknowledge.blade.php'));
        $this->assertStringContainsString('partials.recovery-codes', $acknowledge);
    }
}
